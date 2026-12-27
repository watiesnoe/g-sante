<?php

use App\Models\CaisseMouvement;
use App\Models\CompteCaisse;
use App\Models\Depense;
use App\Models\Ordonnance;
use App\Models\Ticket;
use App\Models\User;
use App\Models\ValidationDepense;
use App\Services\CaisseService;
use App\Services\DepenseService;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->seed(PermissionRoleSeeder::class);
    CompteCaisse::creerParDefaut($this->etablissement->id);
    $this->prestations = CompteCaisse::where('libelle', 'Prestations')->sole();
    $this->medicaments = CompteCaisse::where('libelle', 'Médicaments')->sole();

    $this->comptable = Fabrique::utilisateur(['depenses.view', 'depenses.create', 'depenses.payer']);
    $this->president = Fabrique::utilisateur();
    $this->president->assignRole('president_asaco');
    $this->tresorier = Fabrique::utilisateur();
    $this->tresorier->assignRole('tresorier_asaco');
    $this->dtc = Fabrique::utilisateur(['depenses.view', 'depenses.valider']);

    // Recettes : 10 000 de prestations, 3 000 de médicaments
    $this->actingAs($this->comptable);
    Fabrique::ouvrirCaisse($this->comptable);
    app(CaisseService::class)->enregistrer(10000, 'Ticket', 'entree', (new Ticket)->forceFill(['id' => 1]));
    app(CaisseService::class)->enregistrer(3000, 'Ordonnance', 'entree', (new Ordonnance)->forceFill(['id' => 1]));
    $this->depenses = app(DepenseService::class);
});

function saisirDepense(float $montant = 4500, ?int $compteId = null): Depense
{
    test()->actingAs(test()->comptable)->post(route('depenses.store'), array_filter([
        'nouvelle_categorie' => 'Carburant', 'objet' => 'Carburant de l\'ambulance', 'montant' => $montant,
        'date_depense' => today()->toDateString(), 'soumettre' => 1, 'compte_caisse_id' => $compteId,
    ]))->assertSessionHasNoErrors();

    return Depense::latest('id')->firstOrFail();
}

it('exige l\'accord du président ET du trésorier avant de payer', function () {
    $depense = saisirDepense();
    expect($depense->compte_caisse_id)->toBe($this->prestations->id); // compte affecté aux dépenses

    $this->actingAs($this->tresorier);
    $this->depenses->valider($depense);
    expect($depense->fresh()->statut)->toBe('soumise');

    // Avec un seul accord, le paiement est refusé
    $this->actingAs($this->comptable);
    expect(fn () => $this->depenses->payer($depense->fresh()))->toThrow(ValidationException::class);

    $this->actingAs($this->president);
    $this->depenses->valider($depense->fresh());
    expect($depense->fresh()->statut)->toBe('validee')
        ->and(ValidationDepense::where('depense_id', $depense->id)->pluck('fonction')->all())->toBe(['tresorier', 'president']);

    $this->actingAs($this->comptable);
    $this->depenses->payer($depense->fresh());
    $sortie = CaisseMouvement::where('reference_type', Depense::class)->sole();
    expect($depense->fresh()->statut)->toBe('payee')
        ->and($sortie->compte_caisse_id)->toBe($this->prestations->id)
        ->and($this->prestations->solde())->toBe(5500.0);
});

it('refuse deux accords de la même fonction ou de la même personne', function () {
    $depense = saisirDepense();
    $this->actingAs($this->tresorier);
    $this->depenses->valider($depense);

    expect(fn () => $this->depenses->valider($depense->fresh()))->toThrow(ValidationException::class, 'Il manque l\'accord du président');

    $autreTresorier = Fabrique::utilisateur();
    $autreTresorier->assignRole('tresorier_asaco');
    $this->actingAs($autreTresorier);
    expect(fn () => $this->depenses->valider($depense->fresh()))->toThrow(ValidationException::class, 'déjà donné');
    expect($depense->fresh()->statut)->toBe('soumise');
});

it('ne laisse ni le DTC ni le propriétaire valider seul une dépense', function () {
    $depense = saisirDepense();

    $this->actingAs($this->dtc);
    expect(fn () => $this->depenses->valider($depense))->toThrow(AuthorizationException::class, 'seuls le président et le trésorier');

    $proprietaire = User::factory()->create(['statut' => 'actif']);
    $proprietaire->assignRole('admin');
    $this->actingAs($proprietaire);
    expect(fn () => $this->depenses->valider($depense))->toThrow(AuthorizationException::class);
});

it('laisse le président ou le trésorier rejeter seul, avec un motif', function () {
    $depense = saisirDepense();
    $this->actingAs($this->president);
    $this->depenses->rejeter($depense, 'Pas de facture pro forma');

    expect($depense->fresh()->statut)->toBe('rejetee')
        ->and(ValidationDepense::where('depense_id', $depense->id)->sole()->decision)->toBe('rejet');
});

it('paie sur le compte choisi, sans dépasser son argent en caisse', function () {
    $depense = saisirDepense(4500, $this->medicaments->id);
    foreach ([$this->tresorier, $this->president] as $elu) {
        $this->actingAs($elu);
        $this->depenses->valider($depense->fresh());
    }

    $this->actingAs($this->comptable);
    expect(fn () => $this->depenses->payer($depense->fresh()))->toThrow(ValidationException::class, 'n\'a que 3 000 F CFA');
    expect($depense->fresh()->statut)->toBe('validee');
});

it('affiche les accords sur la liste et laisse les autres établissements à une seule validation', function () {
    $depense = saisirDepense();
    $this->actingAs($this->tresorier);
    $this->post(route('depenses.action', [$depense, 'valider']))->assertSessionHas('success', fn ($m) => str_contains($m, 'Il manque l\'accord du président'));
    $this->actingAs($this->president)->get(route('depenses.index'))->assertOk()
        ->assertSee('Accord du trésorier')->assertSee('Il manque l&#039;accord du président', false);

    // Une clinique : la règle est désactivée, un responsable valide seul
    Fabrique::etablissement('clinique');
    $this->etablissement->refresh();
    $autre = saisirDepense();
    $this->actingAs($this->dtc);
    $this->depenses->valider($autre);
    expect($autre->fresh()->statut)->toBe('validee');
});
