<?php

namespace App\Services\Push;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Utilitas kunci EC P-256 (prime256v1) tanpa dependensi tambahan.
 */
final class EcKeys
{
    /** SubjectPublicKeyInfo DER untuk titik P-256 tak terkompresi (65 byte). */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * @return array{private: string, public: string} keduanya mentah (32 & 65 byte)
     */
    public static function generate(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);

        if ($key === false) {
            throw new RuntimeException('Gagal membuat kunci EC.');
        }

        return ['private' => self::rawPrivate($key), 'public' => self::rawPublic($key)];
    }

    public static function rawPublic(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function rawPrivate(OpenSSLAsymmetricKey $key): string
    {
        return str_pad(openssl_pkey_get_details($key)['ec']['d'], 32, "\0", STR_PAD_LEFT);
    }

    public static function publicKeyFromRaw(string $point): OpenSSLAsymmetricKey
    {
        if (strlen($point) !== 65 || $point[0] !== "\x04") {
            throw new RuntimeException('Kunci publik P-256 tidak valid.');
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI_PREFIX).$point), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);

        if ($key === false) {
            throw new RuntimeException('Kunci publik P-256 tidak dapat dibaca.');
        }

        return $key;
    }

    public static function privateKeyFromRaw(string $private, string $public): OpenSSLAsymmetricKey
    {
        if (strlen($private) !== 32 || strlen($public) !== 65) {
            throw new RuntimeException('Pasangan kunci VAPID tidak valid.');
        }

        // ECPrivateKey (RFC 5915) dengan parameter prime256v1.
        $der = hex2bin('30770201010420').$private.hex2bin('a00a06082a8648ce3d030107a144034200').$public;
        $pem = "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
        $key = openssl_pkey_get_private($pem);

        if ($key === false) {
            throw new RuntimeException('Kunci privat VAPID tidak dapat dibaca.');
        }

        return $key;
    }

    /**
     * Tanda tangan ECDSA DER → format JOSE (r||s, 64 byte).
     */
    public static function derToJose(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7F) : 0);
        $parts = [];

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $value = substr($der, $offset + 2, $length);
            $parts[] = str_pad(ltrim($value, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }
}
