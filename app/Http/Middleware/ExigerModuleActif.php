<?php

namespace App\Http\Middleware;

use App\Models\Etablissement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sécurité (audit du 06/12/2026) : un module désactivé pour l'établissement est
 * fermé dès l'adresse, quelle que soit la façon dont le contrôleur vérifie les
 * droits (permission, rôle, ou oubli). Le refus par permission
 * (User::checkPermissionTo) reste en place ; ceci couvre les écrans contrôlés par
 * rôle ou sans contrôle, comme l'emploi du temps ou la fiche PDF d'hospitalisation.
 *
 * Les écrans partagés par plusieurs modules (recherche de médicaments, paiements,
 * patients, consultations, caisse) ne sont volontairement pas listés.
 */
class ExigerModuleActif
{
    /** module => chemins (motifs de Request::is) */
    public const CHEMINS = [
        'rendezvous'      => ['rendezvous', 'rendezvous/*', 'agenda', 'agenda/*', 'emploi-du-temps', 'emploi-du-temps/*', 'suivis', 'suivis/*'],
        'ordonnance'      => ['ordonnances', 'ordonnances/*', 'ordonnance/*'],
        'examens'         => ['laboratoire', 'laboratoire/*', 'prescriptions', 'prescriptions/*', 'reponses', 'reponses/*'],
        'hospitalisation' => ['hospitalisations', 'hospitalisations/*', 'hospitalisation/*'],
        'stock'           => ['stock/*', 'commandes', 'commandes/*', 'receptions', 'receptions/*', 'inventaires', 'inventaires/*', 'fournisseurs', 'fournisseurs/*', 'achats/*', 'paiementscommande', 'paiementscommande/*'],
        'maternity'       => ['maternity', 'maternity/*', 'maternite/*'],
        'infectiologie'   => ['infectiologie', 'infectiologie/*'],
        'bloc'            => ['bloc', 'bloc/*'],
        'maintenance'     => ['maintenance', 'maintenance/*'],
        'urgences'        => ['urgences', 'urgences/*'],
        'references'      => ['references', 'references/*'],
        'gratuites'       => ['gratuites', 'gratuites/*'],
        'budget'          => ['budget', 'budget/*'],
        'statistiques'    => ['rapports-mensuels', 'rapports-mensuels/*'],
        'rh'              => ['personnel/*'],
        'tiers_payants'   => ['tiers-payants/*'],
        'finances'        => ['depenses', 'depenses/*'],
        'transfert'       => ['transferts', 'transferts/*'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) {
            return $next($request);
        }

        $etablissement = Etablissement::courant();
        foreach (self::CHEMINS as $module => $chemins) {
            if ($request->is(...$chemins) && !$etablissement->moduleActif($module)) {
                $message = 'Le module « ' . (Etablissement::MODULES[$module]['label'] ?? $module) . ' » n\'est pas activé pour cet établissement.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['message' => $message], 403);
                }

                return redirect()->route('dashboard')->with('error', $message);
            }
        }

        return $next($request);
    }
}
