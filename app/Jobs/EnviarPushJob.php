<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\Push\PushService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

class EnviarPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public int $tenantId,
        public array $notificacao,
        public ?int $profissionalId = null,
        public ?int $autorId = null,
    ) {}

    public function handle(PushService $push): void
    {
        if (! PushService::configurado()) {
            return;
        }

        $inscricoes = $push->destinatarios($this->tenantId, $this->profissionalId, $this->autorId);
        if ($inscricoes->isEmpty()) {
            return;
        }

        $webPush = self::cliente();

        $payload = json_encode($this->notificacao, JSON_UNESCAPED_UNICODE);
        foreach ($inscricoes as $inscricao) {
            if (! PushSubscription::endpointPermitido($inscricao->endpoint)) {
                continue; // inscrição antiga com endereço fora dos serviços de push
            }
            $webPush->queueNotification(self::inscricao($inscricao), $payload);
        }

        foreach ($webPush->flush() as $relatorio) {
            $hash = PushSubscription::hashDoEndpoint($relatorio->getEndpoint());
            if ($relatorio->isSubscriptionExpired()) {
                // Aparelho desinstalou o app ou revogou a permissão.
                PushSubscription::where('endpoint_hash', $hash)->delete();
            } elseif ($relatorio->isSuccess()) {
                PushSubscription::where('endpoint_hash', $hash)->update(['ultimo_envio_em' => now()]);
            } else {
                Log::info('Push não entregue', ['motivo' => $relatorio->getReason()]);
            }
        }
    }

    /**
     * Na v11 da biblioteca o 3º parâmetro é o cliente HTTP (PSR-18), não mais o
     * timeout: passar 10 ali derrubava todo envio com TypeError. Os testes trocam
     * o cliente HTTP registrando "webpush.http" no container.
     */
    public static function cliente(?ClientInterface $http = null): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ],
        ], ['TTL' => 3600, 'urgency' => 'high'],
            client: $http ?? (app()->bound('webpush.http') ? app('webpush.http') : new GuzzleClient(['timeout' => 10, 'connect_timeout' => 5])),
            // Com logger, os avisos da biblioteca vão para o log em vez de virar exceção.
            logger: Log::channel('jobs'),
        );
    }

    public static function inscricao(PushSubscription $inscricao): Subscription
    {
        return Subscription::create([
            'endpoint' => $inscricao->endpoint,
            'publicKey' => $inscricao->p256dh,
            'authToken' => $inscricao->auth,
            'contentEncoding' => 'aes128gcm',
        ]);
    }
}
