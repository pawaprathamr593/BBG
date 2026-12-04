<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class NotificationDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function upsertDevice(
        ConnectionInterface $db,
        int $userId,
        string $deviceKey,
        ?string $deviceName,
        string $deviceType,
        string $platform,
        string $pushToken,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $existing = $db->createCommand(
                "SELECT id FROM USER_DEVICES WHERE user_id = :user_id AND device_key = :device_key LIMIT 1",
                [':user_id' => $userId, ':device_key' => $deviceKey],
            )->queryOne();

            if (is_array($existing) && !empty($existing['id'])) {
                $deviceId = (int) $existing['id'];
                $db->createCommand(
                    "UPDATE USER_DEVICES
                     SET device_name = :device_name,
                         device_type = :device_type,
                         platform = :platform,
                         push_token = :push_token,
                         token_status = 'ACTIVE',
                         last_active_on = CURRENT_TIMESTAMP,
                         revoked_on = NULL,
                         status = 'A',
                         updated_by = :updated_by
                     WHERE id = :id AND user_id = :user_id",
                    [
                        ':device_name' => $deviceName,
                        ':device_type' => $deviceType,
                        ':platform' => $platform,
                        ':push_token' => $pushToken,
                        ':updated_by' => $userId,
                        ':id' => $deviceId,
                        ':user_id' => $userId,
                    ],
                )->execute();
            } else {
                $db->createCommand(
                    "INSERT INTO USER_DEVICES
                     (user_id, device_key, device_name, device_type, platform, push_token, token_status, last_active_on, status, created_by, updated_by)
                     VALUES (:user_id, :device_key, :device_name, :device_type, :platform, :push_token, 'ACTIVE', CURRENT_TIMESTAMP, 'A', :created_by, :updated_by)",
                    [
                        ':user_id' => $userId,
                        ':device_key' => $deviceKey,
                        ':device_name' => $deviceName,
                        ':device_type' => $deviceType,
                        ':platform' => $platform,
                        ':push_token' => $pushToken,
                        ':created_by' => $userId,
                        ':updated_by' => $userId,
                    ],
                )->execute();
                $deviceId = (int) $db->getLastInsertId();
            }

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $deviceId, 'token_status' => 'ACTIVE'];
        } catch (Throwable $exception) {
            return $this->error('upsertDevice', $exception);
        }
        return $resArr;
    }

    public function revokeDevice(ConnectionInterface $db, int $userId, string $deviceKey): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE USER_DEVICES
                 SET token_status = 'REVOKED',
                     revoked_on = CURRENT_TIMESTAMP,
                     updated_by = :updated_by
                 WHERE user_id = :user_id AND device_key = :device_key AND status = 'A'",
                [
                    ':updated_by' => $userId,
                    ':user_id' => $userId,
                    ':device_key' => $deviceKey,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['revoked' => $affected > 0];
        } catch (Throwable $exception) {
            return $this->error('revokeDevice', $exception);
        }
        return $resArr;
    }

    public function listUserDevices(ConnectionInterface $db, int $userId): array
    {
        return $this->many(
            $db,
            "SELECT id, device_key, device_name, device_type, platform, token_status, last_active_on, revoked_on, created_on
             FROM USER_DEVICES
             WHERE user_id = :user_id AND status = 'A'
             ORDER BY last_active_on DESC, id DESC",
            [':user_id' => $userId],
            'listUserDevices',
        );
    }

    public function getActiveDevicesWithTokens(ConnectionInterface $db, int $userId): array
    {
        return $this->many(
            $db,
            "SELECT id, device_key, platform, push_token
             FROM USER_DEVICES
             WHERE user_id = :user_id AND token_status = 'ACTIVE' AND status = 'A'
             ORDER BY last_active_on DESC",
            [':user_id' => $userId],
            'getActiveDevicesWithTokens',
        );
    }

    public function markDeviceInvalid(ConnectionInterface $db, int $deviceId, int $actorUserId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "UPDATE USER_DEVICES
                 SET token_status = 'INVALID', updated_by = :updated_by
                 WHERE id = :id AND status = 'A'",
                [':updated_by' => $actorUserId, ':id' => $deviceId],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['marked_invalid' => true];
        } catch (Throwable $exception) {
            return $this->error('markDeviceInvalid', $exception);
        }
        return $resArr;
    }

    public function isNotificationEnabled(
        ConnectionInterface $db,
        int $userId,
        string $notificationType,
        string $channel,
    ): array {
        return $this->one(
            $db,
            "SELECT is_enabled
             FROM NOTIFICATION_PREFERENCES
             WHERE user_id = :user_id AND notification_type = :notification_type
               AND channel = :channel AND status = 'A'
             ORDER BY id DESC LIMIT 1",
            [
                ':user_id' => $userId,
                ':notification_type' => $notificationType,
                ':channel' => $channel,
            ],
            'isNotificationEnabled',
        );
    }

    public function listPreferences(ConnectionInterface $db, int $userId): array
    {
        return $this->many(
            $db,
            "SELECT id, tenant_id, notification_type, channel, is_enabled, updated_on
             FROM NOTIFICATION_PREFERENCES
             WHERE user_id = :user_id AND status = 'A'
             ORDER BY notification_type ASC, channel ASC",
            [':user_id' => $userId],
            'listPreferences',
        );
    }

    public function upsertPreference(
        ConnectionInterface $db,
        int $userId,
        ?int $tenantId,
        string $notificationType,
        string $channel,
        bool $isEnabled,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $existing = $db->createCommand(
                "SELECT id FROM NOTIFICATION_PREFERENCES
                 WHERE user_id = :user_id AND notification_type = :notification_type
                   AND channel = :channel AND ((tenant_id IS NULL AND :tenant_id IS NULL) OR tenant_id = :tenant_id)
                   AND status = 'A'
                 LIMIT 1",
                [
                    ':user_id' => $userId,
                    ':notification_type' => $notificationType,
                    ':channel' => $channel,
                    ':tenant_id' => $tenantId,
                ],
            )->queryOne();

            if (is_array($existing) && !empty($existing['id'])) {
                $db->createCommand(
                    "UPDATE NOTIFICATION_PREFERENCES
                     SET is_enabled = :is_enabled, updated_by = :updated_by
                     WHERE id = :id",
                    [
                        ':is_enabled' => $isEnabled ? 1 : 0,
                        ':updated_by' => $userId,
                        ':id' => (int) $existing['id'],
                    ],
                )->execute();
                $id = (int) $existing['id'];
            } else {
                $db->createCommand(
                    "INSERT INTO NOTIFICATION_PREFERENCES
                     (user_id, tenant_id, notification_type, channel, is_enabled, status, created_by, updated_by)
                     VALUES (:user_id, :tenant_id, :notification_type, :channel, :is_enabled, 'A', :created_by, :updated_by)",
                    [
                        ':user_id' => $userId,
                        ':tenant_id' => $tenantId,
                        ':notification_type' => $notificationType,
                        ':channel' => $channel,
                        ':is_enabled' => $isEnabled ? 1 : 0,
                        ':created_by' => $userId,
                        ':updated_by' => $userId,
                    ],
                )->execute();
                $id = (int) $db->getLastInsertId();
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id, 'is_enabled' => $isEnabled];
        } catch (Throwable $exception) {
            return $this->error('upsertPreference', $exception);
        }
        return $resArr;
    }

    public function insertNotification(
        ConnectionInterface $db,
        int $userId,
        ?int $tenantId,
        string $notificationType,
        string $title,
        string $message,
        ?string $referenceType,
        ?int $referenceId,
        int $actorUserId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO NOTIFICATIONS
                 (user_id, tenant_id, notification_type, title, message, reference_type, reference_id, sent_on, status, created_by, updated_by)
                 VALUES (:user_id, :tenant_id, :notification_type, :title, :message, :reference_type, :reference_id, CURRENT_TIMESTAMP, 'A', :created_by, :updated_by)",
                [
                    ':user_id' => $userId,
                    ':tenant_id' => $tenantId,
                    ':notification_type' => $notificationType,
                    ':title' => $title,
                    ':message' => $message,
                    ':reference_type' => $referenceType,
                    ':reference_id' => $referenceId,
                    ':created_by' => $actorUserId,
                    ':updated_by' => $actorUserId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertNotification', $exception);
        }
        return $resArr;
    }

    public function insertDeliveryAttempt(
        ConnectionInterface $db,
        int $notificationId,
        int $deviceId,
        string $channel,
        string $deliveryStatus,
        ?string $errorCode,
        int $actorUserId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $deliveredOnSql = $deliveryStatus === 'SENT' ? 'CURRENT_TIMESTAMP' : 'NULL';
            $db->createCommand(
                "INSERT INTO NOTIFICATION_DELIVERIES
                 (notification_id, device_id, channel, delivery_status, attempt_count, last_attempt_on, delivered_on, error_code, status, created_by, updated_by)
                 VALUES (:notification_id, :device_id, :channel, :delivery_status, 1, CURRENT_TIMESTAMP, {$deliveredOnSql}, :error_code, 'A', :created_by, :updated_by)
                 ON DUPLICATE KEY UPDATE
                   delivery_status = VALUES(delivery_status),
                   attempt_count = attempt_count + 1,
                   last_attempt_on = CURRENT_TIMESTAMP,
                   delivered_on = COALESCE(delivered_on, VALUES(delivered_on)),
                   error_code = VALUES(error_code),
                   updated_by = VALUES(updated_by)",
                [
                    ':notification_id' => $notificationId,
                    ':device_id' => $deviceId,
                    ':channel' => $channel,
                    ':delivery_status' => $deliveryStatus,
                    ':error_code' => $errorCode,
                    ':created_by' => $actorUserId,
                    ':updated_by' => $actorUserId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['recorded' => true];
        } catch (Throwable $exception) {
            return $this->error('insertDeliveryAttempt', $exception);
        }
        return $resArr;
    }

    public function listUserNotifications(ConnectionInterface $db, int $userId, int $limit, int $offset): array
    {
        return $this->many(
            $db,
            "SELECT id, tenant_id, notification_type, title, message, reference_type, reference_id, read_on, sent_on, created_on
             FROM NOTIFICATIONS
             WHERE user_id = :user_id AND status = 'A'
             ORDER BY id DESC
             LIMIT :limit OFFSET :offset",
            [':user_id' => $userId, ':limit' => $limit, ':offset' => $offset],
            'listUserNotifications',
        );
    }

    public function markNotificationRead(ConnectionInterface $db, int $userId, int $notificationId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE NOTIFICATIONS
                 SET read_on = COALESCE(read_on, CURRENT_TIMESTAMP), updated_by = :updated_by
                 WHERE id = :id AND user_id = :user_id AND status = 'A'",
                [':updated_by' => $userId, ':id' => $notificationId, ':user_id' => $userId],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['updated' => $affected > 0];
        } catch (Throwable $exception) {
            return $this->error('markNotificationRead', $exception);
        }
        return $resArr;
    }

    public function markAllNotificationsRead(ConnectionInterface $db, int $userId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE NOTIFICATIONS
                 SET read_on = CURRENT_TIMESTAMP, updated_by = :updated_by
                 WHERE user_id = :user_id AND read_on IS NULL AND status = 'A'",
                [':updated_by' => $userId, ':user_id' => $userId],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['updated_count' => (int) $affected];
        } catch (Throwable $exception) {
            return $this->error('markAllNotificationsRead', $exception);
        }
        return $resArr;
    }

    public function getUnreadCount(ConnectionInterface $db, int $userId): int
    {
        $res = $this->one(
            $db,
            "SELECT COUNT(*) AS cnt FROM NOTIFICATIONS WHERE user_id = :user_id AND read_on IS NULL AND status = 'A'",
            [':user_id' => $userId],
            'getUnreadCount',
        );
        return (int) ($res['data']['cnt'] ?? 0);
    }

    public function revokeOtherUsersForDevice(
        ConnectionInterface $db,
        int $userId,
        string $deviceKey,
        string $pushToken,
    ): void {
        try {
            $db->createCommand(
                "UPDATE USER_DEVICES
                 SET token_status = 'REVOKED',
                     revoked_on = CURRENT_TIMESTAMP,
                     updated_by = :updated_by
                 WHERE user_id <> :user_id
                   AND token_status = 'ACTIVE'
                   AND status = 'A'
                   AND (device_key = :device_key OR push_token = :push_token)",
                [
                    ':updated_by' => $userId,
                    ':user_id' => $userId,
                    ':device_key' => $deviceKey,
                    ':push_token' => $pushToken,
                ],
            )->execute();
        } catch (Throwable $exception) {
            $this->logger->warning('NotificationDao::revokeOtherUsersForDevice failed.', [
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Resolve active tenant user IDs who hold a specific effective RBAC permission.
     *
     * @return int[]
     */
    public function resolveTenantRecipientsByPermission(
        ConnectionInterface $db,
        int $tenantId,
        string $permissionCode,
    ): array {
        $res = $this->many(
            $db,
            "SELECT DISTINCT u.id
             FROM USERS u
             INNER JOIN TENANT_MEMBERSHIPS tm
               ON tm.user_id = u.id
              AND tm.tenant_id = :tenant_id
              AND tm.membership_status = 'ACTIVE'
              AND tm.status = 'A'
             INNER JOIN USER_ROLE_ASSIGNMENTS ura
               ON ura.user_id = u.id
              AND ura.tenant_id = :tenant_id
              AND ura.assignment_status = 'ACTIVE'
              AND ura.status = 'A'
             INNER JOIN ROLES r
               ON r.id = ura.role_id AND r.status = 'A'
             INNER JOIN ROLE_PERMISSIONS rp
               ON rp.role_id = r.id AND rp.status = 'A'
             INNER JOIN PERMISSIONS p
               ON p.id = rp.permission_id
              AND p.permission_code = :permission_code
              AND p.status = 'A'
             WHERE u.user_status = 'ACTIVE' AND u.status = 'A'",
            [':tenant_id' => $tenantId, ':permission_code' => $permissionCode],
            'resolveTenantRecipientsByPermission',
        );
        if ($res['status'] !== 'SUCCESS') {
            return [];
        }
        return array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $res['data'])));
    }

    /**
     * Resolve active platform user IDs who hold a specific platform-scoped RBAC permission.
     *
     * @return int[]
     */
    public function resolvePlatformRecipientsByPermission(
        ConnectionInterface $db,
        string $permissionCode,
    ): array {
        $res = $this->many(
            $db,
            "SELECT DISTINCT u.id
             FROM USERS u
             INNER JOIN USER_ROLE_ASSIGNMENTS ura
               ON ura.user_id = u.id
              AND ura.tenant_id IS NULL
              AND ura.assignment_status = 'ACTIVE'
              AND ura.status = 'A'
             INNER JOIN ROLES r
               ON r.id = ura.role_id AND r.status = 'A'
             INNER JOIN ROLE_PERMISSIONS rp
               ON rp.role_id = r.id AND rp.status = 'A'
             INNER JOIN PERMISSIONS p
               ON p.id = rp.permission_id
              AND p.permission_code = :permission_code
              AND p.status = 'A'
             WHERE u.user_status = 'ACTIVE' AND u.status = 'A'",
            [':permission_code' => $permissionCode],
            'resolvePlatformRecipientsByPermission',
        );
        if ($res['status'] !== 'SUCCESS') {
            return [];
        }
        return array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $res['data'])));
    }

    /**
     * Resolve active tenant owners / primary business applicants for a tenant.
     *
     * @return int[]
     */
    public function getTenantOwnerUserIds(ConnectionInterface $db, int $tenantId): array
    {
        $res = $this->many(
            $db,
            "SELECT DISTINCT u.id
             FROM USERS u
             INNER JOIN TENANT_MEMBERSHIPS tm
               ON tm.user_id = u.id AND tm.tenant_id = :tenant_id AND tm.membership_status = 'ACTIVE' AND tm.status = 'A'
             INNER JOIN USER_ROLE_ASSIGNMENTS ura
               ON ura.user_id = u.id AND ura.tenant_id = :tenant_id AND ura.assignment_status = 'ACTIVE' AND ura.status = 'A'
             INNER JOIN ROLES r
               ON r.id = ura.role_id AND r.role_code = 'TENANT_OWNER' AND r.status = 'A'
             WHERE u.user_status = 'ACTIVE' AND u.status = 'A'",
            [':tenant_id' => $tenantId],
            'getTenantOwnerUserIds',
        );
        $ids = $res['status'] === 'SUCCESS'
            ? array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $res['data'])
            : [];
        if ($ids !== []) {
            return array_values(array_unique(array_filter($ids)));
        }
        $fallback = $this->one(
            $db,
            "SELECT created_by AS id FROM BUSINESS_PROFILES WHERE tenant_id = :tenant_id AND status = 'A' LIMIT 1",
            [':tenant_id' => $tenantId],
            'getTenantOwnerFallback',
        );
        $fbId = (int) ($fallback['data']['id'] ?? 0);
        return $fbId > 0 ? [$fbId] : [];
    }

    public function hasRecentDuplicateNotification(
        ConnectionInterface $db,
        int $userId,
        string $type,
        ?string $refType,
        ?int $refId,
        int $minutes = 5,
    ): bool {
        $refTypeSql = $refType !== null ? 'reference_type = :ref_type' : 'reference_type IS NULL';
        $refIdSql = $refId !== null ? 'reference_id = :ref_id' : 'reference_id IS NULL';
        $params = [':user_id' => $userId, ':type' => $type, ':minutes' => $minutes];
        if ($refType !== null) {
            $params[':ref_type'] = $refType;
        }
        if ($refId !== null) {
            $params[':ref_id'] = $refId;
        }
        $res = $this->one(
            $db,
            "SELECT id FROM NOTIFICATIONS
             WHERE user_id = :user_id
               AND notification_type = :type
               AND {$refTypeSql}
               AND {$refIdSql}
               AND status = 'A'
               AND created_on >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL :minutes MINUTE)
             LIMIT 1",
            $params,
            'hasRecentDuplicateNotification',
        );
        return $res['status'] === 'SUCCESS' && $res['data'] !== [];
    }

    private function one(ConnectionInterface $db, string $sql, array $params, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $row = $db->createCommand($sql, $params)->queryOne();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = is_array($row) ? $row : [];
        } catch (Throwable $exception) {
            return $this->error($operation, $exception);
        }
        return $resArr;
    }

    private function many(ConnectionInterface $db, string $sql, array $params, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $rows = $db->createCommand($sql, $params)->queryAll();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = is_array($rows) ? $rows : [];
        } catch (Throwable $exception) {
            return $this->error($operation, $exception);
        }
        return $resArr;
    }

    private function error(string $operation, Throwable $exception): array
    {
        $this->logger->error('NotificationDao::' . $operation . ' failed.', ['exception' => $exception]);
        return ['status' => 'EXCEPTION', 'msgArr' => ['Notification persistence operation failed.'], 'data' => []];
    }
}
