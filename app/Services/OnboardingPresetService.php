<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class OnboardingPresetService
{
    /**
     * Aplica uma configuração inicial segura e idempotente. O objetivo é deixar
     * o tenant testável sem exigir que o usuário entenda todas as telas do painel.
     */
    public function aplicar(Tenant $tenant, array $dados): void
    {
        DB::transaction(function () use ($tenant, $dados) {
            $dias = $this->diasDoPreset($dados['dias_atendimento']);
            $horariosSemana = $this->horariosSemana(
                $dias,
                $dados['hora_abertura'],
                $dados['hora_fechamento'],
            );
            $regras = $this->regrasDoPreset($dados['perfil_regras']);

            $configuracoes = array_replace_recursive($tenant->configuracoes ?? [], [
                'onboarding_express' => [
                    'concluido' => true,
                    'perfil_regras' => $dados['perfil_regras'],
                ],
                'horarios_funcionamento_semana' => $horariosSemana,
                'regras_agendamento' => $regras,
                'agenda' => $this->agendaInicial($tenant),
            ]);

            $tenant->update([
                'ramo_negocio' => $this->rotuloTipo($tenant),
                'nome_agente' => "Assistente da {$tenant->nome}",
                'tom_voz' => 'semiformal',
                'bot_saudacao' => "Olá! Bem-vindo à {$tenant->nome}. Como posso ajudar?",
                'bot_ativo' => true,
                'horarios_funcionamento' => $this->resumoHorario(
                    $dados['dias_atendimento'],
                    $dados['hora_abertura'],
                    $dados['hora_fechamento'],
                ),
                'configuracoes' => $configuracoes,
            ]);

            if ($tenant->tipo_servico === 'quadra') {
                $this->criarRecurso($tenant, $dados, $dias);

                return;
            }

            $this->criarProfissionalEServico($tenant, $dados, $dias);

            // "Personalizado" ainda oferece os dois catálogos no produto atual.
            // Criar também um recurso evita deixar o checklist de ativação travado.
            if ($tenant->tipo_servico === 'personalizado') {
                $this->criarRecurso($tenant, $dados, $dias);
            }
        });
    }

    public function defaults(Tenant $tenant, string $nomeUsuario): array
    {
        $preset = match ($tenant->tipo_servico) {
            'barbeiro' => ['item' => $nomeUsuario, 'servico' => 'Corte', 'duracao' => 30, 'valor' => 40],
            'quadra' => ['item' => 'Quadra principal', 'servico' => 'Reserva', 'duracao' => 60, 'valor' => 120],
            'estetica' => ['item' => $nomeUsuario, 'servico' => 'Atendimento', 'duracao' => 60, 'valor' => 80],
            'clinica' => ['item' => $nomeUsuario, 'servico' => 'Consulta', 'duracao' => 50, 'valor' => 120],
            'studio' => ['item' => $nomeUsuario, 'servico' => 'Sessão', 'duracao' => 60, 'valor' => 100],
            default => ['item' => $nomeUsuario, 'servico' => 'Atendimento', 'duracao' => 60, 'valor' => 80],
        };

        return [
            'nome_item' => $preset['item'],
            'nome_servico' => $preset['servico'],
            'duracao_minutos' => $preset['duracao'],
            'valor' => $preset['valor'],
            'dias_atendimento' => 'segunda_sabado',
            'hora_abertura' => '09:00',
            'hora_fechamento' => '18:00',
            'perfil_regras' => 'equilibrado',
            'servicos_extras' => $this->servicosSugeridos($tenant->tipo_servico),
        ];
    }

    /**
     * Serviços comuns do ramo, já com duração e preço de referência. O dono
     * marca os que oferece e o bot passa a agendar todos desde o primeiro dia,
     * em vez de começar só com um serviço.
     *
     * @return list<array{nome: string, duracao_minutos: int, valor: float|int, marcado: bool}>
     */
    public function servicosSugeridos(?string $tipo): array
    {
        $lista = match ($tipo) {
            'barbeiro' => [
                ['Barba', 30, 35, true],
                ['Corte + barba', 60, 70, true],
                ['Sobrancelha', 15, 15, false],
                ['Pezinho', 15, 15, false],
            ],
            'estetica' => [
                ['Manicure', 45, 35, true],
                ['Pedicure', 45, 40, true],
                ['Design de sobrancelha', 30, 40, false],
                ['Limpeza de pele', 60, 120, false],
                ['Depilação', 30, 50, false],
            ],
            'clinica' => [
                ['Retorno', 30, 80, true],
                ['Avaliação fisioterapêutica', 60, 150, false],
                ['Sessão de fisioterapia', 50, 100, false],
                ['Pilates', 50, 80, false],
                ['Drenagem linfática', 60, 110, false],
            ],
            'studio' => [
                ['Orçamento', 30, 0, true],
                ['Sessão longa', 120, 200, false],
            ],
            default => [],
        };

        return array_map(fn (array $item) => [
            'nome' => $item[0],
            'duracao_minutos' => $item[1],
            'valor' => $item[2],
            'marcado' => $item[3],
        ], $lista);
    }

    private function criarProfissionalEServico(Tenant $tenant, array $dados, array $dias): void
    {
        $profissional = $tenant->profissionais()->updateOrCreate(
            ['nome' => $dados['nome_item']],
            ['ativo' => true],
        );

        $servico = $tenant->servicos()->updateOrCreate(
            ['nome' => $dados['nome_servico']],
            [
                'valor_min' => $dados['valor'],
                'valor_max' => $dados['valor'],
                'duracao_minutos' => $dados['duracao_minutos'],
                'ativo' => true,
                'requer_profissional' => true,
                'requer_recurso' => false,
            ],
        );

        $profissional->servicos()->syncWithoutDetaching([$servico->id]);

        foreach ($this->extrasValidos($dados) as $extra) {
            $adicional = $tenant->servicos()->updateOrCreate(
                ['nome' => $extra['nome']],
                [
                    'valor_min' => $extra['valor'],
                    'valor_max' => $extra['valor'],
                    'duracao_minutos' => $extra['duracao_minutos'],
                    'ativo' => true,
                    'requer_profissional' => true,
                    'requer_recurso' => false,
                ],
            );

            $profissional->servicos()->syncWithoutDetaching([$adicional->id]);
        }

        foreach ($dias as $dia) {
            $profissional->horarios()->updateOrCreate(
                ['dia_semana' => $dia],
                [
                    'hora_inicio' => $dados['hora_abertura'],
                    'hora_fim' => $dados['hora_fechamento'],
                    'duracao_slot' => $dados['duracao_minutos'],
                ],
            );
        }
    }

    /**
     * Extras marcados, sem repetir o serviço principal nem nomes iguais.
     *
     * @return list<array{nome: string, duracao_minutos: int, valor: float}>
     */
    private function extrasValidos(array $dados): array
    {
        $vistos = [mb_strtolower(trim((string) $dados['nome_servico']))];
        $extras = [];

        foreach ((array) ($dados['servicos_extras'] ?? []) as $extra) {
            $nome = trim((string) ($extra['nome'] ?? ''));
            $chave = mb_strtolower($nome);

            // O formulário só envia os marcados; sugestões cruas trazem a marcação.
            if (($extra['marcado'] ?? true) === false || $nome === '' || in_array($chave, $vistos, true)) {
                continue;
            }

            $vistos[] = $chave;
            $extras[] = [
                'nome' => $nome,
                'duracao_minutos' => (int) $extra['duracao_minutos'],
                'valor' => (float) $extra['valor'],
            ];
        }

        return $extras;
    }

    private function criarRecurso(Tenant $tenant, array $dados, array $dias): void
    {
        $recurso = $tenant->recursos()->updateOrCreate(
            ['nome' => $dados['nome_item']],
            [
                'valor_hora' => $dados['valor'],
                'duracao_padrao_minutos' => $dados['duracao_minutos'],
                'ativo' => true,
            ],
        );

        foreach ($dias as $dia) {
            $recurso->horariosFuncionamento()->updateOrCreate(
                ['dia_semana' => $dia],
                [
                    'abertura' => $dados['hora_abertura'],
                    'fechamento' => $dados['hora_fechamento'],
                ],
            );
        }
    }

    private function agendaInicial(Tenant $tenant): array
    {
        return match ($tenant->tipo_servico) {
            'quadra' => ['modo' => 'recurso', 'rotulo_recurso' => 'Quadra', 'rotulo_recursos' => 'Quadras'],
            'clinica' => ['modo' => 'combinada', 'rotulo_recurso' => 'Sala', 'rotulo_recursos' => 'Salas'],
            'personalizado' => ['modo' => 'combinada'],
            default => ['modo' => 'profissional'],
        };
    }

    private function diasDoPreset(string $preset): array
    {
        return match ($preset) {
            'segunda_sexta' => [1, 2, 3, 4, 5],
            'todos' => [0, 1, 2, 3, 4, 5, 6],
            default => [1, 2, 3, 4, 5, 6],
        };
    }

    private function horariosSemana(array $dias, string $abertura, string $fechamento): array
    {
        return collect(range(0, 6))->map(fn (int $dia) => [
            'ativo' => in_array($dia, $dias, true),
            'periodos' => in_array($dia, $dias, true)
                ? [['abertura' => $abertura, 'fechamento' => $fechamento]]
                : [],
        ])->all();
    }

    private function regrasDoPreset(string $perfil): array
    {
        return match ($perfil) {
            'flexivel' => [
                'antecedencia_minima_minutos' => 0,
                'antecedencia_maxima_dias' => 60,
                'buffer_entre_agendamentos_minutos' => 0,
                'permite_cliente_remarcar' => true,
                'permite_cliente_cancelar' => true,
                'politica_cancelamento' => null,
            ],
            'protegido' => [
                'antecedencia_minima_minutos' => 120,
                'antecedencia_maxima_dias' => 30,
                'buffer_entre_agendamentos_minutos' => 15,
                'permite_cliente_remarcar' => true,
                'permite_cliente_cancelar' => true,
                'politica_cancelamento' => 'Cancelamentos e remarcações devem ser feitos com pelo menos 2 horas de antecedência.',
            ],
            default => [
                'antecedencia_minima_minutos' => 30,
                'antecedencia_maxima_dias' => 30,
                'buffer_entre_agendamentos_minutos' => 0,
                'permite_cliente_remarcar' => true,
                'permite_cliente_cancelar' => true,
                'politica_cancelamento' => null,
            ],
        };
    }

    private function resumoHorario(string $dias, string $abertura, string $fechamento): string
    {
        $rotulo = match ($dias) {
            'segunda_sexta' => 'Seg–Sex',
            'todos' => 'Todos os dias',
            default => 'Seg–Sáb',
        };

        return "{$rotulo} {$abertura}–{$fechamento}";
    }

    private function rotuloTipo(Tenant $tenant): string
    {
        return $tenant->tipo_servico_personalizado ?: match ($tenant->tipo_servico) {
            'barbeiro' => 'Barbearia',
            'quadra' => 'Quadra esportiva',
            'estetica' => 'Estética',
            'clinica' => 'Clínica',
            'studio' => 'Estúdio',
            default => 'Serviços',
        };
    }
}
