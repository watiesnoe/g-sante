<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garde-fou : les tests vident la base (RefreshDatabase). Ils refusent de démarrer
     * si la base n'est pas une base de test (nom finissant par « _test »), par exemple
     * quand le shell exporte DB_DATABASE=gsante : la base de travail a été effacée
     * ainsi le 28/11/2026. Vérifié avant toute migration.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$connexion}.database");
        if ($base !== ':memory:' && !str_ends_with($base, '_test')) {
            fwrite(STDERR, "\nTests arrêtés : la base « {$base} » n'est pas une base de test (nom en « _test »). "
                . "Lancez : APP_ENV=testing DB_DATABASE=gsante_test php artisan test\n");
            exit(1);
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Désactiver la vérification CSRF dans tous les tests
        // pour éviter les erreurs 419 sur PATCH/PUT/DELETE
        $this->withoutMiddleware(VerifyCsrfToken::class);

        // Ne pas exiger public/build/manifest.json (assets Vite non compilés en CI)
        $this->withoutVite();
    }
}
