<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;

/**
 * Operações de WhatsApp comuns a todos os provedores. Operações exclusivas de um
 * provedor (instância, QR code, histórico da Evolution etc.) ficam no serviço dele.
 */
interface WhatsAppProvider
{
    /** Identificador gravado em tenants.whatsapp_provider. */
    public function nome(): string;

    public function enviarTexto(Tenant $tenant, string $telefone, string $texto): EnvioResultado;

    /**
     * Mensagem com botões de resposta rápida. Provedores sem suporte confiável a
     * botões degradam para texto com as opções numeradas.
     *
     * @param  list<BotaoResposta>  $botoes
     */
    public function enviarBotoes(Tenant $tenant, string $telefone, string $texto, array $botoes): EnvioResultado;

    /**
     * Mensagem de template aprovado (única que a Meta aceita fora da janela de 24h).
     * `$textoAlternativo` é o corpo já renderizado: provedores sem templates (Evolution)
     * enviam esse texto no lugar.
     *
     * @param  list<string>  $parametrosCorpo  valores de {{1}}, {{2}}… do corpo
     * @param  list<BotaoResposta>  $botoes  botões de resposta rápida (id = payload)
     */
    public function enviarTemplate(
        Tenant $tenant,
        string $telefone,
        string $template,
        array $parametrosCorpo,
        array $botoes,
        string $textoAlternativo,
    ): EnvioResultado;

    public function status(Tenant $tenant): StatusConexao;

    /** Normaliza o payload do webhook; null quando o evento deve ser ignorado. */
    public function normalizarWebhook(array $payload): ?MensagemRecebida;
}
