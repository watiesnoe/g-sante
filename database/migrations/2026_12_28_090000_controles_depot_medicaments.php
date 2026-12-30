<?php

use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Contrôles du dépôt de médicaments (module CSCOM, phase 4) :
 * - une réception peut attendre les signatures de la commission avant d'entrer en stock ;
 * - l'écart d'un inventaire est validé par une deuxième personne, avec une justification.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'stock.signer_reception' => 'Signer une réception de médicaments (commission de réception)',
        'stock.valider_inventaire' => 'Valider l\'écart d\'un inventaire compté par un autre',
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE receptions MODIFY statut ENUM('a_signer','validee','annulee') NOT NULL DEFAULT 'validee'");

        Schema::create('signatures_reception', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reception_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('qualite', 20); // receptionnaire, responsable, asaco
            $table->text('observations')->nullable();
            $table->timestamps();
            $table->unique(['reception_id', 'user_id']);
        });

        Schema::table('inventaires', function (Blueprint $table) {
            $table->decimal('valeur_ecart', 14, 2)->nullable()->after('statut');
            $table->text('justification_ecarts')->nullable()->after('valeur_ecart');
            $table->foreignId('valide_par')->nullable()->after('justification_ecarts')->constrained('users')->restrictOnDelete();
            $table->timestamp('valide_at')->nullable()->after('valide_par');
        });

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        foreach (self::PERMISSIONS as $nom => $libelle) {
            DB::table('permissions')->insertOrIgnore(['name' => $nom, 'guard_name' => 'web', 'module' => 'stock', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('roles')->where('name', 'admin')->pluck('id') as $roleId) {
            foreach (DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id') as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
        PermissionRoleSeeder::rolesAsaco();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('inventaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('valide_par');
            $table->dropColumn(['valeur_ecart', 'justification_ecarts', 'valide_at']);
        });
        Schema::dropIfExists('signatures_reception');
        DB::statement("UPDATE receptions SET statut = 'annulee' WHERE statut = 'a_signer'");
        DB::statement("ALTER TABLE receptions MODIFY statut ENUM('validee','annulee') NOT NULL DEFAULT 'validee'");
    }
};
