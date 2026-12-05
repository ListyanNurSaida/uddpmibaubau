<?php

namespace App\Services\Push;

use RuntimeException;

/**
 * Enkripsi payload Web Push sesuai RFC 8291 (Message Encryption for Web Push)
 * dengan content-coding aes128gcm (RFC 8188).
 */
class PayloadEncryptor
{
    public const RECORD_SIZE = 4096;

    /**
     * @param  string  $userPublicKey  p256dh langganan (base64url, 65 byte)
     * @param  string  $userAuth  auth secret langganan (base64url, 16 byte)
     * @param  array{private: string, public: string}|null  $ephemeral  hanya untuk uji
     */
    public function encrypt(string $payload, string $userPublicKey, string $userAuth, ?array $ephemeral = null, ?string $salt = null): string
    {
        $uaPublic = Base64Url::decode($userPublicKey);
        $authSecret = Base64Url::decode($userAuth);

        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new RuntimeException('Kunci langganan push tidak valid.');
        }

        $ephemeral ??= EcKeys::generate();
        $salt ??= random_bytes(16);
        $asPublic = $ephemeral['public'];
        $asPrivate = EcKeys::privateKeyFromRaw($ephemeral['private'], $asPublic);

        $sharedSecret = openssl_pkey_derive(EcKeys::publicKeyFromRaw($uaPublic), $asPrivate, 32);

        if ($sharedSecret === false) {
            throw new RuntimeException('Gagal menghitung kunci bersama (ECDH).');
        }

        // RFC 8291 §3.3–3.4
        $keyInfo = "WebPush: info\0".$uaPublic.$asPublic;
        $ikm = hash_hkdf('sha256', $sharedSecret, 32, $keyInfo, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        // Satu record: data + delimiter 0x02 (record terakhir).
        $plaintext = $payload."\x02";

        if (strlen($plaintext) + 16 > self::RECORD_SIZE) {
            throw new RuntimeException('Payload push terlalu besar.');
        }

        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        if ($ciphertext === false) {
            throw new RuntimeException('Gagal mengenkripsi payload push.');
        }

        $header = $salt.pack('N', self::RECORD_SIZE).chr(strlen($asPublic)).$asPublic;

        return $header.$ciphertext.$tag;
    }
}
