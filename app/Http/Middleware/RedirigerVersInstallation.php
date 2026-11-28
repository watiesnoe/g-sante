<?php

namespace App\Http\Middleware;

use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Installation locale neuve (aucun compte) : toute page mène à l'assistant de
 * premier lancement. Sans effet sur le serveur en ligne et pendant les tests.
 */
class RedirigerVersInstallation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('gsante.mode') !== 'local'
            || app()->runningUnitTests()
            || $request->routeIs('installation.*')
            || Installation::terminee()) {
            return $next($request);
        }

        return redirect()->route('installation.formulaire');
    }
}
