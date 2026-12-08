<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use App\Services\ConversaSyncService;
use App\Services\EvolutionApiService;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Provedor atual: delega ao EvolutionApiService sem reescrever a lógica HTTP. */
class EvolutionProvider implements WhatsAppProvider
{
    public function __construct(
        private readonly EvolutionApiService $evolution,
        private readonly ConversaSyncService $sync,
    ) {}

    public function nome(): string
    {
        return 'evolution';
    }

    public function enviarTexto(Tenant $tenant, string $telefone, string $texto): EnvioResultado
    {
        $instancia = (string) $tenant->evolution_instance;
        if ($instancia === '') {
            return EnvioResultado::falha('O tenant não tem instância da Evolution API configurada.');
        }

        try {
            $enviado = $this->evolution->enviarMensagem($instancia, $telefone, $texto);
        } catch (Throwable $e) {
            return EnvioResultado::falha($e->getMessage());
        }

        if (! $enviado) {
            return EnvioResultado::falha('A Evolution API não confirmou o envio da mensagem.');
        }

        return EnvioResultado::ok(is_string($enviado) ? $enviado : null);
    }

    /**
     * A Evolution não tem suporte confiável a botões nativos no WhatsApp comum,
     * então as opções viram texto numerado e o cliente responde pelo número ou
     * pelo título (ex.: "1" ou "SIM"). O webhook devolve apenas o texto.
     */
    public function enviarBotoes(Tenant $tenant, string $telefone, string $texto, array $botoes): EnvioResultado
    {
        $linhas = [];
        foreach (array_values($botoes) as $i => $botao) {
            $linhas[] = ($i + 1).' - '.$botao->titulo;
        }

        $corpo = $linhas === [] ? $texto : $texto."\n\n".implode("\n", $linhas);

        return $this->enviarTexto($tenant, $telefone, $corpo);
    }

    /** A Evolution não usa templates: envia o texto alternativo como está. */
    public function enviarTemplate(Tenant $tenant, string $telefone, string $template, array $parametrosCorpo, array $botoes, string $textoAlternativo): EnvioResultado
    {
        return $this->enviarTexto($tenant, $telefone, $textoAlternativo);
    }

    public function status(Tenant $tenant): StatusConexao
    {
        $bruto = $this->evolution->statusInstancia((string) $tenant->evolution_instance);

        return new StatusConexao(match ($bruto) {
            'open' => StatusConexao::CONECTADO,
            'connecting' => StatusConexao::CONECTANDO,
            'close' => StatusConexao::DESCONECTADO,
            default => StatusConexao::DESCONHECIDO,
        }, $bruto);
    }

    /** Evento `messages.upsert` da Evolution v2 (data como objeto ou lista). */
    public function normalizarWebhook(array $payload): ?MensagemRecebida
    {
        $msgData = data_get($payload, 'data');
        if (is_array($msgData) && isset($msgData[0])) {
            $msgData = $msgData[0]; // v2 às vezes envolve em array
        }
        if (! is_array($msgData)) {
            return null;
        }

        // Grupos: o participante nunca deve virar conversa privada, então descarte
        // pelo JID do chat antes de resolver o telefone.
        $remoteJid = (string) data_get($msgData, 'key.remoteJid', '');
        if (str_contains($remoteJid, '@g.us')) {
            Log::info('WEBHOOK_GROUP_MESSAGE_IGNORED');

            return null;
        }

        // Pode vir @lid: usa o número alternativo real; ignora newsletters e ids sem telefone.
        $telefone = $this->sync->resolverTelefoneMensagem($msgData);
        if (! $telefone) {
            return null;
        }

        $messageType = data_get($msgData, 'messageType');

        $tipoMidia = match ($messageType) {
            'imageMessage' => 'imagem',
            'audioMessage' => 'audio',
            'videoMessage' => 'video',
            'documentMessage' => 'documento',
            'stickerMessage' => 'sticker',
            default => null,
        };

        // Texto real para textos; texto sintético para o Claude reagir a mídias.
        $texto = match (true) {
            $messageType === 'conversation' => data_get($msgData, 'message.conversation'),
            $messageType === 'extendedTextMessage' => data_get($msgData, 'message.extendedTextMessage.text'),
            $tipoMidia === 'imagem' => data_get($msgData, 'message.imageMessage.caption') ?: '[imagem]',
            $tipoMidia === 'audio' => '[áudio]',
            $tipoMidia === 'video' => data_get($msgData, 'message.videoMessage.caption') ?: '[vídeo]',
            $tipoMidia === 'documento' => data_get($msgData, 'message.documentMessage.fileName') ?: '[documento]',
            $tipoMidia === 'sticker' => '[figurinha]',
            default => null,
        };

        if (! $texto) {
            Log::info('WEBHOOK_SKIP', ['tipo' => $messageType]);

            return null;
        }

        return new MensagemRecebida(
            telefone: $telefone,
            texto: (string) $texto,
            idExterno: data_get($msgData, 'key.id'),
            fromMe: (bool) data_get($msgData, 'key.fromMe'),
            tipo: $tipoMidia ?? 'texto',
            pushName: data_get($msgData, 'pushName') ?: null,
        );
    }
}
