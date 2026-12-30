<?php

namespace App\Services;

use App\Models\CompteCaisse;
use App\Models\Depense;
use App\Models\ValidationDepense;
use App\Models\Etablissement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Circuit des dépenses (EF-12.01) : brouillon → soumise → validée → payée.
 * Au CSCOM (règle finance.double_validation), la validation exige deux accords.
 * Avec la séparation des tâches (section 5.1), celui qui crée une dépense ne la
 * valide pas. Le paiement est une sortie de la caisse de celui qui paie.
 */
class DepenseService
{
    /** Fonctions dont l'accord est exigé avec la double validation. */
    public const FONCTIONS_DOUBLE = ['president', 'tresorier'];

    public function __construct(private WorkflowService $workflow, private CaisseService $caisse) {}

    public function soumettre(Depense $depense): Depense
    {
        return $this->changer($depense, 'soumise');
    }

    /**
     * Accord sur une dépense soumise. Avec la double validation (règle du CSCOM), il faut
     * l'accord du président ET du trésorier de l'ASACO : le premier accord est enregistré,
     * la dépense ne passe « validée » qu'au second.
     */
    public function valider(Depense $depense): Depense
    {
        $this->exigerPermission('depenses.valider');
        $this->exigerAutreQueLAuteur($depense, 'valider');
        $this->workflow->exiger('depense', $depense->statut, 'validee', Depense::STATUTS);
        $fonction = $this->fonctionDuValidateur();

        return DB::transaction(function () use ($depense, $fonction) {
            $depense = Depense::whereKey($depense->id)->lockForUpdate()->firstOrFail();
            $this->workflow->exiger('depense', $depense->statut, 'validee', Depense::STATUTS);
            $accords = $depense->validations()->where('decision', 'accord')->get();

            if ($accords->contains('user_id', Auth::id())) {
                throw ValidationException::withMessages(['depense' => 'Vous avez déjà donné votre accord. '.$this->accordManquant($accords->pluck('fonction')->all())]);
            }
            if ($accords->contains('fonction', $fonction)) {
                throw ValidationException::withMessages(['depense' => 'L\'accord du '.ValidationDepense::FONCTIONS_COURTES[$fonction].' est déjà donné. '.$this->accordManquant($accords->pluck('fonction')->all())]);
            }

            // EF-12.03 : dépassement de la ligne budgétaire bloqué ou signalé selon le paramètre
            if ($depense->ligneBudgetaire) {
                $disponible = $depense->ligneBudgetaire->montant_prevu - $depense->ligneBudgetaire->engage($depense->id);
                if ($depense->montant > $disponible && Etablissement::courant()->parametre('finance.blocage_depassement')) {
                    throw ValidationException::withMessages(['montant' => 'Dépassement de la ligne budgétaire ' . $depense->ligneBudgetaire->code . ' : disponible ' . number_format($disponible, 0, ',', ' ') . ' F.']);
                }
            }

            $depense->validations()->create(['user_id' => Auth::id(), 'fonction' => $fonction, 'decision' => 'accord']);

            $donnes = array_merge($accords->pluck('fonction')->all(), [$fonction]);
            if ($this->doubleValidation() && array_diff(self::FONCTIONS_DOUBLE, $donnes)) {
                return $depense->load('validations'); // reste « à valider » : il manque un accord
            }

            return $this->changer($depense, 'validee', ['validee_par' => Auth::id(), 'validee_at' => now()]);
        });
    }

    public function rejeter(Depense $depense, string $motif): Depense
    {
        $this->exigerPermission('depenses.valider');
        if (trim($motif) === '') {
            throw ValidationException::withMessages(['motif' => 'Le motif du rejet est obligatoire.']);
        }
        $fonction = $this->fonctionDuValidateur();

        return DB::transaction(function () use ($depense, $motif, $fonction) {
            $depense = Depense::whereKey($depense->id)->lockForUpdate()->firstOrFail();
            $this->workflow->exiger('depense', $depense->statut, 'rejetee', Depense::STATUTS);
            $depense->validations()->create(['user_id' => Auth::id(), 'fonction' => $fonction, 'decision' => 'rejet', 'motif' => $motif]);

            return $this->changer($depense, 'rejetee', ['motif_rejet' => $motif, 'validee_par' => Auth::id(), 'validee_at' => now()]);
        });
    }

    /** Sortie de la caisse de celui qui paie, sur le compte payeur de la dépense. */
    public function payer(Depense $depense, string $mode = 'especes'): Depense
    {
        $this->exigerPermission('depenses.payer');

        return DB::transaction(function () use ($depense, $mode) {
            $this->workflow->exiger('depense', $depense->statut, 'payee', Depense::STATUTS);

            $compte = $depense->compte;
            if ($compte) {
                CompteCaisse::whereKey($compte->id)->lockForUpdate()->first();
                $disponible = $compte->solde();
                if ((float) $depense->montant > $disponible) {
                    throw ValidationException::withMessages(['montant' => 'Le compte « '.$compte->libelle.' » n\'a que '.number_format($disponible, 0, ',', ' ').' F CFA en caisse.']);
                }
            }
            $this->caisse->enregistrer((float) $depense->montant, 'Dépense ' . $depense->numero . ' : ' . $depense->objet, 'sortie', $depense, $mode, $compte);

            return $this->changer($depense, 'payee', ['payee_par' => Auth::id(), 'payee_at' => now(), 'mode_paiement' => $mode]);
        });
    }

    public function doubleValidation(): bool
    {
        return (bool) Etablissement::courant()->parametre('finance.double_validation');
    }

    /** Message « il manque l'accord du … » d'après les accords déjà donnés. */
    public function accordManquant(array $donnes): string
    {
        $manquants = array_diff(self::FONCTIONS_DOUBLE, $donnes);

        return $manquants ? 'Il manque l\'accord du '.ValidationDepense::FONCTIONS_COURTES[reset($manquants)].'.' : '';
    }

    /** Fonction de l'utilisateur connecté dans le circuit : président, trésorier, ou simple responsable. */
    private function fonctionDuValidateur(): string
    {
        if (! $this->doubleValidation()) {
            return 'responsable';
        }
        $user = Auth::user();
        foreach (['president' => 'president_asaco', 'tresorier' => 'tresorier_asaco'] as $fonction => $role) {
            if ($user->hasRole($role)) {
                return $fonction;
            }
        }

        throw new AuthorizationException('Double validation : seuls le président et le trésorier de l\'ASACO, en mandat, valident ou rejettent une dépense.');
    }

    private function exigerAutreQueLAuteur(Depense $depense, string $verbe): void
    {
        if ($depense->created_by === Auth::id() && Etablissement::courant()->parametre('securite.separation_taches')) {
            throw new AuthorizationException("Séparation des tâches : un autre responsable doit {$verbe} cette dépense.");
        }
    }

    public function annuler(Depense $depense): Depense
    {
        return $this->changer($depense, 'annulee');
    }

    private function changer(Depense $depense, string $vers, array $champs = []): Depense
    {
        $this->workflow->exiger('depense', $depense->statut, $vers, Depense::STATUTS);
        $depense->update(array_merge($champs, ['statut' => $vers]));

        return $depense;
    }

    private function exigerPermission(string $permission): void
    {
        if (!Auth::user()->can($permission)) {
            throw new AuthorizationException('Vous n\'avez pas la permission nécessaire pour cette étape de la dépense.');
        }
    }
}
