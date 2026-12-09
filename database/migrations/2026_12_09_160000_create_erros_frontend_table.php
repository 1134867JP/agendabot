<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Erros de JavaScript vindos do navegador, agrupados: o mesmo erro (mesma
 * mensagem e mesmo ponto do código) vira uma linha com contador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erros_frontend', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('origem', 20); // react | janela | promessa
            $table->string('mensagem', 500);
            $table->text('stack')->nullable();
            $table->text('componente_stack')->nullable();
            $table->string('url', 300)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('ocorrencias')->default(1);
            $table->timestamp('primeira_em');
            $table->timestamp('ultima_em')->index();
            $table->timestamp('resolvido_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erros_frontend');
    }
};
