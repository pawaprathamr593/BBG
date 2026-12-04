<?php

declare(strict_types=1);

namespace App\Utils;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Standards-compliant RFC 8292 (VAPID) + RFC 8291 (aes128gcm) Web Push client
 * using PHP's built-in OpenSSL and cURL extensions.
 */
final readonly class WebPushClient
{
    public function __construct(private LoggerInterface $logger) {}

    public function getPublicKey(): ?string
    {
        $raw = $this->readEnv('VAPID_PUBLIC_KEY');
        if ($raw === '') {
            return null;
        }
        $decoded = $this->base64UrlDecode($raw);
        if ($decoded === null || strlen($decoded) !== 65 || ord($decoded[0]) !== 0x04) {
            return null;
        }
        return $raw;
    }

    public function isConfigured(): bool
    {
        return $this->getPublicKey() !== null
            && $this->getPrivateKeyPem() !== null
            && $this->getSubject() !== null;
    }

    public function getSubject(): ?string
    {
        $subject = $this->readEnv('VAPID_SUBJECT');
        if ($subject === '') {
            return null;
        }
        if (str_starts_with($subject, 'mailto:')) {
            $email = substr($subject, 7);
            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $subject : null;
        }
        if (str_starts_with($subject, 'https://')) {
            return filter_var($subject, FILTER_VALIDATE_URL) !== false ? $subject : null;
        }
        return null;
    }

    /**
     * Validate a Web Push subscription JSON string and reject unsafe endpoints.
     *
     * @return array{endpoint: string, p256dh: string, auth: string}|null
     */
    public function validateSubscriptionJson(string $raw): ?array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $endpoint = isset($decoded['endpoint']) ? trim((string) $decoded['endpoint']) : '';
        $keys = is_array($decoded['keys'] ?? null) ? $decoded['keys'] : [];
        $p256dh = isset($keys['p256dh']) ? trim((string) $keys['p256dh']) : '';
        $auth = isset($keys['auth']) ? trim((string) $keys['auth']) : '';

        if ($endpoint === '' || strlen($endpoint) > 800) {
            return null;
        }
        $parts = parse_url($endpoint);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $p256dhRaw = $this->base64UrlDecode($p256dh);
        $authRaw = $this->base64UrlDecode($auth);
        if ($p256dhRaw === null || strlen($p256dhRaw) !== 65 || ord($p256dhRaw[0]) !== 0x04) {
            return null;
        }
        if ($authRaw === null || strlen($authRaw) !== 16) {
            return null;
        }

        return [
            'endpoint' => $endpoint,
            'p256dh' => $p256dh,
            'auth' => $auth,
        ];
    }

    /**
     * Dispatch a Web Push notification with bounded retries for transient failures.
     *
     * @param array{endpoint: string, p256dh: string, auth: string} $subscription
     * @return array{ok: bool, http_status: int, expired: bool, transient: bool, error_code: ?string}
     */
    public function sendNotification(array $subscription, string $payloadJson, int $ttlSeconds = 86400): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'http_status' => 0,
                'expired' => false,
                'transient' => false,
                'error_code' => 'VAPID_NOT_CONFIGURED',
            ];
        }

        try {
            $encrypted = $this->encryptPayload(
                $payloadJson,
                $subscription['p256dh'],
                $subscription['auth'],
            );
            $vapidHeader = $this->buildVapidAuthorizationHeader($subscription['endpoint']);
        } catch (Throwable $exception) {
            $this->logger->warning('WebPushClient encryption/signing failed.', [
                'exception' => $exception->getMessage(),
            ]);
            return [
                'ok' => false,
                'http_status' => 0,
                'expired' => false,
                'transient' => false,
                'error_code' => 'ENCRYPTION_FAILED',
            ];
        }

        $maxAttempts = 3;
        $lastResult = [
            'ok' => false,
            'http_status' => 0,
            'expired' => false,
            'transient' => true,
            'error_code' => 'DISPATCH_FAILED',
        ];

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $lastResult = $this->postEncryptedPayload(
                $subscription['endpoint'],
                $encrypted,
                $vapidHeader,
                $ttlSeconds,
            );
            if ($lastResult['ok'] || $lastResult['expired'] || !$lastResult['transient']) {
                return $lastResult;
            }
            if ($attempt < $maxAttempts) {
                usleep($attempt * 150_000);
            }
        }

        return $lastResult;
    }

    private function postEncryptedPayload(
        string $endpoint,
        string $body,
        string $vapidAuthHeader,
        int $ttlSeconds,
    ): array {
        $ch = curl_init($endpoint);
        if ($ch === false) {
            return [
                'ok' => false,
                'http_status' => 0,
                'expired' => false,
                'transient' => true,
                'error_code' => 'CURL_INIT_FAILED',
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $vapidAuthHeader,
                'Content-Encoding: aes128gcm',
                'Content-Type: application/octet-stream',
                'TTL: ' . max(60, min(2419200, $ttlSeconds)),
                'Urgency: normal',
            ],
        ]);

        curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($curlErrno !== 0 || $status === 0) {
            return [
                'ok' => false,
                'http_status' => 0,
                'expired' => false,
                'transient' => true,
                'error_code' => 'NETWORK_ERROR',
            ];
        }

        if ($status >= 200 && $status < 300) {
            return [
                'ok' => true,
                'http_status' => $status,
                'expired' => false,
                'transient' => false,
                'error_code' => null,
            ];
        }

        if ($status === 404 || $status === 410) {
            return [
                'ok' => false,
                'http_status' => $status,
                'expired' => true,
                'transient' => false,
                'error_code' => 'SUBSCRIPTION_EXPIRED_' . $status,
            ];
        }

        $transient = $status === 429 || $status >= 500;
        return [
            'ok' => false,
            'http_status' => $status,
            'expired' => false,
            'transient' => $transient,
            'error_code' => 'HTTP_' . $status,
        ];
    }

    /**
     * Encrypt payload using RFC 8291 (aes128gcm).
     */
    private function encryptPayload(string $payload, string $userPublicKeyB64, string $userAuthB64): string
    {
        $uaPublic = $this->base64UrlDecode($userPublicKeyB64);
        $authSecret = $this->base64UrlDecode($userAuthB64);
        if ($uaPublic === null || $authSecret === null) {
            throw new \RuntimeException('Invalid subscription keys.');
        }

        $asKey = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if ($asKey === false) {
            throw new \RuntimeException('Unable to generate ephemeral EC key.');
        }

        $asDetails = openssl_pkey_get_details($asKey);
        $ec = $asDetails['ec'] ?? [];
        $x = str_pad((string) ($ec['x'] ?? ''), 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) ($ec['y'] ?? ''), 32, "\0", STR_PAD_LEFT);
        $asPublic = "\x04" . $x . $y;

        $uaPem = $this->rawP256PublicKeyToPem($uaPublic);
        $uaPubResource = openssl_pkey_get_public($uaPem);
        if ($uaPubResource === false) {
            throw new \RuntimeException('Invalid client P-256 public key.');
        }

        $sharedSecret = openssl_pkey_derive($uaPubResource, $asKey, 32);
        if ($sharedSecret === false) {
            throw new \RuntimeException('ECDH key derivation failed.');
        }

        $salt = random_bytes(16);
        $keyInfo = "WebPush: info\x00" . $uaPublic . $asPublic;
        $ikm = hash_hkdf('sha256', $sharedSecret, 32, $keyInfo, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $plaintext = $payload . "\x02";
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('AES-128-GCM encryption failed.');
        }

        $rs = pack('N', 4096);
        $idLen = chr(strlen($asPublic));
        return $salt . $rs . $idLen . $asPublic . $ciphertext . $tag;
    }

    private function buildVapidAuthorizationHeader(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $audience = "{$scheme}://{$host}{$port}";

        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'aud' => $audience,
            'exp' => time() + 43200,
            'sub' => $this->getSubject(),
        ], JSON_UNESCAPED_SLASHES));

        $signingInput = "{$header}.{$claims}";
        $privateKeyPem = $this->getPrivateKeyPem();
        if ($privateKeyPem === null) {
            throw new \RuntimeException('VAPID private key is invalid.');
        }

        $signatureDer = '';
        if (!openssl_sign($signingInput, $signatureDer, $privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('VAPID JWT signing failed.');
        }
        $signatureRaw = $this->derToRawEcdsa($signatureDer);
        $jwt = $signingInput . '.' . $this->base64UrlEncode($signatureRaw);
        $publicKey = $this->getPublicKey();

        return "vapid t={$jwt}, k={$publicKey}";
    }

    private function readEnv(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function getPrivateKeyPem(): ?string
    {
        $raw = $this->readEnv('VAPID_PRIVATE_KEY');
        if ($raw === '') {
            return null;
        }
        if (str_contains($raw, 'BEGIN EC PRIVATE KEY') || str_contains($raw, 'BEGIN PRIVATE KEY')) {
            return str_replace('\n', "\n", $raw);
        }
        $scalar = $this->base64UrlDecode($raw);
        $public = $this->getPublicKey();
        $pubRaw = $public !== null ? $this->base64UrlDecode($public) : null;
        if ($scalar === null || strlen($scalar) !== 32 || $pubRaw === null || strlen($pubRaw) !== 65) {
            return null;
        }

        // SEC1 ECPrivateKey DER for prime256v1
        $der = "\x30\x77\x02\x01\x01\x04\x20"
            . $scalar
            . "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07"
            . "\xa1\x44\x03\x42\x00"
            . $pubRaw;
        return "-----BEGIN EC PRIVATE KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END EC PRIVATE KEY-----\n";
    }

    private function rawP256PublicKeyToPem(string $raw65): string
    {
        // SubjectPublicKeyInfo header for P-256 (1.2.840.10045.2.1 / 1.2.840.10045.3.1.7)
        $spkiHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $der = $spkiHeader . $raw65;
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derToRawEcdsa(string $der): string
    {
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7f;
        }
        $offset++; // 0x02
        $rLen = ord($der[$offset++]);
        $r = substr($der, $offset, $rLen);
        $offset += $rLen;
        $offset++; // 0x02
        $sLen = ord($der[$offset++]);
        $s = substr($der, $offset, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
        return substr($r, -32) . substr($s, -32);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $padded = strtr($data, '-_', '+/');
        $rem = strlen($padded) % 4;
        if ($rem > 0) {
            $padded .= str_repeat('=', 4 - $rem);
        }
        $decoded = base64_decode($padded, true);
        return $decoded === false ? null : $decoded;
    }
}
