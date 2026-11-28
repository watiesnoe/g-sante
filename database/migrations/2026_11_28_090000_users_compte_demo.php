<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes de démonstration (créés par les seeders) : masqués de la gestion des
 * utilisateurs, pour que chaque propriétaire ne voie que le personnel qu'il a créé.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'compte_demo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('compte_demo')->default(false)->after('statut')
                    ->comment('Compte créé par un seeder de démonstration, masqué de la liste des utilisateurs');
            });
        }

        // Comptes des seeders de démonstration (repérés par leur domaine), hors propriétaires
        // et super-admins qui servent à se connecter pendant les tests
        $domaines = ['@exemple.com', '@example.com', '@cabinet-wassa.ml', '@hopital-nf.ml', '@clinique-amitie.ml', '@csref-fd.ml'];
        $reserves = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['admin', 'super_admin'])->where('model_has_roles.model_type', \App\Models\User::class)
            ->pluck('model_has_roles.model_id');
        DB::table('users')->where(fn($q) => collect($domaines)->each(fn($d) => $q->orWhere('email', 'like', '%' . $d)))
            ->whereNotIn('id', $reserves)->update(['compte_demo' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'compte_demo')) {
            Schema::table('users', fn(Blueprint $table) => $table->dropColumn('compte_demo'));
        }
    }
};
