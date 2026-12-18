<?php

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PrescriptionExamen;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\Support\Fabrique;

/**
 * Répartition des droits par métier décidée le 18/12/2026, après la recette :
 * liste des patients, dossier médical, fiche médicament et emploi du temps.
 */

beforeEach(function () {
    Fabrique::etablissement();
    $this->medecin = Fabrique::utilisateur(['consultations.create']);
    $this->autreMedecin = Fabrique::utilisateur(['consultations.create']);

    $this->sonPatient = Fabrique::patient();
    Consultation::create(['patient_id' => $this->sonPatient->id, 'medecin_id' => $this->medecin->id, 'diagnostic' => 'x']);

    $this->patientOrdonnance = Fabrique::ordonnance(Fabrique::medicament(), 1, $this->autreMedecin)->consultation->patient;

    $this->patientExamen = Fabrique::patient();
    $consultation = Consultation::create(['patient_id' => $this->patientExamen->id, 'medecin_id' => $this->autreMedecin->id, 'diagnostic' => 'x']);
    $this->examen = PrescriptionExamen::create(['consultation_id' => $consultation->id, 'examen' => 'NFS', 'type' => 'laboratoire', 'statut' => 'demande']);

    $this->patientSeul = Fabrique::patient();
});

function listePatients($test): array
{
    return collect($test->getJson(route('patients.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))
        ->pluck('id')->sort()->values()->all();
}

it('montre à la secrétaire tous les patients de l\'établissement, sans accès au dossier médical', function () {
    $secretaire = Fabrique::utilisateur(['patients.view', 'patients.create', 'patients.edit']);
    $this->actingAs($secretaire);

    expect(listePatients($this))->toBe(Patient::pluck('id')->sort()->values()->all());
    $this->get(route('patients.show', $this->patientSeul))->assertForbidden();

    // Pas de bouton « Voir » qui mènerait à un refus
    $actions = $this->getJson(route('patients.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json('data.0.actions');
    expect($actions)->not->toContain('fa-eye');
});

it('montre au médecin ses patients, avec accès à leur dossier', function () {
    $this->medecin->givePermissionTo(Permission::firstOrCreate(['name' => 'patients.view']), Permission::firstOrCreate(['name' => 'patients.dossier']));
    $this->actingAs($this->medecin);

    expect(listePatients($this))->toBe([$this->sonPatient->id]);
    $this->get(route('patients.show', $this->sonPatient))->assertOk();
});

it('limite la liste du pharmacien aux ordonnances en cours et celle du laborantin aux examens en cours', function () {
    $this->actingAs(Fabrique::utilisateur(['patients.view', 'ordonnances.payer']));
    expect(listePatients($this))->toBe([$this->patientOrdonnance->id]);
    $this->get(route('patients.show', $this->patientOrdonnance))->assertForbidden();

    $this->actingAs(Fabrique::utilisateur(['patients.view', 'examens.results']));
    expect(listePatients($this))->toBe([$this->patientExamen->id]);

    // Examen validé ou ordonnance payée : le patient sort de la liste
    $this->examen->update(['statut' => 'valide']);
    expect(listePatients($this))->toBe([]);
    $this->patientOrdonnance->ordonnances()->update(['statutordo' => 'paye']);
    $this->actingAs(Fabrique::utilisateur(['patients.view', 'ordonnances.payer']));
    expect(listePatients($this))->toBe([]);
});

it('réserve l\'emploi du temps des médecins à l\'administration, aux médecins et au secrétariat', function () {
    $medecin = Fabrique::utilisateur();
    $medecin->assignRole(Role::findOrCreate('medecin', 'web'));
    $this->actingAs($medecin)->get(route('emploi-du-temps.index'))->assertOk();

    $this->actingAs(Fabrique::utilisateur(['rendezvous.view', 'rendezvous.create']))->get(route('emploi-du-temps.index'))->assertOk();

    $pharmacien = Fabrique::utilisateur(['stock.view', 'rh.gardes.view']);
    $this->actingAs($pharmacien)->get(route('emploi-du-temps.index'))->assertForbidden();
    $this->actingAs($pharmacien)->get(route('gardes.index'))->assertOk();
});

it('retire au médecin la création de fiches médicaments et ouvre la liste et les gardes au pharmacien et au laborantin', function () {
    $droits = ['stock.medicaments', 'patients.view', 'rh.gardes.view'];
    foreach ($droits as $droit) {
        Permission::firstOrCreate(['name' => $droit, 'guard_name' => 'web']);
    }
    $medecin = Role::findOrCreate('medecin', 'web')->givePermissionTo('stock.medicaments');
    $pharmacien = Role::findOrCreate('pharmacien', 'web');
    $laborantin = Role::findOrCreate('laborantin', 'web');
    $personnalise = Role::findOrCreate('pediatre', 'web')->givePermissionTo('stock.medicaments');

    (require database_path('migrations/2026_12_18_100000_droits_par_metier_recette.php'))->up();

    expect($medecin->fresh()->hasPermissionTo('stock.medicaments'))->toBeFalse()
        ->and($pharmacien->fresh()->hasPermissionTo('patients.view'))->toBeTrue()
        ->and($pharmacien->fresh()->hasPermissionTo('rh.gardes.view'))->toBeTrue()
        ->and($laborantin->fresh()->hasPermissionTo('rh.gardes.view'))->toBeTrue()
        ->and($personnalise->fresh()->hasPermissionTo('stock.medicaments'))->toBeTrue();

    // Sans le droit, la création d'un médicament est refusée
    $compte = Fabrique::utilisateur();
    $compte->assignRole($medecin);
    $this->actingAs($compte)->get(route('medicaments.create'))->assertForbidden();
});
