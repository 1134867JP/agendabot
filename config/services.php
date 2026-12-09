<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'claude' => [
        'key' => env('CLAUDE_API_KEY'),
        'model' => env('CLAUDE_MODEL', 'claude-haiku-4-5-20251001'),
    ],

    'evolution' => [
        'url' => env('EVOLUTION_API_URL'),
        'key' => env('EVOLUTION_API_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    'asaas' => [
        'key' => env('ASAAS_API_KEY'),
        'base_url' => env('ASAAS_BASE_URL', 'https://sandbox.asaas.com/api/v3'),
        'sandbox' => env('ASAAS_SANDBOX', true),
        'webhook_secret' => env('ASAAS_WEBHOOK_SECRET'),
        // Menor valor que o Asaas aceita numa cobrança Pix/boleto. Abaixo disso a
        // taxa do bot do mês não é cobrada (fica registrada como dispensada).
        'valor_minimo_cobranca' => (float) env('ASAAS_VALOR_MINIMO_COBRANCA', 5.00),
    ],

    // Dias de teste grátis de um estabelecimento novo (mostrado na página de preços).
    'trial_days' => (int) env('TRIAL_DAYS', 14),

    'error_alerts' => [
        'email' => env('ERROR_ALERT_EMAIL'),
        'throttle_minutes' => env('ERROR_ALERT_THROTTLE_MINUTES', 15),
    ],

    // WhatsApp Cloud API (Meta). Vazio = a opção fica desabilitada no painel.
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        // Configuração do Embedded Signup (Facebook Login for Business).
        'config_id' => env('META_CONFIG_ID'),
        'graph_version' => env('META_GRAPH_VERSION', 'v24.0'),
        // Texto escolhido por você no painel da Meta para o handshake do webhook.
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        // Template aprovado (categoria Utility, idioma pt_BR) com 2 botões de resposta rápida.
        'template_lembrete' => env('META_TEMPLATE_LEMBRETE', 'lembrete_confirmacao'),
        'template_idioma' => env('META_TEMPLATE_IDIOMA', 'pt_BR'),
    ],

    'monitor' => [
        'token' => env('MONITOR_API_TOKEN'),
    ],

    // Notificações push do painel (Web Push / VAPID). Gere as chaves com
    // `php artisan push:gerar-chaves`. Sem chaves, o push fica desligado.
    // Atualização do painel por Server-Sent Events. Cada conexão aberta ocupa
    // um worker do PHP pela duração do ciclo; desligue para voltar ao polling.
    'tempo_real' => [
        'sse' => env('TEMPO_REAL_SSE', true),
        'duracao_segundos' => env('TEMPO_REAL_DURACAO', 25),
        'intervalo_segundos' => env('TEMPO_REAL_INTERVALO', 2),
    ],

    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://agendou.app')),
    ],

];
