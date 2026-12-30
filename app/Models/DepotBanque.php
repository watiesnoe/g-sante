<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use App\Traits\HasUuid;
use App\Traits\Inalterable;
use Illuminate\Database\Eloquent\Model;

/**
 * Dépôt en banque : sortie de caisse d'un compte vers son compte bancaire. Les montants
 * ne changent jamais ; seuls la confirmation et l'annulation sont renseignées ensuite.
 */
class DepotBanque extends Model
{
    use AppartientEtablissement, Audite, HasUuid, Inalterable;

    protected $table = 'depots_banque';

    protected array $champsModifiables = ['statut', 'confirme_par', 'confirme_at', 'reference_releve', 'annule_par', 'annule_at', 'motif_annulation'];

    public const STATUTS = ['depose' => 'À confirmer', 'confirme' => 'Confirmé par la banque', 'annule' => 'Annulé'];

    protected $fillable = [
        'etablissement_id', 'compte_caisse_id', 'compte_bancaire_id', 'montant', 'date_depot', 'numero_bordereau',
        'deposant', 'bordereau', 'statut', 'created_by', 'confirme_par', 'confirme_at', 'reference_releve',
        'annule_par', 'annule_at', 'motif_annulation',
    ];

    protected $casts = [
        'montant' => 'float',
        'date_depot' => 'date',
        'confirme_at' => 'datetime',
        'annule_at' => 'datetime',
    ];

    public function compte()
    {
        return $this->belongsTo(CompteCaisse::class, 'compte_caisse_id');
    }

    public function compteBancaire()
    {
        return $this->belongsTo(CompteBancaire::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmePar()
    {
        return $this->belongsTo(User::class, 'confirme_par');
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }
}
