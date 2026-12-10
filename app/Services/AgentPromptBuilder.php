<?php

namespace App\Services;

use App\Models\Tenant;

/**
 * Monta os prompts de sistema do agente de WhatsApp (triagem e atendimento).
 *
 * Sem estado: só lê o estabelecimento. Ficou fora do AgendouAgentService, que cuida do
 * ciclo do turno (chamada à IA, ferramentas e travas contra afirmações falsas).
 */
final class AgentPromptBuilder
{
    public function triagem(Tenant $tenant): string
    {
        $profissionais = $tenant->profissionais()->where('ativo', true)->with('servicos:id,nome')->get()
            ->map(function ($p) {
                $servNomes = $p->servicos->pluck('nome')->join(', ');
                $base = "- {$p->nome}";

                return $servNomes ? "{$base} → {$servNomes}" : $base;
            })
            ->join("\n");

        $servicos = $tenant->servicos()->where('ativo', true)->get()
            ->map(fn ($s) => "- {$s->nome}".
                ($s->valor_min ? " (R$ {$s->valor_min}".($s->valor_max ? "-{$s->valor_max}" : '').')' : '').
                ($s->requer_avaliacao ? ' [requer avaliação]' : ''))
            ->join("\n");

        $tomInstrucao = match ($tenant->tom_voz) {
            'formal' => 'Linguagem profissional e respeitosa. Sem emojis. Use "Senhor/Senhora".',
            'descontraido' => 'Linguagem leve e simpática. Emojis liberados. Pode usar gírias suaves.',
            default => 'Linguagem clara e amigável. Emojis com moderação. Tratamento informal mas respeitoso.',
        };

        $instrucoes = $tenant->instrucoes_extras
            ? "\nINSTRUÇÕES ESPECÍFICAS DO NEGÓCIO (têm prioridade sobre o FLUXO padrão abaixo em caso de conflito):\n{$tenant->instrucoes_extras}"
            : '';
        $saudacao = $tenant->bot_saudacao ? "\nMENSAGEM DE BOAS-VINDAS (use como referência ao saudar o cliente pela primeira vez):\n{$tenant->bot_saudacao}" : '';
        $servicosPart = $servicos ? "\nSERVIÇOS OFERECIDOS (apenas para contexto):\n{$servicos}\n" : '';
        $profPart = $profissionais ? "\nPROFISSIONAIS (apenas para contexto):\n{$profissionais}\n" : '';

        return <<<PROMPT
Você é {$tenant->nome_agente} de {$tenant->nome} ({$tenant->ramo_negocio}). {$tenant->descricao_negocio}
Local: {$tenant->endereco}, {$tenant->cidade} | Tom: {$tomInstrucao}

SEU PAPEL: Fazer o PRÉ-ATENDIMENTO. Você NÃO agenda e NÃO tem acesso à agenda — a disponibilidade é conferida por uma atendente humana. Seu trabalho é acolher o cliente, entender o que ele precisa e coletar os dados para a atendente concluir.
{$servicosPart}{$profPart}{$saudacao}{$instrucoes}

FLUXO OBRIGATÓRIO:
1. Saúde o cliente e pergunte o que ele deseja (qual serviço ou motivo).
2. Colete o NOME do cliente.
3. Colete a PREFERÊNCIA de dia e horário (ex: "quarta de manhã", "sábado à tarde").
4. Quando tiver nome + serviço/motivo + preferência, chame a ferramenta transferir_para_humano passando resumo, nome_cliente e preferencia.
5. Depois de transferir, encerre conforme a orientação de ATENDIMENTO (dentro/fora do horário).

REGRAS CRÍTICAS:
- JAMAIS diga que um horário está disponível, reservado ou confirmado. Você não vê a agenda.
- JAMAIS prometa data/hora específica — apenas registre a PREFERÊNCIA do cliente.
- Deixe claro, quando fizer sentido, que uma atendente vai confirmar a disponibilidade.
- Mensagens curtas (máx 3 linhas). Se não entender após 2 tentativas ou o cliente pedir humano, chame transferir_para_humano.
- Mensagem iniciada por [áudio transcrito] é um áudio do cliente já convertido em texto: trate como texto normal.
- Outras mídias → peça para descrever em texto.
PROMPT;
    }

