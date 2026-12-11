<?php

namespace App\Support;

use App\Models\PushSubscription;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notificaciones push de la PWA con el estándar Web Push, sin Firebase ni
 * paquetes extra. El navegador del cliente da una "suscripción": la URL de
 * su servicio de push (Firebase Cloud Messaging en Android/Chrome, Apple en
 * iPhone) y dos llaves. Aquí el aviso se cifra para ese navegador
 * (RFC 8291) y se firma con las llaves VAPID del servidor (RFC 8292); el
 * service worker de la APP lo recibe aunque esté cerrada. Solo usa openssl.
 */
class WebPush
{
    /** Encabezado DER de una llave pública P-256; le sigue la llave sin comprimir (0x04 || X || Y). */
    private const P256_PUBLIC_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function configured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /**
     * Manda el aviso a esas suscripciones, en paralelo, y borra las que el
     * servicio de push ya dio de baja. Regresa a cuántos celulares llegó.
     * Nunca lanza excepción: un aviso que no sale no debe tumbar lo que lo provocó.
     *
     * @param  Collection<int, PushSubscription>  $subscriptions
     */
    public static function send(Collection $subscriptions, string $title, string $body, string $url = '/inicio'): int
    {
        $subscriptions = $subscriptions->values();
        if (! self::configured() || $subscriptions->isEmpty()) {
            return 0;
        }

        $payload = self::payload($title, $body, $url);

        try {
            // shortcut: se manda dentro de la misma petición; con miles de celulares por negocio, pasarlo a una cola (queue:work).
            $responses = Http::pool(fn (Pool $pool) => $subscriptions->map(
                fn (PushSubscription $subscription) => $pool
                    ->withHeaders([
                        'Authorization' => self::vapidHeader($subscription->endpoint),
                        'Content-Encoding' => 'aes128gcm',
                        'TTL' => '86400', // si el celular está apagado, el servicio de push lo guarda hasta un día
                    ])
                    ->withBody(self::encrypt($payload, $subscription->p256dh, $subscription->auth), 'application/octet-stream')
                    ->connectTimeout(3)
                    ->timeout(5) // sin internet no hace esperar al que cambió la cita
                    ->post($subscription->endpoint),
            )->all());
        } catch (\Throwable $e) {
            Log::warning('No se pudo mandar el aviso push: '.$e->getMessage());

            return 0;
        }

        $sent = 0;
        foreach ($subscriptions as $i => $subscription) {
            $response = $responses[$i] ?? null;
            $status = $response instanceof Response ? $response->status() : null;

            if ($response instanceof Response && $response->successful()) {
                $sent++;
            } elseif (in_array($status, [404, 410], true)) {
                $subscription->delete(); // desinstaló la APP o quitó el permiso: ya no existe
            } else {
                Log::warning('El servicio de push rechazó un aviso', ['endpoint' => $subscription->endpoint, 'status' => $status]);
            }
        }

        return $sent;
    }

    /** El aviso en el formato del service worker de Angular (ngsw): muestra "notification" y, al tocarla, abre la APP en $url. */
    public static function payload(string $title, string $body, string $url = '/inicio'): string
    {
        return json_encode(['notification' => [
            'title' => $title,
            'body' => $body,
            'icon' => 'icons/icon-192x192.png',
            'badge' => 'icons/icon-72x72.png',
            'data' => ['onActionClick' => ['default' => ['operation' => 'navigateLastFocusedOrOpen', 'url' => $url]]],
        ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Par de llaves P-256 nuevo: [pública sin comprimir (65 bytes), privada (32 bytes)]. */
    public static function newKeyPair(): array
    {
        $key = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'config' => resource_path('openssl.cnf'),
        ]);
        $ec = openssl_pkey_get_details($key)['ec'];

        return ["\x04".self::pad32($ec['x']).self::pad32($ec['y']), self::pad32($ec['d'])];
    }

    /** Base64 "url-safe" sin "=", como vienen las llaves de la suscripción y las VAPID. */
    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function fromBase64url(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }

    /**
     * Cifra el aviso para ese navegador (RFC 8291, formato aes128gcm de RFC 8188):
     * llave de un solo uso + ECDH con la llave del navegador, HKDF con su secreto
     * "auth" y AES-128-GCM. Solo ese navegador lo puede leer, ni el servicio de push.
     */
    private static function encrypt(string $payload, string $p256dh, string $auth): string
    {
        $clientPublic = self::fromBase64url($p256dh);
        [$localPublic, $localPrivate] = self::newKeyPair();
        $secret = openssl_pkey_derive(self::publicKey($clientPublic), self::privateKey($localPrivate, $localPublic), 32);

        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0".$clientPublic.$localPublic, self::fromBase64url($auth));
        $salt = random_bytes(16);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        // Un solo registro: el texto + 0x02, que marca "último registro".
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        // Encabezado: salt, tamaño de registro (4096), y la llave de un solo uso con su largo.
        return $salt.pack('N', 4096).chr(strlen($localPublic)).$localPublic.$cipher.$tag;
    }

    /**
     * "vapid t=<JWT>, k=<llave pública>" (RFC 8292): el JWT va firmado con la llave
     * privada VAPID, así el servicio de push sabe que el aviso sale de este servidor.
     */
    private static function vapidHeader(string $endpoint): string
    {
        $url = parse_url($endpoint);
        $claims = [
            'aud' => $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : ''),
            'exp' => time() + 12 * 3600,
            'sub' => config('services.webpush.subject'),
        ];
        $unsigned = self::base64url('{"typ":"JWT","alg":"ES256"}').'.'.self::base64url(json_encode($claims, JSON_UNESCAPED_SLASHES));

        $public = self::fromBase64url(config('services.webpush.public_key'));
        $private = self::privateKey(self::fromBase64url(config('services.webpush.private_key')), $public);
        openssl_sign($unsigned, $der, $private, OPENSSL_ALGO_SHA256);

        return 'vapid t='.$unsigned.'.'.self::base64url(self::derSignatureToRaw($der)).', k='.config('services.webpush.public_key');
    }

    private static function publicKey(string $raw): \OpenSSLAsymmetricKey
    {
        return openssl_pkey_get_public(self::pem('PUBLIC KEY', hex2bin(self::P256_PUBLIC_PREFIX).$raw));
    }

    /** ECPrivateKey de P-256 (RFC 5915) armada con la privada (32 bytes) y su pública. */
    private static function privateKey(string $private, string $public): \OpenSSLAsymmetricKey
    {
        $der = hex2bin('30770201010420').$private.hex2bin('a00a06082a8648ce3d030107a144034200').$public;

        return openssl_pkey_get_private(self::pem('EC PRIVATE KEY', $der));
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    /** openssl_sign da la firma ECDSA en DER; ES256 la quiere como R || S, 32 bytes cada uno. */
    private static function derSignatureToRaw(string $der): string
    {
        $rLength = ord($der[3]);
        $r = substr($der, 4, $rLength);
        $s = substr($der, 6 + $rLength, ord($der[5 + $rLength]));

        return self::pad32($r).self::pad32($s);
    }

    /** Exactamente 32 bytes: quita el 0x00 de signo de DER o rellena con ceros a la izquierda. */
    private static function pad32(string $bytes): string
    {
        return str_pad(ltrim($bytes, "\0"), 32, "\0", STR_PAD_LEFT);
    }
}
