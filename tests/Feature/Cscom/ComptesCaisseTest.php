<?php

use App\Models\CaisseMouvement;
use App\Models\CompteCaisse;
use App\Models\Etablissement;
use App\Models\Guichet;
use App\Models\Ordonnance;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CaisseService;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->seed(PermissionRoleSeeder::class);
    CompteCaisse::creerParDefaut($this->etablissement->id);
    $this->caissier = Fabrique::utilisateur();
    $this->actingAs($this->caissier);
    $this->caisse = app(CaisseService::class);
    $this->prestations = CompteCaisse::where('libelle', 'Prestations')->sole();
    $this->medicaments = CompteCaisse::where('libelle', 'Médicaments')->sole();
});

/** Opération fictive de la nature voulue (seule sa classe compte pour l'imputation). */
function operation(string $classe): object
{
    return (new $classe)->forceFill(['id' => random_int(100000, 999999)]);
}

it('impute chaque encaissement au compte de sa nature, avec des soldes séparés', function () {
    Fabrique::ouvrirCaisse($this->caissier);

    $consultation = $this->caisse->enregistrer(1500, 'Ticket', 'entree', operation(Ticket::class));
    $vente = $this->caisse->enregistrer(2400, 'Ordonnance', 'entree', operation(Ordonnance::class));

    expect($consultation->compte_caisse_id)->toBe($this->prestations->id)
        ->and($vente->compte_caisse_id)->toBe($this->medicaments->id)
        ->and($this->prestations->solde())->toBe(1500.0)
        ->and($this->medicaments->solde())->toBe(2400.0);
});

it('refuse au guichet du dépôt une opération du compte « Prestations »', function () {
    $depot = Guichet::create(['nom' => 'Caisse du dépôt', 'actif' => true]);
    $depot->comptes()->sync([$this->medicaments->id]);
    Fabrique::ouvrirCaisse($this->caissier)->update(['guichet_id' => $depot->id]);

    expect(fn () => $this->caisse->enregistrer(1500, 'Ticket', 'entree', operation(Ticket::class)))
        ->toThrow(ValidationException::class, 'n\'encaisse pas le compte « Prestations »');

    $vente = $this->caisse->enregistrer(2400, 'Ordonnance', 'entree', operation(Ordonnance::class));
    expect($vente->compte_caisse_id)->toBe($this->medicaments->id)
        ->and(CaisseMouvement::count())->toBe(1);
});

it('garde l\'annulation sur le compte de l\'opération d\'origine', function () {
    Fabrique::ouvrirCaisse($this->caissier);
    $vente = $this->caisse->enregistrer(2400, 'Ordonnance', 'entree', operation(Ordonnance::class));

    // Séparation des tâches : un responsable, autre que le caissier, annule depuis sa propre caisse
    $responsable = Fabrique::utilisateur(['caisse.annuler']);
    $this->actingAs($responsable);
    Fabrique::ouvrirCaisse($responsable);
    $inverse = $this->caisse->annuler($vente, 'Erreur de saisie');

    expect($inverse->compte_caisse_id)->toBe($this->medicaments->id)
        ->and($this->medicaments->solde())->toBe(0.0);
});

it('fonctionne comme avant dans un établissement sans comptes', function () {
    $clinique = Fabrique::etablissement('clinique');
    DB::table('affectations_comptes')->delete();
    Fabrique::ouvrirCaisse($this->caissier);

    $mouvement = $this->caisse->enregistrer(1500, 'Ticket', 'entree', operation(Ticket::class));

    expect($mouvement->compte_caisse_id)->toBeNull()
        ->and($clinique->type)->toBe('clinique');
});

it('crée les comptes « Prestations » et « Médicaments » d\'un nouveau CSCOM', function () {
    $superAdmin = User::where('email', 'superadmin@exemple.com')->sole();
    $this->actingAs($superAdmin)->post(route('plateforme.store'), [
        'nom' => 'CSCOM Test', 'type' => 'cscom', 'code' => 'CSCOMT',
        'modules' => Etablissement::PROFILS['cscom'],
        'proprietaire' => ['prenom' => 'Awa', 'nom' => 'Traoré', 'email' => 'a.traore@cscom-test.ml'],
    ])->assertRedirect(route('plateforme.index'));
    $cscom = Etablissement::where('code', 'CSCOMT')->sole();

    $comptes = CompteCaisse::sansCloisonnement()->where('etablissement_id', $cscom->id)->pluck('libelle')->sort()->values()->all();
    $affectees = DB::table('affectations_comptes')->where('etablissement_id', $cscom->id)->count();

    expect($comptes)->toBe(['Médicaments', 'Prestations'])
        ->and($affectees)->toBe(count(CompteCaisse::NATURES));
});

it('laisse le propriétaire paramétrer comptes, affectations et caisses', function () {
    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');
    $this->actingAs($proprietaire);

    $this->get(route('guichets.index'))->assertOk()->assertSee('Affectation des opérations')->assertSee('Médicaments');

    $this->post(route('guichets.comptes.store'), ['libelle' => 'Vaccination'])->assertSessionHasNoErrors();
    $vaccination = CompteCaisse::where('libelle', 'Vaccination')->sole();

    // Un compte qui reçoit des opérations ne se désactive pas
    $this->post(route('guichets.comptes.basculer', $this->medicaments))->assertSessionHasErrors('compte');
    expect($this->medicaments->fresh()->actif)->toBeTrue();

    // Les examens passent au compte « Vaccination », les autres affectations sont conservées
    $affectations = DB::table('affectations_comptes')->pluck('compte_caisse_id', 'nature')->all();
    $this->post(route('guichets.affectations'), ['affectations' => ['examens' => $vaccination->id] + $affectations])->assertSessionHasNoErrors();
    expect(CompteCaisse::pourNature('examens')->id)->toBe($vaccination->id)
        ->and(CompteCaisse::pourNature('medicaments')->id)->toBe($this->medicaments->id);

    $guichet = Guichet::create(['nom' => 'Accueil', 'actif' => true]);
    $this->post(route('guichets.comptes', $guichet), ['comptes' => [$this->prestations->id]])->assertSessionHasNoErrors();
    expect($guichet->comptes()->pluck('comptes_caisse.id')->all())->toBe([$this->prestations->id]);
});

it('interdit d\'affecter un compte d\'un autre établissement', function () {
    $autreEtablissement = Etablissement::create(['nom' => 'Autre CSCOM', 'type' => 'cscom', 'code' => 'AUTRE', 'actif' => true]);
    $autre = CompteCaisse::sansCloisonnement()->create(['etablissement_id' => $autreEtablissement->id, 'libelle' => 'Compte étranger', 'actif' => true]);
    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');
    $this->actingAs($proprietaire);

    $this->post(route('guichets.affectations'), ['affectations' => ['medicaments' => $autre->id]])->assertSessionHasErrors('affectations.medicaments');
    $this->post(route('guichets.comptes.basculer', $autre))->assertNotFound();
});
