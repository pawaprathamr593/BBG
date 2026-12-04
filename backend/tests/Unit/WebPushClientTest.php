<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Utils\WebPushClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class WebPushClientTest extends TestCase
{
    public function testValidateSubscriptionJsonAcceptsValidPushSubscription(): void
    {
        $client = new WebPushClient(new NullLogger());
        $keyPair = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        self::assertNotFalse($keyPair);
        $details = openssl_pkey_get_details($keyPair);
        self::assertIsArray($details);
        $uncompressed = "\x04"
            . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $p256dh = rtrim(strtr(base64_encode($uncompressed), '+/', '-_'), '=');
        $auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $json = json_encode([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/example-token-123',
            'keys' => [
                'p256dh' => $p256dh,
                'auth' => $auth,
            ],
        ], JSON_THROW_ON_ERROR);

        $validated = $client->validateSubscriptionJson($json);
        self::assertNotNull($validated);
        self::assertSame('https://fcm.googleapis.com/fcm/send/example-token-123', $validated['endpoint']);
        self::assertSame($p256dh, $validated['p256dh']);
        self::assertSame($auth, $validated['auth']);
    }

    public function testValidateSubscriptionJsonRejectsInsecureOrSsrfEndpoints(): void
    {
        $client = new WebPushClient(new NullLogger());
        $p256dh = rtrim(strtr(base64_encode("\x04" . str_repeat('a', 64)), '+/', '-_'), '=');
        $auth = rtrim(strtr(base64_encode(str_repeat('b', 16)), '+/', '-_'), '=');

        foreach ([
            'http://fcm.googleapis.com/fcm/send/abc',
            'https://localhost/push',
            'https://127.0.0.1/push',
            'https://169.254.169.254/latest',
        ] as $badEndpoint) {
            $json = json_encode([
                'endpoint' => $badEndpoint,
                'keys' => ['p256dh' => $p256dh, 'auth' => $auth],
            ], JSON_THROW_ON_ERROR);
            self::assertNull($client->validateSubscriptionJson($json), $badEndpoint);
        }
    }

    public function testValidateVapidConfigurationWithGeneratedEcKeypair(): void
    {
        $keyPair = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        self::assertNotFalse($keyPair);
        $details = openssl_pkey_get_details($keyPair);
        self::assertIsArray($details);

        $publicRaw = "\x04"
            . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $publicB64 = rtrim(strtr(base64_encode($publicRaw), '+/', '-_'), '=');
        $privateB64 = rtrim(strtr(base64_encode(str_pad($details['ec']['d'], 32, "\x00", STR_PAD_LEFT)), '+/', '-_'), '=');

        putenv('VAPID_PUBLIC_KEY=' . $publicB64);
        putenv('VAPID_PRIVATE_KEY=' . $privateB64);
        putenv('VAPID_SUBJECT=mailto:alerts@bavdhanbusinessgroup.in');

        $client = new WebPushClient(new NullLogger());
        self::assertTrue($client->isConfigured());
        self::assertSame($publicB64, $client->getPublicKey());
        self::assertSame('mailto:alerts@bavdhanbusinessgroup.in', $client->getSubject());

        putenv('VAPID_PUBLIC_KEY');
        putenv('VAPID_PRIVATE_KEY');
        putenv('VAPID_SUBJECT');
    }
}
