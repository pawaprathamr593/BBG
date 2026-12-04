<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services;

use App\Dao\AdminDao;
use App\Dao\ModerationDao;
use App\Services\Implementations\ModerationServices;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\INotificationServices;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiisoft\Db\Command\CommandInterface;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Transaction\TransactionInterface;

final class ModerationServicesTest extends TestCase
{
    private function makeService(
        int $authUserId = 10,
        ?callable $queryOneHandler = null,
        ?callable $executeHandler = null,
    ): ModerationServices {
        $logger = new NullLogger();

        $tx = $this->createMock(TransactionInterface::class);
        $tx->method('isActive')->willReturn(true);

        $db = $this->createMock(ConnectionInterface::class);
        $db->method('beginTransaction')->willReturn($tx);
        $db->method('getLastInsertId')->willReturn('42');
        $db->method('createCommand')->willReturnCallback(
            function (string $sql = '', array $params = []) use ($queryOneHandler, $executeHandler): CommandInterface {
                $cmd = $this->createMock(CommandInterface::class);
                $cmd->method('queryOne')->willReturnCallback(
                    fn () => $queryOneHandler ? $queryOneHandler($sql, $params) : null,
                );
                $cmd->method('queryAll')->willReturn([]);
                $cmd->method('execute')->willReturnCallback(
                    fn () => $executeHandler ? $executeHandler($sql, $params) : 1,
                );
                return $cmd;
            },
        );

        $auth = new class ($authUserId) implements IAuthServices {
            public function __construct(private int $uid) {}
            public function getAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => $this->uid]];
            }
            public function manageAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
            }
        };

        $notif = new class implements INotificationServices {
            public array $events = [];
            public function getNotifications(array $notificationParam): array { return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []]; }
            public function manageNotifications(array $notificationParam): array { return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []]; }
            public function dispatchEvent(array $event): void { $this->events[] = $event; }
        };

        return new ModerationServices(
            $db,
            new ModerationDao($logger),
            new AdminDao($logger),
            $auth,
            $notif,
            $logger,
        );
    }

    public function testCreateReportRejectsMissingOrShortTitleAndDescription(): void
    {
        $svc = $this->makeService(10);

        $badTitle = $svc->manageModeration([
            'actionType' => 'createReport',
            'actionData' => [
                'content_type' => 'PRODUCT',
                'content_id' => 5,
                'report_reason' => 'SPAM',
                'report_title' => 'Hi',
                'report_description' => 'Valid description over ten chars.',
            ],
        ]);
        self::assertSame('FAILED', $badTitle['status']);

        $badDesc = $svc->manageModeration([
            'actionType' => 'createReport',
            'actionData' => [
                'content_type' => 'PRODUCT',
                'content_id' => 5,
                'report_reason' => 'SPAM',
                'report_title' => 'Valid report title',
                'report_description' => '   short   ',
            ],
        ]);
        self::assertSame('FAILED', $badDesc['status']);

        $badReason = $svc->manageModeration([
            'actionType' => 'createReport',
            'actionData' => [
                'content_type' => 'PRODUCT',
                'content_id' => 5,
                'report_reason' => 'UNKNOWN_REASON',
                'report_title' => 'Valid report title',
                'report_description' => 'Valid description over ten chars.',
            ],
        ]);
        self::assertSame('FAILED', $badReason['status']);
    }

    public function testCreateReportRejectsSelfReportingOwnContent(): void
    {
        $svc = $this->makeService(10, function (string $sql) {
            if (str_contains($sql, 'FROM PRODUCTS p')) {
                return [
                    'content_id' => 5,
                    'tenant_id' => 2,
                    'content_title' => 'Widget',
                    'content_preview' => 'Desc',
                    'business_name' => 'Biz',
                    'author_user_id' => 10,
                    'content_status' => 'PUBLISHED',
                    'secondary_status' => 'ACTIVE',
                ];
            }
            return false;
        });

        $res = $svc->manageModeration([
            'actionType' => 'createReport',
            'actionData' => [
                'content_type' => 'PRODUCT',
                'content_id' => 5,
                'report_reason' => 'SPAM',
                'report_title' => 'Self report attempt',
                'report_description' => 'Trying to report my own product.',
            ],
        ]);
        self::assertSame('FAILED', $res['status']);
        self::assertStringContainsString('own content', implode(' ', $res['msgArr']));
    }

    public function testOwnerCannotAccessCrossTenantReportOrHideBusiness(): void
    {
        $svc = $this->makeService(20, function (string $sql, array $params) {
            if (str_contains($sql, 'FROM TENANT_MEMBERSHIPS tm')) {
                return ['id' => 1];
            }
            if (str_contains($sql, 'FROM CONTENT_REPORTS cr') && ($params[':tenant_id'] ?? null) === 99) {
                // Report belongs to tenant 77, not tenant 99 -> query returns empty
                return null;
            }
            return null;
        });

        $crossTenant = $svc->getModeration([
            'actionType' => 'getOwnerReportDetail',
            'actionData' => ['tenant_id' => 99, 'report_id' => 55],
        ]);
        self::assertSame('FAILED', $crossTenant['status']);
        self::assertStringContainsString('authorized scope', implode(' ', $crossTenant['msgArr']));

        // Now test owner trying to HIDE_CONTENT on a BUSINESS report in their own tenant
        $svcBiz = $this->makeService(20, function (string $sql) {
            if (str_contains($sql, 'FROM TENANT_MEMBERSHIPS tm')) {
                return ['id' => 1];
            }
            if (str_contains($sql, 'FROM CONTENT_REPORTS cr')) {
                return [
                    'report_id' => 55,
                    'tenant_id' => 99,
                    'reporter_user_id' => 10,
                    'reporter_name' => 'Reporter',
                    'content_type' => 'BUSINESS',
                    'content_id' => 99,
                    'report_reason' => 'FRAUD_OR_SCAM',
                    'report_title' => 'Business issue',
                    'report_details' => 'Detailed explanation of issue.',
                    'report_status' => 'OPEN',
                ];
            }
            if (str_contains($sql, 'FROM BUSINESS_PROFILES bp')) {
                return [
                    'content_id' => 99,
                    'tenant_id' => 99,
                    'content_title' => 'My Biz',
                    'content_preview' => '',
                    'business_name' => 'My Biz',
                    'content_status' => 'PUBLISHED',
                    'secondary_status' => 'APPROVED',
                    'record_status' => 'A',
                ];
            }
            return null;
        });

        $hideBiz = $svcBiz->manageModeration([
            'actionType' => 'applyOwnerModerationAction',
            'actionData' => [
                'tenant_id' => 99,
                'report_id' => 55,
                'action_type' => 'HIDE_CONTENT',
                'reason' => 'Trying to unpublish business',
            ],
        ]);
        self::assertSame('FAILED', $hideBiz['status']);
        self::assertStringContainsString('not permitted', implode(' ', $hideBiz['msgArr']));
    }

    public function testNonAdminCannotAccessAdminModerationEndpoints(): void
    {
        $svc = $this->makeService(30, fn () => null);

        $res = $svc->getModeration([
            'actionType' => 'listAdminReports',
            'actionData' => ['page' => 1],
        ]);
        self::assertSame('FAILED', $res['status']);
        self::assertStringContainsString('Platform moderation permission', implode(' ', $res['msgArr']));
    }
}
