<?php

namespace App\Console\Commands;

use App\Models\Maladie;
use App\Models\Role;
use Database\Seeders\PermissionRoleSeeder;
use Database\Seeders\ReferentielMedicalSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Prépare la version installable (Windows / Linux), à la première installation
 * comme à chaque mise à jour. Sans interaction, et rejouable sans risque :
 *  - clé de chiffrement créée si absente (jamais remplacée : elle protège les données) ;
 *  - sauvegarde de la base avant toute migration en attente (section 11) ;
 *  - migrations, rôles et permissions, référentiel médical (première fois seulement) ;
 *  - lien public du stockage et caches de production.
 *
 * Ne crée aucun compte de démonstration : le compte administrateur vient de
 * l'assistant de premier lancement (/installation).
 */
class PreparerInstallation extends Command
{
    protected $signature = 'gsante:preparer {--sans-sauvegarde : Ne pas sauvegarder la base avant les migrations}';

    protected $description = 'Installer ou mettre à jour la version installable (migrations, rôles, référentiel, caches)';

    public function handle(): int
    {
        // Caches de la version précédente : ils figeraient l'ancienne configuration
        foreach (['config:clear', 'route:clear', 'view:clear'] as $commande) {
            Artisan::call($commande);
        }
        $this->cleApplication();

        if (!$this->attendreBase()) {
            $this->error('Base de données injoignable : vérifiez que le service MariaDB est démarré et les paramètres DB_* du fichier .env.');

            return self::FAILURE;
        }

        $premiereInstallation = !DB::getSchemaBuilder()->hasTable('migrations')
            || !DB::getSchemaBuilder()->hasTable('users');

        if (!$premiereInstallation && !$this->option('sans-sauvegarde') && $this->migrationsEnAttente()) {
            $this->info('Migrations en attente : sauvegarde de la base avant la mise à jour…');
            if (Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]) !== 0) {
                $this->line(Artisan::output());
                $this->error('Sauvegarde impossible : mise à jour interrompue, la base n\'a pas été modifiée.');

                return self::FAILURE;
            }
        }

        $this->etape('Migrations', fn() => Artisan::call('migrate', ['--force' => true]));
        $this->etape('Rôles et permissions', fn() => $this->rolesEtPermissions($premiereInstallation));

        if (!Maladie::query()->exists()) {
            $this->etape('Référentiel médical', fn() => Artisan::call('db:seed', ['--class' => ReferentielMedicalSeeder::class, '--force' => true]));
        }

        if (!is_link(public_path('storage')) && !is_dir(public_path('storage'))) {
            $this->etape('Lien du stockage public', fn() => Artisan::call('storage:link'));
        }

        $this->etape('Caches de production', fn() => Artisan::call('optimize'));

        $this->info($premiereInstallation
            ? 'Installation prête. Ouvrez G-SANTÉ sur ce serveur pour créer l\'établissement et le compte administrateur.'
            : 'Mise à jour terminée.');

        return self::SUCCESS;
    }

    /**
     * Le seeder fixe les permissions par défaut de chaque rôle (syncPermissions).
     * En mise à jour, les réglages faits par l'administrateur sont conservés : un rôle
     * existant garde ses permissions et ne reçoit que les permissions apparues avec
     * cette version, selon les valeurs par défaut.
     */
    private function rolesEtPermissions(bool $premiereInstallation): int
    {
        $avant = $premiereInstallation ? collect() : Role::with('permissions')->get()
            ->mapWithKeys(fn(Role $role) => [$role->id => $role->permissions->pluck('name')->all()]);
        $permissionsAvant = $premiereInstallation ? [] : Permission::pluck('name')->all();

        $code = Artisan::call('db:seed', ['--class' => PermissionRoleSeeder::class, '--force' => true]);
        if ($code !== 0 || $avant->isEmpty()) {
            return $code;
        }

        foreach (Role::with('permissions')->whereIn('id', $avant->keys())->get() as $role) {
            $nouvelles = $role->permissions->pluck('name')->diff($permissionsAvant);
            $role->syncPermissions(array_values(array_unique([...$avant[$role->id], ...$nouvelles])));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return 0;
    }

    /** APP_KEY : créée une seule fois. La remplacer rendrait illisibles les données chiffrées. */
    private function cleApplication(): void
    {
        if (config('app.key')) {
            return;
        }
        if (!is_file(base_path('.env'))) {
            // Version installable : .env.modele ; arbre de développement : .env.example
            File::copy(is_file(base_path('.env.modele')) ? base_path('.env.modele') : base_path('.env.example'), base_path('.env'));
        }
        Artisan::call('key:generate', ['--force' => true]);
        $this->info('Clé de chiffrement créée.');
    }

    /** Au démarrage de l'ordinateur, MariaDB peut mettre quelques secondes à répondre. */
    private function attendreBase(int $essais = 15): bool
    {
        for ($i = 1; $i <= $essais; $i++) {
            try {
                DB::connection()->getPdo();

                return true;
            } catch (Throwable) {
                DB::purge();
                sleep(2);
            }
        }

        return false;
    }

    private function migrationsEnAttente(): bool
    {
        Artisan::call('migrate:status', ['--pending' => true]);

        return str_contains(Artisan::output(), 'Pending');
    }

    private function etape(string $libelle, callable $action): void
    {
        $this->components->task($libelle, function () use ($action, $libelle) {
            if ($action() !== 0) {
                throw new \RuntimeException("Échec : {$libelle}\n" . Artisan::output());
            }
        });
    }
}
