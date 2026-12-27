<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Audit sécurité du 06/12/2026 : vérification de la configuration d'un serveur
Artisan::command('securite:verifier', function () {
    $alertes = [];
    if (app()->isProduction() && config('app.debug')) {
        $alertes[] = 'APP_DEBUG=true en production : les erreurs détaillées sont visibles par les utilisateurs.';
    }
    if (blank(config('backup.backup.password'))) {
        $alertes[] = 'BACKUP_ARCHIVE_PASSWORD est vide : les sauvegardes (base complète et .env) ne sont pas chiffrées.';
    }
    if (config('backup.backup.destination.disks') === ['local']) {
        $alertes[] = 'Les sauvegardes restent sur le disque du serveur : ajoutez un disque externe (BACKUP_DISKS=local,sauvegarde_externe).';
    }
    if (!config('session.encrypt')) {
        $alertes[] = 'SESSION_ENCRYPT=false : les sessions sont stockées en clair.';
    }
    if (config('gsante.mode') === 'en_ligne' && !config('session.secure')) {
        $alertes[] = 'Serveur en ligne sans SESSION_SECURE_COOKIE=true : le cookie de session peut passer en clair.';
    }
    $scripts = collect(glob(public_path('*.php')))->map(fn($f) => basename($f))->reject(fn($f) => $f === 'index.php');
    if ($scripts->isNotEmpty()) {
        $alertes[] = 'Scripts PHP accessibles dans public/ : ' . $scripts->implode(', ') . '.';
    }

    if (!$alertes) {
        $this->info('Configuration de sécurité : aucune alerte.');

        return 0;
    }
    foreach ($alertes as $alerte) {
        $this->warn('• ' . $alerte);
    }

    return 1;
})->purpose('Vérifie les réglages de sécurité du serveur (debug, sauvegardes, sessions, public/)');

// ENF-05 : sauvegarde nocturne (RPO 24 h) et purge des anciennes sauvegardes.
// Nécessite la tâche cron : * * * * * cd /chemin/g-sante && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:30');
Schedule::command('backup:monitor')->dailyAt('07:00');

// EF-03.05 : rappel des rendez-vous du lendemain (passerelle définie dans config/sms.php)
Schedule::command('rendezvous:rappels')->dailyAt('18:00');

// EF-14.01 : échange avec le serveur en ligne (sans effet si aucun établissement n'est relié)
// Espace patient intégré : échange sans réseau, donc chaque minute (demandes vues plus vite par l'accueil)
if (config('gsante.mode') === 'local') {
    $synchro = Schedule::command('synchro:en-ligne')->withoutOverlapping(10);
    \App\Models\Etablissement::espacePatientDisponible() ? $synchro->everyMinute() : $synchro->everyFiveMinutes();
}

// Abonnements : rappels J-15 et J-3, période de grâce puis coupure des modules prévus
Schedule::command('abonnements:verifier')->dailyAt('06:00');

// ASACO : l'accès d'un élu prend fin avec son mandat
Artisan::command('asaco:mandats', function (\App\Services\AsacoService $asaco) {
    $this->info($asaco->synchroniserTout().' compte(s) d\'élus vérifié(s).');
})->purpose('Retire les droits des élus de l\'ASACO dont le mandat est terminé');
Schedule::command('asaco:mandats')->dailyAt('00:15');
