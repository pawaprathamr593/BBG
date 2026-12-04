<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services;

use App\Dao\AdminDao;
use App\Dao\BlacklistDao;
use App\Services\Implementations\BlacklistServices;
use App\Services\Interfaces\IAuthServices;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiisoft\Db\Command\CommandInterface;
use Yiisoft\Db\Connection\ConnectionInterface;

final class BlacklistServicesTest extends TestCase
{
    private function makeService(
        array $activeEntries = [],
        bool $isAdmin = false,
    ): BlacklistServices {
        $logger = new NullLogger();

        $db = $this->createMock(ConnectionInterface::class);
        $db->method('getLastInsertId')->willReturn('11');
        $db->method('createCommand')->willReturnCallback(
            function (string $sql = '') use ($activeEntries, $isAdmin): CommandInterface {
                $cmd = $this->createMock(CommandInterface::class);
                $cmd->method('queryAll')->willReturnCallback(
                    fn () => str_contains($sql, 'FROM BLACKLISTED_WORDS') ? $activeEntries : [],
                );
                $cmd->method('queryOne')->willReturnCallback(function () use ($sql, $isAdmin) {
                    if (str_contains($sql, 'hasPlatformPermission') || str_contains($sql, 'ROLE_PERMISSIONS')) {
                        return $isAdmin ? ['id' => 1] : null;
                    }
                    return null;
                });
                $cmd->method('execute')->willReturn(1);
                return $cmd;
            },
        );

        $auth = new class implements IAuthServices {
            public function getAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => 7]];
            }
            public function manageAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
            }
        };

        $svc = new BlacklistServices($db, new BlacklistDao($logger), new AdminDao($logger), $auth, $logger);
        $svc->invalidateCache();
        return $svc;
    }

    public function testPermittedContentPassesWithoutFalsePositives(): void
    {
        $svc = $this->makeService([
            ['id' => 1, 'term' => 'scam', 'normalized_term' => 'scam', 'match_mode' => 'EXACT_WORD'],
            ['id' => 2, 'term' => 'fake offer', 'normalized_term' => 'fake offer', 'match_mode' => 'PHRASE'],
        ]);

        $clean = $svc->validateFields([
            'product_name' => 'Organic Scamper Toy',
            'description' => 'Fresh farm produce with a genuine seasonal offer.',
        ]);

        self::assertTrue($clean['valid']);
        self::assertSame([], $clean['errors']);
    }

    public function testDetectsWordPhraseCaseSpacesPunctuationUnicodeAndObfuscation(): void
    {
        $svc = $this->makeService([
            ['id' => 1, 'term' => 'scam', 'normalized_term' => 'scam', 'match_mode' => 'EXACT_WORD'],
            ['id' => 2, 'term' => 'fake offer', 'normalized_term' => 'fake offer', 'match_mode' => 'PHRASE'],
        ]);

        $res = $svc->validateFields([
            'product_name' => 'Total SC4M!!',
            'description' => "Limited\u{200B}  FAKE   offer... buy now",
        ]);

        self::assertFalse($res['valid']);
        self::assertSame('BLACKLISTED_CONTENT', $res['code']);
        self::assertSame(['scam'], $res['errors']['product_name']['detected_terms']);
        self::assertSame(['fake offer'], $res['errors']['description']['detected_terms']);
        self::assertNotEmpty($res['errors']['product_name']['matches']);
        self::assertNotEmpty($res['errors']['description']['matches']);

        $failure = $svc->buildFailureResponse($res);
        self::assertSame('FAILED', $failure['status']);
        self::assertSame('BLACKLISTED_CONTENT', $failure['code']);
    }

    public function testUnauthorizedUserCannotManageBlacklist(): void
    {
        $svc = $this->makeService([], false);

        $listRes = $svc->getBlacklist(['actionType' => 'listBlacklist', 'actionData' => []]);
        self::assertSame('FAILED', $listRes['status']);

        $createRes = $svc->manageBlacklist([
            'actionType' => 'createBlacklistEntry',
            'actionData' => ['term' => 'fraud', 'match_mode' => 'EXACT_WORD'],
        ]);
        self::assertSame('FAILED', $createRes['status']);
        self::assertStringContainsString('Platform admin permission', implode(' ', $createRes['msgArr']));
    }
}
