<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** WhatsApp Cloud API oficial da Meta (Graph API), com as credenciais de cada tenant. */
class MetaCloudProvider implements WhatsAppProvider
{
    public function nome(): string
    {
        return WhatsAppManager::META_CLOUD;
    }

    public static function urlBase(): string
    {
        return 'https://graph.facebook.com/'.config('services.meta.graph_version', 'v24.0');
    }

    public function enviarTexto(Tenant $tenant, string $telefone, string $texto): EnvioResultado
    {
        return $this->enviar($tenant, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->numero($telefone),
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $texto],
        ]);
    }

    /** Até 3 botões; título com no máximo 20 caracteres (limites da Meta). */
    public function enviarBotoes(Tenant $tenant, string $telefone, string $texto, array $botoes): EnvioResultado
    {
        $botoes = array_slice(array_values($botoes), 0, 3);
        if ($botoes === []) {
            return $this->enviarTexto($tenant, $telefone, $texto);
        }

        return $this->enviar($tenant, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->numero($telefone),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => mb_substr($texto, 0, 1024)],
                'action' => ['buttons' => array_map(fn (BotaoResposta $b) => [
                    'type' => 'reply',
                    'reply' => ['id' => mb_substr($b->id, 0, 256), 'title' => mb_substr($b->titulo, 0, 20)],
                ], $botoes)],
            ],
        ]);
    }

    /**
     * Modelo do pedido de confirmação (lembrete). Mensagem automática fora da
     * janela de 24h só sai como modelo aprovado, e o modelo vive na conta do
     * WhatsApp Business de cada estabelecimento: é criado ao conectar.
     * Parâmetros: {{1}} nome do cliente, {{2}} quando, {{3}} estabelecimento.
     * A ordem dos botões é a mesma do envio (0 = Confirmar, 1 = Cancelar).
     */
    public static function definicaoTemplateLembrete(): array
    {
        return [
            'name' => (string) config('services.meta.template_lembrete', 'lembrete_confirmacao'),
            'language' => (string) config('services.meta.template_idioma', 'pt_BR'),
            'category' => 'UTILITY',
            'components' => [
                [
                    'type' => 'BODY',
                    'text' => 'Olá, {{1}}! Passando para lembrar do seu horário {{2}} em {{3}}. Toque em um dos botões abaixo para confirmar ou cancelar.',
                    'example' => ['body_text' => [['Maria', 'amanhã às 14:00', 'Barbearia do João']]],
                ],
                [
                    'type' => 'BUTTONS',
                    'buttons' => [
                        ['type' => 'QUICK_REPLY', 'text' => 'Confirmar'],
                        ['type' => 'QUICK_REPLY', 'text' => 'Cancelar'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Cria o modelo do lembrete na conta do estabelecimento e manda para
     * aprovação da Meta. Já existir conta como sucesso.
     */
    public function garantirTemplateLembrete(Tenant $tenant): EnvioResultado
    {
        if (! $tenant->temCredenciaisMeta() || blank($tenant->meta_waba_id)) {
            return EnvioResultado::falha('O WhatsApp oficial da Meta não está conectado neste estabelecimento.');
        }

        try {
            $resposta = $this->http($tenant)->post(
                self::urlBase().'/'.$tenant->meta_waba_id.'/message_templates',
                self::definicaoTemplateLembrete(),
            );
        } catch (Throwable $e) {
            return EnvioResultado::falha('Não foi possível falar com a Meta: '.$e->getMessage());
        }

        if ($resposta->successful()) {
            return EnvioResultado::ok($resposta->json('id'));
        }

        // 2388024: já existe modelo com esse nome e idioma.
        $subcodigo = (int) $resposta->json('error.error_subcode');
        $mensagem = mb_strtolower((string) $resposta->json('error.error_user_msg').' '.(string) $resposta->json('error.message'));
        if ($subcodigo === 2388024 || str_contains($mensagem, 'already exists') || str_contains($mensagem, 'já existe')) {
            return EnvioResultado::ok(null);
        }

        return EnvioResultado::falha($this->mensagemDeErro($resposta));
    }

    public function enviarTemplate(Tenant $tenant, string $telefone, string $template, array $parametrosCorpo, array $botoes, string $textoAlternativo): EnvioResultado
    {
        $componentes = [];
        if ($parametrosCorpo !== []) {
            $componentes[] = [
                'type' => 'body',
                'parameters' => array_map(fn ($valor) => ['type' => 'text', 'text' => (string) $valor], array_values($parametrosCorpo)),
            ];
        }
        foreach (array_values($botoes) as $i => $botao) {
            $componentes[] = [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => (string) $i,
                'parameters' => [['type' => 'payload', 'payload' => $botao->id]],
            ];
        }

        return $this->enviar($tenant, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->numero($telefone),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => config('services.meta.template_idioma', 'pt_BR')],
                'components' => $componentes,
            ],
        ]);
    }

    public function status(Tenant $tenant): StatusConexao
    {
        if (! $tenant->temCredenciaisMeta()) {
            return new StatusConexao(StatusConexao::DESCONECTADO, 'sem credenciais');
        }

        try {
            $resposta = $this->http($tenant)->get(self::urlBase().'/'.$tenant->meta_phone_number_id, [
                'fields' => 'display_phone_number,verified_name,status,quality_rating',
            ]);
        } catch (Throwable $e) {
            return new StatusConexao(StatusConexao::DESCONHECIDO, $e->getMessage());
        }

        if (! $resposta->successful()) {
            // 190 = token inválido/expirado: a conexão caiu e precisa ser refeita.
            $estado = (int) $resposta->json('error.code') === 190 ? StatusConexao::DESCONECTADO : StatusConexao::DESCONHECIDO;

            return new StatusConexao($estado, $this->mensagemDeErro($resposta));
        }

        $bruto = strtoupper((string) $resposta->json('status', ''));

        return new StatusConexao(match ($bruto) {
            'CONNECTED' => StatusConexao::CONECTADO,
            'PENDING' => StatusConexao::CONECTANDO,
            'DISCONNECTED', 'FLAGGED', 'RESTRICTED', 'BANNED', 'DELETED' => StatusConexao::DESCONECTADO,
            // Sem o campo `status` a consulta funcionou: o número existe e o token vale.
            '' => StatusConexao::CONECTADO,
            default => StatusConexao::DESCONHECIDO,
        }, $bruto ?: null);
    }

    /** Lista de mensagens do corpo todo (várias entradas/mudanças) — a primeira, para a interface. */
    public function normalizarWebhook(array $payload): ?MensagemRecebida
    {
        return $this->normalizarCorpo($payload)[0] ?? null;
    }

    /**
     * Todas as mensagens do webhook (`entry[].changes[].value`). Statuses de
     * entrega/leitura e tipos sem texto útil (localização, reação…) são ignorados.
     *
     * @return list<MensagemRecebida>
     */
    public function normalizarCorpo(array $payload): array
    {
        $saida = [];
        foreach ((array) data_get($payload, 'entry', []) as $entrada) {
            foreach ((array) data_get($entrada, 'changes', []) as $mudanca) {
                foreach ($this->normalizarValor((array) data_get($mudanca, 'value', [])) as $mensagem) {
                    $saida[] = $mensagem;
                }
            }
        }

        return $saida;
    }

    /** @return list<MensagemRecebida> */
    public function normalizarValor(array $valor): array
    {
        $nomes = [];
        foreach ((array) data_get($valor, 'contacts', []) as $contato) {
            if ($wa = data_get($contato, 'wa_id')) {
                $nomes[(string) $wa] = data_get($contato, 'profile.name');
            }
        }

        $saida = [];

        // Coexistência: o que o dono responde pelo app WhatsApp Business do celular
        // chega como eco (campo smb_message_echoes). Vira fromMe, como na Evolution,
        // e o bot pausa naquela conversa. O cliente é o destinatário ("to").
        foreach ((array) data_get($valor, 'message_echoes', []) as $eco) {
            $telefone = preg_replace('/\D+/', '', (string) data_get($eco, 'to', '')) ?? '';
            [$texto, $tipo] = $this->conteudo((array) $eco);
            if ($telefone === '' || $texto === null || $texto === '') {
                continue;
            }

            $saida[] = new MensagemRecebida(
                telefone: $telefone,
                texto: $texto,
                idExterno: data_get($eco, 'id'),
                fromMe: true,
                tipo: $tipo,
                pushName: null,
                payloadBotao: null,
            );
        }

        foreach ((array) data_get($valor, 'messages', []) as $msg) {
            $telefone = preg_replace('/\D+/', '', (string) data_get($msg, 'from', '')) ?? '';
            if ($telefone === '') {
                continue;
            }

            [$texto, $tipo, $payload] = $this->conteudo((array) $msg);
            if ($texto === null || $texto === '') {
                Log::info('WEBHOOK_META_SKIP', ['tipo' => data_get($msg, 'type')]);

                continue;
            }

            $saida[] = new MensagemRecebida(
                telefone: $telefone,
                texto: $texto,
                idExterno: data_get($msg, 'id'),
                fromMe: false,
                tipo: $tipo,
                pushName: ($nomes[$telefone] ?? null) ?: null,
                payloadBotao: $payload,
            );
        }

        return $saida;
    }

    /** @return array{0: ?string, 1: string, 2: ?string} texto, tipo interno, payload do botão */
    private function conteudo(array $msg): array
    {
        $tipo = (string) data_get($msg, 'type');

        return match ($tipo) {
            'text' => [data_get($msg, 'text.body'), 'texto', null],
            'interactive' => match (data_get($msg, 'interactive.type')) {
                'button_reply' => [data_get($msg, 'interactive.button_reply.title'), 'texto', data_get($msg, 'interactive.button_reply.id')],
                'list_reply' => [data_get($msg, 'interactive.list_reply.title'), 'texto', data_get($msg, 'interactive.list_reply.id')],
                default => [null, 'texto', null],
            },
            // Resposta a botão de template (quick_reply).
            'button' => [data_get($msg, 'button.text') ?: data_get($msg, 'button.payload'), 'texto', data_get($msg, 'button.payload')],
            'image' => [data_get($msg, 'image.caption') ?: '[imagem]', 'imagem', null],
            'audio' => ['[áudio]', 'audio', null],
            'video' => [data_get($msg, 'video.caption') ?: '[vídeo]', 'video', null],
            'document' => [data_get($msg, 'document.filename') ?: '[documento]', 'documento', null],
            'sticker' => ['[figurinha]', 'sticker', null],
            default => [null, 'texto', null],
        };
    }

    private function enviar(Tenant $tenant, array $corpo): EnvioResultado
    {
        if (! $tenant->temCredenciaisMeta()) {
            return EnvioResultado::falha('O WhatsApp oficial da Meta não está conectado neste estabelecimento.');
        }

        try {
            $resposta = $this->http($tenant)->post(self::urlBase().'/'.$tenant->meta_phone_number_id.'/messages', $corpo);
        } catch (Throwable $e) {
            return EnvioResultado::falha('Não foi possível falar com a Meta: '.$e->getMessage());
        }

        if (! $resposta->successful()) {
            return EnvioResultado::falha($this->mensagemDeErro($resposta));
        }

        return EnvioResultado::ok($resposta->json('messages.0.id'));
    }

    private function http(Tenant $tenant): PendingRequest
    {
        return Http::withToken((string) $tenant->meta_access_token)->acceptJson()->timeout(15);
    }

    private function mensagemDeErro(Response $resposta): string
    {
        $mensagem = $resposta->json('error.message') ?: 'HTTP '.$resposta->status();
        $codigo = $resposta->json('error.code');

        return 'Meta: '.$mensagem.($codigo ? " (código {$codigo})" : '');
    }

    private function numero(string $telefone): string
    {
        return preg_replace('/\D+/', '', $telefone) ?? '';
    }
}
