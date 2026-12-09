<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\PushInscricao;
use App\Services\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Ativar e desativar as notificações do painel neste navegador ou celular. */
class PushController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(WebPush::fromConfig()->configurado(), 503, 'Notificações ainda não configuradas no servidor.');
        abort_if(session()->has('impersonando_tenant_id'), 403, 'Acesso de suporte não recebe notificações do negócio.');

        $dados = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:40'],
            'dispositivo' => ['nullable', 'string', 'max:60'],
        ]);

        abort_unless(WebPush::endpointPermitido($dados['endpoint']), 422, 'Navegador não suportado para notificações.');

        $p256dh = WebPush::b64d($dados['keys']['p256dh']);
        $auth = WebPush::b64d($dados['keys']['auth']);
        abort_unless(strlen($p256dh) === 65 && strlen($auth) === 16, 422, 'Inscrição inválida.');

        PushInscricao::updateOrCreate(
            ['endpoint_hash' => PushInscricao::hashDo($dados['endpoint'])],
            [
                'endpoint' => $dados['endpoint'],
                'user_id' => $request->user()->id,
                'tenant_id' => app('tenant')->id,
                'p256dh' => $dados['keys']['p256dh'],
                'auth' => $dados['keys']['auth'],
                'dispositivo' => Str::limit((string) ($dados['dispositivo'] ?? $request->userAgent()), 117),
            ],
        );

        return response()->json(['ativo' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $dados = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushInscricao::where('endpoint_hash', PushInscricao::hashDo($dados['endpoint']))
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['ativo' => false]);
    }

    /** Manda um aviso de teste só para este aparelho. */
    public function teste(Request $request): JsonResponse
    {
        $dados = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        $inscricao = PushInscricao::where('endpoint_hash', PushInscricao::hashDo($dados['endpoint']))
            ->where('user_id', $request->user()->id)
            ->where('tenant_id', app('tenant')->id)
            ->first();

        if (! $inscricao) {
            return response()->json(['erro' => 'Ative as notificações neste aparelho primeiro.'], 404);
        }

        try {
            $status = WebPush::fromConfig()->enviar($inscricao->endpoint, $inscricao->p256dh, $inscricao->auth, [
                'title' => 'Notificações ativadas',
                'body' => 'Você vai receber aqui os agendamentos novos, cancelamentos e remarcações.',
                'url' => '/painel',
                'tag' => 'teste',
            ], 300);
        } catch (Throwable) {
            $status = 0;
        }

        if (in_array($status, [404, 410], true)) {
            $inscricao->delete();

            return response()->json(['erro' => 'Este aparelho desativou as notificações. Ative de novo.'], 410);
        }

        if ($status < 200 || $status >= 300) {
            return response()->json(['erro' => 'O serviço de notificações não respondeu agora. Tente de novo em instantes.'], 502);
        }

        return response()->json(['enviado' => true]);
    }
}
