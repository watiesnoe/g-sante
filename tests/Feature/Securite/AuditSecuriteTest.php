<?php

/*
| Non-régression des failles relevées par l'audit de sécurité du 06/12/2026
| (lots 1 et 2). Chaque test reproduit une faille et vérifie qu'elle est fermée.
*/

use App\Models\Consultation;
use App\Models\Etablissement;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Support\Facades\File;
use Tests\Support\Fabrique;

beforeEach(function () {
    Fabrique::etablissement('csref');
    $this->seed(PermissionRoleSeeder::class);
});

/** Compte de test du seeder, rattaché à l'établissement courant et prêt à travailler. */
function compteDeTest(string $email): User
{
    $user = User::where('email', $email)->sole();
    $user->etablissements()->sync([Etablissement::courantId()]);
    // compte_demo masque le compte de la liste des utilisateurs : on le rend visible comme un vrai compte
    $user->forceFill(['doit_changer_mot_de_passe' => false, 'compte_demo' => false])->save();

    return $user;
}

// ── Lot 1 ──────────────────────────────────────────────────────────────────

it('ne publie aucun script PHP dans public/ en dehors du point d\'entrée', function () {
    $scripts = collect(File::files(public_path()))
        ->filter(fn($f) => $f->getExtension() === 'php' && $f->getFilename() !== 'index.php')
        ->map->getFilename()->values()->all();

    expect($scripts)->toBe([])
        ->and(File::isDirectory(public_path('resultats')))->toBeFalse();
});

it('refuse de supprimer un médecin qui a des consultations, sans rien effacer', function () {
    $admin = compteDeTest('admin@exemple.com');
    $medecin = compteDeTest('medecin@exemple.com');
    $consultation = Consultation::create(['patient_id' => Fabrique::patient()->id, 'medecin_id' => $medecin->id, 'motif' => 'Test']);

    $this->actingAs($admin)->deleteJson(route('users.destroy', $medecin))->assertStatus(422);

    expect($medecin->fresh())->not->toBeNull()
        ->and(Consultation::find($consultation->id))->not->toBeNull();
});

it('refuse de supprimer un dossier patient qui contient une consultation', function () {
    $medecin = compteDeTest('medecin@exemple.com');
    $patient = Fabrique::patient();
    Consultation::create(['patient_id' => $patient->id, 'medecin_id' => $medecin->id, 'motif' => 'Test']);
    $agent = Fabrique::utilisateur(['patients.delete', 'patients.view']);

    $this->actingAs($agent)->delete(route('patients.destroy', $patient))->assertSessionHas('error');

    expect($patient->fresh())->not->toBeNull()
        ->and(Consultation::where('patient_id', $patient->id)->count())->toBe(1);
});

it('échappe le nom d\'un compte dans la liste des utilisateurs (XSS stockée)', function () {
    $admin = compteDeTest('admin@exemple.com');
    $medecin = compteDeTest('medecin@exemple.com');
    $medecin->update(['prenom' => '<img src=x onerror=alert(1)>']);

    $reponse = $this->actingAs($admin)->getJson(route('users.index'), ['X-Requested-With' => 'XMLHttpRequest']);

    $reponse->assertOk();
    expect($reponse->getContent())->not->toContain('<img src=x onerror')
        ->and($reponse->getContent())->toContain('&lt;img src=x onerror');
});

// ── Lot 2 ──────────────────────────────────────────────────────────────────

it('ne permet plus l\'inscription libre', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'Inconnu', 'email' => 'inconnu@x.ml', 'password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1'])
        ->assertNotFound();

    expect(User::where('email', 'inconnu@x.ml')->exists())->toBeFalse();
});

it('refuse l\'annuaire du personnel et la caisse à un compte sans droit', function () {
    $sansDroit = Fabrique::utilisateur();

    $this->actingAs($sansDroit)->getJson(route('users.data'))->assertForbidden();
    $this->post(route('caisse.storeOpen'), ['solde_initial' => 100000])->assertForbidden();
    $this->get(route('configuration'))->assertForbidden();
});

it('ferme dès l\'adresse un module désactivé pour l\'établissement', function () {
    // Module Rendez-vous désactivé : l'emploi du temps (contrôlé par rôle, pas par permission) doit être fermé
    $etablissement = Etablissement::courant();
    $etablissement->update(['modules' => array_values(array_diff($etablissement->modules, ['rendezvous']))]);
    Etablissement::oublierCourant();
    expect(Etablissement::courant()->moduleActif('rendezvous'))->toBeFalse();
    $admin = compteDeTest('admin@exemple.com');

    $this->actingAs($admin)->get(route('emploi-du-temps.index'))->assertForbidden();
});

it('réserve les référentiels communs (assurances, maladies…) à la plateforme', function () {
    $admin = compteDeTest('admin@exemple.com');

    expect($admin->can('parametres.assurances'))->toBeFalse()
        ->and($admin->can('parametres.maladies'))->toBeFalse()
        ->and($admin->can('stock.familles'))->toBeFalse();
    $this->actingAs($admin)->get(route('assurances.index'))->assertForbidden();
});

