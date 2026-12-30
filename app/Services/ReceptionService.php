<?php

namespace App\Services;

use App\Models\Etablissement;
use App\Models\Reception;
use App\Models\SignatureReception;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réception des médicaments et commission de réception (module CSCOM, phase 4).
 *
 * Selon la règle « stock.signatures_reception », une réception entre en stock tout de
 * suite (réceptionnaire seul) ou reste « à signer » jusqu'à ce que la commission ait
 * signé : un responsable, puis au CSCOM un élu de l'ASACO. Les quantités sont réservées
 * sur la commande dès la saisie, pour qu'on ne la réceptionne pas deux fois.
 */
class ReceptionService
{
    public const ROLES_ASACO = ['president_asaco', 'tresorier_asaco'];

    public function __construct(private StockService $stock) {}

    /** seul, deux ou commission. Sans module ASACO, la commission se limite au responsable. */
    public function exigence(): string
    {
        $etablissement = Etablissement::courant();
        $exigence = (string) $etablissement->parametre('stock.signatures_reception');

        if ($exigence === 'commission' && ! $etablissement->moduleActif('asaco')) {
            return 'deux';
        }

        return in_array($exigence, ['seul', 'deux', 'commission'], true) ? $exigence : 'seul';
    }

    /** À appeler juste après la saisie de la réception et de ses lignes, dans la même transaction. */
    public function apresSaisie(Reception $reception): void
    {
        SignatureReception::create([
            'reception_id' => $reception->id,
            'user_id' => $reception->user_id ?? auth()->id(),
            'qualite' => 'receptionnaire',
        ]);

        if ($this->exigence() === 'seul') {
            $this->entrerEnStock($reception);
            $reception->update(['statut' => 'validee']);

            return;
        }

        $reception->update(['statut' => 'a_signer']);
    }

    public function peutSigner(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) || $user->can('stock.signer_reception');
    }

    public function signer(Reception $reception, User $user, ?string $observations = null): Reception
    {
        if (! $this->peutSigner($user)) {
            throw new AuthorizationException('Vous n\'êtes pas membre de la commission de réception.');
        }

        return DB::transaction(function () use ($reception, $user, $observations) {
            $reception = Reception::whereKey($reception->id)->lockForUpdate()->firstOrFail();

            if ($reception->statut !== 'a_signer') {
                throw ValidationException::withMessages(['reception' => 'Cette réception n\'attend plus de signature.']);
            }
            $signatures = $reception->signatures()->get();
            if ($signatures->contains('user_id', $user->id)) {
                throw ValidationException::withMessages(['reception' => 'Vous avez déjà signé cette réception. Une autre personne doit signer.']);
            }

            $qualite = $user->hasRole(self::ROLES_ASACO) ? 'asaco' : 'responsable';
            $exigence = $this->exigence();
            if ($exigence === 'commission' && $signatures->contains('qualite', $qualite)) {
                $manque = $qualite === 'asaco' ? 'celle d\'un responsable du centre' : 'celle d\'un élu de l\'ASACO (président ou trésorier)';
                throw ValidationException::withMessages(['reception' => 'La signature '.($qualite === 'asaco' ? 'd\'un élu de l\'ASACO' : 'd\'un responsable').' est déjà donnée : il manque '.$manque.'.']);
            }

            SignatureReception::create([
                'reception_id' => $reception->id,
                'user_id' => $user->id,
                'qualite' => $qualite,
                'observations' => $observations,
            ]);

            if ($this->manquantes($reception->fresh()) === []) {
                $this->entrerEnStock($reception);
                $reception->update(['statut' => 'validee']);
            }

            return $reception->fresh();
        });
    }

    /**
     * Signatures qui manquent encore, en clair (« un responsable », « un élu de l'ASACO »).
     *
     * @return list<string>
     */
    public function manquantes(Reception $reception): array
    {
        if ($reception->statut !== 'a_signer') {
            return [];
        }
        $qualites = $reception->signatures()->pluck('qualite');
        $exigence = $this->exigence();

        if ($exigence === 'deux') {
            return $qualites->count() >= 2 ? [] : ['un responsable'];
        }
        if ($exigence === 'commission') {
            return array_values(array_filter([
                $qualites->contains('responsable') ? null : 'un responsable',
                $qualites->contains('asaco') ? null : 'un élu de l\'ASACO',
            ]));
        }

        return [];
    }

    /** Entrée en stock de chaque ligne, dans son lot (quantité reçue × facteur de l'unité). */
    public function entrerEnStock(Reception $reception): void
    {
        $reception->load('lignes.unite', 'lignes.medicament');

        foreach ($reception->lignes as $ligne) {
            $facteur = ($ligne->unite && $ligne->unite->facteur > 0) ? (float) $ligne->unite->facteur : 1.0;
            $quantite = (int) round((float) $ligne->quantite_recue * $facteur);
            if ($quantite > 0) {
                $this->stock->entree(
                    $ligne->medicament,
                    $quantite,
                    $ligne->lot,
                    $ligne->date_peremption,
                    $ligne,
                    'Réception '.$reception->reference_reception
                );
            }
        }
    }
}
