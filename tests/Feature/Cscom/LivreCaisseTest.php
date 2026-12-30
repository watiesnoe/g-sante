<?php

use App\Models\CaisseMouvement;
use App\Models\ClotureCompte;
use App\Models\CompteCaisse;
use App\Models\Ordonnance;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\LivreCaisseService;
use Carbon\Carbon;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fabrique;

beforeEach(function () {
    $this->etablissement = Fabrique::etablissement('cscom');
    $this->seed(PermissionRoleSeeder::class);
    CompteCaisse::creerParDefaut($this->etablissement->id);
    $this->caissier = Fabrique::utilisateur();
    $this->actingAs($this->caissier);
    $this->caisse = app(CaisseService::class);
    $this->livres = app(LivreCaisseService::class);
    $this->prestations = CompteCaisse::where('libelle', 'Prestations')->sole();
    $this->medicaments = CompteCaisse::where('libelle', 'Médicaments')->sole();
});

/** Encaisse à une date donnée, dans une session ouverte puis clôturée ce jour-là. */
function encaisserLe(string $date, array $operations): void
{
    test()->travelTo(Carbon::parse($date));
    $session = Fabrique::ouvrirCaisse(test()->caissier);
    foreach ($operations as [$montant, $classe, $type]) {
        test()->caisse->enregistrer($montant, 'Opération', $type, (new $classe)->forceFill(['id' => random_int(1, 999999)]));
    }
    $session->update(['statut' => 'validee', 'closed_at' => now()]);
}

it('tient le livre du mois avec le report, le solde courant et les totaux', function () {
    encaisserLe('2027-01-10 09:00', [[1500, Ticket::class, 'entree'], [2400, Ordonnance::class, 'entree']]);
    encaisserLe('2027-02-03 10:00', [[1000, Ticket::class, 'entree'], [300, Ticket::class, 'sortie']]);

    $fevrier = $this->livres->livre($this->prestations, Carbon::parse('2027-02-01'));

    expect($fevrier['solde_ouverture'])->toBe(1500.0)
        ->and($fevrier['lignes']->pluck('solde')->all())->toBe([2500.0, 2200.0])
        ->and($fevrier['total_entrees'])->toBe(1000.0)
        ->and($fevrier['total_sorties'])->toBe(300.0)
        ->and($fevrier['solde_cloture'])->toBe(2200.0);

    // Le compte « Médicaments » a son propre livre
    expect($this->livres->livre($this->medicaments, Carbon::parse('2027-01-01'))['solde_cloture'])->toBe(2400.0);
});

it('clôture les mois dans l\'ordre, une fois terminés, et les verrouille', function () {
    encaisserLe('2027-01-10 09:00', [[1500, Ticket::class, 'entree']]);
    encaisserLe('2027-02-03 10:00', [[1000, Ticket::class, 'entree']]);

    // Le mois en cours ne se clôture pas
    expect(fn () => $this->livres->cloturer($this->prestations, Carbon::parse('2027-02-01'), 2500, null))
        ->toThrow(ValidationException::class, 'n\'est pas fini');

    $this->travelTo(Carbon::parse('2027-03-05 08:00'));
    expect($this->livres->prochainMoisACloturer($this->prestations)->format('Y-m'))->toBe('2027-01')
        ->and(fn () => $this->livres->cloturer($this->prestations, Carbon::parse('2027-02-01'), 2500, null))
        ->toThrow(ValidationException::class, 'clôturez d\'abord janvier 2027');

    // Un écart doit être justifié
    expect(fn () => $this->livres->cloturer($this->prestations, Carbon::parse('2027-01-01'), 1400, null))
        ->toThrow(ValidationException::class);

    $janvier = $this->livres->cloturer($this->prestations, Carbon::parse('2027-01-01'), 1400, 'Billet de 100 manquant');
    expect($janvier->solde_cloture)->toBe(1500.0)
        ->and($janvier->ecart)->toBe(-100.0)
        ->and($janvier->nombre_mouvements)->toBe(1)
        ->and($this->livres->prochainMoisACloturer($this->prestations)->format('Y-m'))->toBe('2027-02');

    $fevrier = $this->livres->cloturer($this->prestations, Carbon::parse('2027-02-01'), 2500, null);
    expect($fevrier->solde_ouverture)->toBe(1500.0)->and($fevrier->solde_cloture)->toBe(2500.0);

    expect(fn () => $this->livres->cloturer($this->prestations, Carbon::parse('2027-02-01'), 2500, null))
        ->toThrow(ValidationException::class, 'déjà clôturé');
    expect(fn () => $janvier->update(['solde_constate' => 1500]))->toThrow(LogicException::class);
});

