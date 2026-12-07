<?php

/*
| Menu en onglets : les catégories (Accueil, Soins, Pharmacie et labo, Finances,
| Ressources, Administration) s'affichent en haut, et la barre latérale ne montre
| que les liens de la catégorie de la page.
*/

use App\Models\User;
use App\Support\MenuCategories;
use Database\Seeders\PermissionRoleSeeder;
use Tests\Support\Fabrique;

beforeEach(function () {
    Fabrique::etablissement('csref');
    $this->seed(PermissionRoleSeeder::class);
});

function compteAvecRole(string $role): User
{
    $user = User::factory()->create(['statut' => 'actif']);
    $user->syncRoles([$role]);

    return $user;
}

it('affiche les onglets des catégories sur le tableau de bord de l\'administrateur', function () {
    $reponse = $this->actingAs(compteAvecRole('admin'))->get(route('dashboard'))->assertOk();

    $reponse->assertSee('menu-onglets', false)
        ->assertSee('data-categorie="accueil"', false)
        ->assertSee('data-categorie="soins"', false)
        ->assertSee('data-categorie="administration"', false);
});

it('ouvre la catégorie de la page courante', function () {
    $this->actingAs(compteAvecRole('admin'))->get(route('dashboard'))
        ->assertSee('data-categorie-page="accueil"', false);
});

it('rattache les routes de chaque module à une seule catégorie', function () {
    $toutes = collect(MenuCategories::CATEGORIES)->flatMap(fn ($c) => $c['routes']);

    expect($toutes->duplicates()->all())->toBe([]);
});

it('ne montre pas la catégorie Administration au comptable', function () {
    $this->actingAs(compteAvecRole('comptable'))->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-categorie="administration"', false);
});
