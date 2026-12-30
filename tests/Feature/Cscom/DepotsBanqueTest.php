<?php

use App\Models\CaisseMouvement;
use App\Models\CompteBancaire;
use App\Models\CompteCaisse;
use App\Models\DepotBanque;
use App\Models\Etablissement;
use App\Models\Guichet;
use App\Models\Ordonnance;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\DepotBanqueService;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->seed(PermissionRoleSeeder::class);
    CompteCaisse::creerParDefaut($this->etablissement->id);
    $this->prestations = CompteCaisse::where('libelle', 'Prestations')->sole();
    $this->medicaments = CompteCaisse::where('libelle', 'Médicaments')->sole();
    $this->banqueMedicaments = CompteBancaire::create(['compte_caisse_id' => $this->medicaments->id, 'banque' => 'BNDA', 'numero' => '0012-345', 'actif' => true]);

    // Recettes du jour : 5 000 de médicaments, 1 500 de prestations
    $this->caissier = Fabrique::utilisateur();
    $this->actingAs($this->caissier);
    Fabrique::ouvrirCaisse($this->caissier);
    app(CaisseService::class)->enregistrer(5000, 'Ordonnance', 'entree', (new Ordonnance)->forceFill(['id' => 1]));
    app(CaisseService::class)->enregistrer(1500, 'Ticket', 'entree', (new Ticket)->forceFill(['id' => 1]));

    $this->tresorier = Fabrique::utilisateur(['caisse.valider_cloture', 'caisse.annuler']);
    $this->president = Fabrique::utilisateur(['caisse.valider_cloture', 'caisse.annuler']);
    $this->depots = app(DepotBanqueService::class);
});

function deposer(float $montant, ?CompteBancaire $banque = null): DepotBanque
{
    return test()->depots->deposer($banque ?? test()->banqueMedicaments, [
        'montant' => $montant, 'date_depot' => now()->toDateString(), 'numero_bordereau' => 'B-'.random_int(1, 9999), 'deposant' => 'Le trésorier',
    ]);
}

it('sort le dépôt de la caisse du compte, et seulement de ce compte', function () {
    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier);

    $depot = deposer(4000);

    $sortie = CaisseMouvement::where('reference_type', DepotBanque::class)->where('reference_id', $depot->id)->sole();
    expect($sortie->type)->toBe('sortie')
        ->and($sortie->compte_caisse_id)->toBe($this->medicaments->id)
        ->and($depot->statut)->toBe('depose')
        ->and($this->medicaments->solde())->toBe(1000.0)
        ->and($this->prestations->solde())->toBe(1500.0);
});

it('refuse de déposer plus que l\'argent en caisse du compte', function () {
    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier);

    expect(fn () => deposer(6000))->toThrow(ValidationException::class, 'n\'a que 5 000 F CFA en caisse');
    expect(DepotBanque::count())->toBe(0);
});

it('refuse un dépôt depuis une caisse qui ne tient pas le compte', function () {
    $accueil = Guichet::create(['nom' => 'Caisse de l\'accueil', 'actif' => true]);
    $accueil->comptes()->sync([$this->prestations->id]);
    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier)->update(['guichet_id' => $accueil->id]);

    expect(fn () => deposer(1000))->toThrow(ValidationException::class, 'ne tient pas le compte « Médicaments »');
    expect(DepotBanque::count())->toBe(0);
});

it('fait confirmer le dépôt par un autre responsable', function () {
    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier);
    $depot = deposer(4000);

    expect(fn () => $this->depots->confirmer($depot, null))->toThrow(AuthorizationException::class);

    $this->actingAs($this->president);
    $this->depots->confirmer($depot, 'Relevé de janvier');
    expect($depot->fresh()->statut)->toBe('confirme')
        ->and($depot->fresh()->confirme_par)->toBe($this->president->id)
        ->and(fn () => $this->depots->annuler($depot->fresh(), 'Erreur'))->toThrow(ValidationException::class, 'confirmé par la banque');
    expect(fn () => $depot->fresh()->update(['montant' => 1]))->toThrow(LogicException::class);
});

it('remet en caisse le montant d\'un dépôt annulé', function () {
    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier);
    $depot = deposer(4000);

    $this->actingAs($this->president);
    Fabrique::ouvrirCaisse($this->president);
    $this->depots->annuler($depot, 'Banque fermée, argent rapporté');

    expect($depot->fresh()->statut)->toBe('annule')
        ->and($this->medicaments->solde())->toBe(5000.0);
});

it('passe par l\'écran : paramétrage du compte bancaire, dépôt avec scan, confirmation', function () {
    Storage::fake('local');
    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');

    // Le caissier n'a pas accès aux dépôts
    $this->get(route('depots.index'))->assertForbidden();

    $this->actingAs($proprietaire);
    $this->post(route('guichets.banques.store'), ['compte_caisse_id' => $this->prestations->id, 'banque' => 'Ecobank', 'numero' => '998877'])->assertSessionHasNoErrors();
    $ecobank = CompteBancaire::where('banque', 'Ecobank')->sole();
    expect($ecobank->compte_caisse_id)->toBe($this->prestations->id);

    // Sans caisse ouverte, le dépôt renvoie vers l'ouverture de caisse
    $this->post(route('depots.store'), [])->assertRedirect(route('caisse.open'));

    Fabrique::ouvrirCaisse($proprietaire);
    $this->post(route('depots.store'), [
        'compte_bancaire_id' => $ecobank->id, 'montant' => '1 500', 'date_depot' => now()->toDateString(),
        'numero_bordereau' => 'E-001', 'deposant' => 'Moussa Diarra', 'bordereau' => UploadedFile::fake()->create('bordereau.pdf', 50, 'application/pdf'),
    ])->assertSessionHasNoErrors()->assertRedirect(route('depots.index'));

    $depot = DepotBanque::sole();
    Storage::disk('local')->assertExists($depot->bordereau);
    expect($this->prestations->solde())->toBe(0.0);

    $this->get(route('depots.index'))->assertOk()->assertSee('E-001')->assertSee('À confirmer');
    $this->get(route('depots.bordereau', $depot))->assertOk();

    $this->actingAs($this->president);
    $this->post(route('depots.confirmer', $depot), ['reference_releve' => 'R-12'])->assertSessionHasNoErrors();
    expect($depot->fresh()->statut)->toBe('confirme');
});

it('n\'expose pas le compte bancaire d\'un autre établissement', function () {
    $autre = Etablissement::create(['nom' => 'Autre CSCOM', 'type' => 'cscom', 'code' => 'AUTRE', 'actif' => true]);
    $compteAutre = CompteCaisse::sansCloisonnement()->create(['etablissement_id' => $autre->id, 'libelle' => 'Étranger', 'actif' => true]);
    $banqueAutre = CompteBancaire::sansCloisonnement()->create(['etablissement_id' => $autre->id, 'compte_caisse_id' => $compteAutre->id, 'banque' => 'BOA', 'numero' => '1', 'actif' => true]);

    $this->actingAs($this->tresorier);
    Fabrique::ouvrirCaisse($this->tresorier);
    $this->post(route('depots.store'), [
        'compte_bancaire_id' => $banqueAutre->id, 'montant' => 100, 'date_depot' => now()->toDateString(), 'numero_bordereau' => 'X', 'deposant' => 'X',
    ])->assertSessionHasErrors('compte_bancaire_id');
    $this->post(route('guichets.banques.basculer', $banqueAutre))->assertNotFound();
});