it('refuse la clôture tant qu\'une caisse du mois reste ouverte', function () {
    $this->travelTo(Carbon::parse('2027-01-31 17:00'));
    Fabrique::ouvrirCaisse($this->caissier);
    $this->caisse->enregistrer(1500, 'Ticket', 'entree', (new Ticket)->forceFill(['id' => 1]));

    $this->travelTo(Carbon::parse('2027-02-01 08:00'));
    expect(fn () => $this->livres->cloturer($this->prestations, Carbon::parse('2027-01-01'), 1500, null))
        ->toThrow(ValidationException::class, 'Caisse encore ouverte');
});

it('n\'accepte plus d\'opération dans un mois clôturé ; une annulation passe sur le mois courant', function () {
    encaisserLe('2027-01-10 09:00', [[1500, Ticket::class, 'entree']]);
    $this->travelTo(Carbon::parse('2027-02-02 08:00'));
    $this->livres->cloturer($this->prestations, Carbon::parse('2027-01-01'), 1500, null);

    // Horloge revenue en janvier (poste mal réglé) : l'écriture est refusée
    $this->travelTo(Carbon::parse('2027-01-31 12:00'));
    Fabrique::ouvrirCaisse($this->caissier);
    expect(fn () => $this->caisse->enregistrer(500, 'Ticket', 'entree', (new Ticket)->forceFill(['id' => 2])))
        ->toThrow(ValidationException::class, 'est clôturé pour le compte « Prestations »');

    // L'annulation d'une recette de janvier, faite en février, s'inscrit en février
    $this->travelTo(Carbon::parse('2027-02-10 09:00'));
    $responsable = Fabrique::utilisateur(['caisse.annuler']);
    $this->actingAs($responsable);
    Fabrique::ouvrirCaisse($responsable);
    $original = CaisseMouvement::where('compte_caisse_id', $this->prestations->id)->oldest('id')->first();
    $this->caisse->annuler($original, 'Erreur de saisie');

    expect(ClotureCompte::first()->solde_cloture)->toBe(1500.0)
        ->and($this->livres->livre($this->prestations, Carbon::parse('2027-02-01'))['solde_cloture'])->toBe(0.0);
});

it('laisse le propriétaire consulter et clôturer le livre, pas le caissier', function () {
    encaisserLe('2027-01-10 09:00', [[1500, Ticket::class, 'entree']]);
    $this->travelTo(Carbon::parse('2027-02-02 08:00'));

    $this->get(route('caisse.livre'))->assertForbidden();

    $proprietaire = User::factory()->create(['statut' => 'actif', 'doit_changer_mot_de_passe' => false]);
    $proprietaire->assignRole('admin');
    $this->actingAs($proprietaire);

    $this->get(route('caisse.livre', ['compte' => $this->prestations->id, 'mois' => '2027-01']))
        ->assertOk()->assertSee('Report du mois précédent')->assertSee('Clôturer janvier 2027');

    $this->post(route('caisse.livre.cloturer', $this->prestations), ['mois' => '2027-01', 'solde_constate' => '1 500'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(ClotureCompte::where('compte_caisse_id', $this->prestations->id)->count())->toBe(1);

    $this->get(route('caisse.livre', ['compte' => $this->prestations->id, 'mois' => '2027-01']))->assertSee('Mois clôturé le');
});
