<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A tabela `waitlist_entries` (cadastro simples, sem uso) vira a lista de
 * espera de verdade: período desejado, agendamento resultante e as ofertas
 * enviadas por WhatsApp quando um horário é cancelado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('waitlist_entries', 'lista_espera');

        Schema::table('lista_espera', function (Blueprint $table) {
            $table->renameColumn('data_preferida', 'data_inicial');
        });

        Schema::table('lista_espera', function (Blueprint $table) {
            $table->date('data_final')->nullable()->after('data_inicial');
            $table->foreignId('agendamento_id')->nullable()->after('status')->constrained('agendamentos')->nullOnDelete();
        });

        // Quem pediu "um dia" continua querendo só aquele dia.
        DB::statement('UPDATE lista_espera SET data_final = data_inicial WHERE data_inicial IS NOT NULL');

        Schema::create('lista_espera_ofertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lista_espera_id')->constrained('lista_espera')->cascadeOnDelete();
            $table->foreignId('agendamento_cancelado_id')->nullable()->constrained('agendamentos')->nullOnDelete();
            $table->foreignId('profissional_id')->constrained('profissionais')->cascadeOnDelete();
            // Horário de parede do estabelecimento (mesma convenção de agendamentos.data_hora).
            $table->timestamp('vaga_inicio');
            $table->unsignedSmallInteger('vaga_duracao_minutos');
            $table->string('status', 20)->default('pendente'); // pendente|aceita|recusada|expirada|perdida|sem_envio
            $table->timestamp('enviada_em')->nullable();
            $table->timestamp('expira_em')->nullable();
            $table->timestamp('respondida_em')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'expira_em']);
            $table->index(['tenant_id', 'profissional_id', 'vaga_inicio']);
            $table->index('lista_espera_id');
        });

        // No máximo uma oferta ativa por vaga, garantido pelo banco.
        DB::statement("CREATE UNIQUE INDEX lista_espera_ofertas_uma_ativa_por_vaga ON lista_espera_ofertas (tenant_id, profissional_id, vaga_inicio) WHERE status = 'pendente'");
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_espera_ofertas');

        Schema::table('lista_espera', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agendamento_id');
            $table->dropColumn('data_final');
        });
        Schema::table('lista_espera', function (Blueprint $table) {
            $table->renameColumn('data_inicial', 'data_preferida');
        });

        Schema::rename('lista_espera', 'waitlist_entries');
    }
};
