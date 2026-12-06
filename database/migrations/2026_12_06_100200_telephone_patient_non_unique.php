<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit du 06/12/2026 : deux membres d'une même famille partagent souvent un numéro.
 * L'unicité du téléphone par établissement empêchait de les enregistrer et poussait à
 * saisir de faux numéros. Les doublons restent signalés par nom et prénom (EF-02.02).
 */
return new class extends Migration
{
    public function up(): void
    {
        // L'index simple d'abord : la clé étrangère etablissement_id doit toujours avoir un index
        Schema::table('patients', fn(Blueprint $table) => $table->index(['etablissement_id', 'telephone'], 'patients_etablissement_telephone_index'));
        Schema::table('patients', fn(Blueprint $table) => $table->dropUnique(['etablissement_id', 'telephone']));
    }

    public function down(): void
    {
        Schema::table('patients', fn(Blueprint $table) => $table->unique(['etablissement_id', 'telephone']));
        Schema::table('patients', fn(Blueprint $table) => $table->dropIndex('patients_etablissement_telephone_index'));
    }
};
