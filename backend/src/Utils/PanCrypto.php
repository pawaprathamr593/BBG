<?php

declare(strict_types=1);

namespace App\Utils;

use RuntimeException;

/**
 * Authenticated AES-256-GCM encryption, keyed HMAC-SHA256 fingerprinting,
 * syntax validation, and masking for Indian Permanent Account Numbers (PAN).
 *
 * Never stores or logs raw PAN values; requires PAN_ENCRYPTION_KEY in the
 * runtime environment with no plaintext or hardcoded fallback.
 */
final class PanCrypto
{
    private const CIPHER = 'aes-256-gcm';
    private const ENVELOPE_PREFIX = 'v1';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;
    private const PAN_REGEX = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';

    private ?string $encryptionKey = null;
    private ?string $hmacKey = null;
    private ?string $rawEncInput;
    private ?string $rawHmacInput;

    public function __construct(?string $encryptionKey = null, ?string $hmacKey = null)
    {
        $this->rawEncInput = $encryptionKey;
        $this->rawHmacInput = $hmacKey;
    }

    private function encryptionKeyBytes(): string
    {
        if ($this->encryptionKey !== null) {
            return $this->encryptionKey;
        }
        $rawEnc = $this->rawEncInput ?? (string) getenv('PAN_ENCRYPTION_KEY');
        $this->encryptionKey = $this->resolveKeyBytes($rawEnc, 'PAN_ENCRYPTION_KEY');
        return $this->encryptionKey;
    }

    private function hmacKeyBytes(): string
    {
        if ($this->hmacKey !== null) {
            return $this->hmacKey;
        }
        $rawHmac = trim((string) ($this->rawHmacInput ?? getenv('PAN_HMAC_KEY')));
        if ($rawHmac !== '') {
            $this->hmacKey = $this->resolveKeyBytes($rawHmac, 'PAN_HMAC_KEY');
        } else {
            $this->hmacKey = hash_hmac('sha256', 'bbg-pan-fingerprint-key-v1', $this->encryptionKeyBytes(), true);
        }
        return $this->hmacKey;
    }

    public static function normalize(string $pan): string
    {
        return strtoupper(trim($pan));
    }

    public static function isValidFormat(string $pan): bool
    {
        return preg_match(self::PAN_REGEX, self::normalize($pan)) === 1;
    }

    public static function mask(string $pan): string
    {
        $normalized = self::normalize($pan);
        if (strlen($normalized) !== 10) {
            return '**********';
        }
        return substr($normalized, 0, 2) . '******' . substr($normalized, 8, 2);
    }

    public function encrypt(string $pan): string
    {
        $normalized = self::normalize($pan);
        if (!self::isValidFormat($normalized)) {
            throw new RuntimeException('Cannot encrypt an invalid PAN value.');
        }

        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $normalized,
            self::CIPHER,
            $this->encryptionKeyBytes(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH,
        );
        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('PAN encryption failed.');
        }

        return implode(':', [
            self::ENVELOPE_PREFIX,
            base64_encode($iv),
            base64_encode($tag),
            base64_encode($ciphertext),
        ]);
    }

    public function decrypt(string $envelope): string
    {
        $parts = explode(':', trim($envelope));
        if (count($parts) !== 4 || $parts[0] !== self::ENVELOPE_PREFIX) {
            throw new RuntimeException('Invalid encrypted PAN envelope.');
        }

        $iv = base64_decode($parts[1], true);
        $tag = base64_decode($parts[2], true);
        $ciphertext = base64_decode($parts[3], true);
        if (
            $iv === false
            || $tag === false
            || $ciphertext === false
            || strlen($iv) !== self::IV_LENGTH
            || strlen($tag) !== self::TAG_LENGTH
        ) {
            throw new RuntimeException('Malformed encrypted PAN envelope.');
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->encryptionKeyBytes(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );
        if ($plaintext === false || !self::isValidFormat($plaintext)) {
            throw new RuntimeException('PAN decryption or authentication check failed.');
        }

        return $plaintext;
    }

    public function fingerprint(string $pan): string
    {
        $normalized = self::normalize($pan);
        if (!self::isValidFormat($normalized)) {
            throw new RuntimeException('Cannot fingerprint an invalid PAN value.');
        }
        return hash_hmac('sha256', $normalized, $this->hmacKeyBytes());
    }

    private function resolveKeyBytes(string $raw, string $envName): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            throw new RuntimeException($envName . ' is not configured.');
        }
        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
            throw new RuntimeException($envName . ' must decode to exactly 32 bytes.');
        }
        if (preg_match('/^[0-9a-fA-F]{64}$/', $trimmed) === 1) {
            $decoded = hex2bin($trimmed);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }
        if (strlen($trimmed) === 32) {
            return $trimmed;
        }
        throw new RuntimeException($envName . ' must be a 64-char hex key, base64:<32-byte-key>, or 32-byte secret.');
    }
}
