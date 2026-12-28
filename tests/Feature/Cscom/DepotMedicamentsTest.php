<?php

use App\Models\Commande;
use App\Models\Etablissement;
use App\Models\Fournisseur;
use App\Models\Inventaire;
use App\Models\InventaireLigne;
use App\Models\MouvementStock;
use App\Models\Reception;
use App\Services\ReceptionService;
use App\Services\StockService;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->seed(PermissionRoleSeeder::class);

    $this->gerant = Fabrique::utilisateur(['stock.view', 'stock.receptions', 'stock.inventaire']);
    $this->dtc = Fabrique::utilisateur(['stock.view', 'stock.signer_reception', 'stock.valider_inventaire']);
    $this->major = Fabrique::utilisateur(['stock.view', 'stock.signer_reception']);
    $this->tresorier = Fabrique::utilisateur();
    $this->tresorier->assignRole('tresorier_asaco');
    $this->president = Fabrique::utilisateur();
    $this->president->assignRole('president_asaco');

    $this->med = Fabrique::medicament('Amoxicilline 500', 100);
    $this->boite = $this->med->unites()->create(['nom' => 'Boîte de 10', 'symbole' => 'bt', 'facteur' => 10, 'prix_achat' => 500, 'prix_vente' => 1000, 'is_default' => false]);
    $this->commande = Commande::create(['reference' => 'CMD-DRC', 'date_commande' => today(), 'fournisseur_id' => Fournisseur::create(['nom' => 'DRC'])->id, 'statut' => 'en_cours', 'total' => 0]);
    $this->ligneCommande = $this->commande->lignes()->create(['medicament_id' => $this->med->id, 'unite_id' => $this->boite->id, 'quantite' => 5, 'prix_unitaire' => 500, 'total' => 2500]);
});

function receptionner(int $boites = 2): Reception
{
    test()->actingAs(test()->gerant)->postJson(route('receptions.store'), [
        'commande_id' => test()->commande->id,
        'fournisseur_id' => test()->commande->fournisseur_id,
        'date_reception' => today()->toDateString(),
        'receptions' => [[
            'commande_medicament_id' => test()->ligneCommande->id, 'medicament_id' => test()->med->id,
            'unite_id' => test()->boite->id, 'quantite_recue' => $boites, 'prix_unitaire' => 500,
            'lot' => 'L-DRC-1', 'date_peremption' => today()->addYears(2)->toDateString(),
        ]],
    ])->assertOk();

    return Reception::latest('id')->firstOrFail();
}

it('ne met la réception en stock qu\'après la signature d\'un responsable et d\'un élu de l\'ASACO', function () {
    $reception = receptionner(2);

    // Saisie : quantités réservées sur la commande, rien en stock
    expect($reception->statut)->toBe('a_signer')
        ->and($reception->signatures()->sole()->qualite)->toBe('receptionnaire')
        ->and((float) DB::table('commande_medicaments')->where('id', $this->ligneCommande->id)->value('quantiterecue'))->toBe(2.0)
        ->and($this->med->fresh()->stock)->toBe(0);

    // Le réceptionnaire ne signe pas une deuxième fois
    $this->actingAs($this->gerant)->post(route('receptions.signer', $reception))->assertForbidden();

    $this->actingAs($this->dtc)->post(route('receptions.signer', $reception), ['observations' => 'Cartons conformes'])->assertSessionHasNoErrors();
    expect($reception->fresh()->statut)->toBe('a_signer')->and($this->med->fresh()->stock)->toBe(0);

    // Même personne, ou un deuxième responsable : refusé, il faut un élu
    $this->actingAs($this->dtc)->post(route('receptions.signer', $reception))->assertSessionHasErrors('reception');
    $this->actingAs($this->major)->post(route('receptions.signer', $reception))->assertSessionHasErrors('reception');
    $this->actingAs($this->dtc)->get(route('receptions.show', $reception))->assertOk()->assertSee('un élu de l\'ASACO');

    $this->actingAs($this->tresorier)->post(route('receptions.signer', $reception))->assertSessionHasNoErrors();

    $reception->refresh();
    expect($reception->statut)->toBe('validee')
        ->and($reception->signatures()->pluck('qualite')->all())->toBe(['receptionnaire', 'responsable', 'asaco'])
        ->and($this->med->fresh()->stock)->toBe(20) // 2 boîtes de 10
        ->and($this->med->lots()->where('numero', 'L-DRC-1')->value('quantite'))->toBe(20);

    // Une fois signée, plus de signature ; et pas de modification (on annule et on ressaisit)
    $this->actingAs($this->president)->post(route('receptions.signer', $reception))->assertSessionHasErrors('reception');
    $this->actingAs($this->gerant)->putJson(route('receptions.update', $reception), [
        'date_reception' => today()->toDateString(), 'reference_reception' => $reception->reference_reception,
        'receptions' => [['commande_medicament_id' => $this->ligneCommande->id, 'medicament_id' => $this->med->id, 'quantite_recue' => 5]],
    ])->assertStatus(422);
    $this->actingAs($this->tresorier)->get(route('receptions.pdf', $reception))->assertOk();
});

