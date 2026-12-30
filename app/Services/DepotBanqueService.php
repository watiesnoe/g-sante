<?php

namespace App\Services;

use App\Models\CompteBancaire;
use App\Models\CompteCaisse;
use App\Models\DepotBanque;
use App\Models\Etablissement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dépôts en banque (module CSCOM, phase 3). Le dépôt sort l'argent de la caisse du
 * compte (écriture de sortie au livre de caisse) ; un second responsable le confirme
 * quand la banque l'a crédité. Un dépôt non confirmé peut être annulé : l'argent
 * revient en caisse par l'écriture inverse.
 */
class DepotBanqueService
{
    public function __construct(private CaisseService $caisse) {}

    /** @param array{montant: float, date_depot: string, numero_bordereau: string, deposant: string, bordereau?: ?string} $donnees */
    public function deposer(CompteBancaire $compteBancaire, array $donnees): DepotBanque
    {
        $compte = $compteBancaire->compte;
        if (! $compteBancaire->actif) {
            $this->refuser('montant', "Le compte bancaire {$compteBancaire->libelleComplet()} est désactivé.");
        }

        return DB::transaction(function () use ($compteBancaire, $compte, $donnees) {
            // Verrou sur le compte : deux dépôts simultanés ne peuvent pas dépasser l'argent en caisse
            CompteCaisse::whereKey($compte->id)->lockForUpdate()->first();
            $disponible = $compte->solde();
            if ($donnees['montant'] > $disponible) {
                $this->refuser('montant', "Le compte « {$compte->libelle} » n'a que ".number_format($disponible, 0, ',', ' ').' F CFA en caisse.');
            }

            $depot = DepotBanque::create([
                'compte_caisse_id' => $compte->id,
                'compte_bancaire_id' => $compteBancaire->id,
                'montant' => $donnees['montant'],
                'date_depot' => $donnees['date_depot'],
                'numero_bordereau' => $donnees['numero_bordereau'],
                'deposant' => $donnees['deposant'],
                'bordereau' => $donnees['bordereau'] ?? null,
                'statut' => 'depose',
                'created_by' => Auth::id(),
            ]);

            $this->caisse->enregistrer(
                $depot->montant,
                "Dépôt en banque — {$compteBancaire->libelleComplet()}, bordereau n° {$depot->numero_bordereau}",
                'sortie', $depot, 'especes', $compte
            );

            return $depot;
        });
    }

    /** La banque a crédité le dépôt (bordereau visé ou relevé) : confirmation par un autre responsable. */
    public function confirmer(DepotBanque $depot, ?string $referenceReleve): DepotBanque
    {
        if ($depot->created_by === Auth::id() && Etablissement::courant()->parametre('securite.separation_taches')) {
            throw new AuthorizationException('Séparation des tâches : un autre responsable doit confirmer ce dépôt.');
        }
        if ($depot->statut !== 'depose') {
            $this->refuser('depot', 'Ce dépôt est déjà '.($depot->statut === 'confirme' ? 'confirmé' : 'annulé').'.');
        }

        $depot->update(['statut' => 'confirme', 'confirme_par' => Auth::id(), 'confirme_at' => now(), 'reference_releve' => $referenceReleve]);

        return $depot;
    }

    /** Dépôt non fait ou erroné : l'argent revient en caisse (écriture inverse dans la session de celui qui annule). */
    public function annuler(DepotBanque $depot, string $motif): DepotBanque
    {
        if (trim($motif) === '') {
            $this->refuser('motif', 'Le motif de l\'annulation est obligatoire.');
        }
        if ($depot->statut !== 'depose') {
            $this->refuser('depot', $depot->statut === 'confirme' ? 'Un dépôt confirmé par la banque ne s\'annule pas.' : 'Ce dépôt est déjà annulé.');
        }

        return DB::transaction(function () use ($depot, $motif) {
            $this->caisse->annulerReference($depot, $motif);
            $depot->update(['statut' => 'annule', 'annule_par' => Auth::id(), 'annule_at' => now(), 'motif_annulation' => $motif]);

            return $depot;
        });
    }

    private function refuser(string $champ, string $message): never
    {
        throw ValidationException::withMessages([$champ => $message]);
    }
}
