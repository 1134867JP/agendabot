<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ErroFrontendController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SuperAdmin;
use App\Http\Controllers\Tenant;
use App\Http\Controllers\Tenant\ClienteController;
use App\Http\Controllers\Tenant\ConversaController;
use App\Http\Controllers\Tenant\EquipeController;
use App\Http\Controllers\Tenant\HorarioProfissionalController;
use App\Http\Controllers\Tenant\OpcaoExtraController;
use App\Http\Controllers\Tenant\ProfissionalController;
use App\Http\Controllers\Tenant\ServicoController;
use App\Http\Controllers\TenantController;
use App\Support\SegmentosLanding;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Site público
Route::get('/', [LandingController::class, 'index'])->name('home');
Route::get('/precos', [LandingController::class, 'precos'])->name('precos');
Route::get('/para/{segmento}', [LandingController::class, 'segmento'])
    ->whereIn('segmento', SegmentosLanding::slugs())
    ->name('landing.segmento');
Route::get('/sitemap.xml', [LandingController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [LandingController::class, 'robots'])->name('robots');
Route::get('/termos', fn () => Inertia::render('Legal', [
    'kind' => 'terms',
    'legal' => config('legal'),
]))->name('termos');
Route::get('/privacidade', fn () => Inertia::render('Legal', [
    'kind' => 'privacy',
    'legal' => config('legal'),
]))->name('privacidade');
Route::get('/health', HealthController::class)->name('health');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

// Onboarding
Route::get('/cadastro', [OnboardingController::class, 'step1'])->name('onboarding.step1');
Route::post('/cadastro', [OnboardingController::class, 'step1Store'])->middleware('throttle:6,1');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/cadastro/plano', [OnboardingController::class, 'step2'])->name('onboarding.step2');
    Route::post('/cadastro/checkout', [OnboardingController::class, 'checkout'])->name('onboarding.checkout');
    Route::get('/cadastro/personalizar', [OnboardingController::class, 'step3'])->name('onboarding.step3');
    Route::post('/cadastro/personalizar', [OnboardingController::class, 'step3Store'])->name('onboarding.step3.store');
    Route::get('/cadastro/sucesso', [OnboardingController::class, 'sucesso'])->name('onboarding.sucesso');
    Route::post('/cadastro/pular', [OnboardingController::class, 'pularPagamento'])->name('onboarding.pular');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Seleção de tenant (tela inicial para donos)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/tenants/{tenant}/selecionar', [TenantController::class, 'selecionar'])->name('tenants.selecionar');
    Route::get('/tenants/novo', [TenantController::class, 'create'])->name('tenants.create');
    Route::post('/tenants', [TenantController::class, 'store'])->middleware('throttle:3,10')->name('tenants.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Tela de renovação (bloqueio)
    Route::middleware(['tenant'])->group(function () {
        Route::get('/renovar', [SubscriptionController::class, 'renovar'])->middleware('tenant.admin')->name('tenant.renovar');
        Route::post('/renovar', [SubscriptionController::class, 'processarRenovacao'])->middleware('tenant.admin')->name('tenant.renovar.store');
        Route::post('/assinar/cancelar', [SubscriptionController::class, 'cancelar'])->middleware(['tenant.admin', 'password.confirm', 'throttle:6,1'])->name('tenant.cancelar');
    });

    // ── Painel do Dono ────────────────────────────────────────────────────────
    Route::middleware(['tenant', 'subscription'])->prefix('painel')->name('tenant.')->group(function () {
        Route::get('/', [Tenant\DashboardController::class, 'index'])->name('dashboard');

        // Agenda visual
        Route::get('agenda', [Tenant\AgendaController::class, 'index'])->name('agenda');
        Route::get('agenda/disponibilidade', [Tenant\AgendaController::class, 'disponibilidade'])->name('agenda.disponibilidade');
        Route::post('agenda/bloqueios', [Tenant\BloqueioAgendaController::class, 'store'])->name('agenda.bloqueios.store');
        Route::delete('agenda/bloqueios/{bloqueio}', [Tenant\BloqueioAgendaController::class, 'destroy'])->name('agenda.bloqueios.destroy');

        // Agendamentos
        Route::get('agendamentos', [Tenant\AgendamentoController::class, 'index'])->name('agendamentos.index');
        Route::get('agendamentos/exportar', [Tenant\AgendamentoController::class, 'exportar'])->middleware('tenant.admin')->name('agendamentos.exportar');
        Route::post('agendamentos', [Tenant\AgendamentoController::class, 'store'])->name('agendamentos.store');
        Route::put('agendamentos/{agendamento}', [Tenant\AgendamentoController::class, 'update'])->name('agendamentos.update');
        Route::patch('agendamentos/{agendamento}/cancelar', [Tenant\AgendamentoController::class, 'cancelar'])->name('agendamentos.cancelar');
        Route::patch('agendamentos/{agendamento}/concluir', [Tenant\AgendamentoController::class, 'concluir'])->name('agendamentos.concluir');
        Route::delete('agendamentos/{agendamento}', [Tenant\AgendamentoController::class, 'destroy'])->middleware(['tenant.admin', 'password.confirm'])->name('agendamentos.destroy');

        // Analytics
        Route::get('analytics', [Tenant\AnalyticsController::class, 'index'])->middleware('tenant.admin')->name('analytics');
        Route::get('comissoes', [Tenant\ComissaoController::class, 'index'])->name('comissoes.index');
        Route::get('comissoes/exportar', [Tenant\ComissaoController::class, 'exportar'])->name('comissoes.exportar');
        Route::get('lista-espera', [Tenant\ListaEsperaController::class, 'index'])->name('lista-espera.index');
        Route::post('lista-espera', [Tenant\ListaEsperaController::class, 'store'])->name('lista-espera.store');
        Route::delete('lista-espera/{listaEspera}', [Tenant\ListaEsperaController::class, 'destroy'])->name('lista-espera.destroy');
        Route::patch('agendamentos/{agendamento}/no-show', [Tenant\AgendamentoController::class, 'marcarNoShow'])->name('agendamentos.no-show');
        Route::post('agendamentos/{agendamento}/sinal', [Tenant\AgendamentoController::class, 'gerarSinal'])->middleware('tenant.admin')->name('agendamentos.sinal');
        Route::get('integracoes/google-calendar/conectar', [Tenant\GoogleCalendarController::class, 'connect'])->middleware('tenant.admin')->name('calendar.connect');
        Route::get('integracoes/google-calendar/callback', [Tenant\GoogleCalendarController::class, 'callback'])->middleware('tenant.admin')->name('calendar.callback');
        Route::delete('integracoes/google-calendar', [Tenant\GoogleCalendarController::class, 'disconnect'])->middleware(['tenant.admin', 'password.confirm'])->name('calendar.disconnect');

        // Recursos
        Route::resource('recursos', Tenant\RecursoController::class)->except(['show'])->middleware('tenant.admin');

        // Horários
        Route::post('recursos/{recurso}/horarios', [Tenant\HorarioController::class, 'sync'])->middleware('tenant.admin')->name('horarios.sync');

        // Profissionais
        Route::resource('profissionais', ProfissionalController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['profissionais' => 'profissional'])
            ->middleware('tenant.admin');
        Route::post('profissionais/{profissional}/horarios', [HorarioProfissionalController::class, 'sync'])
            ->middleware('tenant.admin')
            ->name('profissionais.horarios.sync');
        Route::post('profissionais/{profissional}/servicos', [ProfissionalController::class, 'sincronizarServicos'])
            ->middleware('tenant.admin')
            ->name('profissionais.servicos.sync');

        // Serviços
        Route::resource('servicos', ServicoController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('tenant.admin');

        // Pacotes de sessões
        Route::resource('pacotes', Tenant\PacoteController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('tenant.admin');

        // Opções extras (convênios, pagamentos)
        Route::resource('opcoes-extras', OpcaoExtraController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['opcoes-extras' => 'opcaoExtra'])
            ->middleware('tenant.admin');

        // Equipe
        Route::get('equipe', [EquipeController::class, 'index'])->middleware('tenant.admin')->name('equipe.index');
        Route::post('equipe', [EquipeController::class, 'store'])->middleware('tenant.admin')->name('equipe.store');
        Route::patch('equipe/{user}/acesso', [EquipeController::class, 'toggleAtivo'])->middleware(['tenant.admin', 'throttle:10,1'])->name('equipe.toggle-ativo');
        Route::post('equipe/{user}/convite', [EquipeController::class, 'reenviarConvite'])->middleware(['tenant.admin', 'throttle:6,1'])->name('equipe.reenviar-convite');
        Route::delete('equipe/{user}', [EquipeController::class, 'destroy'])->middleware('tenant.admin')->name('equipe.destroy');

        // Clientes
        Route::get('clientes', [ClienteController::class, 'index'])->name('clientes.index');
        Route::post('clientes', [ClienteController::class, 'store'])->name('clientes.store');
        Route::delete('clientes', [ClienteController::class, 'destroyBulk'])->middleware(['tenant.admin', 'password.confirm'])->name('clientes.destroy-bulk');
        Route::get('clientes/buscar', [ClienteController::class, 'search'])->name('clientes.search');
        Route::get('clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
        Route::patch('clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
        Route::patch('clientes/{cliente}/mensagens-automaticas', [ClienteController::class, 'mensagensAutomaticas'])->middleware('tenant.admin')->name('clientes.mensagens-automaticas');
        Route::post('clientes/{cliente}/pacotes', [Tenant\ClientePacoteController::class, 'store'])->middleware('tenant.admin')->name('clientes.pacotes.store');
        Route::delete('clientes/{cliente}/pacotes/{clientePacote}', [Tenant\ClientePacoteController::class, 'destroy'])->middleware('tenant.admin')->name('clientes.pacotes.destroy');
        Route::post('clientes/{cliente}/reengajar', [ClienteController::class, 'reengajar'])->middleware(['tenant.admin', 'throttle:20,1'])->name('clientes.reengajar');
        Route::get('clientes/{cliente}/exportar', [ClienteController::class, 'export'])->middleware('tenant.admin')->name('clientes.export');
        Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->middleware(['tenant.admin', 'password.confirm'])->name('clientes.destroy');

        // Conversas WhatsApp
        Route::get('conversas', [ConversaController::class, 'index'])->name('conversas.index');
        Route::get('conversas/notificacoes', [ConversaController::class, 'notificacoes'])->name('conversas.notificacoes');
        Route::get('conversas/eventos', [ConversaController::class, 'eventos'])->middleware('throttle:30,1')->name('conversas.eventos');
        Route::post('conversas/{conversa}/marcar-lida', [ConversaController::class, 'marcarLida'])->name('conversas.marcar-lida');
        Route::patch('conversas/{conversa}/cliente/nome', [ConversaController::class, 'atualizarNomeCliente'])->name('conversas.cliente.nome');
        Route::post('conversas/iniciar', [ConversaController::class, 'iniciar'])->name('conversas.iniciar');
        Route::get('conversas/sincronizacao/status', [ConversaController::class, 'statusSincronizacao'])->middleware('tenant.admin')->name('conversas.sincronizacao.status');
        Route::post('conversas/sincronizar', [ConversaController::class, 'sincronizar'])->middleware('tenant.admin')->name('conversas.sincronizar');
        Route::post('conversas/sincronizacao/cancelar', [ConversaController::class, 'cancelarSincronizacao'])->middleware('tenant.admin')->name('conversas.sincronizacao.cancelar');
        Route::get('conversas/{conversa}/mensagens', [ConversaController::class, 'mensagens'])->name('conversas.mensagens');
        Route::get('conversas/{conversa}/mensagens/{mensagem}/media', [ConversaController::class, 'media'])->name('conversas.media');
        Route::post('conversas/{conversa}/assumir', [ConversaController::class, 'assumir'])->name('conversas.assumir');
        Route::post('conversas/{conversa}/devolver', [ConversaController::class, 'devolver'])->name('conversas.devolver');
        Route::post('conversas/{conversa}/enviar', [ConversaController::class, 'enviarMensagem'])->name('conversas.enviar');

        // Notificações push neste aparelho
        Route::post('push/inscricao', [Tenant\PushController::class, 'store'])->middleware('throttle:20,1')->name('push.inscrever');
        Route::delete('push/inscricao', [Tenant\PushController::class, 'destroy'])->middleware('throttle:20,1')->name('push.cancelar');
        Route::post('push/teste', [Tenant\PushController::class, 'teste'])->middleware('throttle:6,1')->name('push.teste');

        // Simulador local: não envia mensagens ao WhatsApp nem chama a API de IA
        Route::get('bot/simulador', fn () => Inertia::render('Tenant/BotSimulator'))->name('bot.simulador');

        // Config bot
        Route::put('configuracoes/bot', [Tenant\ConfiguracaoController::class, 'updateBot'])->middleware('tenant.admin')->name('configuracoes.bot');
        Route::put('configuracoes/pagamentos', [Tenant\ConfiguracaoController::class, 'updatePagamentos'])->middleware('tenant.admin')->name('configuracoes.pagamentos');

        // WhatsApp
        Route::get('whatsapp', [Tenant\WhatsAppController::class, 'index'])->name('whatsapp');
        Route::get('whatsapp/qrcode', [Tenant\WhatsAppController::class, 'qrcode'])->middleware('tenant.admin')->name('whatsapp.qrcode');
        Route::post('whatsapp/codigo', [Tenant\WhatsAppController::class, 'codigo'])->middleware(['tenant.admin', 'throttle:6,1'])->name('whatsapp.codigo');
        Route::get('whatsapp/status', [Tenant\WhatsAppController::class, 'status'])->name('whatsapp.status');
        Route::get('whatsapp/backups/{arquivo}', [Tenant\WhatsAppController::class, 'baixarBackup'])
            ->where('arquivo', 'whatsapp-[0-9]{8}-[0-9]{6}\\.json(?:\\.enc)?')
            ->middleware(['tenant.admin', 'password.confirm'])
            ->name('whatsapp.backup');
        Route::post('whatsapp/meta/conectar', [Tenant\MetaCloudController::class, 'conectar'])->middleware(['tenant.admin', 'throttle:10,1'])->name('whatsapp.meta.conectar');
        Route::post('whatsapp/meta/desconectar', [Tenant\MetaCloudController::class, 'desconectar'])->middleware(['tenant.admin', 'throttle:6,1'])->name('whatsapp.meta.desconectar');
        Route::post('whatsapp/desconectar', [Tenant\WhatsAppController::class, 'desconectar'])->middleware(['tenant.admin', 'password.confirm', 'throttle:6,1'])->name('whatsapp.desconectar');

        // Configurações
        Route::get('configuracoes', [Tenant\ConfiguracaoController::class, 'index'])->middleware('tenant.admin')->name('configuracoes.index');
        Route::get('configuracoes/assistente', [Tenant\ConfiguracaoController::class, 'assistente'])->middleware('tenant.admin')->name('configuracoes.assistente');
        Route::put('configuracoes', [Tenant\ConfiguracaoController::class, 'update'])->middleware('tenant.admin')->name('configuracoes.update');

        // Triagem (handoff automático bot→humano)
        Route::get('triagem', [Tenant\TriagemController::class, 'index'])->middleware('tenant.admin')->name('triagem.index');
        Route::put('triagem', [Tenant\TriagemController::class, 'update'])->middleware('tenant.admin')->name('triagem.update');

        // Regras de agendamento
        Route::get('regras-agendamento', [Tenant\RegraAgendamentoController::class, 'index'])->middleware('tenant.admin')->name('regras-agendamento.index');
        Route::put('regras-agendamento', [Tenant\RegraAgendamentoController::class, 'update'])->middleware('tenant.admin')->name('regras-agendamento.update');

        // Cobrança variável bot
        Route::get('cobranca/resumo', [Tenant\CobrancaController::class, 'resumo'])->middleware('tenant.admin')->name('cobranca.resumo');
    });
});

// ── Super Admin ───────────────────────────────────────────────────────────────
// Erros de JavaScript do navegador (sem login: login e página pública também reportam).
Route::post('/erros-frontend', [ErroFrontendController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('erros-frontend.store');

Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/', [SuperAdmin\DashboardController::class, 'index'])->name('dashboard');

    Route::resource('tenants', SuperAdmin\TenantController::class)->only(['index']);
    Route::resource('tenants', SuperAdmin\TenantController::class)->only(['create', 'edit'])
        ->middleware('password.confirm');
    Route::resource('tenants', SuperAdmin\TenantController::class)->only(['store', 'update', 'destroy'])
        ->middleware(['password.confirm', 'throttle:10,1']);
    Route::patch('tenants/{tenant}/toggle-ativo', [SuperAdmin\TenantController::class, 'toggleAtivo'])->middleware(['password.confirm', 'throttle:10,1'])->name('tenants.toggle-ativo');
    Route::patch('tenants/{tenant}/toggle-isento', [SuperAdmin\TenantController::class, 'toggleIsento'])->middleware(['password.confirm', 'throttle:10,1'])->name('tenants.toggle-isento');
    Route::post('tenants/{tenant}/impersonar', [SuperAdmin\TenantController::class, 'impersonar'])->middleware(['password.confirm', 'throttle:10,1'])->name('tenants.impersonar');
    Route::delete('impersonar', [SuperAdmin\TenantController::class, 'pararImpersonar'])->name('impersonar.parar');

    Route::get('financeiro', [SuperAdmin\FinanceiroController::class,  'index'])->name('financeiro');

    Route::get('logs', [SuperAdmin\LogController::class, 'index'])->name('logs');
    Route::get('logs/json', [SuperAdmin\LogController::class, 'json'])->name('logs.json');
    Route::get('erros-navegador', [SuperAdmin\ErroFrontendController::class, 'index'])->name('erros-frontend.index');
    Route::patch('erros-navegador/{erro}/resolver', [SuperAdmin\ErroFrontendController::class, 'resolver'])->name('erros-frontend.resolver');
    Route::delete('erros-navegador/{erro}', [SuperAdmin\ErroFrontendController::class, 'destroy'])->name('erros-frontend.destroy');

    Route::get('jobs', [SuperAdmin\JobsController::class, 'index'])->name('jobs');
    Route::post('jobs/{id}/retry', [SuperAdmin\JobsController::class, 'retry'])->middleware(['password.confirm', 'throttle:10,1'])->name('jobs.retry');
    Route::post('jobs/retry-all', [SuperAdmin\JobsController::class, 'retryAll'])->middleware(['password.confirm', 'throttle:6,1'])->name('jobs.retry-all');
    Route::delete('jobs/{id}', [SuperAdmin\JobsController::class, 'destroy'])->middleware(['password.confirm', 'throttle:10,1'])->name('jobs.destroy');
    Route::delete('jobs', [SuperAdmin\JobsController::class, 'destroyAll'])->middleware(['password.confirm', 'throttle:6,1'])->name('jobs.destroy-all');

    Route::get('tokens', [SuperAdmin\TokenUsageController::class, 'index'])->name('tokens');
});

require __DIR__.'/auth.php';
