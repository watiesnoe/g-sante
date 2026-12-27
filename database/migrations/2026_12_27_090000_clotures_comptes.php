<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clôture mensuelle d'un compte de caisse (module CSCOM, phase 3) : le livre du mois
 * est arrêté (solde d'ouverture, entrées, sorties, solde de clôture, solde constaté)
 * et le mois est verrouillé. Les mois se clôturent dans l'ordre, sans en sauter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clotures_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_caisse_id')->constrained('comptes_caisse')->restrictOnDelete();
            $table->date('mois'); // premier jour du mois clôturé
            $table->decimal('solde_ouverture', 15, 2);
            $table->decimal('total_entrees', 15, 2);
            $table->decimal('total_sorties', 15, 2);
            $table->decimal('solde_cloture', 15, 2);
            $table->decimal('solde_constate', 15, 2);
            $table->decimal('ecart', 15, 2);
            $table->text('justification_ecart')->nullable();
            $table->unsignedInteger('nombre_mouvements');
            $table->foreignId('cloture_par')->constrained('users');
            $table->timestamp('cloture_at');
            $table->timestamps();
            $table->unique(['compte_caisse_id', 'mois']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clotures_comptes');
    }
};
