<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\WhatsApp\MetaCloudProvider;
use App\Services\WhatsApp\ProcessadorMensagemRecebida;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Webhook único da Meta (um app para todos os tenants); o tenant vem do phone_number_id. */
class MetaWebhookController extends Controller
{
    /** Handshake de cadastro do webhook no painel da Meta. */
    public function verificar(Request $request): Response
    {
        $esperado = (string) config('services.meta.webhook_verify_token');
        $enviado = (string) $request->query('hub_verify_token', '');

        if ($request->query('hub_mode') === 'subscribe' && $esperado !== '' && hash_equals($esperado, $enviado)) {
            return response((string) $request->query('hub_challenge', ''), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function handle(Request $request, MetaCloudProvider $provider, ProcessadorMensagemRecebida $processador): Response
    {
        $segredo = (string) config('services.meta.app_secret');
        $corpo = $request->getContent();
        $assinatura = (string) $request->header('X-Hub-Signature-256', '');

        $esperada = 'sha256='.hash_hmac('sha256', $corpo, $segredo);
        if ($segredo === '' || $assinatura === '' || ! hash_equals($esperada, $assinatura)) {
            Log::warning('WEBHOOK_META_UNAUTHORIZED');

            return response('Forbidden', 403);
        }

        $dados = json_decode($corpo, true);
        if (! is_array($dados)) {
            return response('ok');
        }

        foreach ((array) data_get($dados, 'entry', []) as $entrada) {
            foreach ((array) data_get($entrada, 'changes', []) as $mudanca) {
                $valor = (array) data_get($mudanca, 'value', []);
                $phoneNumberId = (string) data_get($valor, 'metadata.phone_number_id', '');
                if ($phoneNumberId === '') {
                    continue;
                }

                $tenant = Tenant::query()
                    ->where('ativo', true)
                    ->where('whatsapp_provider', WhatsAppManager::META_CLOUD)
                    ->where('meta_phone_number_id', $phoneNumberId)
                    ->first();
                if (! $tenant) {
                    Log::info('WEBHOOK_META_TENANT_NAO_ENCONTRADO', ['phone_number_id' => $phoneNumberId]);

                    continue;
                }

                foreach ($provider->normalizarValor($valor) as $recebida) {
                    try {
                        $processador->processar($tenant, $recebida);
                    } catch (Throwable $e) {
                        // Responder 200 mesmo assim: a Meta reenviaria o lote inteiro.
                        report($e);
                    }
                }
            }
        }

        return response('ok');
    }
}
