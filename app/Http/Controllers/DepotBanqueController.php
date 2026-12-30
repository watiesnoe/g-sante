<?php

namespace App\Http\Controllers;

use App\Models\CompteBancaire;
use App\Models\CompteCaisse;
use App\Models\DepotBanque;
use App\Models\Etablissement;
use App\Services\DepotBanqueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Dépôts en banque de l'argent des comptes de caisse (module CSCOM, phase 3). */
class DepotBanqueController extends Controller
{
    public function __construct(private DepotBanqueService $depots) {}

    public function index(Request $request)
    {
        $this->exigerLecture();

        $comptesBancaires = CompteBancaire::with('compte')->orderBy('banque')->get();
        $comptes = CompteCaisse::with('comptesBancaires')->orderBy('libelle')->get()->map(fn (CompteCaisse $c) => [
            'compte' => $c,
            'caisse' => $c->solde(),
            'a_confirmer' => (float) DepotBanque::where('compte_caisse_id', $c->id)->where('statut', 'depose')->sum('montant'),
            'confirme' => (float) DepotBanque::where('compte_caisse_id', $c->id)->where('statut', 'confirme')->sum('montant'),
        ]);
        $liste = DepotBanque::with(['compte', 'compteBancaire', 'auteur', 'confirmePar', 'annulePar'])
            ->when($request->statut, fn ($q) => $q->where('statut', $request->statut))
            ->latest('date_depot')->latest('id')->paginate(25)->withQueryString();

        return view('application.caisse.depots', compact('comptesBancaires', 'comptes', 'liste'));
    }

    public function store(Request $request)
    {
        $this->exigerDroit();
        $request->merge(['montant' => str_replace([' ', "\u{00a0}"], '', (string) $request->montant)]);
        $donnees = $request->validate([
            'compte_bancaire_id' => ['required', Rule::exists('comptes_bancaires', 'id')->where('etablissement_id', Etablissement::courantId())],
            'montant' => ['required', 'numeric', 'min:1'],
            'date_depot' => ['required', 'date', 'before_or_equal:today'],
            'numero_bordereau' => ['required', 'string', 'max:50'],
            'deposant' => ['required', 'string', 'max:150'],
            'bordereau' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], ['compte_bancaire_id.required' => 'Choisissez le compte bancaire.']);

        $donnees['montant'] = (float) $donnees['montant'];
        $donnees['bordereau'] = $request->hasFile('bordereau') ? $request->file('bordereau')->store('depots') : null;
        $depot = $this->depots->deposer(CompteBancaire::findOrFail($donnees['compte_bancaire_id']), $donnees);

        return redirect()->route('depots.index')->with('success', 'Dépôt de '.number_format($depot->montant, 0, ',', ' ').' F CFA enregistré : il est sorti de la caisse et attend la confirmation de la banque.');
    }

    public function confirmer(Request $request, DepotBanque $depot)
    {
        $this->exigerDroit();
        $request->validate(['reference_releve' => ['nullable', 'string', 'max:100']]);

        try {
            $this->depots->confirmer($depot, $request->reference_releve);
        } catch (AuthorizationException $e) {
            return back()->withErrors(['depot' => $e->getMessage()]);
        }

        return back()->with('success', 'Dépôt confirmé.');
    }

    public function annuler(Request $request, DepotBanque $depot)
    {
        $this->exigerDroit();
        $request->validate(['motif' => ['required', 'string', 'max:500']]);

        try {
            $this->depots->annuler($depot, $request->motif);
        } catch (AuthorizationException $e) {
            return back()->withErrors(['depot' => $e->getMessage()]);
        }

        return back()->with('success', 'Dépôt annulé : le montant est revenu en caisse.');
    }

    public function bordereau(DepotBanque $depot)
    {
        $this->exigerLecture();
        abort_unless($depot->bordereau && Storage::disk('local')->exists($depot->bordereau), 404);

        return Storage::disk('local')->response($depot->bordereau);
    }

    /** Lecture : en plus, le président de l'ASACO et les contrôleurs (caisse.livre). */
    private function exigerLecture(): void
    {
        abort_unless(Auth::user()->can('caisse.livre') || Auth::user()->can('caisse.valider_cloture') || Auth::user()->hasRole(['admin', 'super_admin']), 403, 'Accès non autorisé.');
    }

    /** Comme le livre de caisse : responsables qui valident les clôtures, et propriétaire. */
    private function exigerDroit(): void
    {
        abort_unless(self::peutGerer(), 403, 'Accès non autorisé.');
    }

    public static function peutGerer(): bool
    {
        return Auth::user()->can('caisse.valider_cloture') || Auth::user()->hasRole(['admin', 'super_admin']);
    }
}
