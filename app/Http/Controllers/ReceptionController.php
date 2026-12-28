<?php

namespace App\Http\Controllers;

use App\Models\CommandeMedicaments;
use App\Models\Reception;
use App\Models\ReceptionLigne;
use App\Models\Commande;
use App\Models\Medicament;
use Illuminate\Http\Request;
use App\Models\Lot;
use App\Models\MouvementStock;
use App\Services\ReceptionService;
use App\Services\StockService;
use App\Exceptions\StockInsuffisantException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ReceptionController extends Controller
{
    /** Le personnel du dépôt, et les membres de la commission de réception qui doivent signer. */
    private function exigerLecture(): void
    {
        $user = Auth::user();
        abort_unless($user->can('stock.receptions') || app(ReceptionService::class)->peutSigner($user), 403, 'Accès non autorisé : vous n\'avez pas accès aux réceptions.');
    }

    /** Une réception soumise à la commission ne se corrige pas : on l'annule et on la ressaisit. */
    private function exigerModifiable(Reception $reception)
    {
        if ($reception->statut === 'a_signer' || app(ReceptionService::class)->exigence() !== 'seul') {
            return redirect()->route('receptions.show', $reception)
                ->with('error', 'Une réception contrôlée par la commission ne se modifie pas : annulez-la (avec le motif) puis saisissez-la de nouveau.');
        }

        return null;
    }

    public function signer(Request $request, Reception $reception)
    {
        $donnees = $request->validate(['observations' => 'nullable|string|max:1000']);

        try {
            $reception = app(ReceptionService::class)->signer($reception, Auth::user(), $donnees['observations'] ?? null);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return redirect()->route('receptions.show', $reception)->with('success', $reception->statut === 'validee'
            ? 'Signature enregistrée : la commission a signé, les médicaments sont entrés en stock.'
            : 'Signature enregistrée. Il manque encore la signature de '.implode(' et de ', app(ReceptionService::class)->manquantes($reception)).'.');
    }

    public function index(Request $request)
    {
        $this->exigerLecture();

        if ($request->ajax()) {

            $data = Reception::with(['commande.lignes', 'fournisseur', 'lignes'])
                ->latest();

            return DataTables::of($data)

                ->addColumn('reference', function($row){
                    return '<span class="badge bg-info">'.e($row->reference_reception ?? 'N/A').'</span>';
                })

                ->addColumn('commande', function($row){
                    if ($row->commande) {
                        return '<a href="'.route('commandes.show', $row->commande).'">'.
                            ($row->commande->reference ?? 'CMD-'.$row->commande->id).
                            '</a>';
                    }
                    return '<span class="text-muted">Non liée</span>';
                })

                ->addColumn('fournisseur', function($row){
                    return $row->fournisseur->nom ?? $row->commande->fournisseur->nom ?? 'N/A';
                })

                ->addColumn('date', function($row){
                    $date = \Carbon\Carbon::parse($row->date_reception)->format('d-m-Y');
                    return match ($row->statut) {
                        'annulee'  => $date . ' <span class="badge bg-danger" title="' . e($row->motif_annulation) . '">Annulée</span>',
                        'a_signer' => $date . ' <span class="badge bg-warning text-dark" title="Pas encore en stock">À signer</span>',
                        default    => $date,
                    };
                })

                ->addColumn('actions', function($row){
                    $user = Auth::user();
                    $view = ''; $pdf = ''; $delete = '';
                    $actions = '';

                    if ($user->can('stock.receptions') || app(ReceptionService::class)->peutSigner($user)) {
                        $view   = '<a href="'.route('receptions.show', $row).'" class="btn btn-sm btn-outline-primary" title="'.($row->statut === 'a_signer' ? 'Voir et signer' : 'Voir les détails').'"><i class="fa '.($row->statut === 'a_signer' ? 'fa-signature' : 'fa-eye').'"></i></a>';
                        $pdf    = '<a href="'.route('receptions.pdf', $row).'" target="_blank" class="btn btn-sm btn-outline-danger" title="Imprimer PDF"><i class="fa fa-file-pdf"></i></a>';
                        $delete = ($row->statut === 'annulee' || ! $user->can('stock.receptions')) ? '' : '<button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDelete('.$row->id.', '.e(json_encode((string) $row->reference_reception)).')" title="Annuler la réception"><i class="fa fa-ban"></i></button>';
                        
                        $actions = '<div class="d-flex align-items-center justify-content-center gap-1">' . $view . $pdf . $delete . '</div>';
                        $actions .= '<form id="delete-form-'.$row->id.'" method="POST" action="'.route('receptions.destroy', $row).'" style="display:none;">'.csrf_field().method_field('DELETE').'<input type="hidden" name="motif"></form>';
                    }

                    return $actions;
                })

                ->rawColumns(['reference','commande','date','actions'])
                ->make(true);
        }

        return view('application.reception.index');
    }


       public function create()
       {
           abort_unless(Auth::user()->can('stock.receptions'), 403, 'Accès non autorisé.');

           $commandes = Commande::with('fournisseur')->get();
           return view('application.reception.create', compact('commandes'));
       }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->can('stock.receptions'), 403, 'Accès non autorisé.');

        $request->validate([
            'commande_id'                          => 'required|existe:commandes,id',
            'fournisseur_id'                       => 'required',
            'date_reception'                       => 'required|date',
            'receptions.*.commande_medicament_id'  => 'required|existe:commande_medicaments,id',
            'receptions.*.medicament_id'           => 'required|existe:medicaments,id',
            'receptions.*.unite_id'                => 'nullable|existe:unites,id',
            'receptions.*.quantite_recue'          => 'required|numeric|min:0',
            'receptions.*.prix_unitaire'           => 'required|numeric|min:0',
        ]);

        // ✅ Validation qu'au moins une quantité reçue est > 0
        $totalRecuGlobal = 0;
        if ($request->has('receptions')) {
            foreach ($request->receptions as $l) {
                $totalRecuGlobal += (float) ($l['quantite_recue'] ?? 0);
            }
        }

        if ($totalRecuGlobal <= 0) {
            return response()->json(['message' => 'Veuillez saisir au moins une quantité reçue supérieure à 0.'], 422);
        }

        // ✅ Génération de la référence côté serveur
        $referenceReception = 'REC-' . strtoupper(Str::random(8)) . '-' . now()->format('dmY');

        return DB::transaction(function () use ($request, $referenceReception) {

            // ✅ Création de la réception principale
            $reception = Reception::create([
                'commande_id'         => $request->commande_id,
                'fournisseur_id'      => $request->fournisseur_id,
                'date_reception'      => $request->date_reception,
                'reference_reception' => $referenceReception,
                'user_id'             => auth()->id(),
            ]);

            if ($request->has('receptions')) {
                foreach ($request->receptions as $ligne) {
                    $qteRecue = (float) ($ligne['quantite_recue'] ?? 0);
                    if ($qteRecue <= 0) {
                        continue; // Ne pas enregistrer de ligne pour les produits non reçus (quantité 0)
                    }

                    // 🔒 Verrou pessimiste
                    $commandeMedicament = DB::table('commande_medicaments')
                        ->where('id', $ligne['commande_medicament_id'])
                        ->lockForUpdate()
                        ->first();

                    if (!$commandeMedicament) {
                        abort(422, 'Produit non trouvé dans la commande.');
                    }

                    $quantiteCommandee     = $commandeMedicament->quantite;
                    $quantiteRecueActuelle = $commandeMedicament->quantiterecue ?? 0;
                    $nouvelleQuantiteTotale = $quantiteRecueActuelle + $qteRecue;

                    // ❌ Blocage si la quantité totale dépasse la commande
                    if ($nouvelleQuantiteTotale > $quantiteCommandee) {
                        abort(422, "Quantité reçue ({$nouvelleQuantiteTotale}) dépasse la quantité commandée ({$quantiteCommandee}) pour le médicament ID {$ligne['medicament_id']}.");
                    }

                    $uniteId = $ligne['unite_id'] ?? $commandeMedicament->unite_id ?? null;

                    // ✅ Enregistrer la ligne de réception (le facteur de l'unité est appliqué à l'entrée en stock)
                    $reception->lignes()->create([
                        'medicament_id'     => $ligne['medicament_id'],
                        'unite_id'          => $uniteId,
                        'quantite_commandee'=> $quantiteCommandee,
                        'quantite_recue'    => $qteRecue,
                        'prix_unitaire'     => $ligne['prix_unitaire'],
                        'lot'               => $ligne['lot'] ?? null,
                        'date_peremption'   => $ligne['date_peremption'] ?? null,
                    ]);

                    // 🔁 Mettre à jour quantiterecue dans la commande (réservée même avant les signatures)
                    DB::table('commande_medicaments')
                        ->where('id', $ligne['commande_medicament_id'])
                        ->update(['quantiterecue' => $nouvelleQuantiteTotale]);
                }
            }

            // 📦 Entrée en stock tout de suite, ou après les signatures de la commission
            $service = app(ReceptionService::class);
            $service->apresSaisie($reception);

            // 🟢 Vérifier si la commande est complètement reçue
            $lignes      = DB::table('commande_medicaments')->where('commande_id', $request->commande_id)->get();
            $toutesRecues = $lignes->every(fn($l) => $l->quantite == $l->quantiterecue);

            // 🏁 Mise à jour du statut de la commande
            \App\Models\Etablissement::table('commandes')
                ->where('id', $request->commande_id)
                ->update(['statut' => $toutesRecues ? 'valide' : 'en_cours']);

            return response()->json([
                'message'              => $reception->fresh()->statut === 'a_signer'
                    ? 'Réception enregistrée. Elle entrera en stock après la signature de '.implode(' et de ', $service->manquantes($reception->fresh())).'.'
                    : 'Réception enregistrée avec succès !',
                'reception_id'         => $reception->id,
                'reference_reception'  => $referenceReception,
            ]);
        });
    }

    public function getProduits($id)
    {
        abort_unless(Auth::user()->can('stock.receptions'), 403, 'Accès non autorisé.');

        $commande = Commande::findOrFail($id);
        $commande->load(['fournisseur', 'lignes.medicament', 'lignes.unite']);

        // Produits non complètement reçus
        $produits = $commande->lignes
            ->filter(function ($ligne) {
                return $ligne->quantiterecue < $ligne->quantite;
            })
            ->map(function ($ligne) {
                $uniteNom = $ligne->unite ? $ligne->unite->nom : '';
                $facteur  = $ligne->unite ? (float) $ligne->unite->facteur : 1.0;
                return [
                    'commande_medicament_id' => $ligne->id,
                    'medicament_id'          => $ligne->medicament_id,
                    'unite_id'               => $ligne->unite_id,
                    'unite_nom'              => $uniteNom,
                    'facteur'                => $facteur,
                    'nom'                    => $ligne->medicament->nom ?? '',
                    'quantite_commandee'     => $ligne->quantite,
                    'quantite_recue'         => $ligne->quantiterecue ?? 0,
                    'quantite_restante'      => ($ligne->quantite - ($ligne->quantiterecue ?? 0)),
                    'prix_unitaire'          => $ligne->prix_unitaire,
                    'stock_ancien'           => $ligne->medicament->stock ?? 0,
                ];
            })
            ->values();

        return response()->json([
            'fournisseur_id'  => $commande->fournisseur_id,
            'fournisseur_nom' => $commande->fournisseur->nom ?? '',
            'produits'        => $produits
        ]);
    }

    public function show(Reception $reception)
    {
        $this->exigerLecture();

        $reception->load(['commande.fournisseur', 'fournisseur', 'lignes.medicament', 'lignes.unite', 'user', 'signatures.user', 'annulePar']);
        $service = app(ReceptionService::class);
        $user = Auth::user();
        $manquantes = $service->manquantes($reception);
        $peutSigner = $reception->statut === 'a_signer' && $service->peutSigner($user)
            && ! $reception->signatures->contains('user_id', $user->id);

        return view('application.reception.show', compact('reception', 'manquantes', 'peutSigner'));
    }

    public function pdf(Reception $reception)
    {
        $this->exigerLecture();

        $reception->load(['commande.fournisseur', 'fournisseur', 'lignes.medicament', 'lignes.unite', 'user', 'signatures.user']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('application.reception.pdf', compact('reception'))
            ->setPaper('A4', 'portrait');

        return $pdf->download('Bon_Reception_'.$reception->reference_reception.'.pdf');
    }

    public function edit(Reception $reception)
    {
        abort_unless(Auth::user()->can('stock.receptions'), 403, 'Accès non autorisé.');

        if ($refus = $this->exigerModifiable($reception)) {
            return $refus;
        }

        $reception->load(['commande', 'fournisseur', 'lignes.medicament', 'lignes.unite']);
        
        if ($reception->commande && $reception->commande->statut === 'valide') {
            return redirect()->route('receptions.index')->with('error', 'Modification bloquée : La commande a déjà été totalement réceptionnée.');
        }
        
        $commande = Commande::with(['lignes.medicament', 'lignes.unite'])->findOrFail($reception->commande_id);
        
        $produits = $commande->lignes->map(function ($ligne) use ($reception) {
            $ligneReception = $reception->lignes->where('medicament_id', $ligne->medicament_id)->first();
            
            $quantite_recue_courante = $ligneReception ? $ligneReception->quantite_recue : 0;
            $lot = $ligneReception ? $ligneReception->lot : '';
            $date_peremption = $ligneReception ? $ligneReception->date_peremption : '';
            
            $quantite_totale_recue = $ligne->quantiterecue ?? 0;
            // Quantité restante = Qte commandée - (Qte totale reçue - Qte reçue dans cette réception)
            $quantite_restante = $ligne->quantite - ($quantite_totale_recue - $quantite_recue_courante);

            $uniteId  = $ligneReception->unite_id ?? $ligne->unite_id;
            $uniteNom = ($ligneReception && $ligneReception->unite) ? $ligneReception->unite->nom : ($ligne->unite ? $ligne->unite->nom : '');
            $facteur  = ($ligneReception && $ligneReception->unite) ? (float) $ligneReception->unite->facteur : ($ligne->unite ? (float) $ligne->unite->facteur : 1.0);
            
            return [
                'commande_medicament_id' => $ligne->id,
                'medicament_id'          => $ligne->medicament_id,
                'unite_id'               => $uniteId,
                'unite_nom'              => $uniteNom,
                'facteur'                => $facteur,
                'nom'                    => $ligne->medicament->nom ?? '',
                'quantite_commandee'     => $ligne->quantite,
                'quantite_recue'         => $quantite_recue_courante,
                'quantite_restante'      => max(0, $quantite_restante),
                'prix_unitaire'          => $ligne->prix_unitaire,
                'stock_ancien'           => $ligne->medicament->stock ?? 0,
                'lot'                    => $lot,
                'date_peremption'        => $date_peremption,
            ];
        });

        return view('application.reception.edit', compact('reception', 'produits'));
    }

    public function update(Request $request, Reception $reception)
    {
        abort_unless(Auth::user()->can('stock.receptions'), 403, 'Accès non autorisé.');
        abort_if($reception->statut === 'annulee', 422, 'Cette réception est annulée : elle ne peut plus être modifiée.');
        abort_if($reception->statut === 'a_signer' || app(ReceptionService::class)->exigence() !== 'seul', 422,
            'Une réception contrôlée par la commission ne se modifie pas : annulez-la (avec le motif) puis saisissez-la de nouveau.');

        $request->validate([
            'date_reception' => 'required|date',
            'reference_reception' => 'required|string',
            'receptions.*.commande_medicament_id' => 'required|existe:commande_medicaments,id',
            'receptions.*.medicament_id' => 'required|existe:medicaments,id',
            'receptions.*.unite_id' => 'nullable|existe:unites,id',
            'receptions.*.quantite_recue' => 'required|numeric|min:0',
        ]);

        $reception->load('lignes');

        // ✅ Validation qu'au moins une quantité reçue est > 0
        $totalRecuGlobal = 0;
        if ($request->has('receptions')) {
            foreach ($request->receptions as $l) {
                $totalRecuGlobal += (float) ($l['quantite_recue'] ?? 0);
            }
        }

        if ($totalRecuGlobal <= 0) {
            return response()->json(['message' => 'Veuillez saisir au moins une quantité reçue supérieure à 0.'], 422);
        }
        
        return DB::transaction(function () use ($request, $reception) {

        $reception->update([
            'date_reception' => $request->date_reception,
            'reference_reception' => $request->reference_reception,
        ]);

        if ($request->has('receptions')) {
            foreach ($request->receptions as $ligne) {
                // 🔒 Verrou pessimiste pour éviter les dépassements en cas d'accès concurrent
                $commandeMedicament = DB::table('commande_medicaments')
                    ->where('id', $ligne['commande_medicament_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$commandeMedicament) continue;

                $ligneReceptionExistante = $reception->lignes->where('medicament_id', $ligne['medicament_id'])->first();

                $uniteId = $ligne['unite_id'] ?? $ligneReceptionExistante?->unite_id ?? $commandeMedicament->unite_id ?? null;
                $facteur = 1.0;
                if ($uniteId) {
                    $uniteObj = \App\Models\Etablissement::table('unites')->where('id', $uniteId)->first();
                    if ($uniteObj && $uniteObj->facteur > 0) {
                        $facteur = (float) $uniteObj->facteur;
                    }
                }

                $ancienneQteRecue = $ligneReceptionExistante ? (float) $ligneReceptionExistante->quantite_recue : 0.0;
                $ancienFacteur = ($ligneReceptionExistante && $ligneReceptionExistante->unite) ? (float) $ligneReceptionExistante->unite->facteur : $facteur;
                $ancienLot = $ligneReceptionExistante ? [(string) $ligneReceptionExistante->lot, $ligneReceptionExistante->date_peremption ? \Illuminate\Support\Carbon::parse($ligneReceptionExistante->date_peremption)->toDateString() : null] : null;
                $nouvelleQuantiteRecue = (float) $ligne['quantite_recue'];

                // ❌ Blocage si la nouvelle quantité totale (toutes réceptions confondues) dépasse la quantité commandée
                $autresReceptionsRecu = (float) DB::table('reception_lignes')
                    ->join('receptions', 'reception_lignes.reception_id', '=', 'receptions.id')
                    ->where('receptions.commande_id', $reception->commande_id)
                    ->where('reception_lignes.medicament_id', $ligne['medicament_id'])
                    ->where('receptions.id', '!=', $reception->id)
                    ->where('receptions.statut', '!=', 'annulee')
                    ->sum('reception_lignes.quantite_recue');

                if ($autresReceptionsRecu + $nouvelleQuantiteRecue > $commandeMedicament->quantite) {
                    abort(422, "Quantité reçue (" . ($autresReceptionsRecu + $nouvelleQuantiteRecue) . ") dépasse la quantité commandée ({$commandeMedicament->quantite}) pour le médicament ID {$ligne['medicament_id']}.");
                }

                if ($nouvelleQuantiteRecue > 0 || $ligneReceptionExistante) {
                    if ($ligneReceptionExistante) {
                        $ligneReceptionExistante->update([
                            'unite_id' => $uniteId,
                            'quantite_recue' => $nouvelleQuantiteRecue,
                            'lot' => $ligne['lot'] ?? null,
                            'date_peremption' => $ligne['date_peremption'] ?? null,
                        ]);
                    } else {
                        $reception->lignes()->create([
                            'medicament_id' => $ligne['medicament_id'],
                            'unite_id' => $uniteId,
                            'quantite_commandee' => $commandeMedicament->quantite,
                            'quantite_recue' => $nouvelleQuantiteRecue,
                            'prix_unitaire' => $commandeMedicament->prix_unitaire,
                            'lot' => $ligne['lot'] ?? null,
                            'date_peremption' => $ligne['date_peremption'] ?? null,
                        ]);
                    }
                    // La ligne est conservée même à 0 : elle reste la source de ses mouvements de stock
                    $ligneReceptionExistante = $ligneReceptionExistante ?? $reception->lignes()->where('medicament_id', $ligne['medicament_id'])->latest('id')->first();
                }

                // 📦 Corriger le stock par mouvements (jamais par écrasement, RG-08)
                $ancienneBase = (int) round($ancienneQteRecue * $ancienFacteur);
                $nouvelleBase = (int) round($nouvelleQuantiteRecue * $facteur);
                $nouveauLot = [(string) ($ligne['lot'] ?? ''), !empty($ligne['date_peremption']) ? \Illuminate\Support\Carbon::parse($ligne['date_peremption'])->toDateString() : null];
                $motif = 'Modification réception ' . $reception->reference_reception;
                $medicament = Medicament::findOrFail($ligne['medicament_id']);

                if ($ancienLot === null || $ancienLot == $nouveauLot) {
                    if ($nouvelleBase > $ancienneBase) {
                        app(StockService::class)->entree($medicament, $nouvelleBase - $ancienneBase, $nouveauLot[0], $nouveauLot[1], $ligneReceptionExistante, $motif);
                    } elseif ($nouvelleBase < $ancienneBase) {
                        $this->retirerDeLaLigne($ligneReceptionExistante, $medicament, $ancienneBase - $nouvelleBase, $motif);
                    }
                } else {
                    // Changement de lot : on retire l'ancien lot et on entre le nouveau
                    if ($ancienneBase > 0) {
                        $this->retirerDeLaLigne($ligneReceptionExistante, $medicament, $ancienneBase, $motif);
                    }
                    if ($nouvelleBase > 0) {
                        app(StockService::class)->entree($medicament, $nouvelleBase, $nouveauLot[0], $nouveauLot[1], $ligneReceptionExistante, $motif);
                    }
                }

                // Recalculer le total recu
                $totalRecu = DB::table('reception_lignes')
                    ->join('receptions', 'reception_lignes.reception_id', '=', 'receptions.id')
                    ->where('receptions.commande_id', $reception->commande_id)
                    ->where('receptions.statut', '!=', 'annulee')
                    ->where('reception_lignes.medicament_id', $ligne['medicament_id'])
                    ->sum('reception_lignes.quantite_recue');

                DB::table('commande_medicaments')
                    ->where('id', $commandeMedicament->id)
                    ->update(['quantiterecue' => $totalRecu]);
            }
        }

        $lignes = DB::table('commande_medicaments')->where('commande_id', $reception->commande_id)->get();
        $toutesRecues = $lignes->every(fn($l) => $l->quantite <= $l->quantiterecue);

        \App\Models\Etablissement::table('commandes')
            ->where('id', $reception->commande_id)
            ->update(['statut' => $toutesRecues ? 'valide' : 'en_cours']);

        if ($request->ajax()) {
            return response()->json([
                'message' => 'Réception modifiée avec succès !',
                'reception_id' => $reception->id,
            ]);
        }

        return redirect()->route('receptions.index')->with('success', 'Réception mise à jour avec succès.');

        });
    }

    /**
     * Annuler une réception (RG-01) : le stock reçu est retiré par des mouvements
     * inverses, la réception et ses lignes sont conservées avec le motif.
     */
    public function destroy(Request $request, Reception $reception)
    {
        // Un membre de la commission peut refuser une réception qu'il n'accepte pas de signer
        abort_unless(Auth::user()->can('stock.receptions')
            || ($reception->statut === 'a_signer' && app(ReceptionService::class)->peutSigner(Auth::user())), 403, 'Accès non autorisé.');
        abort_if($reception->statut === 'annulee', 422, 'Cette réception est déjà annulée.');

        $request->validate(['motif' => 'required|string|max:255'], ['motif.required' => 'Le motif de l\'annulation est obligatoire.']);

        try {
            return $this->annuler($request, $reception);
        } catch (StockInsuffisantException $e) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return redirect()->route('receptions.index')->with('error', $e->getMessage());
        }
    }

    private function annuler(Request $request, Reception $reception)
    {
        return DB::transaction(function () use ($request, $reception) {
            $reception->load('lignes.unite');
            $commandeId = $reception->commande_id;
            // Pas encore signée : rien n'est entré en stock, seules les quantités réservées sont rendues
            $enStock = $reception->statut === 'validee';

            foreach ($reception->lignes as $ligne) {
                // 1. Restitution de la quantité reçue sur la ligne de commande
                $query = DB::table('commande_medicaments')
                    ->where('commande_id', $commandeId)
                    ->where('medicament_id', $ligne->medicament_id);

                if ($ligne->unite_id) {
                    $matched = (clone $query)->where('unite_id', $ligne->unite_id)->first();
                    $commandeMedicament = $matched ?? $query->first();
                } else {
                    $commandeMedicament = $query->first();
                }

                if ($commandeMedicament) {
                    $nouvelleQuantite = max(0, $commandeMedicament->quantiterecue - $ligne->quantite_recue);
                    DB::table('commande_medicaments')
                        ->where('id', $commandeMedicament->id)
                        ->update(['quantiterecue' => $nouvelleQuantite]);
                }

                // 2. Retrait du stock reçu par mouvements inverses (refusé si le lot a déjà été dispensé)
                $facteur = $ligne->unite ? (float) $ligne->unite->facteur : 1.0;
                $qteBase = (int) round($ligne->quantite_recue * $facteur);
                if ($qteBase > 0 && $enStock) {
                    $this->retirerDeLaLigne($ligne, $ligne->medicament, $qteBase, 'Annulation réception ' . $reception->reference_reception . ' : ' . $request->motif);
                }
            }

            // 3. La réception est conservée, marquée annulée
            $reception->update([
                'statut'           => 'annulee',
                'motif_annulation' => $request->motif,
                'annule_par'       => Auth::id(),
                'annule_at'        => now(),
            ]);

            // 4. Mettre à jour le statut global de la commande
            if ($commandeId) {
                $lignes = DB::table('commande_medicaments')->where('commande_id', $commandeId)->get();
                $toutesRecues = $lignes->count() > 0 && $lignes->every(fn($l) => $l->quantite <= $l->quantiterecue);
                $nouveauStatut = $toutesRecues ? 'valide' : 'en_cours';

                \App\Models\Etablissement::table('commandes')
                    ->where('id', $commandeId)
                    ->update(['statut' => $nouveauStatut]);
            }

            if (request()->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Réception annulée : stock et quantités de la commande corrigés.',
                ]);
            }

            return redirect()->route('receptions.index')->with('success', 'Réception annulée : stock et quantités de la commande corrigés.');
        });
    }

    /**
     * Retire du stock une quantité entrée par une ligne de réception, d'abord dans
     * les lots que cette ligne a alimentés. Les réceptions antérieures au suivi par
     * lot n'ont pas de mouvement propre : le reste sort alors en FEFO.
     */
    private function retirerDeLaLigne(?ReceptionLigne $ligne, Medicament $medicament, int $quantite, string $motif): void
    {
        $stock = app(StockService::class);
        $reste = $quantite;

        if ($ligne) {
            $parLot = MouvementStock::where('source_type', $ligne->getMorphClass())->where('source_id', $ligne->id)
                ->selectRaw('lot_id, SUM(quantite) as net')->groupBy('lot_id')->having('net', '>', 0)->get();

            foreach ($parLot as $ligneLot) {
                if ($reste === 0) {
                    break;
                }
                $lot = Lot::findOrFail($ligneLot->lot_id);
                $retrait = min($reste, (int) $ligneLot->net, $lot->quantite);
                if ($retrait > 0) {
                    $stock->retirerDuLot($lot, $retrait, $ligne, $motif);
                    $reste -= $retrait;
                }
            }
        }

        if ($reste > 0) {
            $stock->sortie($medicament, $reste, $ligne, $motif, 'retour');
        }
    }
}