it('laisse un élu refuser une réception : les quantités reviennent à la commande, rien n\'entre en stock', function () {
    $reception = receptionner(3);

    $this->actingAs($this->president)->get(route('receptions.show', $reception))->assertOk()->assertSee('Signer la réception');
    $this->actingAs($this->president)->delete(route('receptions.destroy', $reception), ['motif' => 'Il manque un carton'])->assertRedirect();

    expect($reception->fresh()->statut)->toBe('annulee')
        ->and((float) DB::table('commande_medicaments')->where('id', $this->ligneCommande->id)->value('quantiterecue'))->toBe(0.0)
        ->and($this->med->fresh()->stock)->toBe(0)
        ->and(MouvementStock::where('medicament_id', $this->med->id)->count())->toBe(0);

    // Un élu ne peut pas annuler une réception déjà entrée en stock
    $deuxieme = receptionner(1);
    $this->actingAs($this->dtc)->post(route('receptions.signer', $deuxieme));
    $this->actingAs($this->tresorier)->post(route('receptions.signer', $deuxieme));
    expect($deuxieme->fresh()->statut)->toBe('validee');
    $this->actingAs($this->president)->delete(route('receptions.destroy', $deuxieme), ['motif' => 'Essai'])->assertForbidden();
});

it('garde l\'entrée en stock immédiate quand le réceptionnaire suffit (clinique)', function () {
    Fabrique::etablissement('clinique');

    $reception = receptionner(2);

    expect($reception->statut)->toBe('validee')
        ->and($reception->signatures()->sole()->qualite)->toBe('receptionnaire')
        ->and($this->med->fresh()->stock)->toBe(20);
});

it('se contente d\'un responsable quand le module ASACO n\'est pas actif', function () {
    $this->etablissement->update(['modules' => array_values(array_diff(array_keys(Etablissement::MODULES), ['asaco']))]);
    expect(app(ReceptionService::class)->exigence())->toBe('deux');

    $reception = receptionner(1);
    $this->actingAs($this->major)->post(route('receptions.signer', $reception))->assertSessionHasNoErrors();

    expect($reception->fresh()->statut)->toBe('validee')->and($this->med->fresh()->stock)->toBe(10);
});

it('fait valider l\'écart d\'inventaire par une deuxième personne, avec une justification', function () {
    $stock = app(StockService::class);
    $stock->entree($this->med, 10, 'L1', now()->addYear(), null);

    // Le gérant compte 7 au lieu de 10
    $this->actingAs($this->gerant);
    $inventaire = Inventaire::create(['reference' => 'INV-C-1', 'date_inventaire' => today(), 'statut' => 'brouillon', 'user_id' => $this->gerant->id]);
    $ligne = InventaireLigne::create(['inventaire_id' => $inventaire->id, 'medicament_id' => $this->med->id, 'stock_theorique' => 10, 'stock_reel' => 7]);

    // Celui qui a compté ne valide pas
    $this->postJson(route('inventaires.valider', $inventaire))->assertForbidden();

    // Une vente de 2 a lieu entre le comptage et la validation
    $stock->sortie($this->med, 2, null, 'Vente');

    // Le DTC ne corrige pas le comptage et doit justifier l'écart
    $this->actingAs($this->dtc)->put(route('inventaires.update', $inventaire), [
        'date_inventaire' => today()->toDateString(), 'stock_reel' => [$ligne->id => 10],
    ])->assertForbidden();
    $this->actingAs($this->dtc)->postJson(route('inventaires.valider', $inventaire))->assertStatus(422);
    $this->actingAs($this->dtc)->get(route('inventaires.show', $inventaire))->assertOk()->assertSee('Valider & Appliquer au stock', false);

    $this->actingAs($this->dtc)->postJson(route('inventaires.valider', $inventaire), ['justification' => '3 comprimés abîmés par l\'humidité'])->assertOk();

    $inventaire->refresh();
    expect($inventaire->statut)->toBe('validé')
        ->and($inventaire->valide_par)->toBe($this->dtc->id)
        ->and($inventaire->justification_ecarts)->toBe('3 comprimés abîmés par l\'humidité')
        ->and($inventaire->valeur_ecart)->toBe(-150.0) // 3 × 50 F (prix d'achat)
        ->and($this->med->fresh()->stock)->toBe(5); // 10 − 2 vendus − 3 manquants : la vente est conservée

    $this->actingAs($this->tresorier)->get(route('inventaires.show', $inventaire))->assertOk()->assertSee('validé par');
});

it('n\'exige pas de justification sans écart et laisse le trésorier valider', function () {
    $this->actingAs($this->gerant);
    $inventaire = Inventaire::create(['reference' => 'INV-C-2', 'date_inventaire' => today(), 'statut' => 'brouillon', 'user_id' => $this->gerant->id]);
    InventaireLigne::create(['inventaire_id' => $inventaire->id, 'medicament_id' => $this->med->id, 'stock_theorique' => 0, 'stock_reel' => 0]);

    $this->actingAs($this->tresorier)->postJson(route('inventaires.valider', $inventaire))->assertOk();
    expect($inventaire->fresh()->statut)->toBe('validé');
});

it('donne aux élus de l\'ASACO la signature des réceptions et la validation des inventaires', function () {
    foreach (['president_asaco', 'tresorier_asaco', 'admin'] as $role) {
        expect(Role::findByName($role)->hasPermissionTo('stock.signer_reception'))->toBeTrue()
            ->and(Role::findByName($role)->hasPermissionTo('stock.valider_inventaire'))->toBeTrue();
    }
});
