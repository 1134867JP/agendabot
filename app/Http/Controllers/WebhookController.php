<?php

namespace App\Http\Controllers;

use App\Jobs\BackupELimparHistoricoJob;
use App\Jobs\SincronizarConversasWhatsappJob;
use App\Models\Tenant;
use App\Services\ConversaSyncService;
use App\Services\WhatsApp\EvolutionProvider;
use App\Services\WhatsApp\ProcessadorMensagemRecebida;
use App\Services\WhatsAppSyncState;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function handle(
        Request $request,
        string $tenantSlug,
        ConversaSyncService $sync,
        WhatsAppSyncState $syncState,
        EvolutionProvider $provider,
        ProcessadorMensagemRecebida $processador,
    ): Response {
        $tenant = Tenant::where('slug', $tenantSlug)
            ->where('ativo', true)
            ->first();

        $providedToken = (string) $request->header('X-Webhook-Token', '');
        if ($providedToken === '' && str_starts_with($request->header('Authorization', ''), 'Bearer ')) {
            $providedToken = substr($request->header('Authorization'), 7);
        }

        // Slug inexistente/inativo e token inválido respondem igual (401): quem não tem o
        // token não consegue descobrir quais estabelecimentos existem. O hash_equals roda
        // sempre, para o tempo de resposta também não denunciar o slug.
        $tokenEsperado = (string) ($tenant?->webhook_token ?? '');
        $tokenConfere = hash_equals($tokenEsperado !== '' ? $tokenEsperado : str_repeat("\0", 64), $providedToken);

        if (! $tenant || $tokenEsperado === '' || $providedToken === '' || ! $tokenConfere) {
            Log::warning('WEBHOOK_UNAUTHORIZED', ['tenant_id' => $tenant?->id, 'slug' => $tenant ? null : $tenantSlug]);

            return response('Unauthorized', 401);
        }

        $data = $request->json()->all();

        // Log para debug do formato Evolution v2
        Log::debug('WEBHOOK_RECEIVED', ['tenant_id' => $tenant->id, 'event' => data_get($data, 'event')]);

        // Atualizar status de conexão quando WhatsApp conecta/desconecta
        $event = data_get($data, 'event');
        if ($event === 'connection.update' || $event === 'CONNECTION_UPDATE') {
            $state = data_get($data, 'data.state') ?? data_get($data, 'data.instance.state');
            $conectado = $state === 'open';
            if ($tenant->whatsapp_conectado !== $conectado) {
                $tenant->update(['whatsapp_conectado' => $conectado]);
                Log::info('WHATSAPP_CONNECTION_UPDATE', ['tenant' => $tenantSlug, 'state' => $state, 'conectado' => $conectado]);

                if ($conectado) {
                    // Ao conectar: importar histórico em background
                    $executionId = $syncState->iniciar($tenant);
                    SincronizarConversasWhatsappJob::dispatch($tenant, $executionId)->onQueue('sync');
                } else {
                    // Ao desconectar: fazer backup e limpar histórico do banco
                    BackupELimparHistoricoJob::dispatch($tenant)->onQueue('maintenance');
                }
            }

            return response('ok');
        }

        // Chats/contatos novos ou atualizados fora do fluxo de mensagem (nome, criação de conversa)
        if ($event === 'chats.upsert' || $event === 'CHATS_UPSERT') {
            foreach ($this->normalizarLista(data_get($data, 'data')) as $chat) {
                $sync->upsertChatLeve($tenant, $chat);
            }

            return response('ok');
        }

        if ($event === 'contacts.upsert' || $event === 'CONTACTS_UPSERT') {
            foreach ($this->normalizarLista(data_get($data, 'data')) as $contato) {
                $sync->processarContatoLeve($tenant, $contato);
            }

            return response('ok');
        }

        if (! in_array($event, ['messages.upsert', 'MESSAGES_UPSERT'], true)) {
            return response('ok');
        }

        // Este endpoint é o webhook da Evolution: o parsing é do EvolutionProvider.
        $recebida = $provider->normalizarWebhook($data);
        if (! $recebida) {
            return response('ok');
        }

        $processador->processar($tenant, $recebida);

        return response('ok');
    }

    /**
     * Evolution API às vezes envia um único objeto em "data", às vezes uma lista.
     * Normaliza para sempre iterar uma lista de arrays.
     */
    private function normalizarLista(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        return array_is_list($data) ? array_filter($data, 'is_array') : [$data];
    }
}
