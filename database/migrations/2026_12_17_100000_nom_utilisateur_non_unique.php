<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recette du 17/12/2026 : deux agents homonymes (deux « Amadou Traoré ») ne pouvaient pas
 * avoir chacun un compte. Le nom affiché (prénom + nom) était unique et la création du
 * second compte échouait en erreur 500. La connexion se fait par e-mail, qui reste unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->unique('name');
        });
    }
};
