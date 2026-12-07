<?php

use App\Support\PlanoCatalogo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alinha os estabelecimentos ao catálogo de config/plans.php:
 * - nomes antigos de plano (basico/profissional/ilimitado) viram os atuais;
 * - o padrão da coluna deixa de ser um plano inexistente ("basico") e a taxa
 *   deixa de ter um padrão escondido (0,40) — o model aplica a taxa do plano;
 * - quem ainda está no teste grátis recebe a taxa do plano escolhido. Quem já
 *   assina mantém a taxa contratada até assinar de novo ou trocar de plano.
 */
return new class extends Migration
{
    private const LEGADO = [
        'basico' => 'starter',
        'profissional' => 'pro',
        'ilimitado' => 'business',
    ];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plano')->default(PlanoCatalogo::PADRAO)->change();
            $table->decimal('taxa_agendamento_bot', 5, 2)->default(0)->change();
        });

        foreach (self::LEGADO as $antigo => $novo) {
            DB::table('tenants')->where('plano', $antigo)->update(['plano' => $novo]);
        }

        DB::table('tenants')
            ->where(fn ($q) => $q->whereNull('plano')->orWhereNotIn('plano', PlanoCatalogo::slugs()))
            ->update(['plano' => PlanoCatalogo::PADRAO]);

        foreach (PlanoCatalogo::slugs() as $plano) {
            DB::table('tenants')
                ->where('subscription_status', 'trial')
                ->where('plano', $plano)
                ->update(['taxa_agendamento_bot' => PlanoCatalogo::taxaAgendamentoBot($plano)]);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plano')->default('basico')->change();
            $table->decimal('taxa_agendamento_bot', 5, 2)->default(0.40)->change();
        });
    }
};
