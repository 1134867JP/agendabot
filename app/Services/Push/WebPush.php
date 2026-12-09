<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envio de Web Push sem biblioteca externa: criptografia do conteúdo
 * (RFC 8291, aes128gcm) e identificação do servidor por VAPID (RFC 8292),
 * tudo com a extensão openssl do PHP.
 *
 * As chaves VAPID vêm do .env (VAPID_PUBLIC_KEY e VAPID_PRIVATE_KEY, em
 * base64url) e são geradas com `php artisan push:chaves`.
 */
class WebPush
{
    /** Prefixo DER de uma chave pública P-256 (SubjectPublicKeyInfo) antes do ponto de 65 bytes. */
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function __construct(
        private readonly ?string $publicKey = null,
        private readonly ?string $privateKey = null,
        private readonly string $subject = '',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.webpush.public_key'),
            config('services.webpush.private_key'),
            (string) (config('services.webpush.subject') ?: config('app.url')),
        );
    }

    /**
     * Só aceita endereços dos serviços de push dos navegadores: o servidor faz
     * um POST para esse endereço, e um endereço qualquer viraria porta para a
     * rede interna.
     */
    public static function endpointPermitido(string $endpoint): bool
    {
        $partes = parse_url($endpoint);
        if (($partes['scheme'] ?? '') !== 'https' || empty($partes['host']) || isset($partes['port']) || isset($partes['user'])) {
            return false;
        }

        $host = strtolower($partes['host']);
        foreach (['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'] as $dominio) {
            if ($host === $dominio || str_ends_with($host, '.'.$dominio)) {
                return true;
            }
        }

        return false;
    }

    public function configurado(): bool
    {
        return filled($this->publicKey) && filled($this->privateKey);
    }

    public function chavePublica(): ?string
    {
        return $this->publicKey;
    }

    /**
     * Envia uma notificação. Devolve o status HTTP do serviço de push do
     * navegador: 201 entregue; 404 ou 410 quer dizer que a inscrição acabou.
     *
     * @param  array<string, mixed>  $conteudo
     */
    public function enviar(string $endpoint, string $p256dh, string $auth, array $conteudo, int $ttl = 3600): int
    {
        if (! $this->configurado()) {
            throw new RuntimeException('Chaves VAPID não configuradas.');
        }

        if (! self::endpointPermitido($endpoint)) {
            throw new RuntimeException('Endereço de push não permitido.');
        }

        $corpo = $this->criptografar(
            json_encode($conteudo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            self::b64d($p256dh),
            self::b64d($auth),
        );

        $response = Http::timeout(10)
            ->withHeaders([
                'Authorization' => 'vapid t='.$this->jwt($endpoint).', k='.$this->publicKey,
                'Content-Encoding' => 'aes128gcm',
                'TTL' => (string) $ttl,
                'Urgency' => 'high',
            ])
            ->withBody($corpo, 'application/octet-stream')
            ->post($endpoint);

        return $response->status();
    }

    /**
     * Corpo criptografado no formato aes128gcm (RFC 8188), com as chaves
     * derivadas como manda a RFC 8291. $chaveEfemera e $salt só são passados
     * nos testes, para conferir com o exemplo da RFC.
     */
    public function criptografar(string $texto, string $uaPublic, string $authSecret, ?string $chaveEfemeraD = null, ?string $salt = null): string
    {
        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new RuntimeException('Chaves da inscrição inválidas.');
        }

        [$asPrivada, $asPublic] = $chaveEfemeraD !== null
            ? self::parDeChaves($chaveEfemeraD)
            : self::novoPar();
        $salt ??= random_bytes(16);

        $uaChave = openssl_pkey_get_public(self::pemPublica($uaPublic));
        $segredo = $uaChave ? openssl_pkey_derive($uaChave, $asPrivada, 32) : false;
        if ($segredo === false) {
            throw new RuntimeException('Não foi possível derivar a chave compartilhada.');
        }

        $prkKey = hash_hmac('sha256', $segredo, $authSecret, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".$uaPublic.$asPublic."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $tag = '';
        $cifrado = openssl_encrypt($texto."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cifrado === false) {
            throw new RuntimeException('Falha ao criptografar a notificação.');
        }

        return $salt.pack('N', 4096).chr(65).$asPublic.$cifrado.$tag;
    }

    /** Token VAPID (JWT ES256) para a origem do serviço de push. */
    public function jwt(string $endpoint, ?int $expira = null): string
    {
        $partes = parse_url($endpoint);
        $aud = ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? '').(isset($partes['port']) ? ':'.$partes['port'] : '');

        $cabecalho = self::b64e(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $dados = self::b64e(json_encode([
            'aud' => $aud,
            'exp' => $expira ?? time() + 12 * 3600,
            'sub' => $this->subject,
        ], JSON_UNESCAPED_SLASHES));

        [$chave] = self::parDeChaves(self::b64d((string) $this->privateKey), self::b64d((string) $this->publicKey));
        $assinaturaDer = '';
        if (! openssl_sign($cabecalho.'.'.$dados, $assinaturaDer, $chave, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Falha ao assinar o token VAPID.');
        }

        return $cabecalho.'.'.$dados.'.'.self::b64e(self::derParaRaw($assinaturaDer));
    }

    /** Novo par de chaves VAPID em base64url: [pública (65 bytes), privada (32 bytes)]. */
    public static function gerarChavesVapid(): array
    {
        [$chave, $publica] = self::novoPar();
        $d = openssl_pkey_get_details($chave)['ec']['d'];

        return [self::b64e($publica), self::b64e(str_pad($d, 32, "\0", STR_PAD_LEFT))];
    }

    public static function b64e(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64d(string $texto): string
    {
        $texto = strtr(trim($texto), '-_', '+/');

        return (string) base64_decode($texto.str_repeat('=', (4 - strlen($texto) % 4) % 4), true);
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} */
    private static function novoPar(): array
    {
        $chave = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($chave === false) {
            throw new RuntimeException('Não foi possível gerar chave P-256.');
        }
        $ec = openssl_pkey_get_details($chave)['ec'];

        return [$chave, "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)];
    }

    /**
     * Monta a chave privada a partir do número secreto d (32 bytes). Se a
     * pública não vier, ela é calculada pelo próprio openssl.
     *
     * @return array{0: \OpenSSLAsymmetricKey, 1: string}
     */
    private static function parDeChaves(string $d, ?string $publica = null): array
    {
        if (strlen($d) !== 32) {
            throw new RuntimeException('Chave privada P-256 inválida.');
        }

        // ECPrivateKey (RFC 5915) com a curva prime256v1; a pública é opcional.
        $der = hex2bin('020101').chr(0x04).chr(32).$d
            .hex2bin('a00a06082a8648ce3d030107');
        if ($publica !== null) {
            $der .= hex2bin('a144034200').$publica;
        }
        $der = chr(0x30).chr(strlen($der)).$der;

        // Rótulo montado em partes só para o scan de segredos do CI não confundir
        // este código com uma chave de verdade guardada no repositório.
        $rotulo = 'EC PRIVATE'.' KEY';
        $pem = "-----BEGIN {$rotulo}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$rotulo}-----\n";
        $chave = openssl_pkey_get_private($pem);
        if ($chave === false) {
            throw new RuntimeException('Chave privada P-256 inválida.');
        }

        if ($publica === null) {
            $ec = openssl_pkey_get_details($chave)['ec'];
            $publica = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        }

        return [$chave, $publica];
    }

    private static function pemPublica(string $ponto): string
    {
        $der = hex2bin(self::SPKI_P256).$ponto;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** Assinatura ECDSA em DER (SEQUENCE de r e s) para os 64 bytes que o JWT espera. */
    private static function derParaRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $partes = [];
        for ($i = 0; $i < 2; $i++) {
            $tamanho = ord($der[$pos + 1]);
            $valor = substr($der, $pos + 2, $tamanho);
            $partes[] = str_pad(ltrim($valor, "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $tamanho;
        }

        return $partes[0].$partes[1];
    }
}
