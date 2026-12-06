<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sécurité (audit du 06/12/2026) : assurances, maladies, symptômes, diagnostics,
 * examens et familles de médicaments sont des tables communes à tous les
 * établissements. Leurs droits de gestion rejoignent User::PERMISSIONS_PLATEFORME :
 * ils sont retirés de tous les rôles et comptes, sauf du super-admin.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['parametres.assurances', 'parametres.maladies', 'parametres.symptomes', 'parametres.examens_config', 'stock.familles'];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');
        $rolesHorsPlateforme = DB::table('roles')->where('name', '!=', 'super_admin')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->whereIn('role_id', $rolesHorsPlateforme)->delete();

        $superAdmins = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'super_admin')->pluck('model_id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->whereNotIn('model_id', $superAdmins)->delete();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Pas de retour automatique : redonner ces droits se fait volontairement depuis l'écran des rôles
    }
};
