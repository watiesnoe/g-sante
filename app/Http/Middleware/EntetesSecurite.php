<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité HTTP (audit du 06/12/2026).
 *
 * - pas d'affichage dans un cadre d'un autre site (clickjacking) ;
 * - pas de devinette du type des fichiers (un fichier envoyé ne devient pas un script) ;
 * - formulaires et balise <base> limités au site lui-même ;
 * - HTTPS imposé au navigateur quand le site est servi en HTTPS.
 *
 * La politique de contenu ne restreint pas encore les scripts : les vues utilisent des
 * scripts en ligne et des CDN. Passer à script-src demandera de les regrouper d'abord.
 */
class EntetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $entetes = [
            'X-Frame-Options'         => 'SAMEORIGIN',
            'X-Content-Type-Options'  => 'nosniff',
            'Referrer-Policy'         => 'strict-origin-when-cross-origin',
            'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'",
        ];
        if ($request->isSecure()) {
            $entetes['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($entetes as $nom => $valeur) {
            if (!$response->headers->has($nom)) {
                $response->headers->set($nom, $valeur);
            }
        }

        return $response;
    }
}
