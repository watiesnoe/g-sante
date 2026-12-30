<?php

namespace App\Services;

use App\Models\CaisseMouvement;
use App\Models\CaisseSession;
use App\Models\ClotureCompte;
use App\Models\CompteCaisse;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Livre de caisse et clôture mensuelle par compte (module CSCOM, phase 3).
 * Le livre d'un mois liste les mouvements du compte dans l'ordre, avec le solde
 * courant ; la clôture arrête le mois et le verrouille. Les mois se clôturent
 * dans l'ordre, un mois clôturé ne reçoit plus aucun mouvement.
 */
class LivreCaisseService
{
    /**
     * @return array{mois: Carbon, solde_ouverture: float, lignes: Collection, total_entrees: float, total_sorties: float, solde_cloture: float, cloture: ?ClotureCompte}
     */
    public function livre(CompteCaisse $compte, CarbonInterface $mois): array
    {
        $debut = Carbon::parse($mois)->startOfMonth();
        $fin = $debut->copy()->addMonth();

        $ouverture = $this->soldeAvant($compte, $debut);
        $solde = $ouverture;
        $lignes = CaisseMouvement::with(['user', 'session.guichet'])
            ->where('compte_caisse_id', $compte->id)
            ->where('created_at', '>=', $debut)->where('created_at', '<', $fin)
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->map(function (CaisseMouvement $m) use (&$solde) {
                $solde += $m->type === 'entree' ? $m->montant : -$m->montant;

                return ['mouvement' => $m, 'solde' => round($solde, 2)];
            });

        $entrees = (float) $lignes->filter(fn ($l) => $l['mouvement']->type === 'entree')->sum(fn ($l) => $l['mouvement']->montant);
        $sorties = (float) $lignes->filter(fn ($l) => $l['mouvement']->type === 'sortie')->sum(fn ($l) => $l['mouvement']->montant);

        return [
            'mois' => $debut,
            'solde_ouverture' => $ouverture,
            'lignes' => $lignes,
            'total_entrees' => round($entrees, 2),
            'total_sorties' => round($sorties, 2),
            'solde_cloture' => round($ouverture + $entrees - $sorties, 2),
            'cloture' => $this->clotureDu($compte, $debut),
        ];
    }

    /** Premier mois que l'on peut clôturer : celui qui suit la dernière clôture, ou le mois du premier mouvement. */
    public function prochainMoisACloturer(CompteCaisse $compte): Carbon
    {
        $derniere = ClotureCompte::where('compte_caisse_id', $compte->id)->orderByDesc('mois')->first();
        if ($derniere) {
            return $derniere->mois->copy()->addMonth()->startOfMonth();
        }
        $premier = CaisseMouvement::where('compte_caisse_id', $compte->id)->min('created_at');

        return Carbon::parse($premier ?? now())->startOfMonth();
    }

    public function cloturer(CompteCaisse $compte, CarbonInterface $mois, float $soldeConstate, ?string $justification): ClotureCompte
    {
        $debut = Carbon::parse($mois)->startOfMonth();

        return DB::transaction(function () use ($compte, $debut, $soldeConstate, $justification) {
            // Verrou sur le compte : deux clôtures simultanées du même mois sont impossibles
            CompteCaisse::whereKey($compte->id)->lockForUpdate()->first();

            if ($this->clotureDu($compte, $debut)) {
                $this->refuser('Le mois de '.$this->libelleMois($debut).' est déjà clôturé pour le compte « '.$compte->libelle.' ».');
            }
            if ($debut->gte(now()->startOfMonth())) {
                $this->refuser('Un mois ne se clôture qu\'une fois terminé : '.$this->libelleMois($debut).' n\'est pas fini.');
            }
            $attendu = $this->prochainMoisACloturer($compte);
            if (! $debut->equalTo($attendu)) {
                $this->refuser('Les mois se clôturent dans l\'ordre : clôturez d\'abord '.$this->libelleMois($attendu).'.');
            }

            $fin = $debut->copy()->addMonth();
            $ouvertes = CaisseSession::with('user')->where('statut', 'ouverte')
                ->whereHas('mouvements', fn ($q) => $q->where('compte_caisse_id', $compte->id)->where('created_at', '>=', $debut)->where('created_at', '<', $fin))
                ->get();
            if ($ouvertes->isNotEmpty()) {
                $this->refuser('Caisse encore ouverte ('.$ouvertes->map(fn ($s) => $s->user->name ?? '?')->implode(', ').') avec des opérations de ce mois : elle doit être clôturée d\'abord.');
            }

            $livre = $this->livre($compte, $debut);
            $ecart = round($soldeConstate - $livre['solde_cloture'], 2);
            if ($ecart != 0 && trim((string) $justification) === '') {
                throw ValidationException::withMessages(['justification_ecart' => 'Un écart de '.number_format($ecart, 0, ',', ' ').' FCFA doit être justifié.']);
            }

            return ClotureCompte::create([
                'compte_caisse_id' => $compte->id,
                'mois' => $debut->toDateString(),
                'solde_ouverture' => $livre['solde_ouverture'],
                'total_entrees' => $livre['total_entrees'],
                'total_sorties' => $livre['total_sorties'],
                'solde_cloture' => $livre['solde_cloture'],
                'solde_constate' => $soldeConstate,
                'ecart' => $ecart,
                'justification_ecart' => $ecart != 0 ? $justification : null,
                'nombre_mouvements' => $livre['lignes']->count(),
                'cloture_par' => Auth::id(),
                'cloture_at' => now(),
            ]);
        });
    }

    /** Refuse d'écrire dans un mois clôturé (appelé par CaisseService avant tout mouvement). */
    public function exigerMoisOuvert(CompteCaisse $compte, CarbonInterface $date): void
    {
        if ($this->clotureDu($compte, Carbon::parse($date)->startOfMonth())) {
            throw ValidationException::withMessages(['caisse' => 'Le mois de '.$this->libelleMois($date).' est clôturé pour le compte « '.$compte->libelle.' » : aucune opération ne peut y être passée.']);
        }
    }

    public function libelleMois(CarbonInterface $mois): string
    {
        return Carbon::parse($mois)->locale('fr')->translatedFormat('F Y');
    }

    private function soldeAvant(CompteCaisse $compte, Carbon $date): float
    {
        $solde = CaisseMouvement::where('compte_caisse_id', $compte->id)->where('created_at', '<', $date)
            ->selectRaw("SUM(CASE WHEN type = 'entree' THEN montant ELSE -montant END) AS solde")->value('solde');

        return round((float) $solde, 2);
    }

    private function clotureDu(CompteCaisse $compte, Carbon $debut): ?ClotureCompte
    {
        return ClotureCompte::where('compte_caisse_id', $compte->id)->whereDate('mois', $debut->toDateString())->first();
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['cloture' => $message]);
    }
}
