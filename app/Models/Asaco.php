<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use Illuminate\Database\Eloquent\Model;

/** Association de santé communautaire qui gère le CSCOM (une par établissement). */
class Asaco extends Model
{
    use AppartientEtablissement, Audite;

    protected $fillable = ['etablissement_id', 'nom', 'sigle', 'numero_recepisse', 'date_recepisse', 'date_assemblee_constitutive', 'siege'];

    protected $casts = ['date_recepisse' => 'date', 'date_assemblee_constitutive' => 'date'];
}
