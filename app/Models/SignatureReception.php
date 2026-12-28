<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use App\Traits\Inalterable;
use Illuminate\Database\Eloquent\Model;

/** Signature d'un membre de la commission sur une réception de médicaments. Ne se modifie pas. */
class SignatureReception extends Model
{
    use AppartientEtablissement, Audite, Inalterable;

    protected $table = 'signatures_reception';

    protected $fillable = ['etablissement_id', 'reception_id', 'user_id', 'qualite', 'observations'];

    public const QUALITES = [
        'receptionnaire' => 'Réceptionnaire',
        'responsable' => 'Responsable',
        'asaco' => 'Élu de l\'ASACO',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reception()
    {
        return $this->belongsTo(Reception::class);
    }
}
