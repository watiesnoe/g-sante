<?php

use App\Models\Accouchement;
use App\Models\Consultation;
use App\Models\ConsultationPrenatale;
use App\Models\Famille;
use App\Models\Grossesse;
use App\Models\Intervention;
use App\Models\NouveauNe;
use App\Models\Ordonnance;
use App\Models\OrdonnancePaiement;
use App\Models\Patient;
use App\Models\PrescriptionExamen;
use App\Models\RendezVous;
use App\Models\Role;
use App\Models\Salle;
use App\Models\ServiceMedical;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\Support\Fabrique;

/**
 * Non-régression des anomalies graves relevées à la recette du 17/12/2026.
 */
it('affiche les messages de validation en français, avec des libellés lisibles', function () {
    Fabrique::etablissement();
    $this->actingAs(Fabrique::utilisateur(['parametres.services', 'urgences.gerer']));

    $erreurs = $this->postJson(route('services.store'), ['nom' => ''])->assertUnprocessable()->json('errors');

    expect($erreurs['nom'][0])->toBe('Le champ nom est obligatoire.');

    $erreurs = $this->postJson(route('urgences.store'), [])->assertUnprocessable()->json('errors');
    expect($erreurs['patient_id'][0])->toBe('Le champ patient est obligatoire.');
});

