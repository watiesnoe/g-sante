<?php

namespace App\Services;

use App\Models\MandatAsaco;
use App\Models\MembreAsaco;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mandats de l'ASACO et comptes des élus (module CSCOM, phase 2). Le compte de
 * connexion du président et du trésorier suit leur mandat : le rôle est donné tant
 * que le mandat est en cours et retiré à sa fin (clôture ou date de fin dépassée).
 */
class AsacoService
{
    /** @param array{organe: string, fonction: string, voix?: string, date_debut: string, date_fin?: ?string} $donnees */
    public function ajouterMandat(MembreAsaco $membre, array $donnees): MandatAsaco
    {
        $debut = Carbon::parse($donnees['date_debut'])->startOfDay();
        $fin = empty($donnees['date_fin']) ? null : Carbon::parse($donnees['date_fin'])->startOfDay();
        if ($fin && $fin->lt($debut)) {
            $this->refuser('date_fin', 'La fin du mandat ne peut pas précéder son début.');
        }

        return DB::transaction(function () use ($membre, $donnees, $debut, $fin) {
            // Une seule personne à la fois comme président, et comme trésorier
            if (isset(MandatAsaco::FONCTIONS_AVEC_COMPTE[$donnees['fonction']])) {
                $conflit = MandatAsaco::with('membre')->where('fonction', $donnees['fonction'])->whereNull('clos_le')
                    ->whereDate('date_debut', '<=', ($fin ?? Carbon::create(9999))->toDateString())
                    ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $debut->toDateString()))
                    ->lockForUpdate()->first();
                if ($conflit) {
                    $this->refuser('fonction', MandatAsaco::FONCTIONS[$donnees['fonction']].' : '.$conflit->membre->nomComplet()
                        .' a déjà un mandat sur cette période. Clôturez-le d\'abord.');
                }
            }

            $mandat = $membre->mandats()->create([
                'organe' => $donnees['organe'],
                'fonction' => $donnees['fonction'],
                'voix' => $donnees['voix'] ?? 'deliberative',
                'date_debut' => $debut->toDateString(),
                'date_fin' => $fin?->toDateString(),
            ]);
            $this->synchroniserAcces($membre);

            return $mandat;
        });
    }

    public function cloreMandat(MandatAsaco $mandat, string $date, string $motif): MandatAsaco
    {
        $date = Carbon::parse($date)->startOfDay();
        if ($mandat->clos_le) {
            $this->refuser('clos_le', 'Ce mandat est déjà clos.');
        }
        if ($date->lt($mandat->date_debut) || $date->gt(today())) {
            $this->refuser('clos_le', 'La date de fin doit être comprise entre le début du mandat et aujourd\'hui.');
        }

        $mandat->update(['clos_le' => $date->toDateString(), 'motif_cloture' => $motif]);
        $this->synchroniserAcces($mandat->membre);

        return $mandat;
    }

    /**
     * Crée le compte de connexion d'un président ou d'un trésorier en mandat.
     *
     * @return array{0: User, 1: string} le compte et son mot de passe provisoire, à remettre à l'élu
     */
    public function creerCompte(MembreAsaco $membre, string $email): array
    {
        if ($membre->user_id) {
            $this->refuser('email', $membre->nomComplet().' a déjà un compte de connexion.');
        }
        if ($this->rolesDuMandat($membre) === []) {
            $this->refuser('email', 'Seuls le président et le trésorier en mandat ont un compte de connexion.');
        }
        if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
            $this->refuser('email', 'Cette adresse est déjà utilisée par un autre compte.');
        }

        $motDePasse = Str::password(10, symbols: false);

        return DB::transaction(function () use ($membre, $email, $motDePasse) {
            $user = User::create([
                'name' => $membre->nomComplet(),
                'prenom' => $membre->prenom,
                'nom' => $membre->nom,
                'email' => $email,
                'telephone' => $membre->telephone,
                'password' => Hash::make($motDePasse),
                'statut' => 'actif',
            ]);
            $user->forceFill(['doit_changer_mot_de_passe' => true])->save();
            $user->etablissements()->syncWithoutDetaching([$membre->etablissement_id]);
            $membre->update(['user_id' => $user->id]);
            $this->synchroniserAcces($membre);

            return [$user, $motDePasse];
        });
    }

    /**
     * Donne les rôles des mandats en cours et retire les autres. Sans mandat en cours
     * ni autre rôle, le compte est désactivé (il se réactive avec un nouveau mandat).
     */
    public function synchroniserAcces(MembreAsaco $membre): void
    {
        $user = $membre->user_id ? User::withoutGlobalScopes()->find($membre->user_id) : null;
        if (! $user) {
            return;
        }

        $voulus = $this->rolesDuMandat($membre);
        foreach (MandatAsaco::FONCTIONS_AVEC_COMPTE as $role) {
            if (in_array($role, $voulus) && ! $user->hasRole($role)) {
                $user->assignRole($role);
            } elseif (! in_array($role, $voulus) && $user->hasRole($role)) {
                $user->removeRole($role);
            }
        }

        if ($voulus !== [] && $user->statut !== 'actif') {
            $user->update(['statut' => 'actif']);
        } elseif ($voulus === [] && $user->roles()->count() === 0 && $user->statut === 'actif') {
            $user->update(['statut' => 'inactif']);
        }
    }

    /** Tâche quotidienne : retire l'accès des mandats arrivés à leur date de fin, dans tous les établissements. */
    public function synchroniserTout(): int
    {
        $n = 0;
        MembreAsaco::sansCloisonnement()->whereNotNull('user_id')->each(function (MembreAsaco $membre) use (&$n) {
            $this->synchroniserAcces($membre);
            $n++;
        });

        return $n;
    }

    /** @return list<string> */
    private function rolesDuMandat(MembreAsaco $membre): array
    {
        return MandatAsaco::sansCloisonnement()->enCours()->where('membre_asaco_id', $membre->id)
            ->whereIn('fonction', array_keys(MandatAsaco::FONCTIONS_AVEC_COMPTE))
            ->pluck('fonction')->map(fn ($f) => MandatAsaco::FONCTIONS_AVEC_COMPTE[$f])->unique()->values()->all();
    }

    private function refuser(string $champ, string $message): never
    {
        throw ValidationException::withMessages([$champ => $message]);
    }
}
