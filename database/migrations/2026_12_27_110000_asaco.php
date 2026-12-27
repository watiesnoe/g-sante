<?php

use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * ASACO (module CSCOM, phase 2) : l'association de santé communautaire qui gère le
 * CSCOM, ses membres et leurs mandats dans les organes. Seuls le président et le
 * trésorier en mandat ont un compte de connexion ; il suit la durée du mandat.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'asaco.view' => 'Consulter l\'ASACO, ses organes et ses mandats',
        'asaco.gerer' => 'Gérer l\'ASACO : membres, mandats et comptes des élus',
        'caisse.livre' => 'Consulter le livre de caisse et les dépôts en banque',
    ];

    public function up(): void
    {
        Schema::create('asacos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('nom', 150);
            $table->string('sigle', 30)->nullable();
            $table->string('numero_recepisse', 50)->nullable();
            $table->date('date_recepisse')->nullable();
            $table->date('date_assemblee_constitutive')->nullable();
            $table->string('siege', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('membres_asaco', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('prenom', 100);
            $table->string('nom', 100);
            $table->string('telephone', 30)->nullable();
            $table->string('village', 100)->nullable();
            $table->string('profession', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('mandats_asaco', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membre_asaco_id')->constrained('membres_asaco')->cascadeOnDelete();
            $table->string('organe', 40);
            $table->string('fonction', 40);
            $table->string('voix', 20)->default('deliberative');
            $table->date('date_debut');
            $table->date('date_fin')->nullable(); // fin prévue par les statuts
            $table->date('clos_le')->nullable(); // fin effective (démission, remplacement…)
            $table->string('motif_cloture', 255)->nullable();
            $table->timestamps();
            $table->index(['etablissement_id', 'fonction']);
        });

        // Module ASACO coché et fiche créée pour les CSCOM existants
        foreach (DB::table('etablissements')->where('type', 'cscom')->get(['id', 'nom', 'modules']) as $e) {
            DB::table('asacos')->insertOrIgnore(['etablissement_id' => $e->id, 'nom' => 'ASACO de '.$e->nom, 'created_at' => now(), 'updated_at' => now()]);
            $modules = json_decode($e->modules ?? '[]', true) ?: [];
            if (! in_array('asaco', $modules)) {
                $modules[] = 'asaco';
                DB::table('etablissements')->where('id', $e->id)->update(['modules' => json_encode($modules)]);
            }
        }

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        // Mêmes droits que dans PermissionRoleSeeder, pour les bases déjà installées
        foreach (self::PERMISSIONS as $nom => $libelle) {
            DB::table('permissions')->insertOrIgnore(['name' => $nom, 'guard_name' => 'web', 'module' => explode('.', $nom)[0], 'created_at' => now(), 'updated_at' => now()]);
        }
        PermissionRoleSeeder::rolesAsaco();
        foreach (DB::table('roles')->where('name', 'admin')->pluck('id') as $roleId) {
            foreach (DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id') as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('mandats_asaco');
        Schema::dropIfExists('membres_asaco');
        Schema::dropIfExists('asacos');
    }
};
