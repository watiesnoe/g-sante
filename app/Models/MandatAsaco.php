<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Mandat d'un membre dans un organe de l'ASACO, avec sa fonction et ses dates. */
class MandatAsaco extends Model
{
    use AppartientEtablissement, Audite;

    protected $table = 'mandats_asaco';

    protected $fillable = ['etablissement_id', 'membre_asaco_id', 'organe', 'fonction', 'voix', 'date_debut', 'date_fin', 'clos_le', 'motif_cloture'];

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date', 'clos_le' => 'date'];

    public const ORGANES = [
        'assemblee_generale' => 'Assemblée générale',
        'conseil_administration' => 'Conseil d\'administration',
        'comite_gestion' => 'Comité de gestion',
        'comite_surveillance' => 'Comité de surveillance',
    ];

    public const FONCTIONS = [
        'president' => 'Président',
        'vice_president' => 'Vice-président',
        'secretaire_general' => 'Secrétaire général',
        'secretaire_adjoint' => 'Secrétaire adjoint',
        'tresorier' => 'Trésorier',
        'tresorier_adjoint' => 'Trésorier adjoint',
        'commissaire_aux_comptes' => 'Commissaire aux comptes',
        'secretaire_organisation' => 'Secrétaire à l\'organisation',
        'membre' => 'Membre',
    ];

    public const VOIX = ['deliberative' => 'Délibérative', 'consultative' => 'Consultative'];

    /** Fonctions qui donnent un compte de connexion, et le rôle attribué. Une seule personne à la fois par fonction. */
    public const FONCTIONS_AVEC_COMPTE = ['president' => 'president_asaco', 'tresorier' => 'tresorier_asaco'];

    public function membre()
    {
        return $this->belongsTo(MembreAsaco::class, 'membre_asaco_id');
    }

    /** En cours : commencé, pas clos, et fin prévue non dépassée. */
    public function scopeEnCours(Builder $query): Builder
    {
        $aujourdhui = today()->toDateString();

        return $query->whereNull('clos_le')->whereDate('date_debut', '<=', $aujourdhui)
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $aujourdhui));
    }

    public function enCours(): bool
    {
        return $this->clos_le === null && $this->date_debut->lte(today()) && ($this->date_fin === null || $this->date_fin->gte(today()));
    }
}
