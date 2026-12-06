<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sécurité (audit du 06/12/2026) : supprimer un compte du personnel ou un patient
 * effaçait en cascade, directement dans la base, ses consultations, ordonnances,
 * hospitalisations, examens, rendez-vous, tickets et mouvements de caisse — en
 * contournant la protection Inalterable des modèles.
 *
 * Les clés étrangères vers les comptes, les patients et les consultations passent
 * en RESTRICT : la base refuse désormais toute suppression qui laisserait des
 * dossiers orphelins. Un compte se désactive, il ne se supprime plus s'il a une
 * activité enregistrée.
 */
return new class extends Migration
{
    /** table => [colonne => table référencée] */
    private const CLES = [
        'consultations'         => ['medecin_id' => 'users', 'patient_id' => 'patients'],
        'rendezvous'            => ['medecin_id' => 'users', 'patient_id' => 'patients', 'consultation_id' => 'consultations'],
        'tickets'               => ['user_id' => 'users', 'patient_id' => 'patients'],
        'transferts'            => ['user_id' => 'users', 'patient_id' => 'patients'],
        // caisse_sessions et caisse_mouvements sont déjà en RESTRICT (2026_10_14_171000)
        'inventaires'           => ['user_id' => 'users'],
        'grossesses'            => ['patient_id' => 'patients'],
        'ordonnances'           => ['consultation_id' => 'consultations'],
        'prescriptions_examens' => ['consultation_id' => 'consultations'],
        'certificats'           => ['consultation_id' => 'consultations'],
        'hospitalisations'      => ['consultation_id' => 'consultations'],
        'suivi_traitements'     => ['consultation_id' => 'consultations'],
    ];

    public function up(): void
    {
        $this->appliquer(fn(Blueprint $table, string $colonne, string $reference) => $table->foreign($colonne)->references('id')->on($reference)->restrictOnDelete());
    }

    public function down(): void
    {
        $this->appliquer(fn(Blueprint $table, string $colonne, string $reference) => $table->foreign($colonne)->references('id')->on($reference)->cascadeOnDelete());
    }

    private function appliquer(callable $nouvelleCle): void
    {
        foreach (self::CLES as $nomTable => $colonnes) {
            if (!Schema::hasTable($nomTable)) {
                continue;
            }
            foreach ($colonnes as $colonne => $reference) {
                if (!Schema::hasColumn($nomTable, $colonne)) {
                    continue;
                }
                Schema::table($nomTable, function (Blueprint $table) use ($colonne, $reference, $nouvelleCle) {
                    $table->dropForeign([$colonne]);
                    $nouvelleCle($table, $colonne, $reference);
                });
            }
        }
    }
};
