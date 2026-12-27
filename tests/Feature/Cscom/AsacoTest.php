<?php

use App\Models\Asaco;
use App\Models\CompteCaisse;
use App\Models\Etablissement;
use App\Models\MandatAsaco;
use App\Models\MembreAsaco;
use App\Models\User;
use App\Services\AsacoService;
use Carbon\Carbon;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->etablissement->update(['modules' => Etablissement::PROFILS['cscom']]);
    $this->seed(PermissionRoleSeeder::class);
    $this->proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $this->proprietaire->assignRole('admin');
    $this->actingAs($this->proprietaire);
    $this->asaco = app(AsacoService::class);
});

function membre(string $prenom = 'Boubacar', string $nom = 'KEITA'): MembreAsaco
{
    return MembreAsaco::create(['prenom' => $prenom, 'nom' => $nom, 'telephone' => '70000000']);
}

function mandat(MembreAsaco $membre, string $fonction, string $debut = '2026-01-01', ?string $fin = '2028-12-31'): MandatAsaco
{
    return app(AsacoService::class)->ajouterMandat($membre, ['organe' => 'comite_gestion', 'fonction' => $fonction, 'date_debut' => $debut, 'date_fin' => $fin]);
}

it('donne au président en mandat un compte avec son rôle, que le propriétaire ne peut pas attribuer à la main', function () {
    $president = membre();
    mandat($president, 'president');

    [$user, $motDePasse] = $this->asaco->creerCompte($president, 'b.keita@asaco.ml');

    expect($user->hasRole('president_asaco'))->toBeTrue()
        ->and(Hash::check($motDePasse, $user->password))->toBeTrue()
        ->and($user->doit_changer_mot_de_passe)->toBeTrue()
        ->and($user->etablissements()->pluck('etablissements.id')->all())->toContain($this->etablissement->id)
        ->and($president->fresh()->user_id)->toBe($user->id);

    // Les rôles des élus ne sont pas proposés sur l'écran des utilisateurs
    $this->get(route('users.create'))->assertOk()->assertDontSee('Président de l\'ASACO');
});

it('refuse un compte de connexion aux autres membres', function () {
    $secretaire = membre('Seydou', 'DIARRA');
    mandat($secretaire, 'secretaire_general');

    expect(fn () => $this->asaco->creerCompte($secretaire, 's.diarra@asaco.ml'))
        ->toThrow(ValidationException::class, 'Seuls le président et le trésorier');
});

it('n\'accepte qu\'un président à la fois', function () {
    mandat(membre(), 'president');

    expect(fn () => mandat(membre('Moussa', 'TRAORE'), 'president', '2027-06-01', null))
        ->toThrow(ValidationException::class, 'Boubacar KEITA a déjà un mandat');

    // Deux secrétaires adjoints, c'est permis
    mandat(membre('A', 'A'), 'secretaire_adjoint');
    mandat(membre('B', 'B'), 'secretaire_adjoint');
    expect(MandatAsaco::where('fonction', 'secretaire_adjoint')->count())->toBe(2);
});

it('retire les droits à la clôture du mandat et les rend avec un nouveau mandat', function () {
    $tresorier = membre('Aminata', 'COULIBALY');
    $mandat = mandat($tresorier, 'tresorier');
    [$user] = $this->asaco->creerCompte($tresorier, 'a.coulibaly@asaco.ml');
    expect($user->fresh()->can('caisse.valider_cloture'))->toBeTrue();

    $this->asaco->cloreMandat($mandat, today()->toDateString(), 'Démission');
    $user = $user->fresh();
    expect($user->hasRole('tresorier_asaco'))->toBeFalse()
        ->and($user->statut)->toBe('inactif');

    // Réélu : le même compte retrouve son rôle
    mandat($tresorier->fresh(), 'tresorier', today()->toDateString(), null);
    $user = $user->fresh();
    expect($user->hasRole('tresorier_asaco'))->toBeTrue()->and($user->statut)->toBe('actif');
});

