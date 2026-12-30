<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;use App\Traits\HasUuid;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reception extends Model
{
    use AppartientEtablissement;
    use Audite;
    use HasUuid;
    use HasFactory;

    protected $fillable = [
        'commande_id',
        'fournisseur_id',
        'date_reception',
        'reference_reception',
        'observations',
        'user_id',
        'statut',
        'motif_annulation',
        'annule_par',
        'annule_at',
    ];

    protected $casts = [
        'date_reception' => 'date',
    ];

    // Relations
    public function lignes()
    {
        return $this->hasMany(ReceptionLigne::class);
    }

    public function commande()
    {
        return $this->belongsTo(Commande::class);
    }

    public function fournisseur()
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Accesseurs
    public function getTotalQuantiteAttribute()
    {
        return $this->lignes->sum('quantite_recue');
    }

    public const STATUTS = [
        'a_signer' => 'En attente des signatures',
        'validee'  => 'Entrée en stock',
        'annulee'  => 'Annulée',
    ];

    public function signatures()
    {
        return $this->hasMany(SignatureReception::class)->oldest('id');
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }
}
