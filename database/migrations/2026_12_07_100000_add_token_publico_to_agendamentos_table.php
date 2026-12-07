<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link que o cliente recebe para cancelar ou remarcar pela página pública.
        // Guarda só o SHA-256 do token: quem lê o banco não consegue montar o link.
        Schema::table('agendamentos', function (Blueprint $table): void {
            $table->string('token_publico_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table): void {
            $table->dropUnique(['token_publico_hash']);
            $table->dropColumn('token_publico_hash');
        });
    }
};
