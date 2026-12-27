<?php

namespace App\Models;

use App\Traits\Audite;
use Illuminate\Database\Eloquent\Model;

/** Aire de santé couverte par un CSCOM : sert au microplan et aux indicateurs (taux de couverture). */
class AireSante extends Model
{
    use Audite;

    protected $table = 'aires_sante';

    protected $fillable = ['etablissement_id', 'commune', 'population', 'annee_population', 'villages'];

    protected $casts = ['population' => 'integer', 'annee_population' => 'integer'];

    public function etablissement()
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return list<string> */
    public function listeVillages(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->villages))));
    }
}
