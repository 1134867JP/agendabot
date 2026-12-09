<?php

namespace App\Jobs;

use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\PushInscricao;
use App\Services\Push\WebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisa no celular de quem cuida da agenda quando chega um agendamento,
 * um cancelamento ou uma remarcação. Vai para quem administra o negócio e
 * para o profissional do horário; quem fez a mudança no painel não recebe.
 */
class NotificarEquipePushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const NOVO = 'novo';

    public const CANCELADO = 'cancelado';

    public const REMARCADO = 'remarcado';

    public int $tries = 2;

    public function __construct(
        public int $agendamentoId,
        public string $evento,
        public ?int $autorId = null,
    ) {}

    public function handle(): void
    {
        $push = WebPush::fromConfig();
        if (! $push->configurado()) {
            return;
        }

        $agendamento = Agendamento::with(['tenant', 'servico'])->find($this->agendamentoId);
        if (! $agendamento || ! $agendamento->tenant) {
            return;
        }

        $inscricoes = PushInscricao::where('tenant_id', $agendamento->tenant_id)
            ->whereIn('user_id', $this->destinatarios($agendamento))
            ->get();

        if ($inscricoes->isEmpty()) {
            return;
        }

        $conteudo = self::conteudo($agendamento, $this->evento);

        foreach ($inscricoes as $inscricao) {
            try {
                $status = $push->enviar($inscricao->endpoint, $inscricao->p256dh, $inscricao->auth, $conteudo);
            } catch (Throwable $e) {
                Log::warning('PUSH_FALHOU', ['inscricao' => $inscricao->id, 'erro' => $e->getMessage()]);

                continue;
            }

            if (in_array($status, [404, 410], true)) {
                // O navegador desativou ou a pessoa tirou a permissão.
                $inscricao->delete();
            } elseif ($status >= 200 && $status < 300) {
                $inscricao->forceFill(['ultimo_envio_em' => now()])->save();
            } else {
                Log::warning('PUSH_RECUSADO', ['inscricao' => $inscricao->id, 'status' => $status]);
            }
        }
    }

    /** @return array<int> */
    private function destinatarios(Agendamento $agendamento): array
    {
        $equipe = $agendamento->tenant->users()
            ->wherePivot('ativo', true)
            ->get(['users.id', 'tenant_users.papel']);

        $donoDoHorario = $agendamento->profissional_id
            ? Profissional::whereKey($agendamento->profissional_id)->value('user_id')
            : null;

        return $equipe
            ->filter(fn ($user) => $user->pivot->papel !== 'profissional' || $user->id === $donoDoHorario)
            ->pluck('id')
            ->reject(fn ($id) => $id === $this->autorId)
            ->values()
            ->all();
    }

    /** @return array{title: string, body: string, url: string, tag: string} */
    public static function conteudo(Agendamento $agendamento, string $evento): array
    {
        $inicio = EnviarLembretesJob::inicioNoFuso($agendamento);
        $quando = mb_convert_case($inicio->locale('pt_BR')->translatedFormat('D d/m'), MB_CASE_TITLE).' às '.$inicio->format('H:i');
        $cliente = trim((string) $agendamento->cliente_nome) ?: 'Cliente';
        $servico = $agendamento->servico?->nome;

        $titulo = match ($evento) {
            self::CANCELADO => 'Horário cancelado',
            self::REMARCADO => 'Horário remarcado',
            default => 'Novo agendamento',
        };

        $corpo = $evento === self::REMARCADO
            ? "{$cliente} mudou para {$quando}"
            : "{$cliente}, {$quando}";
        if ($servico && $evento !== self::CANCELADO) {
            $corpo .= " · {$servico}";
        }

        return [
            'title' => $titulo,
            'body' => $corpo,
            'url' => '/painel/agenda',
            'tag' => "agendamento-{$agendamento->id}",
        ];
    }
}
