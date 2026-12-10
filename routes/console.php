<?php

use App\Jobs\AlertarSemConfirmacaoJob;
use App\Jobs\BackupELimparHistoricoJob;
use App\Jobs\ConcluirAgendamentosPassadosJob;
use App\Jobs\EnviarLembretesJob;
use App\Jobs\ExpirarConversasInativasJob;
use App\Jobs\ExpirarOfertasListaEsperaJob;
use App\Jobs\GerarCobrancaBotJob;
use App\Jobs\GerarOcorrenciasSeriesJob;
use App\Jobs\MonitorarConexoesWhatsappJob;
use App\Jobs\PedirAvaliacoesJob;
use App\Jobs\RecoverOutboundMessagesJob;
use App\Jobs\ReengajarClientesJob;
use App\Jobs\SendAppointmentConfirmationsJob;
use App\Jobs\VerificarTrialExpiradoJob;
use App\Models\Tenant;
use App\Support\RuntimeHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Bloquear tenants past_due há mais de 3 dias
Schedule::call(function () {
    Tenant::where('subscription_status', 'past_due')
        ->where('subscription_ends_at', '<', now()->subDays(3))
        ->update(['subscription_status' => 'blocked']);
})->name('subscriptions:block-past-due')->daily()->withoutOverlapping(10);

// Lembretes relativos ao horário do atendimento (2h antes na barbearia, 24h nos demais)
Schedule::job(new EnviarLembretesJob, 'notifications')
    ->name('notifications:appointment-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);
Schedule::job(new SendAppointmentConfirmationsJob, 'notifications')
    ->name('notifications:appointment-confirmations')
    ->hourly()
    ->withoutOverlapping(60);
// Avisa o dono no painel quando o cliente não respondeu SIM/NÃO até X horas antes.
Schedule::job(new AlertarSemConfirmacaoJob, 'notifications')
    ->name('notifications:unconfirmed-appointments')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Verificar trials expirados diariamente (00:30)
Schedule::job(new VerificarTrialExpiradoJob, 'financial')
    ->name('subscriptions:expire-trials')
    ->dailyAt('00:30')
    ->withoutOverlapping(60);

// Encerrar conversas sem atividade há mais de 30 minutos
Schedule::job(new ExpirarConversasInativasJob, 'maintenance')
    ->name('conversations:expire-inactive')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30);

// Concluir agendamentos que já passaram e ninguém marcou (a falta continua no painel).
Schedule::job(new ConcluirAgendamentosPassadosJob, 'maintenance')
    ->name('appointments:conclude-past')
    ->hourly()
    ->withoutOverlapping(30);

// Aplica diariamente a retenção contratada (Starter 30d, Pro 90d, Business completo).
Schedule::call(function (): void {
    Tenant::query()->where('ativo', true)->eachById(
        fn (Tenant $tenant) => BackupELimparHistoricoJob::dispatch($tenant)->onQueue('maintenance')
    );
})->name('conversations:retention')->dailyAt('02:15')->withoutOverlapping(120);

// Gerar cobrança variável de agendamentos via bot (todo dia 1 às 08:00)
Schedule::job(new GerarCobrancaBotJob, 'financial')
    ->name('billing:generate-bot-charges')
    ->monthlyOn(1, '08:00')
    ->withoutOverlapping(120);

// Reenfileirar mensagens persistidas que ficaram sem execução ou com lock órfão.
Schedule::job(new RecoverOutboundMessagesJob, 'maintenance')
    ->name('messages:recover-outbound')
    ->everyMinute()
    ->withoutOverlapping(5);

// Manter o status local do WhatsApp alinhado ao estado real da Evolution.
Schedule::job(new MonitorarConexoesWhatsappJob, 'maintenance')
    ->name('whatsapp:connection-watchdog')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Alertar quando novos jobs caírem em failed_jobs
Schedule::command('jobs:alertar-falhas')
    ->name('jobs:alert-failures')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Confirma que o processo do scheduler está efetivamente executando a agenda.
Schedule::call(fn () => RuntimeHealth::touchScheduler())
    ->name('runtime:scheduler-heartbeat')
    ->everyMinute()
    ->withoutOverlapping(2);

// Lista de espera: oferta sem resposta dentro do prazo passa para o próximo da fila.
Schedule::job(new ExpirarOfertasListaEsperaJob, 'messages')
    ->name('waitlist:expire-offers')
    ->everyMinute()
    ->withoutOverlapping(5);

// Horários fixos sem fim: mantém as próximas semanas sempre na agenda.
Schedule::job(new GerarOcorrenciasSeriesJob, 'maintenance')
    ->name('appointments:extend-recurring')
    ->dailyAt('03:10')
    ->withoutOverlapping(60);

// Convite para voltar a quem sumiu (só nos estabelecimentos que ligaram a opção).
// Fila 'maintenance' (worker batch): roda por minutos e não pode travar o worker que responde clientes.
Schedule::job(new ReengajarClientesJob, 'maintenance')
    ->name('clients:reengagement')
    ->dailyAt('10:20')
    ->withoutOverlapping(60);

// Pede a nota do atendimento pelo WhatsApp (~1h depois de concluído).
Schedule::job(new PedirAvaliacoesJob, 'maintenance')
    ->name('appointments:review-requests')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);
