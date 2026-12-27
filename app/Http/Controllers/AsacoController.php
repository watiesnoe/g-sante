<?php

namespace App\Http\Controllers;

use App\Models\Asaco;
use App\Models\Etablissement;
use App\Models\MandatAsaco;
use App\Models\MembreAsaco;
use App\Services\AsacoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** ASACO du CSCOM : fiche, membres, mandats dans les organes, comptes des élus. */
class AsacoController extends Controller
{
    public function __construct(private AsacoService $asaco) {}

    public function index()
    {
        abort_unless(Auth::user()->can('asaco.view'), 403, 'Accès non autorisé.');

        $mandats = MandatAsaco::with('membre.user')->orderBy('date_debut')->get();
        $enCours = $mandats->filter->enCours();

        return view('application.asaco.index', [
            'asaco' => Asaco::first() ?? new Asaco,
            'membres' => MembreAsaco::with(['user', 'mandats'])->orderBy('nom')->orderBy('prenom')->get(),
            'parOrgane' => $enCours->groupBy('organe'),
            'historique' => $mandats->reject->enCours()->sortByDesc(fn ($m) => $m->clos_le ?? $m->date_fin ?? $m->date_debut),
            'peutGerer' => Auth::user()->can('asaco.gerer'),
        ]);
    }

    public function update(Request $request)
    {
        $this->exigerGestion();
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'sigle' => ['nullable', 'string', 'max:30'],
            'numero_recepisse' => ['nullable', 'string', 'max:50'],
            'date_recepisse' => ['nullable', 'date', 'before_or_equal:today'],
            'date_assemblee_constitutive' => ['nullable', 'date', 'before_or_equal:today'],
            'siege' => ['nullable', 'string', 'max:150'],
        ]);
        Asaco::updateOrCreate(['etablissement_id' => Etablissement::courantId()], $donnees);

        return back()->with('success', 'Fiche de l\'ASACO enregistrée.');
    }

    public function storeMembre(Request $request)
    {
        $this->exigerGestion();
        MembreAsaco::create($this->validerMembre($request));

        return back()->with('success', 'Membre ajouté. Enregistrez maintenant son mandat.');
    }

    public function updateMembre(Request $request, MembreAsaco $membre)
    {
        $this->exigerGestion();
        $membre->update($this->validerMembre($request));

        return back()->with('success', 'Membre modifié.');
    }

    public function storeMandat(Request $request, MembreAsaco $membre)
    {
        $this->exigerGestion();
        $donnees = $request->validate([
            'organe' => ['required', Rule::in(array_keys(MandatAsaco::ORGANES))],
            'fonction' => ['required', Rule::in(array_keys(MandatAsaco::FONCTIONS))],
            'voix' => ['required', Rule::in(array_keys(MandatAsaco::VOIX))],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['nullable', 'date'],
        ]);
        $this->asaco->ajouterMandat($membre, $donnees);

        $message = 'Mandat de '.$membre->nomComplet().' enregistré.';
        if (isset(MandatAsaco::FONCTIONS_AVEC_COMPTE[$donnees['fonction']]) && ! $membre->user_id) {
            $message .= ' Créez-lui un compte de connexion dans la liste des membres.';
        }

        return back()->with('success', $message);
    }

    public function cloreMandat(Request $request, MandatAsaco $mandat)
    {
        $this->exigerGestion();
        $donnees = $request->validate(['clos_le' => ['required', 'date'], 'motif_cloture' => ['required', 'string', 'max:255']]);
        $this->asaco->cloreMandat($mandat, $donnees['clos_le'], $donnees['motif_cloture']);

        return back()->with('success', 'Mandat clos. Les droits liés à ce mandat sont retirés.');
    }

    public function creerCompte(Request $request, MembreAsaco $membre)
    {
        $this->exigerGestion();
        $request->validate(['email' => ['required', 'email', 'max:255']]);
        [$user, $motDePasse] = $this->asaco->creerCompte($membre, $request->email);

        return back()->with('success', 'Compte créé pour '.$membre->nomComplet().'.')
            ->with('identifiants', ['email' => $user->email, 'mot_de_passe' => $motDePasse]);
    }

    private function validerMembre(Request $request): array
    {
        return $request->validate([
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'village' => ['nullable', 'string', 'max:100'],
            'profession' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function exigerGestion(): void
    {
        abort_unless(Auth::user()->can('asaco.gerer'), 403, 'Accès non autorisé.');
    }
}
