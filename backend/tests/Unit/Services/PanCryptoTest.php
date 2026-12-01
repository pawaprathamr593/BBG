<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services;

use App\Utils\PanCrypto;
use Codeception\Test\Unit;
use RuntimeException;

final class PanCryptoTest extends Unit
{
    private const TEST_ENC_KEY = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    private const TEST_HMAC_KEY = 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';

    public function testValidatesPanFormatAndMasks(): void
    {
        $this->assertTrue(PanCrypto::isValidFormat('ABCDE1234F'));
        $this->assertTrue(PanCrypto::isValidFormat(' abcde1234f '));
        $this->assertFalse(PanCrypto::isValidFormat('ABC123456F'));
        $this->assertFalse(PanCrypto::isValidFormat('ABCDE12345'));
        $this->assertSame('AB******4F', PanCrypto::mask('abcde1234f'));
    }

    public function testEncryptsAndDecryptsPanWithAuthenticatedGcm(): void
    {
        $crypto = new PanCrypto(self::TEST_ENC_KEY, self::TEST_HMAC_KEY);
        $encrypted = $crypto->encrypt('abcde1234f');

        $this->assertStringStartsWith('v1:', $encrypted);
        $this->assertStringNotContainsString('ABCDE1234F', $encrypted);
        $this->assertSame('ABCDE1234F', $crypto->decrypt($encrypted));
    }

    public function testDetectsTamperedCiphertext(): void
    {
        $crypto = new PanCrypto(self::TEST_ENC_KEY, self::TEST_HMAC_KEY);
        $encrypted = $crypto->encrypt('ABCDE1234F');
        $parts = explode(':', $encrypted);
        $parts[3] = base64_encode('tampered-data');

        $this->expectException(RuntimeException::class);
        $crypto->decrypt(implode(':', $parts));
    }

    public function testComputesDeterministicKeyedFingerprint(): void
    {
        $crypto = new PanCrypto(self::TEST_ENC_KEY, self::TEST_HMAC_KEY);
        $fp1 = $crypto->fingerprint('abcde1234f');
        $fp2 = $crypto->fingerprint('ABCDE1234F');

        $this->assertSame(64, strlen($fp1));
        $this->assertSame($fp1, $fp2);
        $this->assertNotSame($fp1, $crypto->fingerprint('ABCDE1234G'));
    }

    public function testFailsWithoutFallbackWhenKeyIsMissing(): void
    {
        $crypto = new PanCrypto('', '');

        $this->expectException(RuntimeException::class);
        $crypto->encrypt('ABCDE1234F');
    }
}
