<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fermeture des sessions d'un compte (audit sécurité du 06/12/2026) : après un
 * changement ou une réinitialisation du mot de passe, une session volée ne doit plus
 * servir. Les sessions sont en base (SESSION_DRIVER=database) ; avec un autre pilote,
 * le jeton « se souvenir de moi » renouvelé suffit à couper les reconnexions.
 */
class Sessions
{
    public static function fermerLesAutres(int $userId, ?string $sessionConservee = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $table = config('session.table', 'sessions');
        if (!Schema::hasTable($table)) {
            return;
        }

        DB::table($table)->where('user_id', $userId)
            ->when($sessionConservee, fn($q) => $q->where('id', '!=', $sessionConservee))
            ->delete();
    }
}
