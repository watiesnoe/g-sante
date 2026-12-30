<?php

use App\Models\Etablissement;
use App\Models\MembreAsaco;
use App\Models\User;
use Database\Seeders\EtablissementsDemoSeeder;
use Database\Seeders\PermissionRoleSeeder;

it('crée l\'ASACO fictive du CSCOM de démonstration, avec un président et un trésorier connectables', function () {
    $this->seed(PermissionRoleSeeder::class);
    $this->seed(EtablissementsDemoSeeder::class);

    $cscom = Etablissement::where('code', 'CSCOMDJ')->sole();
    $president = User::withoutGlobalScopes()->where('email', 'president@cscom-djiguiya.ml')->sole();
    $tresorier = User::withoutGlobalScopes()->where('email', 'tresorier@cscom-djiguiya.ml')->sole();

    expect($president->hasRole('president_asaco'))->toBeTrue()
        ->and($tresorier->hasRole('tresorier_asaco'))->toBeTrue()
        ->and($president->statut)->toBe('actif')
        ->and((bool) $president->compte_demo)->toBeTrue()
        ->and($cscom->moduleActif('asaco'))->toBeTrue()
        ->and(MembreAsaco::sansCloisonnement()->where('etablissement_id', $cscom->id)->count())->toBe(4);

    // Relancer le seeder ne duplique rien
    $this->seed(EtablissementsDemoSeeder::class);
    expect(MembreAsaco::sansCloisonnement()->where('etablissement_id', $cscom->id)->count())->toBe(4);
});
