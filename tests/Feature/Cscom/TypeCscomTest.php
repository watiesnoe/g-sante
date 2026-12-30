<?php

use App\Models\AireSante;
use App\Models\Etablissement;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Tests\Support\Fabrique;

beforeEach(function () {
    Fabrique::etablissement('csref');
    $this->seed(PermissionRoleSeeder::class);
    $this->superAdmin = User::where('email', 'superadmin@exemple.com')->sole();
});

it('donne une valeur par défaut à chaque règle et un profil de modules pour chaque type, CSCOM compris', function () {
    foreach (Etablissement::PARAMETRES as $cle => $definition) {
        foreach (array_keys(Etablissement::TYPES) as $type) {
            expect(array_key_exists($type, $definition['defauts']))->toBeTrue("Règle « {$cle} » sans valeur pour le type {$type}");
        }
    }
    expect(array_keys(Etablissement::PROFILS))->toEqualCanonicalizing(array_keys(Etablissement::TYPES))
        ->and(array_diff(Etablissement::PROFILS['cscom'], array_keys(Etablissement::MODULES)))->toBe([]);
});

it('crée un espace CSCOM depuis la plateforme', function () {
    $this->actingAs($this->superAdmin)->post(route('plateforme.store'), [
        'nom' => 'CSCOM Test', 'type' => 'cscom', 'code' => 'CSCOMT', 'district' => 'Kati',
        'modules' => Etablissement::PROFILS['cscom'],
        'proprietaire' => ['prenom' => 'Awa', 'nom' => 'Traoré', 'email' => 'a.traore@cscom-test.ml'],
    ])->assertRedirect(route('plateforme.index'));

    $cscom = Etablissement::where('code', 'CSCOMT')->sole();
    expect($cscom->type)->toBe('cscom')
        ->and($cscom->estCscom())->toBeTrue()
        ->and($cscom->parametre('stock.besoins_couverture_mois'))->toBe(1)
        ->and($cscom->parametre('patient.provenance'))->toBeFalse();
});

it('laisse le propriétaire d\'un CSCOM renseigner son aire de santé', function () {
    $cscom = Fabrique::etablissement('cscom');
    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');
    $proprietaire->etablissements()->syncWithoutDetaching([$cscom->id]);
    $this->actingAs($proprietaire)->withSession([Etablissement::SESSION => $cscom->id]);

    $this->get(route('etablissement.edit'))->assertOk()->assertSee('Aire de santé');

    $this->put(route('etablissement.update'), [
        'nom' => $cscom->nom,
        'aire' => ['commune' => 'Commune test', 'population' => 18500, 'annee_population' => 2026, 'villages' => "Koulouba\nSirakoro\n"],
    ])->assertRedirect(route('etablissement.edit'));

    $aire = AireSante::where('etablissement_id', $cscom->id)->sole();
    expect($aire->population)->toBe(18500)
        ->and($aire->listeVillages())->toBe(['Koulouba', 'Sirakoro']);

    // Une population négative est refusée
    $this->put(route('etablissement.update'), ['nom' => $cscom->nom, 'aire' => ['population' => -5]])
        ->assertSessionHasErrors('aire.population');
});

it('n\'affiche ni n\'enregistre d\'aire de santé pour un autre type d\'établissement', function () {
    $clinique = Fabrique::etablissement('clinique');
    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');
    $proprietaire->etablissements()->syncWithoutDetaching([$clinique->id]);
    $this->actingAs($proprietaire)->withSession([Etablissement::SESSION => $clinique->id]);

    $this->get(route('etablissement.edit'))->assertOk()->assertDontSee('Aire de santé');
    $this->put(route('etablissement.update'), ['nom' => $clinique->nom, 'aire' => ['population' => 1000]]);

    expect(AireSante::count())->toBe(0);
});
