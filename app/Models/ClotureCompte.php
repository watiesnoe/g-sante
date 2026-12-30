<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use App\Traits\Inalterable;
use Illuminate\Database\Eloquent\Model;

/** Clôture mensuelle d'un compte de caisse : une fois passée, elle ne se modifie ni ne se supprime. */
class ClotureCompte extends Model
{
    use AppartientEtablissement, Audite, Inalterable;

    protected $table = 'clotures_comptes';

    protected $fillable = [
        'etablissement_id', 'compte_caisse_id', 'mois', 'solde_ouverture', 'total_entrees', 'total_sorties',
        'solde_cloture', 'solde_constate', 'ecart', 'justification_ecart', 'nombre_mouvements', 'cloture_par', 'cloture_at',
    ];

    protected $casts = [
        'mois' => 'date',
        'cloture_at' => 'datetime',
        'solde_ouverture' => 'float',
        'total_entrees' => 'float',
        'total_sorties' => 'float',
        'solde_cloture' => 'float',
        'solde_constate' => 'float',
        'ecart' => 'float',
    ];

    public function compte()
    {
        return $this->belongsTo(CompteCaisse::class, 'compte_caisse_id');
    }

    public function cloturePar()
    {
        return $this->belongsTo(User::class, 'cloture_par');
    }
}
