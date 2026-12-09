<?php

namespace Tests\Unit;

use App\Services\Push\WebPush;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    public function test_criptografia_bate_com_o_exemplo_da_rfc_8291(): void
    {
        // RFC 8291, apêndice A: mesmas chaves, salt e texto dão o mesmo corpo.
        $corpo = (new WebPush(null, null))->criptografar(
            WebPush::b64d('V2hlbiBJIGdyb3cgdXAsIEkgd2FudCB0byBiZSBhIHdhdGVybWVsb24'),
            WebPush::b64d('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            WebPush::b64d('BTBZMqHH6r4Tts7J_aSIgg'),
            WebPush::b64d('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
            WebPush::b64d('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $esperado = WebPush::b64d('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')
            .WebPush::b64d('8pfeW0KbunFT06SuDKoJH9Ql87S1QUrdirN6GcG7sFz1y1sqLgVi1VhjVkHsUoEsbI_0LpXMuGvnzQ');

        $this->assertSame(bin2hex($esperado), bin2hex($corpo));
    }

    public function test_jwt_vapid_e_assinado_com_a_chave_do_servidor(): void
    {
        [$publica, $privada] = WebPush::gerarChavesVapid();
        $this->assertSame(65, strlen(WebPush::b64d($publica)));
        $this->assertSame(32, strlen(WebPush::b64d($privada)));

        $push = new WebPush($publica, $privada, 'https://agendabot.test');
        $jwt = $push->jwt('https://fcm.googleapis.com/fcm/send/abc123', 1_900_000_000);
        [$cabecalho, $dados, $assinatura] = explode('.', $jwt);

        $this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(WebPush::b64d($cabecalho), true));
        $this->assertSame([
            'aud' => 'https://fcm.googleapis.com',
            'exp' => 1_900_000_000,
            'sub' => 'https://agendabot.test',
        ], json_decode(WebPush::b64d($dados), true));

        $this->assertSame(1, openssl_verify("{$cabecalho}.{$dados}", $this->assinaturaDer($assinatura), $this->pem($publica), OPENSSL_ALGO_SHA256));
    }

    public function test_so_aceita_enderecos_dos_servicos_de_push_conhecidos(): void
    {
        $this->assertTrue(WebPush::endpointPermitido('https://fcm.googleapis.com/fcm/send/abc'));
        $this->assertTrue(WebPush::endpointPermitido('https://updates.push.services.mozilla.com/wpush/v2/abc'));
        $this->assertTrue(WebPush::endpointPermitido('https://web.push.apple.com/QF2abc'));
        $this->assertTrue(WebPush::endpointPermitido('https://wns2-par02p.notify.windows.com/w/?token=abc'));

        $this->assertFalse(WebPush::endpointPermitido('http://fcm.googleapis.com/fcm/send/abc'));
        $this->assertFalse(WebPush::endpointPermitido('https://fcm.googleapis.com.evil.test/x'));
        $this->assertFalse(WebPush::endpointPermitido('https://evilpush.apple.com/x'));
        $this->assertFalse(WebPush::endpointPermitido('https://fcm.googleapis.com:8443/x'));
        $this->assertFalse(WebPush::endpointPermitido('https://user@fcm.googleapis.com/x'));
        $this->assertFalse(WebPush::endpointPermitido('https://127.0.0.1/x'));
        $this->assertFalse(WebPush::endpointPermitido('https://localhost/x'));
    }

    public function test_envia_corpo_criptografado_com_cabecalhos_vapid(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        [$publica, $privada] = WebPush::gerarChavesVapid();
        [$uaPublica] = WebPush::gerarChavesVapid();

        $status = (new WebPush($publica, $privada, 'https://agendabot.test'))->enviar(
            'https://fcm.googleapis.com/fcm/send/abc',
            $uaPublica,
            WebPush::b64e(random_bytes(16)),
            ['title' => 'Novo agendamento', 'body' => 'Ana, Ter 10/12 às 14:00'],
        );

        $this->assertSame(201, $status);
        Http::assertSent(function (Request $request) use ($publica) {
            return $request->url() === 'https://fcm.googleapis.com/fcm/send/abc'
                && $request->hasHeader('Content-Encoding', 'aes128gcm')
                && $request->hasHeader('TTL', '3600')
                && str_starts_with($request->header('Authorization')[0], 'vapid t=')
                && str_ends_with($request->header('Authorization')[0], ', k='.$publica)
                && ! str_contains($request->body(), 'Novo agendamento');
        });
    }

    public function test_recusa_enviar_para_endereco_desconhecido(): void
    {
        Http::fake();
        [$publica, $privada] = WebPush::gerarChavesVapid();

        $this->expectException(RuntimeException::class);
        (new WebPush($publica, $privada))->enviar('https://evil.test/x', $publica, WebPush::b64e(random_bytes(16)), ['title' => 'x']);
    }

    private function pem(string $publica): string
    {
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').WebPush::b64d($publica);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function assinaturaDer(string $assinatura): string
    {
        $bruta = WebPush::b64d($assinatura);
        $inteiro = function (string $n): string {
            $n = ltrim($n, "\0") ?: "\0";
            if (ord($n[0]) & 0x80) {
                $n = "\0".$n;
            }

            return "\x02".chr(strlen($n)).$n;
        };
        $seq = $inteiro(substr($bruta, 0, 32)).$inteiro(substr($bruta, 32));

        return "\x30".chr(strlen($seq)).$seq;
    }
}
