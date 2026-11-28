<?php

use App\Models\Etablissement;
use App\Models\Role;
use App\Models\User;
use App\Support\Installation;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    // Le témoin peut exister dans storage/ (installation de développement)
    File::delete(Installation::temoin());
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
});

afterEach(fn() => File::delete(Installation::temoin()));

function donneesInstallation(array $surcharge = []): array
{
    return array_replace_recursive([
        'etablissement' => ['type' => 'clinique', 'nom' => 'Clinique du Fleuve', 'region' => 'Bamako', 'district' => 'Commune IV'],
        'admin'         => [
            'prenom' => 'Awa', 'nom' => 'Traoré', 'email' => 'Awa.Traore@Exemple.ml',
            'password' => 'Fleuve2026x', 'password_confirmation' => 'Fleuve2026x',
        ],
    ], $surcharge);
}

it('crée l\'établissement et son administrateur au premier lancement, puis se ferme', function () {
    $this->get('/installation')->assertOk()->assertSee('Bienvenue dans G-SANTÉ');

    $this->post('/installation', donneesInstallation())->assertRedirect(route('installation.terminee'));

    $user = User::where('email', 'awa.traore@exemple.ml')->sole();
    $etablissement = Etablissement::where('nom', 'Clinique du Fleuve')->sole();
    expect($user->hasRole('admin'))->toBeTrue()
        ->and($user->etablissements()->pluck('etablissements.id')->all())->toBe([$etablissement->id])
        ->and($etablissement->modules)->toBe(Etablissement::PROFILS['clinique'])
        ->and(is_file(Installation::temoin()))->toBeTrue();
    $this->assertAuthenticatedAs($user);

    $this->get('/installation/terminee')->assertOk()->assertSee('G-SANTÉ est prêt');

    // Une fois l'installation faite, l'assistant n'existe plus
    $this->get('/installation')->assertNotFound();
    $this->post('/installation', donneesInstallation(['admin' => ['email' => 'intrus@exemple.ml']]))->assertNotFound();
    expect(User::count())->toBe(1);
});

it('n\'ouvre l\'assistant que sur le serveur lui-même', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get('/installation')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->post('/installation', donneesInstallation())->assertForbidden();
    expect(User::count())->toBe(0);

    config(['gsante.installation_distante' => true]);
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get('/installation')->assertOk();
});

it('refuse un mot de passe faible avec un message en français', function () {
    $etablissements = Etablissement::count();
    $this->post('/installation', donneesInstallation(['admin' => ['password' => 'sanschiffre', 'password_confirmation' => 'sanschiffre']]))
        ->assertSessionHasErrors(['admin.password' => 'Le mot de passe doit contenir au moins un chiffre.']);
    $this->post('/installation', donneesInstallation(['admin' => ['password' => 'court1', 'password_confirmation' => 'court1']]))
        ->assertSessionHasErrors(['admin.password' => 'Le mot de passe doit faire au moins 10 caractères.']);
    expect(User::count())->toBe(0)->and(Etablissement::count())->toBe($etablissements);
});

it('considère une base qui a déjà des comptes comme installée', function () {
    User::factory()->create();

    expect(Installation::terminee())->toBeTrue();
    $this->get('/installation')->assertNotFound();
});

it('ne crée aucun compte de démonstration en production', function () {
    app()->detectEnvironment(fn() => 'production');

    $this->artisan('db:seed', ['--class' => PermissionRoleSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::count())->toBe(0)
        ->and(Role::where('name', 'admin')->exists())->toBeTrue();
});
