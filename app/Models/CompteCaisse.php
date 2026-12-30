<?php

namespace App\Models;

use App\Traits\AppartientEtablissement;
use App\Traits\Audite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Compte de caisse (ex. « Prestations », « Médicaments ») : chaque nature de recette
 * ou de dépense y est affectée, et chaque guichet n'encaisse que ses comptes.
 * Au CSCOM, l'argent des médicaments ne se mélange pas à celui des prestations.
 */
class CompteCaisse extends Model
{
    use AppartientEtablissement, Audite;

    protected $table = 'comptes_caisse';

    protected $fillable = ['etablissement_id', 'libelle', 'actif'];

    protected $casts = ['actif' => 'boolean'];

    /** Natures d'opérations de caisse, à affecter chacune à un compte. */
    public const NATURES = [
        'prestations' => 'Consultations et actes (tickets)',
        'examens' => 'Examens de laboratoire',
        'hospitalisation' => 'Hospitalisation et mise en observation',
        'medicaments' => 'Médicaments délivrés (ordonnances)',
        'achats' => 'Paiement des fournisseurs de médicaments',
        'depenses' => 'Dépenses',
        'autres' => 'Autres mouvements',
    ];

    /** Comptes créés pour un nouveau CSCOM : nature => libellé du compte. */
    public const PAR_DEFAUT_CSCOM = [
        'prestations' => 'Prestations', 'examens' => 'Prestations', 'hospitalisation' => 'Prestations',
        'depenses' => 'Prestations', 'autres' => 'Prestations',
        'medicaments' => 'Médicaments', 'achats' => 'Médicaments',
    ];

    public function guichets()
    {
        return $this->belongsToMany(Guichet::class, 'compte_caisse_guichet');
    }

    public function comptesBancaires()
    {
        return $this->hasMany(CompteBancaire::class);
    }

    public function mouvements()
    {
        return $this->hasMany(CaisseMouvement::class);
    }

    /** Solde du compte : entrées moins sorties, annulations comprises (elles passent par une écriture inverse). */
    public function solde(): float
    {
        $totaux = $this->mouvements()->selectRaw("SUM(CASE WHEN type = 'entree' THEN montant ELSE -montant END) AS solde")->value('solde');

        return round((float) $totaux, 2);
    }

    /** Nature d'une opération encaissée, d'après l'objet qui l'a provoquée. */
    public static function natureDe(?Model $reference): string
    {
        return match (true) {
            $reference instanceof Ticket => 'prestations',
            $reference instanceof Ordonnance => 'medicaments',
            $reference instanceof Hospitalisation => 'hospitalisation',
            $reference instanceof Paiement => $reference->hospitalisation_id ? 'hospitalisation' : 'examens',
            $reference instanceof PaiementCommande => 'achats',
            $reference instanceof Depense => 'depenses',
            default => 'autres',
        };
    }

    /** Compte affecté à cette nature dans l'établissement courant, ou null si rien n'est paramétré. */
    public static function pourNature(string $nature): ?self
    {
        $id = DB::table('affectations_comptes')->where('etablissement_id', Etablissement::courantId())->where('nature', $nature)->value('compte_caisse_id');

        return $id ? static::find($id) : null;
    }

    /** Crée les comptes et affectations par défaut d'un CSCOM (sans rien écraser). */
    public static function creerParDefaut(int $etablissementId): void
    {
        $comptes = [];
        foreach (array_unique(self::PAR_DEFAUT_CSCOM) as $libelle) {
            $comptes[$libelle] = static::sansCloisonnement()->firstOrCreate(['etablissement_id' => $etablissementId, 'libelle' => $libelle], ['actif' => true])->id;
        }
        foreach (self::PAR_DEFAUT_CSCOM as $nature => $libelle) {
            DB::table('affectations_comptes')->insertOrIgnore([
                'etablissement_id' => $etablissementId, 'nature' => $nature, 'compte_caisse_id' => $comptes[$libelle],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
