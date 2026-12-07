<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Opt-out de mensagens automáticas (lembretes, confirmações antecipadas…).
        // Preenchido = o cliente não recebe nada que não seja resposta a ele ou
        // mensagem escrita pela equipe. Os dois campos "alteradas" guardam quem
        // mexeu por último e quando, inclusive na reativação.
        Schema::table('clientes', function (Blueprint $table): void {
            $table->timestamp('mensagens_automaticas_desativadas_em')->nullable();
            $table->timestamp('mensagens_automaticas_alteradas_em')->nullable();
            $table->string('mensagens_automaticas_alteradas_por', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table): void {
            $table->dropColumn([
                'mensagens_automaticas_desativadas_em',
                'mensagens_automaticas_alteradas_em',
                'mensagens_automaticas_alteradas_por',
            ]);
        });
    }
};
