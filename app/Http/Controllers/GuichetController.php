<?php

namespace App\Http\Controllers;

use App\Models\CompteBancaire;
use App\Models\CompteCaisse;
use App\Models\Etablissement;
use App\Models\Guichet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Caisses (guichets, EF-06.06) et comptes de caisse : chaque nature d'opération est
 * affectée à un compte, et chaque guichet n'encaisse que les comptes qui lui sont rattachés.
 */
class GuichetController extends Controller
{
    public function index()
    {
        $this->exigerDroit();

        $comptes = CompteCaisse::orderBy('libelle')->get();

        return view('application.parametre.guichets', [
            'guichets' => Guichet::with('comptes')->orderBy('nom')->get(),
            'comptes' => $comptes,
            'soldes' => $comptes->mapWithKeys(fn (CompteCaisse $c) => [$c->id => $c->solde()]),
            'affectations' => DB::table('affectations_comptes')->where('etablissement_id', Etablissement::courantId())->pluck('compte_caisse_id', 'nature'),
            'natures' => CompteCaisse::NATURES,
            'comptesBancaires' => CompteBancaire::with('compte')->orderBy('banque')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->exigerDroit();
        $request->validate(['nom' => ['required', 'string', 'max:100', Rule::unique('guichets')->where('etablissement_id', Etablissement::courantId())]]);

        Guichet::create(['nom' => $request->nom, 'actif' => true]);

        return back()->with('success', 'Caisse ajoutée.');
    }

    public function basculer(Guichet $guichet)
    {
        $this->exigerDroit();
        $guichet->update(['actif' => ! $guichet->actif]);

        return back()->with('success', 'Caisse '.($guichet->actif ? 'activée' : 'désactivée').'.');
    }

    /** Comptes encaissés par un guichet ; aucune case cochée = tous les comptes. */
    public function comptesGuichet(Request $request, Guichet $guichet)
    {
        $this->exigerDroit();
        $request->validate([
            'comptes' => 'nullable|array',
            'comptes.*' => ['integer', Rule::exists('comptes_caisse', 'id')->where('etablissement_id', Etablissement::courantId())],
        ]);
        $guichet->comptes()->sync($request->input('comptes', []));

        return back()->with('success', "Comptes encaissés par « {$guichet->nom} » enregistrés.");
    }

    public function storeCompte(Request $request)
    {
        $this->exigerDroit();
        $request->validate(['libelle' => ['required', 'string', 'max:100', Rule::unique('comptes_caisse')->where('etablissement_id', Etablissement::courantId())]],
            ['libelle.unique' => 'Un compte porte déjà ce nom.']);

        CompteCaisse::create(['libelle' => $request->libelle, 'actif' => true]);

        return back()->with('success', 'Compte ajouté. Affectez-lui maintenant des opérations.');
    }

    public function basculerCompte(CompteCaisse $compte)
    {
        $this->exigerDroit();
        if ($compte->actif && DB::table('affectations_comptes')->where('compte_caisse_id', $compte->id)->exists()) {
            return back()->withErrors(['compte' => "Le compte « {$compte->libelle} » reçoit encore des opérations : affectez-les à un autre compte avant de le désactiver."]);
        }
        $compte->update(['actif' => ! $compte->actif]);

        return back()->with('success', 'Compte '.($compte->actif ? 'activé' : 'désactivé').'.');
    }

    /** Affectation de chaque nature d'opération à un compte actif (vide = non affectée). */
    public function affectations(Request $request)
    {
        $this->exigerDroit();
        $etablissementId = Etablissement::courantId();
        $request->validate([
            'affectations' => 'nullable|array',
            'affectations.*' => ['nullable', 'integer', Rule::exists('comptes_caisse', 'id')->where('etablissement_id', $etablissementId)->where('actif', true)],
        ]);

        DB::transaction(function () use ($request, $etablissementId) {
            foreach (array_keys(CompteCaisse::NATURES) as $nature) {
                $compteId = $request->input("affectations.$nature");
                if ($compteId) {
                    DB::table('affectations_comptes')->updateOrInsert(
                        ['etablissement_id' => $etablissementId, 'nature' => $nature],
                        ['compte_caisse_id' => $compteId, 'updated_at' => now(), 'created_at' => now()]
                    );
                } else {
                    DB::table('affectations_comptes')->where('etablissement_id', $etablissementId)->where('nature', $nature)->delete();
                }
            }
        });

        return back()->with('success', 'Affectation des opérations enregistrée. Elle vaut pour les prochains encaissements ; les mouvements passés gardent leur compte.');
    }

    /** Compte bancaire sur lequel est déposé l'argent d'un compte de caisse. */
    public function storeCompteBancaire(Request $request)
    {
        $this->exigerDroit();
        $etab = Etablissement::courantId();
        $donnees = $request->validate([
            'compte_caisse_id' => ['required', Rule::exists('comptes_caisse', 'id')->where('etablissement_id', $etab)],
            'banque' => ['required', 'string', 'max:100'],
            'numero' => ['required', 'string', 'max:50', Rule::unique('comptes_bancaires')->where('etablissement_id', $etab)->where('banque', $request->banque)],
            'intitule' => ['nullable', 'string', 'max:150'],
        ], ['numero.unique' => 'Ce compte bancaire est déjà enregistré.']);

        CompteBancaire::create($donnees + ['actif' => true]);

        return back()->with('success', 'Compte bancaire ajouté.');
    }

    public function basculerCompteBancaire(CompteBancaire $compteBancaire)
    {
        $this->exigerDroit();
        $compteBancaire->update(['actif' => ! $compteBancaire->actif]);

        return back()->with('success', 'Compte bancaire '.($compteBancaire->actif ? 'activé' : 'désactivé').'.');
    }

    private function exigerDroit(): void
    {
        abort_unless(Auth::user()->can('parametres.etablissement'), 403, 'Accès non autorisé.');
    }
}
