<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module CSCOM, phase 2 : le centre de santé communautaire devient un type
 * d'établissement, avec son aire de santé (une seule par CSCOM). La région et le
 * district sanitaire restent sur la fiche de l'établissement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->enum('type', ['cabinet', 'clinique', 'csref', 'hopital', 'cscom'])->default('clinique')->change();
        });

        if (! Schema::hasTable('aires_sante')) {
            Schema::create('aires_sante', function (Blueprint $table) {
                $table->id();
                $table->foreignId('etablissement_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('commune')->nullable();
                $table->unsignedInteger('population')->nullable()->comment('Population de l\'aire de santé');
                $table->unsignedSmallInteger('annee_population')->nullable()->comment('Année de référence de la population');
                $table->text('villages')->nullable()->comment('Villages et quartiers couverts, un par ligne');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('aires_sante');
        // Le type ne revient en arrière que si aucun CSCOM n'existe plus
        if (! DB::table('etablissements')->where('type', 'cscom')->exists()) {
            Schema::table('etablissements', function (Blueprint $table) {
                $table->enum('type', ['cabinet', 'clinique', 'csref', 'hopital'])->default('clinique')->change();
            });
        }
    }
};
