<?php

namespace Database\Seeders;

use App\Models\Asaco;
use App\Models\CompteBancaire;
use App\Models\CompteCaisse;
use App\Models\Etablissement;
use App\Models\Guichet;
use App\Models\MembreAsaco;
use App\Models\ServiceMedical;
use App\Models\User;
use App\Services\AsacoService;
use App\Services\EtablissementService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Établissements de démonstration, chacun avec le personnel de sa structure.
 * Relançable sans doublon : un établissement ou un compte existant est réutilisé.
 *
 *   php artisan db:seed --class=EtablissementsDemoSeeder
 *
 * Comptes : <rôle>[N]@<domaine de l'établissement>, mot de passe MOT_DE_PASSE.
 */
class EtablissementsDemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Sante2026demo';

    /** Personnel type par structure : rôle => nombre de comptes. */
    private const PERSONNEL = [
        'cabinet' => ['admin' => 1, 'medecin' => 1, 'secretaire' => 1],
        'clinique' => ['admin' => 1, 'medecin' => 2, 'secretaire' => 1, 'infirmier' => 2, 'pharmacien' => 1, 'laborantin' => 1, 'comptable' => 1],
        'csref' => ['admin' => 1, 'medecin' => 2, 'sage_femme' => 2, 'infirmier' => 2, 'secretaire' => 1, 'pharmacien' => 1, 'gestionnaire_stock' => 1, 'laborantin' => 1, 'comptable' => 1],
        'hopital' => ['admin' => 1, 'medecin' => 3, 'sage_femme' => 1, 'infirmier' => 3, 'secretaire' => 2, 'pharmacien' => 1, 'gestionnaire_stock' => 1, 'laborantin' => 1, 'comptable' => 1],
        // Rôles de l'ASACO (président, trésorier…) : ajoutés avec le module ASACO
        'cscom' => ['admin' => 1, 'medecin' => 1, 'sage_femme' => 1, 'infirmier' => 1, 'gestionnaire_stock' => 1, 'comptable' => 1],
    ];

    /** Services médicaux de départ par structure. */
    private const SERVICES = [
        'cabinet' => ['Médecine générale'],
        'clinique' => ['Médecine générale', 'Pédiatrie', 'Gynécologie'],
        'csref' => ['Médecine générale', 'Maternité', 'Pédiatrie', 'Chirurgie'],
        'hopital' => ['Urgences', 'Médecine interne', 'Pédiatrie', 'Gynécologie-obstétrique', 'Chirurgie', 'Bloc opératoire'],
        'cscom' => ['Médecine générale', 'Maternité'],
    ];

    private const ETABLISSEMENTS = [
        ['nom' => 'CABINET WASSA',              'type' => 'cabinet',  'code' => 'WASSA',   'domaine' => 'cabinet-wassa.ml'],
        ['nom' => 'HOPITAL NIANNAKORO FOMBA',   'type' => 'hopital',  'code' => 'HNF',     'domaine' => 'hopital-nf.ml'],
        ['nom' => 'CLINIQUE AMITIE',            'type' => 'clinique', 'code' => 'AMITIE',  'domaine' => 'clinique-amitie.ml'],
        ['nom' => 'CSREF FAMORY DOUMBIA',       'type' => 'csref',    'code' => 'CSREFFD', 'domaine' => 'csref-fd.ml'],
        // Établissement fictif
        ['nom' => 'CSCOM DJIGUIYA',             'type' => 'cscom',    'code' => 'CSCOMDJ', 'domaine' => 'cscom-djiguiya.ml'],
    ];

    private const LIBELLES = [
        'admin' => 'Propriétaire', 'medecin' => 'Médecin', 'secretaire' => 'Secrétaire', 'infirmier' => 'Infirmier', 'sage_femme' => 'Sage-femme',
        'pharmacien' => 'Pharmacien', 'laborantin' => 'Laborantin', 'comptable' => 'Caissier', 'gestionnaire_stock' => 'Magasinier',
    ];

    public function run(EtablissementService $service): void
    {
        // La création rattache l'auteur à l'établissement : on agit comme un super-admin
        $superAdmin = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->orderBy('id')->first();
        if ($superAdmin) {
            Auth::setUser($superAdmin);
        }

        foreach (self::ETABLISSEMENTS as $donnees) {
            $etablissement = Etablissement::where('code', $donnees['code'])->first()
                ?? $service->creer(['nom' => $donnees['nom'], 'type' => $donnees['type'], 'code' => $donnees['code']]);

            app()->instance('etablissement.courant', $etablissement);
            try {
                foreach (self::SERVICES[$donnees['type']] as $nomService) {
                    ServiceMedical::firstOrCreate(['nom' => $nomService]);
                }
                $serviceParDefaut = ServiceMedical::orderBy('id')->value('id');

                if ($etablissement->estCscom()) {
                    $etablissement->aireSante()->firstOrCreate([], [
                        'commune' => 'Commune fictive de démonstration', 'population' => 18500, 'annee_population' => (int) now()->year,
                        'villages' => "Djiguiya-centre\nKoulouba\nSirakoro",
                    ]);
                    // Deux caisses : l'accueil encaisse les prestations, le dépôt les médicaments
                    foreach (['Caisse de l\'accueil' => 'Prestations', 'Caisse du dépôt' => 'Médicaments'] as $nomCaisse => $compte) {
                        $guichet = Guichet::firstOrCreate(['nom' => $nomCaisse], ['actif' => true]);
                        $guichet->comptes()->syncWithoutDetaching(CompteCaisse::where('libelle', $compte)->pluck('id'));
                    }
                    // Comptes bancaires fictifs : un par compte de caisse
                    foreach (['Prestations' => '000101-PRE', 'Médicaments' => '000102-MED'] as $compte => $numero) {
                        CompteBancaire::firstOrCreate(
                            ['banque' => 'Banque de démonstration', 'numero' => $numero],
                            ['compte_caisse_id' => CompteCaisse::where('libelle', $compte)->value('id'), 'intitule' => 'ASACO — '.$compte, 'actif' => true]
                        );
                    }
                }

                $comptes = 0;
                foreach (self::PERSONNEL[$donnees['type']] as $role => $nombre) {
                    for ($i = 1; $i <= $nombre; $i++) {
                        $this->compte($etablissement, $donnees['domaine'], $role, $i, $nombre, $role === 'medecin' ? $serviceParDefaut : null);
                        $comptes++;
                    }
                }
                if ($etablissement->estCscom()) {
                    $comptes += $this->asaco($etablissement, $donnees['domaine']);
                }
            } finally {
                Etablissement::oublierCourant();
            }

            $this->command?->info(sprintf('%-28s %-9s %2d comptes  (*@%s)', $etablissement->nom, $etablissement->type, $comptes, $donnees['domaine']));
        }
        $this->command?->line('Mot de passe de tous ces comptes : '.self::MOT_DE_PASSE);
    }

    private function compte(Etablissement $etablissement, string $domaine, string $role, int $rang, int $nombre, ?int $serviceId): User
    {
        $suffixe = $nombre > 1 ? $rang : '';
        $email = ($role === 'admin' ? 'proprietaire' : str_replace('_', '', $role)).$suffixe.'@'.$domaine;

        $user = User::firstOrNew(['email' => $email]);
        $user->fill([
            'name' => trim(self::LIBELLES[$role].' '.$suffixe).' — '.$etablissement->nom,
            'nom' => mb_strtoupper(self::LIBELLES[$role]).($suffixe ? ' '.$suffixe : ''),
            'prenom' => Str::title(mb_strtolower(explode(' ', $etablissement->nom, 2)[1] ?? $etablissement->nom)),
            'password' => self::MOT_DE_PASSE,
            'statut' => 'actif',
            'service_medical_id' => $serviceId,
        ]);
        $user->forceFill(['uuid' => $user->uuid ?? (string) Str::uuid(), 'doit_changer_mot_de_passe' => false, 'compte_demo' => true])->save();
        $user->syncRoles([$role]);
        $user->etablissements()->syncWithoutDetaching([$etablissement->id]);

        return $user;
    }

    /**
     * ASACO fictive : bureau du comité de gestion et commissaire aux comptes. Le président
     * et le trésorier ont un compte (président@ et trésorier@), donné par leur mandat.
     */
    private function asaco(Etablissement $etablissement, string $domaine): int
    {
        Asaco::firstOrCreate([], ['nom' => 'ASACO de '.$etablissement->nom.' (fictive)', 'sigle' => 'ASACODJ', 'siege' => 'Djiguiya-centre']);
        $bureau = [
            ['Boubacar', 'KEITA', 'president', 'comite_gestion', 'president'],
            ['Aminata', 'COULIBALY', 'tresorier', 'comite_gestion', 'tresorier'],
            ['Seydou', 'DIARRA', 'secretaire_general', 'comite_gestion', null],
            ['Fanta', 'SANOGO', 'commissaire_aux_comptes', 'comite_surveillance', null],
        ];
        $comptes = 0;
        foreach ($bureau as [$prenom, $nom, $fonction, $organe, $identifiant]) {
            $membre = MembreAsaco::firstOrCreate(['prenom' => $prenom, 'nom' => $nom], ['village' => 'Djiguiya-centre']);
            if (! $membre->mandats()->exists()) {
                $membre->mandats()->create(['organe' => $organe, 'fonction' => $fonction, 'voix' => 'deliberative',
                    'date_debut' => now()->subYear()->startOfYear()->toDateString(), 'date_fin' => now()->addYears(2)->endOfYear()->toDateString()]);
            }
            if ($identifiant) {
                $user = User::firstOrNew(['email' => $identifiant.'@'.$domaine]);
                $user->fill(['name' => $prenom.' '.$nom, 'prenom' => $prenom, 'nom' => $nom, 'password' => self::MOT_DE_PASSE, 'statut' => 'actif']);
                $user->forceFill(['uuid' => $user->uuid ?? (string) Str::uuid(), 'doit_changer_mot_de_passe' => false, 'compte_demo' => true])->save();
                $user->etablissements()->syncWithoutDetaching([$etablissement->id]);
                $membre->update(['user_id' => $user->id]);
                app(AsacoService::class)->synchroniserAcces($membre);
                $comptes++;
            }
        }

        return $comptes;
    }
}
