<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services;

use App\Dao\AdminDao;
use App\Dao\PanDao;
use App\Services\Implementations\AdminServices;
use App\Services\Interfaces\IAuthServices;
use App\Utils\AwsS3Storage;
use App\Utils\PanCrypto;
use Codeception\Test\Unit;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use Yiisoft\Db\Command\CommandInterface;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Transaction\TransactionInterface;

final class AdminBusinessManagementTest extends Unit
{
    private function makeAdminServices(ConnectionInterface $db): AdminServices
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

        return new AdminServices(
            $db,
            $adminDao,
            $panDao,
            $principalAuth,
            $s3Stub,
            $panCrypto,
            new NullLogger(),
        );
    }

    public function testAdminBusinessWhereBuilderSupportsAllLifecycleFilters(): void
    {
        $dao = new AdminDao(new NullLogger());
        $method = new ReflectionMethod(AdminDao::class, 'buildAdminBusinessWhere');
        $method->setAccessible(true);

        [$whereAll, $paramsAll] = $method->invoke($dao, ['status' => 'ALL']);
        self::assertStringContainsString("bp.status = 'A'", $whereAll);
        self::assertStringContainsString("t.status = 'A'", $whereAll);
        self::assertStringNotContainsString("bp.approval_status = 'PENDING'", $whereAll);
        self::assertSame([], $paramsAll);

        [$whereTerm, $paramsTerm] = $method->invoke($dao, [
            'status' => 'TERMINATED',
            'search' => 'Acme',
            'category_id' => 4,
            'registered_from' => '2026-01-01',
            'registered_to' => '2026-12-31',
        ]);
        self::assertStringContainsString("t.tenant_status IN ('TERMINATED', 'SUSPENDED')", $whereTerm);
        self::assertStringContainsString('t.tenant_code LIKE :search', $whereTerm);
        self::assertSame('%Acme%', $paramsTerm[':search']);
        self::assertSame(4, $paramsTerm[':category_id']);
        self::assertSame('2026-01-01 00:00:00', $paramsTerm[':registered_from']);
        self::assertSame('2026-12-31 23:59:59', $paramsTerm[':registered_to']);
    }

    public function testTerminateBusinessRequiresPermissionMandatoryReasonAndActiveApprovedState(): void
    {
        // 1. Unauthorized admin is denied
        $cmdNoPerm = $this->createMock(CommandInterface::class);
        $cmdNoPerm->method('queryOne')->willReturn(null);
        $dbNoPerm = $this->createMock(ConnectionInterface::class);
        $dbNoPerm->method('createCommand')->willReturn($cmdNoPerm);

        $denied = $this->makeAdminServices($dbNoPerm)->manageAdmin([
            'actionType' => 'terminateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
                'reason' => 'Policy violation',
            ],
        ]);
        self::assertSame('FAILED', $denied['status']);
        self::assertStringContainsString('Platform permission is required', implode(' ', $denied['msgArr']));

        // 2. Missing termination reason is rejected
        $dbAuth = $this->createMock(ConnectionInterface::class);
        $dbAuth->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            }
            return $cmd;
        });

        $missingReason = $this->makeAdminServices($dbAuth)->manageAdmin([
            'actionType' => 'terminateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
                'reason' => '   ',
            ],
        ]);
        self::assertSame('FAILED', $missingReason['status']);
        self::assertStringContainsString('termination reason is required', strtolower(implode(' ', $missingReason['msgArr'])));

        // 3. Already terminated business cannot be terminated twice
        $dbAlreadyTerminated = $this->createMock(ConnectionInterface::class);
        $dbAlreadyTerminated->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } elseif (str_contains($sql, 'FROM BUSINESS_PROFILES bp')) {
                $cmd->method('queryOne')->willReturn([
                    'id' => 10,
                    'tenant_id' => 22,
                    'approval_status' => 'APPROVED',
                    'tenant_status' => 'TERMINATED',
                ]);
            }
            return $cmd;
        });

        $dup = $this->makeAdminServices($dbAlreadyTerminated)->manageAdmin([
            'actionType' => 'terminateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
                'reason' => 'Duplicate attempt',
            ],
        ]);
        self::assertSame('FAILED', $dup['status']);
        self::assertStringContainsString('already terminated', strtolower(implode(' ', $dup['msgArr'])));

        // 4. Pending business cannot be terminated
        $dbPending = $this->createMock(ConnectionInterface::class);
        $dbPending->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } elseif (str_contains($sql, 'FROM BUSINESS_PROFILES bp')) {
                $cmd->method('queryOne')->willReturn([
                    'id' => 11,
                    'tenant_id' => 23,
                    'approval_status' => 'PENDING',
                    'tenant_status' => 'PENDING',
                ]);
            }
            return $cmd;
        });

        $pendingRes = $this->makeAdminServices($dbPending)->manageAdmin([
            'actionType' => 'terminateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 11,
                'reason' => 'Not approved yet',
            ],
        ]);
        self::assertSame('FAILED', $pendingRes['status']);
        self::assertStringContainsString('approved, active businesses', strtolower(implode(' ', $pendingRes['msgArr'])));
    }

    public function testTerminateAndReactivateBusinessPreserveDataAndRecordAuditLogs(): void
    {
        $executedSqls = [];
        $tx = $this->createMock(TransactionInterface::class);
        $tx->expects(self::exactly(2))->method('commit');

        $currentTenantStatus = 'ACTIVE';
        $db = $this->createMock(ConnectionInterface::class);
        $db->method('beginTransaction')->willReturn($tx);
        $db->method('getLastInsertID')->willReturn('101');
        $db->method('createCommand')->willReturnCallback(function (string $sql) use (&$executedSqls, &$currentTenantStatus) {
            $executedSqls[] = $sql;
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } elseif (str_contains($sql, 'FROM BUSINESS_PROFILES bp')) {
                $cmd->method('queryOne')->willReturn([
                    'id' => 10,
                    'tenant_id' => 22,
                    'approval_status' => 'APPROVED',
                    'tenant_status' => $currentTenantStatus,
                ]);
            } elseif (str_contains($sql, 'UPDATE TENANTS') || str_contains($sql, 'INSERT INTO AUDIT_LOGS')) {
                $cmd->method('execute')->willReturn(1);
            }
            return $cmd;
        });

        $svc = $this->makeAdminServices($db);

        // Terminate
        $term = $svc->manageAdmin([
            'actionType' => 'terminateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
                'reason' => 'Repeated terms violation',
            ],
        ]);
        self::assertSame('SUCCESS', $term['status']);
        self::assertSame('TERMINATED', $term['data']['tenant_status']);

        // Ensure no soft-delete (status = 'Z') and no TENANT_SUBSCRIPTIONS mutation occurred
        foreach ($executedSqls as $sql) {
            self::assertStringNotContainsString("status = 'Z'", $sql);
            self::assertStringNotContainsString('TENANT_SUBSCRIPTIONS', $sql);
        }
        self::assertTrue(
            count(array_filter($executedSqls, static fn (string $s): bool => str_contains($s, 'INSERT INTO AUDIT_LOGS'))) === 1,
            'Expected AUDIT_LOGS insert on termination.',
        );

        // Reactivate
        $currentTenantStatus = 'TERMINATED';
        $react = $svc->manageAdmin([
            'actionType' => 'reactivateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
                'reason' => 'Compliance issues resolved',
            ],
        ]);
        self::assertSame('SUCCESS', $react['status']);
        self::assertSame('ACTIVE', $react['data']['tenant_status']);
        self::assertTrue(
            count(array_filter($executedSqls, static fn (string $s): bool => str_contains($s, 'INSERT INTO AUDIT_LOGS'))) === 2,
            'Expected AUDIT_LOGS insert on reactivation.',
        );
    }

    public function testReactivateBusinessRejectsAlreadyActiveOrRejectedBusinesses(): void
    {
        $dbActive = $this->createMock(ConnectionInterface::class);
        $dbActive->method('createCommand')->willReturnCallback(function (string $sql) {
            $cmd = $this->createMock(CommandInterface::class);
            if (str_contains($sql, 'PERMISSIONS')) {
                $cmd->method('queryOne')->willReturn(['id' => 1]);
            } elseif (str_contains($sql, 'FROM BUSINESS_PROFILES bp')) {
                $cmd->method('queryOne')->willReturn([
                    'id' => 10,
                    'tenant_id' => 22,
                    'approval_status' => 'APPROVED',
                    'tenant_status' => 'ACTIVE',
                ]);
            }
            return $cmd;
        });

        $res = $this->makeAdminServices($dbActive)->manageAdmin([
            'actionType' => 'reactivateBusiness',
            'actionData' => [
                '_accessToken' => 'valid-token',
                'business_id' => 10,
            ],
        ]);
        self::assertSame('FAILED', $res['status']);
        self::assertStringContainsString('already active', strtolower(implode(' ', $res['msgArr'])));
    }
}
