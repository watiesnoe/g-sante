<?php

namespace App\Validation;

use App\Models\Etablissement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Règle de validation « existe:table,colonne » (audit sécurité du 06/12/2026).
 *
 * Remplace « exists:table,colonne », qui cherche dans toute la base : avec un
 * identifiant deviné, on pouvait rattacher une consultation, un ticket ou un lit
 * à un patient, une salle ou un médicament d'un autre établissement.
 *
 * - table qui a une colonne etablissement_id : la ligne doit appartenir à
 *   l'établissement courant ;
 * - table users : le compte doit être affecté à l'établissement courant ;
 * - autre table (référentiel commun) : même comportement que « exists ».
 */
class ExisteDansEtablissement
{
    /** @var array<string, bool> colonne etablissement_id présente, par table */
    private static array $cloisonnees = [];

    public static function valider(string $attribut, mixed $valeur, array $parametres): bool
    {
        $table = $parametres[0] ?? null;
        $colonne = $parametres[1] ?? 'id';
        if (!$table || $valeur === null || $valeur === '') {
            return false;
        }

        $valeurs = array_values(array_unique(array_map('strval', (array) $valeur)));
        $requete = DB::table($table)->whereIn($table . '.' . $colonne, $valeurs);

        $etablissementId = Etablissement::courantId();
        if ($table === 'users') {
            $requete->whereExists(fn($q) => $q->select(DB::raw(1))->from('etablissement_user')
                ->whereColumn('etablissement_user.user_id', 'users.id')
                ->where('etablissement_user.etablissement_id', $etablissementId));
        } elseif (self::estCloisonnee($table)) {
            $requete->where($table . '.etablissement_id', $etablissementId);
        }

        return $requete->distinct()->count($table . '.' . $colonne) === count($valeurs);
    }

    public static function message(): string
    {
        return 'La valeur sélectionnée pour :attribute est introuvable dans cet établissement.';
    }

    private static function estCloisonnee(string $table): bool
    {
        return self::$cloisonnees[$table] ??= Schema::hasColumn($table, 'etablissement_id');
    }
}
