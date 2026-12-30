<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use Illuminate\Database\Eloquent\Model;

/** Membre de l'ASACO. Seuls le président et le trésorier en mandat ont un compte de connexion. */
class MembreAsaco extends Model
{
    use AppartientEtablissement, Audite;

    protected $table = 'membres_asaco';

    protected $fillable = ['etablissement_id', 'user_id', 'prenom', 'nom', 'telephone', 'village', 'profession'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function mandats()
    {
        return $this->hasMany(MandatAsaco::class);
    }

    public function mandatsEnCours()
    {
        return $this->mandats()->enCours();
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }
}
