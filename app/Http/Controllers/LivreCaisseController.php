<?php

namespace App\Http\Controllers;

use App\Models\ClotureCompte;
use App\Models\CompteCaisse;
use App\Services\LivreCaisseService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Livre de caisse mensuel par compte et clôture du mois (module CSCOM, phase 3). */
class LivreCaisseController extends Controller
{
    public function __construct(private LivreCaisseService $livres) {}

    public function index(Request $request)
    {
        $this->exigerLecture();
        $request->validate(['mois' => ['nullable', 'date_format:Y-m'], 'compte' => ['nullable', 'integer']]);

        $comptes = CompteCaisse::orderBy('libelle')->get();
        if ($comptes->isEmpty()) {
            return view('application.caisse.livre', ['comptes' => $comptes, 'compte' => null]);
        }

        $compte = $request->compte ? $comptes->firstWhere('id', (int) $request->compte) : $comptes->first();
        abort_unless($compte, 404);

        $mois = $request->mois ? Carbon::createFromFormat('!Y-m', $request->mois) : now()->startOfMonth();
        $livre = $this->livres->livre($compte, $mois);
        $prochain = $this->livres->prochainMoisACloturer($compte);
        $clotures = ClotureCompte::with('cloturePar')->where('compte_caisse_id', $compte->id)->orderByDesc('mois')->limit(12)->get();
        $cloturable = ! $livre['cloture'] && $livre['mois']->equalTo($prochain) && $livre['mois']->lt(now()->startOfMonth());

        return view('application.caisse.livre', compact('comptes', 'compte', 'livre', 'prochain', 'clotures', 'cloturable') + [
            'libelleMois' => fn ($m) => $this->livres->libelleMois($m),
        ]);
    }

    public function cloturer(Request $request, CompteCaisse $compte)
    {
        $this->exigerDroit();
        $request->merge(['solde_constate' => str_replace([' ', "\u{00a0}"], '', (string) $request->solde_constate)]);
        $donnees = $request->validate([
            'mois' => ['required', 'date_format:Y-m'],
            'solde_constate' => ['required', 'numeric'],
            'justification_ecart' => ['nullable', 'string', 'max:1000'],
        ]);

        $mois = Carbon::createFromFormat('!Y-m', $donnees['mois']);
        $this->livres->cloturer($compte, $mois, (float) $donnees['solde_constate'], $donnees['justification_ecart'] ?? null);

        return redirect()->route('caisse.livre', ['compte' => $compte->id, 'mois' => $donnees['mois']])
            ->with('success', 'Le mois de '.$this->livres->libelleMois($mois).' est clôturé pour le compte « '.$compte->libelle.' ».');
    }

    /** Lecture : en plus, le président de l'ASACO et les contrôleurs (caisse.livre). */
    private function exigerLecture(): void
    {
        abort_unless(Auth::user()->can('caisse.livre') || Auth::user()->can('caisse.valider_cloture') || Auth::user()->hasRole(['admin', 'super_admin']), 403, 'Accès non autorisé.');
    }

    /** Comme la consolidation : responsables qui valident les clôtures, et propriétaire. */
    private function exigerDroit(): void
    {
        abort_unless(self::peutGerer(), 403, 'Accès non autorisé.');
    }

    public static function peutGerer(): bool
    {
        return Auth::user()->can('caisse.valider_cloture') || Auth::user()->hasRole(['admin', 'super_admin']);
    }
}
