<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use Illuminate\Database\Eloquent\Model;

/** Compte bancaire sur lequel est déposé l'argent d'un compte de caisse. */
class CompteBancaire extends Model
{
    use AppartientEtablissement, Audite;

    protected $table = 'comptes_bancaires';

    protected $fillable = ['etablissement_id', 'compte_caisse_id', 'banque', 'numero', 'intitule', 'actif'];

    protected $casts = ['actif' => 'boolean'];

    public function compte()
    {
        return $this->belongsTo(CompteCaisse::class, 'compte_caisse_id');
    }

    public function depots()
    {
        return $this->hasMany(DepotBanque::class);
    }

    /** Total déposé (dépôts non annulés), confirmé ou non. */
    public function totalDepose(?string $statut = null): float
    {
        return round((float) $this->depots()->when($statut, fn ($q) => $q->where('statut', $statut), fn ($q) => $q->where('statut', '!=', 'annule'))->sum('montant'), 2);
    }

    public function libelleComplet(): string
    {
        return $this->banque.' n° '.$this->numero;
    }
}
