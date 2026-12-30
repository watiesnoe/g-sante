<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dépôts en banque (module CSCOM, phase 3) : l'argent d'un compte de caisse est versé
 * sur un compte bancaire rattaché à ce compte. Le dépôt est une sortie du livre de
 * caisse ; un second responsable le confirme sur le bordereau visé ou le relevé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes_bancaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_caisse_id')->constrained('comptes_caisse')->restrictOnDelete();
            $table->string('banque', 100);
            $table->string('numero', 50);
            $table->string('intitule', 150)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['etablissement_id', 'banque', 'numero']);
        });

        Schema::create('depots_banque', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_caisse_id')->constrained('comptes_caisse')->restrictOnDelete();
            $table->foreignId('compte_bancaire_id')->constrained('comptes_bancaires')->restrictOnDelete();
            $table->decimal('montant', 15, 2);
            $table->date('date_depot');
            $table->string('numero_bordereau', 50);
            $table->string('deposant', 150);
            $table->string('bordereau')->nullable(); // scan du bordereau
            $table->string('statut', 20)->default('depose'); // depose, confirme, annule
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('confirme_par')->nullable()->constrained('users');
            $table->timestamp('confirme_at')->nullable();
            $table->string('reference_releve', 100)->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users');
            $table->timestamp('annule_at')->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depots_banque');
        Schema::dropIfExists('comptes_bancaires');
    }
};
