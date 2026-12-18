<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Répartition des droits décidée après la recette du 17/12/2026 :
 * - le médecin prescrit mais ne crée plus de fiche médicament (stock.medicaments) ;
 * - le pharmacien voit la liste des patients, limitée à ceux qui ont une ordonnance
 *   en cours (le filtre est dans Patient::scopeVisiblesDansListe) ;
 * - pharmacien et laborantin consultent les gardes (pas l'emploi du temps des médecins).
 * Seuls les rôles standards sont touchés : un rôle personnalisé garde ses droits.
 */
return new class extends Migration
{
    private const RETIRER = ['medecin' => ['stock.medicaments']];

    private const AJOUTER = [
        'pharmacien' => ['patients.view', 'rh.gardes.view'],
        'laborantin' => ['rh.gardes.view'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        foreach (self::RETIRER as $role => $permissions) {
            DB::table('role_has_permissions')
                ->whereIn('role_id', DB::table('roles')->where('name', $role)->pluck('id'))
                ->whereIn('permission_id', DB::table('permissions')->whereIn('name', $permissions)->pluck('id'))
                ->delete();
        }

        foreach (self::AJOUTER as $role => $permissions) {
            foreach (DB::table('roles')->where('name', $role)->pluck('id') as $roleId) {
                foreach (DB::table('permissions')->whereIn('name', $permissions)->pluck('id') as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Pas de retour automatique : les droits se règlent volontairement depuis l'écran des rôles
    }
};