it('coupe chaque nuit l\'accès d\'un mandat arrivé à sa date de fin', function () {
    $president = membre();
    mandat($president, 'president', '2026-01-01', '2027-01-31');
    [$user] = $this->asaco->creerCompte($president, 'b.keita@asaco.ml');

    $this->travelTo(Carbon::parse('2027-02-01 00:15'));
    $this->artisan('asaco:mandats')->assertSuccessful();

    expect($user->fresh()->hasRole('president_asaco'))->toBeFalse()
        ->and($user->fresh()->statut)->toBe('inactif');
});

it('donne au président la lecture des comptes et la validation des dépenses, jamais les dossiers patients', function () {
    $president = membre();
    mandat($president, 'president');
    [$user] = $this->asaco->creerCompte($president, 'b.keita@asaco.ml');
    $user->forceFill(['doit_changer_mot_de_passe' => false])->save();
    CompteCaisse::creerParDefaut($this->etablissement->id);

    $this->actingAs($user->fresh());
    expect($user->fresh()->can('depenses.valider'))->toBeTrue()
        ->and($user->fresh()->can('patients.view'))->toBeFalse()
        ->and($user->fresh()->can('caisse.valider_cloture'))->toBeFalse();

    $this->get(route('asaco.index'))->assertOk()->assertSee('Boubacar KEITA')->assertDontSee('Ajouter un membre');
    $this->get(route('caisse.livre'))->assertOk()->assertDontSee('Clôturer');
    $this->get(route('depots.index'))->assertOk()->assertDontSee('Nouveau dépôt');
    $this->post(route('asaco.membres.store'), ['prenom' => 'X', 'nom' => 'Y'])->assertForbidden();
});

it('laisse le propriétaire tout gérer depuis l\'écran ASACO', function () {
    $this->post(route('asaco.update'), ['nom' => 'ASACO de Djiguiya', 'sigle' => 'ASACODJ', 'numero_recepisse' => '0123/CK'])->assertSessionHasNoErrors();
    expect(Asaco::sole()->numero_recepisse)->toBe('0123/CK');

    $this->post(route('asaco.membres.store'), ['prenom' => 'Aminata', 'nom' => 'COULIBALY', 'village' => 'Koulouba'])->assertSessionHasNoErrors();
    $membre = MembreAsaco::sole();

    $this->post(route('asaco.mandats.store', $membre), [
        'organe' => 'comite_gestion', 'fonction' => 'tresorier', 'voix' => 'deliberative', 'date_debut' => '2026-01-01',
    ])->assertSessionHasNoErrors();

    $this->post(route('asaco.membres.compte', $membre), ['email' => 'tresoriere@asaco.ml'])
        ->assertSessionHasNoErrors()->assertSessionHas('identifiants');

    $this->get(route('asaco.index'))->assertOk()
        ->assertSee('Comité de gestion')->assertSee('Trésorier')->assertSee('tresoriere@asaco.ml');

    $mandat = MandatAsaco::sole();
    $this->post(route('asaco.mandats.clore', $mandat), ['clos_le' => today()->toDateString(), 'motif_cloture' => 'Fin de mandat'])->assertSessionHasNoErrors();
    expect(User::withoutGlobalScopes()->where('email', 'tresoriere@asaco.ml')->sole()->statut)->toBe('inactif');
});

it('cache l\'ASACO aux autres établissements et à ceux qui n\'ont pas le module', function () {
    $autre = Etablissement::create(['nom' => 'Autre CSCOM', 'type' => 'cscom', 'code' => 'AUTRE', 'actif' => true]);
    $etranger = MembreAsaco::sansCloisonnement()->create(['etablissement_id' => $autre->id, 'prenom' => 'X', 'nom' => 'Y']);
    $this->post(route('asaco.mandats.store', $etranger), ['organe' => 'comite_gestion', 'fonction' => 'membre', 'voix' => 'deliberative', 'date_debut' => '2026-01-01'])
        ->assertNotFound();

    $this->etablissement->update(['modules' => ['rendezvous']]);
    $this->get(route('asaco.index'))->assertRedirect(route('dashboard'));
});
