<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services;

use App\Dao\AdminDao;
use App\Dao\BusinessDao;
use App\Dao\PanDao;
use App\Dao\SubscriptionDao;
use App\Dao\TenantDao;
use App\Services\Implementations\AdminServices;
use App\Services\Implementations\SubscriptionServices;
use App\Services\Interfaces\IAuthServices;
use App\Utils\AwsS3Storage;
use App\Utils\PanCrypto;
use Codeception\Test\Unit;
use Psr\Log\NullLogger;
use ReflectionClass;
use Yiisoft\Db\Command\CommandInterface;
use Yiisoft\Db\Connection\ConnectionInterface;

final class SubscriptionWorkflowTest extends Unit
{
    public function testAdminDecisionRequiresPermissionValidStateAndMandatoryReason(): void
    {
        $principalAuth = new class implements IAuthServices {
            public function getAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => 1]];
            }

            public function manageAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
            }
        };

        $adminDao = new AdminDao(new NullLogger());
        $panDao = (new ReflectionClass(PanDao::class))->newInstanceWithoutConstructor();
        $s3Stub = (new ReflectionClass(AwsS3Storage::class))->newInstanceWithoutConstructor();
        $panCrypto = (new ReflectionClass(PanCrypto::class))->newInstanceWithoutConstructor();

        // 1. Admin without `subscription.approve` permission is denied
        $cmdNoPerm = $this->createMock(CommandInterface::class);
        $cmdNoPerm->method('queryOne')->willReturn(null);
        $dbNoPerm = $this->createMock(ConnectionInterface::class);
        $dbNoPerm->method('createCommand')->willReturn($cmdNoPerm);

        $unauthService = new AdminServices(
            $dbNoPerm,
            $adminDao,
            $panDao,
            $principalAuth,
            $s3Stub,
            $panCrypto,
            new NullLogger(),
        );
        $denied = $unauthService->manageAdmin([
            'actionType' => 'approveSubscription',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'subscription_id' => 55,
                'reason' => 'Attempted unauthorized approval',
            ],
        ]);
        self::assertSame('FAILED', $denied['status']);
        self::assertStringContainsString('Platform permission is required', implode(' ', $denied['msgArr']));

        // 2. Authorized admin: missing approval reason is rejected
        $dbPending = $this->createMock(ConnectionInterface::class);
        $dbPending->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } elseif (str_contains($sql, 'FROM TENANT_SUBSCRIPTIONS ts')) {
                $cmd->method('queryOne')->willReturn([
                    'id' => 55,
                    'tenant_id' => 14,
                    'plan_id' => 2,
                    'billing_cycle' => 'QUARTERLY',
                    'subscription_status' => 'PENDING',
                ]);
            } else {
                $cmd->method('queryOne')->willReturn(null);
            }
            return $cmd;
        });

        $authService = new AdminServices(
            $dbPending,
            $adminDao,
            $panDao,
            $principalAuth,
            $s3Stub,
            $panCrypto,
            new NullLogger(),
        );

        $missingApprovalReason = $authService->manageAdmin([
            'actionType' => 'approveSubscription',
            'actionData' => [
                '_accessToken' => 'admin-token',
                'subscription_id' => 55,
                'reason' => '   ',
            ],
        ]);
        self::assertSame('FAILED', $missingApprovalReason['status']);
        self::assertStringContainsString('approval reason', implode(' ', $missingApprovalReason['msgArr']));

        // 3. Authorized admin: missing rejection reason is rejected
        $missingRejectionReason = $authService->manageAdmin([
            'actionType' => 'rejectSubscription',
            'actionData' => [
                '_accessToken' => 'admin-token',
                'subscription_id' => 55,
                'reason' => '',
            ],
        ]);
        self::assertSame('FAILED', $missingRejectionReason['status']);
        self::assertStringContainsString('rejection reason', implode(' ', $missingRejectionReason['msgArr']));

        // 4. Invalid status transition: REJECTED subscription cannot be directly approved without resubmission
        $dbRejected = $this->createMock(ConnectionInterface::class);
        $dbRejected->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } else {
                $cmd->method('queryOne')->willReturn([
                    'id' => 55,
                    'tenant_id' => 14,
                    'plan_id' => 2,
                    'subscription_status' => 'REJECTED',
                ]);
            }
            return $cmd;
        });

        $rejectedStateService = new AdminServices(
            $dbRejected,
            $adminDao,
            $panDao,
            $principalAuth,
            $s3Stub,
            $panCrypto,
            new NullLogger(),
        );
        $invalidTransition = $rejectedStateService->manageAdmin([
            'actionType' => 'approveSubscription',
            'actionData' => [
                '_accessToken' => 'admin-token',
                'subscription_id' => 55,
                'reason' => 'Trying to approve rejected record directly',
            ],
        ]);
        self::assertSame('FAILED', $invalidTransition['status']);
        self::assertStringContainsString(
            'Only pending subscriptions can be approved or rejected',
            implode(' ', $invalidTransition['msgArr']),
        );
    }

    public function testAdminAttachmentPathValidationRejectsCrossTenantAndTraversalKeys(): void
    {
        $ref = new ReflectionClass(AdminServices::class);
        $service = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('verifyAdminAttachmentObject');
        $method->setAccessible(true);

        $crossTenant = $method->invoke(
            $service,
            'tenants/999/subscription-review-attachments/51/0123456789abcdef0123456789abcdef.pdf',
            14,
            51,
        );
        self::assertSame('FAILED', $crossTenant['status']);

        $wrongPrefix = $method->invoke(
            $service,
            'tenants/14/subscription-proofs/51/0123456789abcdef0123456789abcdef.pdf',
            14,
            51,
        );
        self::assertSame('FAILED', $wrongPrefix['status']);

        $traversal = $method->invoke(
            $service,
            'tenants/14/subscription-review-attachments/51/../52/0123456789abcdef0123456789abcdef.pdf',
            14,
            51,
        );
        self::assertSame('FAILED', $traversal['status']);

        $badExt = $method->invoke(
            $service,
            'tenants/14/subscription-review-attachments/51/0123456789abcdef0123456789abcdef.exe',
            14,
            51,
        );
        self::assertSame('FAILED', $badExt['status']);
    }

    public function testStagedCheckoutAndCrossTenantIsolationInSubscriptionServices(): void
    {
        $ownerAuth = new class implements IAuthServices {
            public function getAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => 42]];
            }

            public function manageAuth(array $authParam): array
            {
                return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
            }
        };

        // DB returns empty ownership & empty tenant permission for tenant #999 (another owner's tenant)
        $cmdEmpty = $this->createMock(CommandInterface::class);
        $cmdEmpty->method('queryOne')->willReturn(null);
        $dbOtherTenant = $this->createMock(ConnectionInterface::class);
        $dbOtherTenant->method('createCommand')->willReturn($cmdEmpty);

        $service = new SubscriptionServices(
            $dbOtherTenant,
            new SubscriptionDao(new NullLogger()),
            new BusinessDao(new NullLogger()),
            new TenantDao(new NullLogger()),
            $ownerAuth,
            (new ReflectionClass(AwsS3Storage::class))->newInstanceWithoutConstructor(),
            new NullLogger(),
        );

        // Cross-tenant subscription detail access is denied
        $crossTenantDetail = $service->getSubscription([
            'actionType' => 'getApplicationSubscriptionDetail',
            'actionData' => [
                '_accessToken' => 'user-42-token',
                'tenant_id' => 999,
                'subscription_id' => 10,
            ],
        ]);
        self::assertSame('FAILED', $crossTenantDetail['status']);

        // Cross-tenant staged checkout submission is denied
        $crossTenantSubmit = $service->manageSubscription([
            'actionType' => 'submitApplicationSubscriptionCheckout',
            'actionData' => [
                '_accessToken' => 'user-42-token',
                'tenant_id' => 999,
                'plan_id' => 2,
                'proof_file_path' => 'tenants/999/subscription-proofs/staged/0123456789abcdef0123456789abcdef.png',
            ],
        ]);
        self::assertSame('FAILED', $crossTenantSubmit['status']);
    }

    public function testAdminSubscriptionFilterSqlBuilderPreservesRejectedAndResubmittedRecords(): void
    {
        $ref = new ReflectionClass(AdminDao::class);
        $dao = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('buildAdminSubscriptionWhere');
        $method->setAccessible(true);

        [$whereAll, $paramsAll] = $method->invoke($dao, ['status' => 'ALL']);
        self::assertSame("WHERE ts.status = 'A'", $whereAll);
        self::assertSame([], $paramsAll);

        [$whereRejected] = $method->invoke($dao, ['status' => 'REJECTED']);
        self::assertStringContainsString("ts.subscription_status = 'REJECTED'", $whereRejected);

        [$whereResub] = $method->invoke($dao, ['status' => 'RESUBMITTED']);
        self::assertStringContainsString("ts.subscription_status = 'PENDING'", $whereResub);
        self::assertStringContainsString('TENANT_SUBSCRIPTION_REVIEW_HISTORY', $whereResub);

        [$whereFiltered, $paramsFiltered] = $method->invoke($dao, [
            'status' => 'PENDING',
            'search' => 'Kothrud',
            'tenant_identifier' => '14',
            'plan_id' => 2,
            'submitted_from' => '2026-11-01',
            'submitted_to' => '2026-11-30',
            'reviewed_from' => '2026-11-02',
            'reviewed_to' => '2026-11-30',
        ]);
        self::assertArrayHasKey(':search', $paramsFiltered);
        self::assertSame('%Kothrud%', $paramsFiltered[':search']);
        self::assertSame(14, $paramsFiltered[':tenant_exact_id']);
        self::assertSame(2, $paramsFiltered[':plan_id']);
        self::assertSame('2026-11-01 00:00:00', $paramsFiltered[':submitted_from']);
        self::assertSame('2026-11-30 23:59:59', $paramsFiltered[':reviewed_to']);
        self::assertStringNotContainsString('Kothrud', $whereFiltered);
    }
}
