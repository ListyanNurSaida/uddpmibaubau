<?php

namespace App\Services\Push;

use RuntimeException;

/**
 * Header otorisasi VAPID (RFC 8292) dengan JWT ES256.
 */
class VapidSigner
{
    public function __construct(
        protected string $publicKey,
        protected string $privateKey,
        protected string $subject,
    ) {}

    public static function fromConfig(): self
    {
        $public = (string) config('push.vapid.public_key');
        $private = (string) config('push.vapid.private_key');

        if ($public === '' || $private === '') {
            throw new RuntimeException('Kunci VAPID belum dikonfigurasi.');
        }

        return new self($public, $private, (string) config('push.vapid.subject'));
    }

    public function header(string $endpoint, int $ttlSeconds = 43200): string
    {
        $parts = parse_url($endpoint);
        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        $segments = [
            Base64Url::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])),
            Base64Url::encode(json_encode(['aud' => $audience, 'exp' => time() + $ttlSeconds, 'sub' => $this->subject], JSON_UNESCAPED_SLASHES)),
        ];
        $input = implode('.', $segments);
        $key = EcKeys::privateKeyFromRaw(Base64Url::decode($this->privateKey), Base64Url::decode($this->publicKey));

        if (! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani token VAPID.');
        }

        return 'vapid t='.$input.'.'.Base64Url::encode(EcKeys::derToJose($signature)).', k='.$this->publicKey;
    }
}
