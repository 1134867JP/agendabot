<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateBotRequest;
use App\Http\Requests\Tenant\UpdateConfiguracaoRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracaoController extends Controller
{
    public function index(): Response
    {
        return $this->pagina('negocio');
    }

    /** Mesmo formulário de antes, agora numa aba própria: a página do negócio ficava longa demais. */
    public function assistente(): Response
    {
        return $this->pagina('assistente');
    }

    private function pagina(string $secao): Response
    {
        $tenant = app('tenant');
        $cfg = $tenant->configuracoes ?? [];

        return Inertia::render('Tenant/Configuracoes', [
            'tenant' => array_merge($tenant->only([
                'id',
                'nome',
                'tipo_servico',
                'tipo_servico_personalizado',
                'nome_agente',
                'tom_voz',
                'instrucoes_extras',
                'bot_saudacao',
                'bot_ativo',
                'modo_bot',
                'horario_atendimento',
                'mensagem_fora_horario',
                'ramo_negocio',
                'descricao_negocio',
                'cidade',
                'timezone',
                'endereco',
                'horarios_funcionamento',
            ]), [
                'horarios_funcionamento_semana' => $cfg['horarios_funcionamento_semana'] ?? null,
                'lembrete_ativo' => $cfg['lembrete_ativo'] ?? true,
                'lembrete_texto' => $cfg['lembrete_texto'] ?? '',
                'lembrete_horas_antes' => $tenant->lembreteHorasAntes(),
                'reengajamento_ativo' => $tenant->reengajamentoConfig()['ativo'],
                'reengajamento_dias' => $tenant->reengajamentoConfig()['dias'],
                'reengajamento_texto' => $cfg['reengajamento_texto'] ?? '',
                'avaliacao_ativa' => $tenant->avaliacaoConfig()['ativo'],
                'avaliacao_link_google' => $tenant->avaliacaoConfig()['link_google'] ?? '',
                'whatsapp_provider' => $tenant->whatsapp_provider,
                'asaas_wallet_id' => $tenant->asaasWalletId(),
            ]),
            'paginaPublica' => [
                'url' => route('publico.show', ['slug' => $tenant->slug]),
                'motivo_indisponivel' => $this->motivoPaginaPublicaIndisponivel($tenant),
            ],
            'secao' => $secao,
        ]);
    }

    public function update(UpdateConfiguracaoRequest $request): RedirectResponse
    {
        $tenant = app('tenant');

        $data = $request->validated();
        $horarios = $data['horarios_funcionamento_semana'];
        unset($data['horarios_funcionamento_semana']);

        $data['horarios_funcionamento'] = $this->resumirHorarios($horarios);
        $data['configuracoes'] = array_merge($tenant->configuracoes ?? [], [
            'horarios_funcionamento_semana' => $horarios,
        ]);

        $tenant->update($data);

        return back()->with('success', 'Configurações salvas.');
    }

    /** Por que a página pública ainda não aceita agendamentos, em palavras do dono; null quando aceita. */
    private function motivoPaginaPublicaIndisponivel(Tenant $tenant): ?string
    {
        return match (true) {
            ! $tenant->assinaturaPermiteAtendimento() => 'Sua assinatura está pendente. Regularize para os clientes voltarem a agendar pelo link.',
            ($tenant->modo_bot ?? 'agendamento') !== 'agendamento' => 'O atendimento está no modo triagem. Mude para agendamento automático para liberar o link.',
            ! $tenant->agendaUsaProfissionais() => 'O link de agendamento funciona com agenda por profissional.',
            ! $tenant->profissionais()->where('ativo', true)->whereHas('horarios')->exists() => 'Cadastre ao menos um profissional com horário de atendimento.',
            ! $tenant->servicos()->where('ativo', true)->exists() => 'Cadastre ao menos um serviço para os clientes escolherem.',
            default => null,
        };
    }

    /** Carteira Asaas que recebe o sinal PIX cobrado dos clientes. */
    public function updatePagamentos(Request $request): RedirectResponse
    {
        $tenant = app('tenant');
        $data = $request->validate([
            'asaas_wallet_id' => ['nullable', 'uuid'],
        ], [
            'asaas_wallet_id.uuid' => 'O ID da carteira tem o formato 00000000-0000-0000-0000-000000000000. Copie em Asaas → Minha conta → Integrações.',
        ]);

        $tenant->update(['configuracoes' => array_merge($tenant->configuracoes ?? [], [
            'asaas_wallet_id' => $data['asaas_wallet_id'] ?? null,
        ])]);

        return back()->with('success', 'Dados de pagamento salvos.');
    }

    public function updateBot(UpdateBotRequest $request): RedirectResponse
    {
        $tenant = app('tenant');

        $data = $request->validated();

        $configuracoes = array_merge($tenant->configuracoes ?? [], [
            'lembrete_ativo' => $data['lembrete_ativo'] ?? true,
            'lembrete_texto' => $data['lembrete_texto'] ?? null,
            'lembrete_horas_antes' => $data['lembrete_horas_antes'] ?? $tenant->lembreteHorasAntes(),
            'reengajamento_ativo' => $data['reengajamento_ativo'] ?? false,
            'reengajamento_dias' => $data['reengajamento_dias'] ?? $tenant->reengajamentoConfig()['dias'],
            'reengajamento_texto' => $data['reengajamento_texto'] ?? null,
            'avaliacao_ativa' => $data['avaliacao_ativa'] ?? false,
            'avaliacao_link_google' => $data['avaliacao_link_google'] ?? null,
        ]);

        unset(
            $data['lembrete_ativo'], $data['lembrete_texto'], $data['lembrete_horas_antes'],
            $data['reengajamento_ativo'], $data['reengajamento_dias'], $data['reengajamento_texto'],
            $data['avaliacao_ativa'], $data['avaliacao_link_google'],
        );

        $tenant->update(array_merge($data, ['configuracoes' => $configuracoes]));

        return back()->with('success', 'Configurações do bot salvas.');
    }

    private function resumirHorarios(array $horarios): string
    {
        $dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
        $grupos = [];

        foreach ($horarios as $indice => $config) {
            if (empty($config['ativo']) || empty($config['periodos'])) {
                continue;
            }

            $faixa = collect($config['periodos'])
                ->sortBy('abertura')
                ->map(fn (array $periodo) => "{$periodo['abertura']}–{$periodo['fechamento']}")
                ->join(' e ');
            $ultimo = end($grupos) ?: null;

            if ($ultimo && $ultimo['faixa'] === $faixa && $ultimo['fim'] === $indice - 1) {
                $grupos[array_key_last($grupos)]['fim'] = $indice;
            } else {
                $grupos[] = ['inicio' => $indice, 'fim' => $indice, 'faixa' => $faixa];
            }
        }

        return collect($grupos)->map(function (array $grupo) use ($dias) {
            $nomeDias = $grupo['inicio'] === $grupo['fim']
                ? $dias[$grupo['inicio']]
                : $dias[$grupo['inicio']].'–'.$dias[$grupo['fim']];

            return "{$nomeDias} {$grupo['faixa']}";
        })->join(', ');
    }
}
