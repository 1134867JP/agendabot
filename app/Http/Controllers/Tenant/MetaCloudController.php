<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\WhatsApp\MetaCloudProvider;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Embedded Signup (com coexistência) da WhatsApp Cloud API. Apenas admin do tenant. */
class MetaCloudController extends Controller
{
    public static function configurado(): bool
    {
        return filled(config('services.meta.app_id'))
            && filled(config('services.meta.app_secret'))
            && filled(config('services.meta.config_id'));
    }

    public function conectar(Request $request, MetaCloudProvider $provider): JsonResponse
    {
        if (! self::configurado()) {
            return response()->json(['ok' => false, 'erro' => 'A conexão com a API oficial da Meta ainda não está disponível. Ela é liberada após a aprovação da Meta.'], 422);
        }

        $dados = $request->validate([
            'code' => ['required', 'string', 'max:1000'],
            'waba_id' => ['required', 'string', 'regex:/^\d{5,40}$/'],
            // Na coexistência (número que já usa o app WhatsApp Business) a Meta pode
            // avisar só o waba_id: aí o número é descoberto pela própria conta.
            'phone_number_id' => ['nullable', 'string', 'regex:/^\d{5,40}$/'],
        ]);
        $phoneNumberId = $dados['phone_number_id'] ?? null;

        /** @var Tenant $tenant */
        $tenant = app('tenant');

        if ($phoneNumberId !== null && $this->numeroEmUso($phoneNumberId, $tenant)) {
            return $this->numeroEmUsoResposta();
        }

        $base = MetaCloudProvider::urlBase();

        try {
            $troca = Http::acceptJson()->timeout(20)->get("{$base}/oauth/access_token", [
                'client_id' => config('services.meta.app_id'),
                'client_secret' => config('services.meta.app_secret'),
                'code' => $dados['code'],
            ]);
            $token = $troca->successful() ? (string) $troca->json('access_token') : '';
            if ($token === '') {
                return $this->falha('Não conseguimos validar a autorização da Meta. Tente conectar de novo.', $troca->json('error.message'));
            }

            // O waba_id e o phone_number_id vêm do navegador: só aceita se o token
            // recém-emitido enxerga esse número dentro dessa conta do WhatsApp Business.
            $numeros = Http::withToken($token)->acceptJson()->timeout(20)
                ->get("{$base}/{$dados['waba_id']}/phone_numbers", ['fields' => 'id,display_phone_number']);
            $daConta = collect($numeros->successful() ? (array) $numeros->json('data', []) : []);
            $numero = $phoneNumberId !== null
                ? $daConta->first(fn ($n) => (string) data_get($n, 'id') === $phoneNumberId)
                : ($daConta->count() === 1 ? $daConta->first() : null);
            if (! $numero) {
                $mensagem = $phoneNumberId === null && $daConta->count() > 1
                    ? 'Sua conta do WhatsApp Business tem mais de um número. Conecte de novo e escolha o número na janela da Meta.'
                    : 'Não encontramos esse número na sua conta do WhatsApp Business. Tente conectar de novo.';

                return $this->falha($mensagem, $numeros->json('error.message'));
            }
            if ($phoneNumberId === null) {
                $phoneNumberId = (string) data_get($numero, 'id');
                if ($this->numeroEmUso($phoneNumberId, $tenant)) {
                    return $this->numeroEmUsoResposta();
                }
            }

            $inscricao = Http::withToken($token)->acceptJson()->timeout(20)
                ->post("{$base}/{$dados['waba_id']}/subscribed_apps");
            if (! $inscricao->successful()) {
                return $this->falha('Não conseguimos ativar o recebimento de mensagens na sua conta do WhatsApp Business.', $inscricao->json('error.message'));
            }
        } catch (Throwable $e) {
            return $this->falha('Não foi possível falar com a Meta agora. Tente novamente em instantes.', $e->getMessage());
        }

        // forceFill: as credenciais não são mass-assignable de propósito.
        $tenant->forceFill([
            'meta_waba_id' => $dados['waba_id'],
            'meta_phone_number_id' => $phoneNumberId,
            'meta_access_token' => $token,
            'meta_display_phone' => data_get($numero, 'display_phone_number'),
            'whatsapp_provider' => WhatsAppManager::META_CLOUD,
            'whatsapp_conectado' => true,
        ])->save();

        // O lembrete automático depende do modelo aprovado na conta do estabelecimento.
        // Falha aqui não desfaz a conexão: dá para repetir com meta:template-lembrete.
        $template = $provider->garantirTemplateLembrete($tenant);
        if (! $template->sucesso) {
            Log::warning('META_TEMPLATE_LEMBRETE_FALHOU', ['tenant_id' => $tenant->id, 'detalhe' => $template->erro]);
        }

        return response()->json(['ok' => true, 'display_phone' => $tenant->meta_display_phone]);
    }

    /** Volta para a Evolution (QR code) e apaga as credenciais da Meta. */
    public function desconectar(): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('tenant');

        $tenant->forceFill([
            'whatsapp_provider' => WhatsAppManager::EVOLUTION,
            'meta_waba_id' => null,
            'meta_phone_number_id' => null,
            'meta_access_token' => null,
            'meta_display_phone' => null,
            // O estado real da Evolution é reconferido pelo monitor/página.
            'whatsapp_conectado' => false,
        ])->save();

        return response()->json(['ok' => true]);
    }

    /** Um número só pode estar ligado a um estabelecimento (o webhook acha o tenant por ele). */
    private function numeroEmUso(string $phoneNumberId, Tenant $tenant): bool
    {
        return Tenant::where('meta_phone_number_id', $phoneNumberId)
            ->where('whatsapp_provider', WhatsAppManager::META_CLOUD)
            ->where('id', '!=', $tenant->id)
            ->exists();
    }

    private function numeroEmUsoResposta(): JsonResponse
    {
        return response()->json(['ok' => false, 'erro' => 'Este número já está conectado a outro estabelecimento.'], 422);
    }

    private function falha(string $mensagem, ?string $detalhe): JsonResponse
    {
        Log::warning('META_EMBEDDED_SIGNUP_FALHOU', ['tenant_id' => app('tenant')->id, 'detalhe' => $detalhe]);

        return response()->json(['ok' => false, 'erro' => $mensagem], 422);
    }
}
