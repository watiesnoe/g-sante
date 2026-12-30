<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Double validation des dépenses (module CSCOM, phase 3) : chaque accord ou rejet est
 * conservé avec la fonction de son auteur (président, trésorier). La dépense indique
 * le compte de caisse qui la paie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depenses', function (Blueprint $table) {
            $table->foreignId('compte_caisse_id')->nullable()->after('ligne_budgetaire_id')->constrained('comptes_caisse')->restrictOnDelete();
        });

        Schema::create('validations_depense', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depense_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('fonction', 30); // president, tresorier, responsable
            $table->string('decision', 10); // accord, rejet
            $table->text('motif')->nullable();
            $table->timestamps();
            $table->index(['depense_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('validations_depense');
        Schema::table('depenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compte_caisse_id');
        });
    }
};
