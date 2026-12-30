<?php

use App\Models\CompteCaisse;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes de caisse paramétrables (module CSCOM, phase 3) : chaque nature de recette
 * ou de dépense est affectée à un compte (ex. « Prestations », « Médicaments »), et
 * chaque guichet n'encaisse que les comptes qui lui sont rattachés. Sans compte
 * paramétré, la caisse fonctionne comme avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes_caisse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->string('libelle', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['etablissement_id', 'libelle']);
        });

        Schema::create('affectations_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->string('nature', 30)->comment('Voir CompteCaisse::NATURES');
            $table->foreignId('compte_caisse_id')->constrained('comptes_caisse')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['etablissement_id', 'nature']);
        });

        Schema::create('compte_caisse_guichet', function (Blueprint $table) {
            $table->foreignId('guichet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_caisse_id')->constrained('comptes_caisse')->cascadeOnDelete();
            $table->primary(['guichet_id', 'compte_caisse_id']);
        });

        Schema::table('caisse_mouvements', function (Blueprint $table) {
            $table->foreignId('compte_caisse_id')->nullable()->after('caisse_session_id')
                ->constrained('comptes_caisse')->restrictOnDelete()
                ->comment('Compte auquel le mouvement est imputé, fixé à la création');
        });

        // CSCOM déjà créés : comptes « Prestations » et « Médicaments »
        foreach (DB::table('etablissements')->where('type', 'cscom')->pluck('id') as $id) {
            CompteCaisse::creerParDefaut((int) $id);
        }
    }

    public function down(): void
    {
        Schema::table('caisse_mouvements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compte_caisse_id');
        });
        Schema::dropIfExists('compte_caisse_guichet');
        Schema::dropIfExists('affectations_comptes');
        Schema::dropIfExists('comptes_caisse');
    }
};