it('impose de changer le mot de passe choisi par l\'administrateur', function () {
    $admin = compteDeTest('admin@exemple.com');

    $this->actingAs($admin)->post(route('users.store'), [
        'prenom' => 'Awa', 'nom' => 'Diarra', 'email' => 'awa@csref.ml', 'role' => 'secretaire',
        'password' => 'Secretaire2026', 'password_confirmation' => 'Secretaire2026',
    ])->assertRedirect(route('users.index'));

    expect(User::where('email', 'awa@csref.ml')->sole()->doit_changer_mot_de_passe)->toBeTrue();
});

it('empêche un administrateur de changer l\'e-mail d\'un autre propriétaire', function () {
    $admin = compteDeTest('admin@exemple.com');
    $autreProprietaire = User::factory()->create(['email' => 'proprio@csref.ml', 'prenom' => 'Moussa', 'nom' => 'Keïta']);
    $autreProprietaire->assignRole('admin');
    $autreProprietaire->etablissements()->sync([Etablissement::courantId()]);

    $this->actingAs($admin)->put(route('users.update', $autreProprietaire), [
        'prenom' => 'Moussa', 'nom' => 'Keïta', 'email' => 'pirate@x.ml', 'role' => 'admin', 'statut' => 'actif',
    ])->assertSessionHasErrors('email');

    expect($autreProprietaire->fresh()->email)->toBe('proprio@csref.ml');
});

// ── Lot 3 ──────────────────────────────────────────────────────────────────

it('refuse un identifiant de patient d\'un autre établissement dans un formulaire', function () {
    $autre = Fabrique::autreEtablissement();
    $patientAutre = Fabrique::dans($autre, fn() => Fabrique::patient());
    $agent = Fabrique::utilisateur(['accueil.create', 'accueil.view']);

    $this->actingAs($agent)->postJson(route('passages.store'), ['patient_id' => $patientAutre->id, 'motif' => 'Fièvre'])
        ->assertStatus(422)->assertJsonValidationErrors('patient_id');

    expect(\App\Models\Passage::sansCloisonnement()->count())->toBe(0);
});

it('ouvre la première page après connexion dans l\'établissement du compte, pas dans le premier de la table', function () {
    $patientPremier = Fabrique::patient(); // établissement n° 1
    $autre = Fabrique::autreEtablissement();
    $medecinAutre = Fabrique::dans($autre, fn() => Fabrique::utilisateur(['patients.view', 'patients.dossier']));
    $medecinAutre->etablissements()->sync([$autre->id]);

    // Requête sans établissement en session, comme juste après la connexion
    Etablissement::oublierCourant();
    $this->actingAs($medecinAutre)->get(route('patients.show', $patientPremier))->assertNotFound();
});

it('enregistre la consultation au nom du médecin connecté, même si le formulaire en désigne un autre', function () {
    $medecin = compteDeTest('medecin@exemple.com');
    $confrere = User::factory()->create();
    $confrere->assignRole('medecin');
    $patient = Fabrique::patient();

    $this->actingAs($medecin)->postJson(route('consultations.store'), [
        'patient_id' => $patient->id, 'medecin_id' => $confrere->id, 'diagnostic' => 'Paludisme simple',
    ])->assertOk();

    expect(Consultation::where('patient_id', $patient->id)->sole()->medecin_id)->toBe($medecin->id);
});

it('refuse des constantes cliniques impossibles', function () {
    $medecin = compteDeTest('medecin@exemple.com');

    $this->actingAs($medecin)->postJson(route('consultations.store'), [
        'patient_id' => Fabrique::patient()->id, 'medecin_id' => $medecin->id, 'diagnostic' => 'Fièvre',
        'temperature' => 375, 'poids' => -4,
    ])->assertStatus(422)->assertJsonValidationErrors(['temperature', 'poids']);
});

// ── Lot 4 et connexion ─────────────────────────────────────────────────────

it('envoie les en-têtes de sécurité HTTP', function () {
    $this->get('/login')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('neutralise les formules dans les exports CSV et Excel', function () {
    expect(\App\Support\Tableur::cellule('=HYPERLINK("http://x")'))->toBe('\'=HYPERLINK("http://x")')
        ->and(\App\Support\Tableur::cellule('+33 6'))->toBe("'+33 6")
        ->and(\App\Support\Tableur::cellule('-5'))->toBe('-5')
        ->and(\App\Support\Tableur::cellule('Traoré'))->toBe('Traoré')
        ->and(\App\Support\Tableur::cellule(12))->toBe(12);
});

it('répond pareil à « mot de passe oublié », que l\'adresse existe ou non', function () {
    $this->post('/forgot-password', ['email' => 'inconnu@nulle-part.ml'])
        ->assertSessionHasNoErrors()->assertSessionHas('status');
});
