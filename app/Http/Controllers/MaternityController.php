<?php

namespace App\Http\Controllers;

use App\Models\Grossesse;
use App\Models\ConsultationPrenatale;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class MaternityController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->can('maternity.view'), 403, 'Accès non autorisé : vous n\'avez pas accès au module maternité.');

        // Un suivi en cours reste visible tant qu'il n'est pas clôturé, quelle que soit l'année de création
        $grossesses = Grossesse::with('patient')
            ->where('statut', 'En cours')
            ->get();
        return view('application.maternity.index', compact('grossesses'));
    }

    public function create()
    {
        abort_unless(Auth::user()->can('maternity.create'), 403, 'Accès non autorisé : vous n\'avez pas la permission de créer un suivi de grossesse.');

        $oldPatient = old('patient_id') ? Patient::find(old('patient_id')) : null;

        return view('application.maternity.create', compact('oldPatient'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->can('maternity.create'), 403, 'Accès non autorisé : vous n\'avez pas la permission de créer un suivi de grossesse.');

        $validated = $request->validate([
            // Recette du 17/12/2026 : une grossesse pouvait être ouverte pour un homme
            'patient_id' => ['bail', 'required', 'existe:patients,id', function ($attribut, $valeur, $echec) {
                if (\App\Models\Patient::whereKey($valeur)->value('genre') !== 'F') {
                    $echec('Un suivi de grossesse ne peut être ouvert que pour une patiente (genre féminin).');
                }
            }],
            'ddr'        => 'required|date|before_or_equal:today|after:-10 months',
            'gestite'    => 'nullable|integer|min:1|max:20',
            'parite'     => 'nullable|integer|min:0|lt:gestite',
            'antecedents_particuliers' => 'nullable|string',
        ]);

        if (Grossesse::where('patient_id', $validated['patient_id'])->where('statut', 'En cours')->exists()) {
            return back()->withInput()->withErrors(['patient_id' => 'Cette patiente a déjà un suivi de grossesse en cours.']);
        }

        // Calcul DPA (Date Prévue Accouchement = DDR + 280 jours)
        $validated['dpa'] = Carbon::parse($validated['ddr'])->addDays(280);

        Grossesse::create($validated);

        return redirect()->route('maternity.index')->with('success', 'Suivi de grossesse initialisé.');
    }

    public function show(Grossesse $grossesse)
    {
        abort_unless(Auth::user()->can('maternity.view'), 403, 'Accès non autorisé : vous n\'avez pas la permission de voir les suivis de grossesse.');

        // Si le paramètre rdv_uuid est passé, marquer ce rendez-vous comme réalisé
        if (request()->filled('rdv_uuid')) {
            $rdv = \App\Models\RendezVous::where('uuid', request('rdv_uuid'))->first();
            if ($rdv && $rdv->statut !== 'realise') {
                $rdv->statut = 'realise';
                $rdv->save();
            }
        }

        $grossesse->load(['patient', 'cpns']);

        // Récupérer le médecin de la dernière consultation médicale du patient
        $dernierMedecinId = \App\Models\Consultation::where('patient_id', $grossesse->patient_id)
            ->whereNotNull('medecin_id')
            ->latest()
            ->value('medecin_id');

        // Fallback : utilisateur connecté
        $dernierMedecinId = $dernierMedecinId ?? Auth::id();

        return view('application.maternity.show', compact('grossesse', 'dernierMedecinId'));
    }

    public function storeCpn(Request $request)
    {
        // Permission dédiée à la CPN (l'infirmier ou la matrone fait les CPN sans ouvrir de suivi)
        abort_unless(Auth::user()->can('maternity.cpn'), 403, 'Accès non autorisé : vous n\'avez pas la permission de saisir une CPN.');

        // Recette du 17/12/2026 : valeurs réalistes (numéro positif, pas de CPN future ni antérieure à la grossesse)
        $grossesse = Grossesse::find($request->grossesse_id);
        $validated = $request->validate([
            'grossesse_id' => 'required|existe:grossesses,id',
            'numero_cpn'   => 'required|integer|min:1|max:12',
            'date_cpn'     => array_filter(['required', 'date', 'before_or_equal:today', $grossesse?->ddr ? 'after_or_equal:' . Carbon::parse($grossesse->ddr)->toDateString() : null]),
            'poids'        => 'nullable|numeric|between:25,200',
            'tension'      => 'nullable|string|max:20',
            'hauteur_uterine' => 'nullable|integer|between:5,45',
            'bcf'          => 'nullable|string|max:20',
            'observations' => 'nullable|string',
            'traitement_recu' => 'nullable|string',
            'prochain_rdv' => 'nullable|date|after:date_cpn',
        ], [
            'date_cpn.after_or_equal' => 'La date de la CPN ne peut pas précéder la date des dernières règles.',
            'poids.between'           => 'Le poids de la patiente doit être compris entre 25 et 200 kg.',
            'hauteur_uterine.between' => 'La hauteur utérine doit être comprise entre 5 et 45 cm.',
        ]);

        $cpn = ConsultationPrenatale::create($validated);

        // Si une date de prochain rdv est renseignée, enregistrer dans les rendez-vous
        if ($request->filled('prochain_rdv')) {
            $grossesse = Grossesse::findOrFail($validated['grossesse_id']);
            
            // Récupérer le médecin de la dernière consultation médicale du patient
            $medecinId = \App\Models\Consultation::where('patient_id', $grossesse->patient_id)
                ->whereNotNull('medecin_id')
                ->latest()
                ->value('medecin_id');

            // Fallback : utilisateur connecté
            $medecinId = $medecinId ?? Auth::id();

            \App\Models\RendezVous::create([
                'patient_id' => $grossesse->patient_id,
                'medecin_id' => $medecinId,
                'date_heure' => $request->prochain_rdv . ' 08:00:00', // Heure par défaut à 08:00
                'motif'      => 'Consultation Prénatale (CPN ' . ($validated['numero_cpn'] + 1) . ')',
                'statut'     => 'prevu',
            ]);
        }

        return back()->with('success', 'CPN enregistrée.');
    }

    public function close(Request $request, Grossesse $grossesse)
    {
        abort_unless(Auth::user()->can('maternity.close'), 403, 'Accès non autorisé : vous n\'avez pas la permission de clôturer un suivi de grossesse.');

        $validated = $request->validate([
            'statut'   => 'required|in:Terminée,Interrompue',
            'issue'    => 'required|string',
            'date_fin' => 'required|date',
        ]);

        $grossesse->update($validated);

        return redirect()->route('maternity.index')->with('success', 'Le suivi de grossesse a été clôturé avec succès.');
    }
}