it('ouvre la page Paramètres et liste les services de l\'établissement', function () {
    Fabrique::etablissement();
    Fabrique::prestation(); // crée le service « Médecine générale »
    $this->actingAs(Fabrique::utilisateur(['parametres.view']));

    $this->get(route('configuration'))->assertOk();
    $this->getJson(route('configuration'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonFragment(['nom' => 'Médecine générale']);
});

it('crée deux comptes pour deux agents homonymes', function () {
    Fabrique::etablissement();
    Role::findOrCreate('infirmier', 'web');
    $proprietaire = Fabrique::utilisateur(['users.create']);
    $proprietaire->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($proprietaire);

    foreach (['a', 'b'] as $suffixe) {
        $this->post(route('users.store'), [
            'prenom' => 'Amadou', 'nom' => 'Traoré', 'email' => "amadou.$suffixe@exemple.ml", 'role' => 'infirmier',
            'password' => 'Motdepasse2026', 'password_confirmation' => 'Motdepasse2026',
        ])->assertRedirect(route('users.index'));
    }

    expect(User::where('name', 'Amadou Traoré')->count())->toBe(2);
});

it('retrouve à la recherche un patient tout juste enregistré, sans voir ceux d\'un autre établissement', function () {
    Fabrique::etablissement();
    $autre = Fabrique::autreEtablissement();
    Fabrique::dans($autre, fn () => Patient::create(['nom' => 'Coulibaly', 'prenom' => 'Ailleurs', 'genre' => 'F', 'telephone' => '70000001', 'age' => 20]));
    $secretaire = Fabrique::utilisateur(['patients.create', 'patients.search']);
    $this->actingAs($secretaire);

    Patient::create(['nom' => 'Coulibaly', 'prenom' => 'Nouveau', 'genre' => 'M', 'telephone' => '70000002', 'age' => 40]);

    $this->getJson(route('patients.search', ['q' => 'Coulibaly']))
        ->assertOk()->assertJsonCount(1)->assertJsonFragment(['prenom' => 'Nouveau']);
});

describe('rendez-vous', function () {
    beforeEach(function () {
        Fabrique::etablissement();
        $this->medecin = Fabrique::utilisateur(['consultations.create']);
        $this->patient = Fabrique::patient();
        $this->actingAs(Fabrique::utilisateur(['rendezvous.create']));
        $this->demain = now()->addDay()->setTime(10, 0)->format('Y-m-d H:i');
    });

    it('refuse un patient d\'un autre établissement', function () {
        $autre = Fabrique::autreEtablissement();
        $patientAutre = Fabrique::dans($autre, fn () => Fabrique::patient());

        $this->postJson(route('rendezvous.store'), ['patient_id' => $patientAutre->id, 'medecin_id' => $this->medecin->id, 'date_heure' => $this->demain])
            ->assertUnprocessable()->assertJsonValidationErrors('patient_id');
        expect(RendezVous::sansCloisonnement()->count())->toBe(0);
    });

    it('refuse un compte qui n\'est pas médecin, ou inexistant, sans erreur serveur', function () {
        $secretaire = Fabrique::utilisateur();

        $this->postJson(route('rendezvous.store'), ['patient_id' => $this->patient->id, 'medecin_id' => $secretaire->id, 'date_heure' => $this->demain])
            ->assertUnprocessable()->assertJsonValidationErrors(['medecin_id' => 'n\'est pas un médecin']);
        $this->postJson(route('rendezvous.store'), ['patient_id' => $this->patient->id, 'medecin_id' => 999999, 'date_heure' => $this->demain])
            ->assertUnprocessable()->assertJsonValidationErrors('medecin_id');
        $this->postJson(route('rendezvous.store'), ['medecin_id' => $this->medecin->id, 'date_heure' => $this->demain])
            ->assertUnprocessable()->assertJsonValidationErrors(['patient_id' => 'Choisissez le patient']);
        expect(RendezVous::count())->toBe(0);
    });

    it('enregistre un rendez-vous valide', function () {
        $this->postJson(route('rendezvous.store'), ['patient_id' => $this->patient->id, 'medecin_id' => $this->medecin->id, 'date_heure' => $this->demain])
            ->assertOk()->assertJson(['success' => true]);
        expect(RendezVous::count())->toBe(1);
    });
});

describe('paiement d\'ordonnance', function () {
    beforeEach(function () {
        Fabrique::etablissement();
        $this->pharmacien = Fabrique::utilisateur(['ordonnances.payer']);
        $this->actingAs($this->pharmacien);
        Fabrique::ouvrirCaisse($this->pharmacien);
        $this->paracetamol = Fabrique::medicament('Paracétamol 500', 100);
        $this->ordonnance = Fabrique::ordonnance($this->paracetamol, 2);
    });

    it('refuse un médicament qui ne figure pas sur l\'ordonnance', function () {
        $autre = Fabrique::medicament('Amoxicilline 500', 300);
        app(StockService::class)->entree($autre, 10, 'L1', now()->addYear(), null);

        $this->postJson(route('ordonnances.payer', $this->ordonnance), ['medicaments' => [$autre->id => 3]])
            ->assertUnprocessable()->assertJson(['success' => false]);
        expect($autre->fresh()->stock)->toBe(10)
            ->and($this->ordonnance->fresh()->statutordo)->toBe('impaye');
    });

    it('ne délivre pas plus que la quantité prescrite et refuse un second paiement', function () {
        app(StockService::class)->entree($this->paracetamol, 50, 'L1', now()->addYear(), null);

        $this->postJson(route('ordonnances.payer', $this->ordonnance), ['medicaments' => [$this->paracetamol->id => 20]])
            ->assertOk()->assertJson(['montant' => 200]);
        expect($this->paracetamol->fresh()->stock)->toBe(48);

        $this->postJson(route('ordonnances.payer', $this->ordonnance), ['medicaments' => [$this->paracetamol->id => 2]])
            ->assertUnprocessable()->assertJsonFragment(['success' => false]);
        expect($this->paracetamol->fresh()->stock)->toBe(48)
            ->and(OrdonnancePaiement::count())->toBe(1);
    });

    it('laisse l\'ordonnance impayée quand rien n\'a pu être délivré (stock épuisé)', function () {
        $this->postJson(route('ordonnances.payer', $this->ordonnance), ['medicaments' => [$this->paracetamol->id => 2]])
            ->assertUnprocessable()->assertJsonFragment(['success' => false]);

        expect($this->ordonnance->fresh()->statutordo)->toBe('impaye')
            ->and(OrdonnancePaiement::count())->toBe(0);
    });
});

describe('contrôles médicaux', function () {
    beforeEach(function () {
        Fabrique::etablissement();
        $this->medecin = Fabrique::utilisateur(['consultations.create']);
        $this->secretaire = Fabrique::utilisateur();
        $this->patiente = Fabrique::patient(); // genre F
        $this->homme = Patient::create(['nom' => 'Diallo', 'prenom' => 'Ousmane', 'genre' => 'M', 'telephone' => '76000001', 'age' => 35]);
    });

    it('refuse une grossesse ou un accouchement pour un homme', function () {
        $this->actingAs(Fabrique::utilisateur(['maternity.create', 'maternity.accouchement']));

        $this->postJson(route('maternity.store'), ['patient_id' => $this->homme->id, 'ddr' => now()->subWeeks(10)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['patient_id' => 'patiente']);
        $this->postJson(route('accouchements.store'), [
            'patient_id' => $this->homme->id, 'date_heure' => now()->subHour()->format('Y-m-d H:i'), 'mode' => array_key_first(Accouchement::MODES),
            'etat_mere' => array_key_first(Accouchement::ETATS_MERE), 'enfants' => [['sexe' => 'F', 'etat' => array_key_first(NouveauNe::ETATS)]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['patient_id' => 'patiente']);

        $this->postJson(route('maternity.store'), ['patient_id' => $this->patiente->id, 'ddr' => now()->subWeeks(10)->toDateString()])
            ->assertRedirect();
        expect(Grossesse::count())->toBe(1);
    });

    it('contrôle la CPN (numéro, date) et la permet à qui a le droit « CPN »', function () {
        $grossesse = Grossesse::create(['patient_id' => $this->patiente->id, 'ddr' => now()->subWeeks(12)->toDateString(), 'dpa' => now()->addWeeks(28)->toDateString(), 'statut' => 'En cours']);
        $this->actingAs(Fabrique::utilisateur(['maternity.cpn']));

        $this->postJson(route('maternity.cpn.store'), ['grossesse_id' => $grossesse->id, 'numero_cpn' => -1, 'date_cpn' => today()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('numero_cpn');
        $this->postJson(route('maternity.cpn.store'), ['grossesse_id' => $grossesse->id, 'numero_cpn' => 1, 'date_cpn' => today()->addDays(10)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('date_cpn');
        $this->postJson(route('maternity.cpn.store'), ['grossesse_id' => $grossesse->id, 'numero_cpn' => 1, 'date_cpn' => now()->subWeeks(20)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['date_cpn' => 'dernières règles']);

        $this->postJson(route('maternity.cpn.store'), ['grossesse_id' => $grossesse->id, 'numero_cpn' => 1, 'date_cpn' => today()->toDateString()])
            ->assertRedirect();
        expect(ConsultationPrenatale::count())->toBe(1);
    });

    it('refuse au bloc une intervention dans le passé ou un chirurgien non médecin', function () {
        $salle = Salle::create(['nom' => 'Bloc 1', 'type' => 'bloc', 'service_medical_id' => ServiceMedical::firstOrCreate(['nom' => 'Chirurgie'])->id, 'capacite' => 1]);
        $this->actingAs(Fabrique::utilisateur(['bloc.programmer']));
        $base = ['patient_id' => $this->patiente->id, 'salle_id' => $salle->id, 'libelle' => 'Césarienne', 'urgence' => 'programmee', 'duree_prevue_min' => 60];

        $this->postJson(route('bloc.store'), $base + ['debut_prevu' => now()->subDays(3)->format('Y-m-d H:i'), 'chirurgien_id' => $this->medecin->id])
            ->assertUnprocessable()->assertJsonValidationErrors('debut_prevu');
        $this->postJson(route('bloc.store'), $base + ['debut_prevu' => now()->addDay()->format('Y-m-d H:i'), 'chirurgien_id' => $this->secretaire->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['chirurgien_id' => 'pas un médecin']);
        expect(Intervention::count())->toBe(0);
    });

    it('n\'oriente un ticket que vers un médecin ou une sage-femme', function () {
        $caissier = Fabrique::utilisateur(['tickets.create']);
        $this->actingAs($caissier);
        Fabrique::ouvrirCaisse($caissier);
        $prestation = Fabrique::prestation(5000);
        $ticket = fn ($medecinId) => $this->postJson(route('tickets.store'), [
            'patient_id' => $this->patiente->id, 'service_medical_id' => $prestation->service_medical_id, 'medecin_id' => $medecinId, 'mode_paiement' => 'especes',
            'items' => [['prestation_id' => $prestation->id, 'prix_unitaire' => 5000, 'quantite' => 1, 'remise' => 0, 'sous_total' => 5000, 'service' => 'MG']],
        ]);

        $ticket($this->secretaire->id)->assertUnprocessable()->assertJsonValidationErrors(['medecin_id' => 'ni médecin ni sage-femme']);
        $ticket($this->medecin->id)->assertOk();
    });

    it('déduit l\'âge de la date de naissance', function () {
        $this->actingAs(Fabrique::utilisateur(['patients.create']));

        $this->postJson(route('patients.store'), [
            'nom' => 'Sangaré', 'prenom' => 'Bakary', 'genre' => 'M', 'telephone' => '76000099', 'age' => 30,
            'date_naissance' => now()->subYears(76)->subDays(3)->toDateString(),
        ])->assertOk();

        expect(Patient::where('prenom', 'Bakary')->sole()->age)->toBe(76);
    });

    it('alerte sur une allergie connue dans une ordonnance faite hors consultation', function () {
        $this->patiente->update(['allergies' => 'Amoxicilline']);
        $amoxicilline = Fabrique::medicament('Amoxicilline 500', 200);
        $this->actingAs($this->medecin);
        $this->medecin->givePermissionTo(Permission::findOrCreate('ordonnances.create', 'web'));
        $donnees = ['patient_id' => $this->patiente->id, 'medicaments' => [$amoxicilline->id], 'posologies' => ['1 x 2'], 'quantites' => [1]];

        $this->postJson(route('ordonnances.store'), $donnees)->assertUnprocessable()->assertJsonValidationErrors(['allergie' => 'Amoxicilline']);
        expect(Ordonnance::count())->toBe(0);

        $this->postJson(route('ordonnances.store'), $donnees + ['confirmer_allergie' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['success' => true]);
        expect(Ordonnance::count())->toBe(1);
    });
});

it('ne déclare aucune route vers une méthode de contrôleur absente (erreur 500)', function () {
    $absentes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => is_string($r->getAction('uses')) && str_contains($r->getAction('uses'), '@'))
        ->reject(function ($r) {
            [$classe, $methode] = explode('@', $r->getAction('uses'));

            return method_exists($classe, $methode);
        })
        ->map(fn ($r) => implode('|', $r->methods()).' /'.$r->uri())
        ->values()->all();

    expect($absentes)->toBe([]);
});

it('ignore un paramètre de recherche envoyé sous forme de tableau, sans erreur serveur', function () {
    Fabrique::etablissement();
    Role::findOrCreate('medecin', 'web'); // créé par le seeder en production
    $this->actingAs(Fabrique::utilisateur(['infectiologie.view']));

    $this->get('/medecins?search[]=x')->assertOk();
    $this->get('/infectiologie/pathologies?search[]=x')->assertOk();
});

/*
 * Anomalies moyennes et mineures de la recette du 17/12/2026.
 */

it('refuse un statut d\'utilisateur hors liste par un message, sans erreur serveur, et annonce clairement le nouveau statut', function () {
    Fabrique::etablissement();
    $proprietaire = Fabrique::utilisateur(['users.edit']);
    $proprietaire->assignRole(Role::findOrCreate('admin', 'web'));
    $agent = Fabrique::utilisateur();
    $this->actingAs($proprietaire);

    $this->postJson(route('users.status', $agent), ['statut' => 'banni'])
        ->assertUnprocessable()->assertJsonValidationErrors(['statut' => 'Statut inconnu']);

    $message = $this->postJson(route('users.status', $agent), ['statut' => 'suspendu'])->assertOk()->json('message');
    expect($message)->toBe("Compte de {$agent->prenom} {$agent->nom} : statut « suspendu » enregistré.");
});

describe('créneaux de rendez-vous', function () {
    beforeEach(function () {
        Fabrique::etablissement();
        $this->medecin = Fabrique::utilisateur(['consultations.create']);
        $this->patient = Fabrique::patient();
        $this->actingAs(Fabrique::utilisateur(['rendezvous.create']));
        $this->demain10h = now()->addDay()->setTime(10, 0);
    });

    it('refuse une heure déjà passée aujourd\'hui', function () {
        $this->travelTo(now()->setTime(15, 0));
        $this->postJson(route('rendezvous.store'), ['patient_id' => $this->patient->id, 'medecin_id' => $this->medecin->id, 'date_heure' => now()->setTime(9, 0)->format('Y-m-d H:i')])
            ->assertUnprocessable()->assertJsonValidationErrors(['date_heure' => 'dans le passé']);
        $this->postJson(route('rendezvous.store'), ['patient_id' => $this->patient->id, 'medecin_id' => $this->medecin->id, 'date_heure' => now()->setTime(16, 0)->format('Y-m-d H:i')])
            ->assertOk();
    });

    it('refuse un second rendez-vous chez le même médecin sur le même créneau, sauf si le premier est annulé', function () {
        $donnees = fn ($heure) => ['patient_id' => $this->patient->id, 'medecin_id' => $this->medecin->id, 'date_heure' => $heure->format('Y-m-d H:i')];

        $this->postJson(route('rendezvous.store'), $donnees($this->demain10h))->assertOk();
        $this->postJson(route('rendezvous.store'), $donnees($this->demain10h))
            ->assertUnprocessable()->assertJsonValidationErrors(['date_heure' => 'déjà un rendez-vous à 10:00']);
        $this->postJson(route('rendezvous.store'), $donnees($this->demain10h->copy()->addMinutes(10)))->assertUnprocessable();
        $this->postJson(route('rendezvous.store'), $donnees($this->demain10h->copy()->addMinutes(15)))->assertOk();

        // Un autre médecin reste libre au même moment
        $this->postJson(route('rendezvous.store'), ['medecin_id' => Fabrique::utilisateur(['consultations.create'])->id] + $donnees($this->demain10h))->assertOk();

        // Annulé, le créneau se libère
        RendezVous::where('date_heure', $this->demain10h)->where('medecin_id', $this->medecin->id)->update(['statut' => 'annule']);
        $this->postJson(route('rendezvous.store'), $donnees($this->demain10h))->assertOk();
    });

    it('laisse marquer absent un rendez-vous dont l\'heure est passée', function () {
        $rdv = RendezVous::create(['patient_id' => $this->patient->id, 'medecin_id' => $this->medecin->id, 'date_heure' => now()->subHours(2), 'statut' => 'prevu']);
        $this->actingAs(Fabrique::utilisateur(['rendezvous.edit']));

        $this->put(route('rendezvous.update', $rdv), [
            'date_heure' => $rdv->fresh()->date_heure, 'medecin_id' => $this->medecin->id, 'statut' => 'absent',
        ])->assertSessionHasNoErrors()->assertRedirect(route('rendezvous.index'));
        expect($rdv->fresh()->statut)->toBe('absent');
    });
});

it('ramène le médecin vers ses prescriptions, et non vers une page refusée, après avoir prescrit un examen', function () {
    Fabrique::etablissement();
    $medecin = Fabrique::utilisateur(['examens.create', 'examens.view', 'consultations.create']);
    $consultation = Consultation::create(['patient_id' => Fabrique::patient()->id, 'medecin_id' => $medecin->id, 'diagnostic' => 'x']);

    $this->actingAs($medecin)->post(route('prescriptions.store'), ['consultation_id' => $consultation->id, 'examen' => 'NFS'])
        ->assertRedirect(route('laboratoire.index', ['mes' => 1]));
    $this->get(route('laboratoire.index', ['mes' => 1]))->assertOk();
});

it('indique l\'étape suivante possible quand un passage d\'examen est refusé', function () {
    Fabrique::etablissement('clinique');
    $laborantin = Fabrique::utilisateur(['examens.view', 'examens.results']);
    $consultation = Consultation::create(['patient_id' => Fabrique::patient()->id, 'medecin_id' => $laborantin->id, 'diagnostic' => 'x']);
    $examen = PrescriptionExamen::create(['consultation_id' => $consultation->id, 'examen' => 'Glycémie', 'type' => 'laboratoire', 'statut' => 'demande']);

    $this->actingAs($laborantin)->post(route('laboratoire.etape', $examen), ['vers' => 'realise'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Étape suivante possible') && str_contains($m, 'Prélevé'));
});

it('refuse un téléphone de patient qui n\'est pas un numéro', function () {
    Fabrique::etablissement();
    $this->actingAs(Fabrique::utilisateur(['patients.create']));
    $patient = ['nom' => 'Keita', 'prenom' => 'Awa', 'genre' => 'F', 'age' => 25];

    $this->postJson(route('patients.store'), $patient + ['telephone' => 'abc'])
        ->assertUnprocessable()->assertJsonValidationErrors(['telephone' => 'au moins 8 chiffres']);
    $this->postJson(route('patients.store'), $patient + ['telephone' => '7612'])->assertUnprocessable();

    foreach (['76123456', '+223 76 12 34 56', '76-12-34-56'] as $numero) {
        $this->postJson(route('patients.store'), $patient + ['telephone' => $numero])->assertJsonMissingValidationErrors('telephone');
    }
});

it('refuse un prix de vente inférieur au prix d\'achat', function () {
    Fabrique::etablissement();
    $this->actingAs(Fabrique::utilisateur(['stock.medicaments']));
    $famille = Famille::firstOrCreate(['nom' => 'Antalgiques']);
    $medicament = fn ($achat, $vente) => [
        'nom' => 'Ibuprofène 400', 'stock' => 0, 'stock_min' => 0, 'famille_id' => $famille->id,
        'unites' => [['nom' => 'Comprimé', 'symbole' => 'cp', 'facteur' => 1, 'prix_achat' => $achat, 'prix_vente' => $vente]],
    ];

    $this->postJson(route('medicaments.store'), $medicament(200, 150))
        ->assertUnprocessable()->assertJsonValidationErrors(['unites.0.prix_vente' => 'inférieur au prix d\'achat']);
    $this->post(route('medicaments.store'), $medicament(200, 200))->assertSessionHasNoErrors()->assertRedirect(route('medicaments.index'));
});
