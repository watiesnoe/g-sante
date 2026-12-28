<?php

namespace App\Services;

use App\Models\Etablissement;
use App\Models\Inventaire;
use App\Models\InventaireLigne;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Validation d'un inventaire (module CSCOM, phase 4).
 *
 * Avec la règle « stock.controle_inventaire », celui qui a compté ne valide pas : une
 * deuxième personne (responsable ou élu de l'ASACO) valide, et justifie les écarts.
 * L'écart compté est appliqué au stock du moment de la validation : les ventes faites
 * entre le comptage et la validation ne sont pas effacées.
 */
class InventaireService
{
    public function __construct(private StockService $stock) {}

    public function controle(): bool
    {
        return (bool) Etablissement::courant()->parametre('stock.controle_inventaire');
    }

    public function peutValider(User $user, Inventaire $inventaire): bool
    {
        if ($inventaire->statut !== 'brouillon') {
            return false;
        }
        if (! $this->controle()) {
            return $user->hasRole(['super_admin', 'admin']) || $user->can('stock.inventaire');
        }

        return $user->id !== $inventaire->user_id
            && ($user->hasRole(['super_admin', 'admin']) || $user->can('stock.valider_inventaire'));
    }

    public function valider(Inventaire $inventaire, User $user, ?string $justification = null): Inventaire
    {
        if ($this->controle() && $user->id === $inventaire->user_id) {
            throw new AuthorizationException('Vous avez compté cet inventaire : une autre personne doit le valider.');
        }
        if (! $this->peutValider($user, $inventaire)) {
            throw new AuthorizationException($this->controle()
                ? 'Seul un responsable ou un élu de l\'ASACO peut valider l\'écart d\'un inventaire.'
                : 'Vous ne pouvez pas valider cet inventaire.');
        }

        return DB::transaction(function () use ($inventaire, $user, $justification) {
            $inventaire = Inventaire::whereKey($inventaire->id)->lockForUpdate()->firstOrFail();
            if ($inventaire->statut !== 'brouillon') {
                throw ValidationException::withMessages(['inventaire' => 'Cet inventaire est déjà validé ou annulé.']);
            }

            $lignes = $inventaire->lignes()->with('medicament.uniteDefault')->get();
            $avecEcart = $lignes->filter(fn (InventaireLigne $l) => (int) $l->ecart !== 0);

            if ($this->controle() && $avecEcart->isNotEmpty() && mb_strlen(trim((string) $justification)) < 5) {
                throw ValidationException::withMessages(['justification' => $avecEcart->count().' médicament(s) ont un écart : expliquez-le (casse, péremption, erreur de sortie…).']);
            }

            foreach ($avecEcart as $ligne) {
                // Écart compté appliqué au stock d'aujourd'hui (RG-11, par mouvements d'ajustement)
                $cible = max(0, $this->stock->stockReel($ligne->medicament) + (int) $ligne->ecart);
                $this->stock->ajuster($ligne->medicament, $cible, $ligne, 'Inventaire '.$inventaire->reference);
            }

            $inventaire->update([
                'statut' => 'validé',
                'valeur_ecart' => round($avecEcart->sum(fn (InventaireLigne $l) => $this->valeurEcart($l)), 2),
                'justification_ecarts' => filled($justification) ? trim($justification) : null,
                'valide_par' => $user->id,
                'valide_at' => now(),
            ]);

            return $inventaire->fresh();
        });
    }

    /** Valeur de l'écart d'une ligne au prix d'achat de l'unité de base (négative si manquant). */
    public function valeurEcart(InventaireLigne $ligne): float
    {
        $unite = $ligne->medicament?->uniteDefault;
        if (! $unite) {
            return 0.0;
        }
        $facteur = $unite->facteur > 0 ? (float) $unite->facteur : 1.0;

        return (int) $ligne->ecart * ((float) $unite->prix_achat / $facteur);
    }
}
