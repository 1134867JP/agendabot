<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\Push\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PushController extends Controller
{
    /** Inscreve este aparelho para receber avisos do estabelecimento ativo. */
    public function store(Request $request): JsonResponse
    {
        abort_if(session()->has('impersonando_tenant_id'), 403, 'Acesso de suporte não recebe notificações do negócio.');

        $dados = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        if (! PushSubscription::endpointPermitido($dados['endpoint'])) {
            return response()->json(['message' => 'Navegador não suportado para notificações.'], 422);
        }
        // Chave pública P-256 sem compressão (65 bytes) e segredo de 16 bytes.
        if (strlen(self::base64url($dados['keys']['p256dh'])) !== 65 || strlen(self::base64url($dados['keys']['auth'])) !== 16) {
            return response()->json(['message' => 'Inscrição inválida.'], 422);
        }

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashDoEndpoint($dados['endpoint'])],
            [
                'endpoint' => $dados['endpoint'],
                'user_id' => $request->user()->id,
                'tenant_id' => app('tenant')->id,
                'p256dh' => $dados['keys']['p256dh'],
                'auth' => $dados['keys']['auth'],
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $dados = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushSubscription::where('endpoint_hash', PushSubscription::hashDoEndpoint($dados['endpoint']))
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['ok' => true]);
    }

    /** Manda um aviso de teste só para este aparelho, na hora. */
    public function teste(Request $request, PushService $push): JsonResponse
    {
        $dados = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        $inscricao = PushSubscription::where('endpoint_hash', PushSubscription::hashDoEndpoint($dados['endpoint']))
            ->where('user_id', $request->user()->id)
            ->where('tenant_id', app('tenant')->id)
            ->first();

        if (! $inscricao || ! PushService::configurado()) {
            return response()->json(['message' => 'Ative as notificações neste aparelho primeiro.'], 404);
        }

        return match ($push->enviarTeste($inscricao)) {
            'enviado' => response()->json(['enviado' => true]),
            'expirado' => response()->json(['message' => 'Este aparelho desativou as notificações. Ative de novo.'], 410),
            default => response()->json(['message' => 'O serviço de notificações não respondeu agora. Tente de novo em instantes.'], 502),
        };
    }

    private static function base64url(string $valor): string
    {
        return (string) base64_decode(strtr($valor, '-_', '+/'), true);
    }
}
