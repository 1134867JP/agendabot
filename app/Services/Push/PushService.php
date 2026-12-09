<?php

namespace App\Services\Push;

use App\Jobs\EnviarPushJob;
use App\Models\Agendamento;
use App\Models\Conversa;
use App\Models\Profissional;
use App\Models\PushSubscription;
use App\Models\Tenant;
use Illuminate\Support\Collection;

/**
 * Avisos no celular/computador do dono e da equipe, mesmo com o painel fechado.
 *
 * Quem recebe: todos da equipe com o aparelho inscrito, exceto profissionais,
 * que só recebem o que é da própria agenda (mesma regra do TenantAccess).
 */
class PushService
{
    public static function configurado(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function notificar(Tenant $tenant, NotificacaoPush $notificacao, ?int $profissionalId = null): void
    {
        if (! self::configurado()) {
            return;
        }

        EnviarPushJob::dispatch($tenant->id, $notificacao->toArray(), $profissionalId)
            ->onQueue('notifications')
            ->afterCommit();
    }

    public function novoAgendamento(Agendamento $agendamento): void
    {
        $tenant = $agendamento->tenant;
        $quando = $this->quando($agendamento, $tenant);
        $origem = $agendamento->origem === 'pagina_publica' ? 'pela página' : 'pelo WhatsApp';

        $this->notificar($tenant, new NotificacaoPush(
            titulo: 'Novo agendamento',
            corpo: trim("{$agendamento->cliente_nome} · {$quando} {$origem}"),
            url: route('tenant.agenda'),
            tag: "agendamento-{$agendamento->id}",
        ), $agendamento->profissional_id);
    }

    public function agendamentoCancelado(Agendamento $agendamento): void
    {
        $tenant = $agendamento->tenant;

        $this->notificar($tenant, new NotificacaoPush(
            titulo: 'Agendamento cancelado pelo cliente',
            corpo: "{$agendamento->cliente_nome} · {$this->quando($agendamento, $tenant)}",
            url: route('tenant.agenda'),
            tag: "agendamento-{$agendamento->id}",
        ), $agendamento->profissional_id);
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
    public function destinatarios(int $tenantId, ?int $profissionalId): Collection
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
            ->filter(function (PushSubscription $sub) use ($equipe, $profissionalDoUsuario, $profissionalId) {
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
