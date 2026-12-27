<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use App\Traits\Inalterable;
use Illuminate\Database\Eloquent\Model;

/** Accord ou rejet d'une dépense, avec la fonction de celui qui l'a donné. Ne se modifie pas. */
class ValidationDepense extends Model
{
    use AppartientEtablissement, Audite, Inalterable;

    protected $table = 'validations_depense';

    protected $fillable = ['etablissement_id', 'depense_id', 'user_id', 'fonction', 'decision', 'motif'];

    public const FONCTIONS = ['president' => 'Président de l\'ASACO', 'tresorier' => 'Trésorier de l\'ASACO', 'responsable' => 'Responsable'];

    /** Pour les phrases « l'accord du trésorier ». */
    public const FONCTIONS_COURTES = ['president' => 'président', 'tresorier' => 'trésorier', 'responsable' => 'responsable'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
