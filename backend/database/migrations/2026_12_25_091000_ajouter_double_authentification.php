<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Double authentification par application (TOTP) et codes de secours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable();       // chiffré (APP_KEY)
            $table->text('mfa_codes')->nullable();        // codes de secours hachés, chiffrés
            $table->timestamp('mfa_active_le')->nullable();
            $table->unsignedBigInteger('mfa_dernier_pas')->nullable(); // un code ne sert qu'une fois
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['mfa_secret', 'mfa_codes', 'mfa_active_le', 'mfa_dernier_pas']));
    }
};
