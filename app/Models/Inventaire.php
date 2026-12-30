<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventaire extends Model
{
    use AppartientEtablissement;
    use Audite;
    use HasUuid, HasFactory;

    protected $fillable = [
        'uuid',
        'reference',
        'date_inventaire',
        'observations',
        'statut',
        'user_id',
        'valeur_ecart',
        'justification_ecarts',
        'valide_par',
        'valide_at',
    ];

    protected $casts = [
        'date_inventaire' => 'date',
        'valeur_ecart'    => 'float',
        'valide_at'       => 'datetime',
    ];

    public function validePar()
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lignes()
    {
        return $this->hasMany(InventaireLigne::class);
    }

    /**
     * Nombre de lignes avec écart
     */
    public function getNbEcartsAttribute(): int
    {
        return $this->lignes->where('ecart', '!=', 0)->count();
    }

    /**
     * Taux de conformité (% de lignes sans écart)
     */
    public function getTauxConformiteAttribute(): float
    {
        $total = $this->lignes->count();
        if ($total === 0) return 100;
        $conformes = $this->lignes->where('ecart', 0)->count();
        return round(($conformes / $total) * 100, 1);
    }

    /**
     * Générer une référence unique
     */
    public static function genererReference(): string
    {
        $annee = date('Y');
        $count = static::whereYear('created_at', $annee)->count() + 1;
        return 'INV-' . $annee . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
    }
}
