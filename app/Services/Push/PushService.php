<?php

namespace App\Services\Push;

use App\Jobs\EnviarPushJob;
use App\Models\Agendamento;
use App\Models\Conversa;
use App\Models\Profissional;
use App\Models\PushSubscription;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Avisos no celular/computador do dono e da equipe, mesmo com o painel fechado.
 *
 * Quem recebe: todos da equipe com o aparelho inscrito, exceto profissionais,
 * que só recebem o que é da própria agenda (mesma regra do TenantAccess), e
 * exceto quem fez a mudança no painel, que não precisa ser avisado do que fez.
 */
class PushService
{
    public static function configurado(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function notificar(Tenant $tenant, NotificacaoPush $notificacao, ?int $profissionalId = null, ?int $autorId = null): void
    {
        if (! self::configurado()) {
            return;
        }

        EnviarPushJob::dispatch($tenant->id, $notificacao->toArray(), $profissionalId, $autorId)
            ->onQueue('notifications')
            ->afterCommit();
    }

    public function novoAgendamento(Agendamento $agendamento): void
    {
        $tenant = $agendamento->tenant;
        $quando = $this->quando($agendamento, $tenant);

        $this->notificar($tenant, new NotificacaoPush(
            titulo: 'Novo agendamento',
            corpo: trim("{$agendamento->cliente_nome} · {$quando} {$this->pelaOrigem($agendamento)}"),
            url: route('tenant.agenda'),
            tag: "agendamento-{$agendamento->id}",
        ), $agendamento->profissional_id, auth()->id());
    }

    public function agendamentoCancelado(Agendamento $agendamento): void
    {
        $tenant = $agendamento->tenant;

        $this->notificar($tenant, new NotificacaoPush(
            titulo: auth()->check() ? 'Agendamento cancelado' : 'Agendamento cancelado pelo cliente',
            corpo: "{$agendamento->cliente_nome} · {$this->quando($agendamento, $tenant)}",
            url: route('tenant.agenda'),
            tag: "agendamento-{$agendamento->id}",
        ), $agendamento->profissional_id, auth()->id());
    }

    public function agendamentoRemarcado(Agendamento $agendamento): void
    {
        $tenant = $agendamento->tenant;

        $this->notificar($tenant, new NotificacaoPush(
            titulo: 'Horário remarcado',
            corpo: "{$agendamento->cliente_nome} mudou para {$this->quando($agendamento, $tenant)}",
            url: route('tenant.agenda'),
            tag: "agendamento-{$agendamento->id}",
        ), $agendamento->profissional_id, auth()->id());
    }

    /**
     * Aviso de teste só para um aparelho, enviado na hora.
     *
     * @return 'enviado'|'expirado'|'falhou'
     */
    public function enviarTeste(PushSubscription $inscricao): string
    {
        try {
            $relatorio = EnviarPushJob::cliente()->sendOneNotification(
                EnviarPushJob::inscricao($inscricao),
                json_encode((new NotificacaoPush(
                    titulo: 'Notificações ativadas',
                    corpo: 'Você vai receber aqui os agendamentos novos, cancelamentos e remarcações.',
                    url: route('tenant.dashboard'),
                    tag: 'teste',
                ))->toArray(), JSON_UNESCAPED_UNICODE),
            );
        } catch (\Throwable $e) {
            Log::warning('PUSH_TESTE_FALHOU', ['erro' => $e::class.': '.$e->getMessage()]);

            return 'falhou';
        }

        if ($relatorio->isSubscriptionExpired()) {
            $inscricao->delete();

            return 'expirado';
        }
        if (! $relatorio->isSuccess()) {
            Log::warning('PUSH_TESTE_FALHOU', [
                'status' => $relatorio->getResponse()?->getStatusCode(),
                'motivo' => $relatorio->getReason(),
                'servico' => parse_url($inscricao->endpoint, PHP_URL_HOST),
            ]);

            return 'falhou';
        }
        $inscricao->update(['ultimo_envio_em' => now()]);

        return 'enviado';
    }

    public function pediuAtendente(Conversa $conversa): void
    {
        $conversa->loadMissing('tenant', 'cliente');
        $nome = $conversa->cliente?->nome && $conversa->cliente->nome !== 'Cliente WhatsApp'
            ? $conversa->cliente->nome
            : $conversa->telefone_cliente;

        $this->notificar($conversa->tenant, new NotificacaoPush(
            titulo: 'Cliente quer falar com alguém',
            corpo: "{$nome} está esperando resposta no WhatsApp.",
            url: route('tenant.conversas.index', ['conversa' => $conversa->id]),
            tag: "conversa-{$conversa->id}",
        ), $conversa->profissional_id);
    }

    /**
     * Inscrições que podem receber o aviso.
     *
     * @return Collection<int, PushSubscription>
     */
    public function destinatarios(int $tenantId, ?int $profissionalId, ?int $autorId = null): Collection
    {
        $tenant = Tenant::find($tenantId);
        if (! $tenant) {
            return collect();
        }

        $equipe = $tenant->users()
            ->wherePivot('ativo', true)
            ->get(['users.id'])
            ->mapWithKeys(fn ($u) => [$u->id => $u->pivot->papel]);

        $profissionalDoUsuario = Profissional::where('tenant_id', $tenantId)
            ->whereNotNull('user_id')
            ->pluck('id', 'user_id');

        return PushSubscription::where('tenant_id', $tenantId)
            ->with('user:id,is_super_admin')
            ->get()
            ->filter(function (PushSubscription $sub) use ($equipe, $profissionalDoUsuario, $profissionalId, $autorId) {
                if ($autorId !== null && $sub->user_id === $autorId) {
                    return false; // quem fez a mudança no painel
                }
                if (! $equipe->has($sub->user_id)) {
                    return false; // saiu da equipe ou teve o acesso suspenso
                }
                if ($equipe[$sub->user_id] !== 'profissional') {
                    return true;
                }

                return $profissionalId !== null && (int) $profissionalDoUsuario->get($sub->user_id) === $profissionalId;
            })
            ->values();
    }

    private function pelaOrigem(Agendamento $agendamento): string
    {
        return match (true) {
            $agendamento->origem === 'pagina_publica' => 'pela página',
            in_array($agendamento->origem, Agendamento::ORIGENS_BOT, true) => 'pelo WhatsApp',
            default => 'pelo painel',
        };
    }

    private function quando(Agendamento $agendamento, Tenant $tenant): string
    {
        $inicio = ($agendamento->inicio ?? $agendamento->data_hora)?->copy()->setTimezone($tenant->resolvedTimezone());
        if (! $inicio) {
            return '';
        }

        $hoje = now($tenant->resolvedTimezone())->startOfDay();
        $dia = match (true) {
            $inicio->isSameDay($hoje) => 'hoje',
            $inicio->isSameDay($hoje->copy()->addDay()) => 'amanhã',
            default => $inicio->format('d/m'),
        };

        return "{$dia} às {$inicio->format('H:i')}";
    }
}