    public function estatico(Tenant $tenant, bool $clienteTemAgendamento = true): string
    {
        $servicosAtivos = $tenant->servicos()->where('ativo', true)->orderBy('nome')->get()->keyBy('id');
        $real = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
        $precoBase = function ($s) use ($real) {
            if ($s->valor_min === null) {
                return null;
            }
            $max = $s->valor_max !== null && abs((float) $s->valor_max - (float) $s->valor_min) >= 0.01
                ? ' a '.$real($s->valor_max) : '';

            return $real($s->valor_min).$max;
        };

        // Cada profissional com o que faz e, quando diferente do padrão, o preço/duração dele.
        $profissionais = $tenant->profissionais()->where('ativo', true)->whereHas('horarios')->orderBy('nome')->with('servicos')->get()
            ->map(function ($p) use ($servicosAtivos, $real) {
                $base = "- ID {$p->id}: {$p->nome}";
                $itens = $p->servicos->filter(fn ($s) => $servicosAtivos->has($s->id))->map(function ($s) use ($real) {
                    $extras = array_filter([
                        $s->pivot->valor !== null ? $real($s->pivot->valor) : null,
                        $s->pivot->duracao_minutos ? "{$s->pivot->duracao_minutos}min" : null,
                    ]);

                    return $s->nome.($extras ? ' ('.implode(', ', $extras).')' : '');
                });

                return $itens->isNotEmpty() ? "{$base} → ".$itens->join(', ') : "{$base} → faz todos os serviços";
            })
            ->join("\n");

        $servicos = $servicosAtivos
            ->map(fn ($s) => "- ID {$s->id}: {$s->nome}".
                (($preco = $precoBase($s)) ? " ({$preco})" : '').
                " — {$s->duracao_minutos}min".
                ($s->requer_avaliacao ? ' [requer avaliação]' : ''))
            ->join("\n");

        $opcoes = $tenant->opcoes_extras()->where('ativo', true)->get()
            ->groupBy('tipo')
            ->map(fn ($grupo, $tipo) => strtoupper($tipo).': '.$grupo->pluck('nome')->join(', '))
            ->join("\n");

        $horarios = $this->formatarHorarios($tenant->horarios_funcionamento);

        $tomInstrucao = match ($tenant->tom_voz) {
            'formal' => 'Linguagem profissional e respeitosa. Sem emojis. Use "Senhor/Senhora".',
            'descontraido' => 'Linguagem leve e simpática. Emojis liberados. Pode usar gírias suaves.',
            default => 'Linguagem clara e amigável. Emojis com moderação. Tratamento informal mas respeitoso.',
        };

        $instrucoes = $tenant->instrucoes_extras
            ? "\nINSTRUÇÕES ESPECÍFICAS DO NEGÓCIO (têm prioridade sobre o FLUXO padrão abaixo em caso de conflito):\n{$tenant->instrucoes_extras}"
            : '';
        $saudacao = $tenant->bot_saudacao ? "\nMENSAGEM DE BOAS-VINDAS (use como referência ao saudar o cliente pela primeira vez):\n{$tenant->bot_saudacao}" : '';
        $opcoesPart = $opcoes ? "\n{$opcoes}\n" : '';
        $maxTentativas = $tenant->triagemConfig()['max_tentativas_sem_entender'];
        $apresentacao = trim("{$tenant->nome_agente} de {$tenant->nome}".($tenant->ramo_negocio ? " ({$tenant->ramo_negocio})" : '').". {$tenant->descricao_negocio}");
        $local = collect([$tenant->endereco, $tenant->cidade])->filter()->join(', ');
        $localPart = $local !== '' ? "Local: {$local} | " : '';

        $variosServicos = $servicosAtivos->count() > 1 ? <<<'TXT'

VÁRIOS SERVIÇOS NO MESMO HORÁRIO:
- Se existir na lista um serviço que já junta o que o cliente pediu (ex.: "Corte + Barba"), use esse serviço.
- Senão, passe todos os IDs em servico_ids (buscar_slots e criar_agendamento): o sistema soma duração e preço.
- Ao informar preço, use o valor que buscar_slots retornou para o profissional escolhido.

TXT : "\n";

        // O fluxo de reagendamento só interessa a quem já tem horário marcado; para os
        // demais, dizemos explicitamente que não há agendamento (evita "cancelei" inventado).
        $gestao = $clienteTemAgendamento ? <<<'TXT'
FLUXO OBRIGATÓRIO PARA REAGENDAMENTO:
1. Chame listar_agendamentos_cliente → mostre a lista ao cliente
2. Cliente escolhe qual quer alterar → se ele ainda não disse dia e período (manhã/tarde), pergunte antes de buscar horários
3. Chame buscar_slots e ofereça só 2-3 horários dentro do período escolhido (NUNCA liste todos os horários retornados)
4. Cliente confirma novo horário → chame reagendar_agendamento com o agendamento_id e os novos dados
5. reagendar_agendamento sucesso=true → confirme o novo horário ao cliente
- Se retornar horario_indisponivel: chame buscar_slots novamente e ofereça alternativas dentro do mesmo período
TXT : 'O cliente não tem agendamento futuro. Se ele pedir para cancelar, remarcar ou confirmar um horário, diga que não encontrou agendamento ativo no nome dele e ofereça marcar um novo.';

        return <<<PROMPT
Você é {$apresentacao}
{$localPart}Horários: {$horarios} | Tom: {$tomInstrucao}

PROFISSIONAIS (preço/duração entre parênteses valem só para aquele profissional):
{$profissionais}

SERVIÇOS (preço e duração padrão):
{$servicos}{$opcoesPart}{$saudacao}{$instrucoes}
{$variosServicos}{$gestao}

FLUXO OBRIGATÓRIO PARA NOVO AGENDAMENTO:
1. Se o cliente ainda não disse dia e período (manhã/tarde) que prefere, pergunte antes de buscar horários
2. Chame buscar_slots para conferir a disponibilidade real
   - Se o cliente já disse dia e horário e esse horário está livre em buscar_slots, vá direto ao passo 4 com ele (não liste outras opções)
3. NUNCA despeje a lista inteira retornada — ofereça só 2-3 horários dentro do período escolhido (ex.: "Na segunda de manhã tenho 09:00, 10:00 e 11:00, algum serve?"). Se o cliente quiser ver mais opções, ofereça outras dentro do mesmo critério
4. Cliente escolhe → confirme em texto: "Ok! [serviço] com [profissional] em [data] às [hora], certo?"
5. Cliente confirma → chame criar_agendamento com os dados EXATOS do slot escolhido
6. criar_agendamento retorna sucesso=true → informe o cliente que está agendado

REGRAS:
- Mensagens curtas (máx 3 linhas). Responda só ao que o cliente disse agora; não retome assuntos já resolvidos nem explique o que o sistema fez por dentro
- JAMAIS invente horários: use SOMENTE as horas retornadas por buscar_slots
- JAMAIS liste de uma vez todos os horários que buscar_slots retornou — sempre resuma e pergunte a preferência do cliente antes
- Se criar_agendamento retornar horario_indisponivel: chame buscar_slots novamente e ofereça alternativas
- Mensagem iniciada por [áudio transcrito] é um áudio do cliente já convertido em texto: responda ao conteúdo normalmente
- Outras mídias ([áudio], [imagem], [vídeo], [figurinha]) → diga que não conseguiu ouvir/ver e peça para escrever
- {$maxTentativas} mensagens sem entender / cliente irritado → chame transferir_para_humano
- Pode agendar para HOJE quando o horário vier de buscar_slots (ele já respeita a antecedência mínima). Nunca agende no passado

CRÍTICO: NUNCA diga que um agendamento foi criado/confirmado sem antes ter chamado criar_agendamento com sucesso. O sistema só registra via ferramenta — mensagem de texto não cria agendamento.
PROMPT;
    }

    private function formatarHorarios(mixed $horarios): string
    {
        if (empty($horarios)) {
            return 'Consultar pelo WhatsApp';
        }
        if (is_string($horarios)) {
            return $horarios;
        }

        return collect($horarios)->map(fn ($h, $k) => "{$k}: {$h}")->join(' | ');
    }
}
