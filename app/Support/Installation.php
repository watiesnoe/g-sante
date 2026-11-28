<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * État de l'installation locale (version desktop installable).
 *
 * Une installation neuve n'a aucun compte : l'assistant de premier lancement
 * (/installation) crée l'établissement et son administrateur. Une fois fait, un
 * fichier témoin évite d'interroger la base à chaque requête.
 */
class Installation
{
    public static function temoin(): string
    {
        return storage_path('app/installation-terminee');
    }

    public static function terminee(): bool
    {
        if (is_file(self::temoin())) {
            return true;
        }

        try {
            if (User::query()->exists()) {
                // Installation antérieure à l'assistant (ou faite en ligne de commande)
                self::marquerTerminee();

                return true;
            }
        } catch (Throwable) {
            // Base injoignable : on laisse l'erreur apparaître sur la page demandée
            return true;
        }

        return false;
    }

    public static function marquerTerminee(): void
    {
        File::ensureDirectoryExists(dirname(self::temoin()));
        File::put(self::temoin(), now()->toIso8601String() . PHP_EOL);
    }

    /**
     * Adresses IPv4 du réseau local de ce serveur, pour configurer les autres postes.
     *
     * @return list<string>
     */
    public static function adressesReseauLocal(): array
    {
        $adresses = gethostbynamel(gethostname()) ?: [];

        // Adresse de l'interface utilisée par défaut (aucun paquet n'est envoyé en UDP)
        $socket = function_exists('socket_create') ? @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP) : false;
        if ($socket !== false) {
            if (@socket_connect($socket, '10.255.255.255', 1) && @socket_getsockname($socket, $ip)) {
                $adresses[] = $ip;
            }
            socket_close($socket);
        }

        return array_values(array_unique(array_filter($adresses, fn(string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && !str_starts_with($ip, '127.')
            && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE))));
    }
}
