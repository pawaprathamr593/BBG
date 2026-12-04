<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\NotificationDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\INotificationServices;
use App\Utils\WebPushClient;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class NotificationServices implements INotificationServices
{
    public function __construct(
        private ConnectionInterface $db,
        private NotificationDao $dao,
        private IAuthServices $authServices,
        private WebPushClient $webPush,
        private LoggerInterface $logger,
    ) {}

    public function getNotifications(array $notificationParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = (string) ($notificationParam['actionType'] ?? '');
        $actionData = is_array($notificationParam['actionData'] ?? null) ? $notificationParam['actionData'] : [];
        try {
            $resArr = match ($actionType) {
                'getVapidPublicKey' => $this->getVapidPublicKey($actionData),
                'listDevices' => $this->listDevices($actionData),
                'listPreferences' => $this->listPreferences($actionData),
                'listNotifications' => $this->listNotifications($actionData),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported notification read action.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('NotificationServices::getNotifications failed.', ['exception' => $exception]);
            $resArr = ['status' => 'EXCEPTION', 'msgArr' => ['Notification read failed unexpectedly.'], 'data' => []];
        }
        return $resArr;
    }

    public function manageNotifications(array $notificationParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = (string) ($notificationParam['actionType'] ?? '');
        $actionData = is_array($notificationParam['actionData'] ?? null) ? $notificationParam['actionData'] : [];
        try {
            $resArr = match ($actionType) {
                'registerDevice' => $this->registerDevice($actionData),
                'revokeDevice' => $this->revokeDevice($actionData),
                'savePreference' => $this->savePreference($actionData),
                'markNotificationRead' => $this->markRead($actionData),
                'markAllNotificationsRead' => $this->markAllRead($actionData),
                'dispatchToUser' => $this->dispatchToUser($actionData),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported notification write action.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('NotificationServices::manageNotifications failed.', ['exception' => $exception]);
            $resArr = ['status' => 'EXCEPTION', 'msgArr' => ['Notification action failed unexpectedly.'], 'data' => []];
        }
        return $resArr;
    }

    /**
     * Central server-side event notification dispatcher.
     * Persists in-app notifications and delivers Web Push to subscribed devices without failing caller transactions.
     */
    public function dispatchEvent(array $event): void
    {
        try {
            $type = strtoupper($this->requiredText($event['notification_type'] ?? '', 50) ?? '');
            $title = $this->requiredText($event['title'] ?? '', 180);
            $message = $this->requiredText($event['message'] ?? '', 1000);
            if ($type === '' || $title === null || $message === null) {
                return;
            }

            $tenantId = $this->positiveInt($event['tenant_id'] ?? null);
            $actorUserId = $this->positiveInt($event['actor_user_id'] ?? null);
            $excludeUserId = $this->positiveInt($event['exclude_user_id'] ?? null);
            $refType = $this->nullableText($event['reference_type'] ?? null, 30);
            $refId = $this->positiveInt($event['reference_id'] ?? null);
            $route = $this->nullableText($event['route'] ?? null, 250) ?? $this->defaultRouteForEvent($type, $refType, $refId);
            $mandatorySecurity = (bool) ($event['mandatory_security'] ?? ($type === 'ACCOUNT_SECURITY'));

            $recipients = [];
            foreach (($event['user_ids'] ?? []) as $uid) {
                $id = $this->positiveInt($uid);
                if ($id !== null) {
                    $recipients[$id] = true;
                }
            }
            if (!empty($event['tenant_permission']) && $tenantId !== null) {
                foreach ($this->dao->resolveTenantRecipientsByPermission($this->db, $tenantId, (string) $event['tenant_permission']) as $uid) {
                    $recipients[$uid] = true;
                }
            }
            if (!empty($event['platform_permission'])) {
                foreach ($this->dao->resolvePlatformRecipientsByPermission($this->db, (string) $event['platform_permission']) as $uid) {
                    $recipients[$uid] = true;
                }
            }
            if (!empty($event['tenant_owners']) && $tenantId !== null) {
                foreach ($this->dao->getTenantOwnerUserIds($this->db, $tenantId) as $uid) {
                    $recipients[$uid] = true;
                }
            }

            if ($excludeUserId !== null) {
                unset($recipients[$excludeUserId]);
            }

            foreach (array_keys($recipients) as $targetUserId) {
                if ($this->dao->hasRecentDuplicateNotification($this->db, $targetUserId, $type, $refType, $refId, 3)) {
                    continue;
                }
                $this->deliverToSingleUser(
                    $targetUserId,
                    $actorUserId ?? $targetUserId,
                    $tenantId,
                    $type,
                    $title,
                    $message,
                    $refType,
                    $refId,
                    $route,
                    $mandatorySecurity,
                );
            }
        } catch (Throwable $exception) {
            $this->logger->warning('NotificationServices::dispatchEvent failed softly.', [
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function getVapidPublicKey(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'configured' => $this->webPush->isConfigured(),
                'public_key' => $this->webPush->getPublicKey(),
                'subject_configured' => $this->webPush->getSubject() !== null,
            ],
        ];
    }

    private function registerDevice(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $userId = (int) $principal['data']['user_id'];
        $deviceKey = $this->requiredText($actionData['device_key'] ?? '', 120);
        $pushToken = $this->requiredText($actionData['push_token'] ?? '', 1024);
        if ($deviceKey === null || $pushToken === null) {
            return ['status' => 'FAILED', 'msgArr' => ['device_key and push_token are required.'], 'data' => []];
        }

        $validatedSub = $this->webPush->validateSubscriptionJson($pushToken);
        if ($validatedSub === null) {
            return ['status' => 'FAILED', 'msgArr' => ['A valid HTTPS Web Push subscription payload with P-256 keys is required.'], 'data' => []];
        }
        $canonicalPushToken = (string) json_encode([
            'endpoint' => $validatedSub['endpoint'],
            'keys' => [
                'p256dh' => $validatedSub['p256dh'],
                'auth' => $validatedSub['auth'],
            ],
        ], JSON_UNESCAPED_SLASHES);

        $deviceName = $this->nullableText($actionData['device_name'] ?? null, 150);
        $deviceType = strtolower($this->nullableText($actionData['device_type'] ?? 'web', 30) ?? 'web');
        $platform = strtolower($this->nullableText($actionData['platform'] ?? 'web', 30) ?? 'web');
        if (!in_array($platform, ['web', 'android', 'ios'], true)) {
            $platform = 'web';
        }

        // Shared-browser protection: revoke active subscriptions on this device for any other account.
        $this->dao->revokeOtherUsersForDevice($this->db, $userId, $deviceKey, $canonicalPushToken);

        return $this->dao->upsertDevice($this->db, $userId, $deviceKey, $deviceName, $deviceType, $platform, $canonicalPushToken);
    }

    private function revokeDevice(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $deviceKey = $this->requiredText($actionData['device_key'] ?? '', 120);
        if ($deviceKey === null) {
            return ['status' => 'FAILED', 'msgArr' => ['device_key is required.'], 'data' => []];
        }
        return $this->dao->revokeDevice($this->db, (int) $principal['data']['user_id'], $deviceKey);
    }

    private function listDevices(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $rows = $this->dao->listUserDevices($this->db, (int) $principal['data']['user_id']);
        if ($rows['status'] !== 'SUCCESS') {
            return $rows;
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['items' => $rows['data']]];
    }

    private function listPreferences(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $rows = $this->dao->listPreferences($this->db, (int) $principal['data']['user_id']);
        if ($rows['status'] !== 'SUCCESS') {
            return $rows;
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['items' => $rows['data']]];
    }

    private function savePreference(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $type = strtoupper($this->requiredText($actionData['notification_type'] ?? '', 50) ?? '');
        $channel = strtoupper($this->requiredText($actionData['channel'] ?? 'PUSH', 20) ?? 'PUSH');
        if ($type === '') {
            return ['status' => 'FAILED', 'msgArr' => ['notification_type is required.'], 'data' => []];
        }
        $isEnabled = (bool) ($actionData['is_enabled'] ?? true);
        if ($type === 'ACCOUNT_SECURITY' && !$isEnabled) {
            return ['status' => 'FAILED', 'msgArr' => ['Mandatory security notifications cannot be disabled.'], 'data' => []];
        }
        if (!in_array($channel, ['PUSH', 'IN_APP'], true)) {
            return ['status' => 'FAILED', 'msgArr' => ['Unsupported notification channel.'], 'data' => []];
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        return $this->dao->upsertPreference($this->db, (int) $principal['data']['user_id'], $tenantId, $type, $channel, $isEnabled);
    }

    private function listNotifications(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $userId = (int) $principal['data']['user_id'];
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(50, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->listUserNotifications($this->db, $userId, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $rows;
        }
        $unreadCount = $this->dao->getUnreadCount($this->db, $userId);
        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'items' => $rows['data'],
                'unread_count' => $unreadCount,
            ],
        ];
    }

    private function markRead(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $id = $this->positiveInt($actionData['notification_id'] ?? null);
        if ($id === null) {
            return ['status' => 'FAILED', 'msgArr' => ['notification_id is required.'], 'data' => []];
        }
        return $this->dao->markNotificationRead($this->db, (int) $principal['data']['user_id'], $id);
    }

    private function markAllRead(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        return $this->dao->markAllNotificationsRead($this->db, (int) $principal['data']['user_id']);
    }

    private function dispatchToUser(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $principal;
        }
        $actorUserId = (int) $principal['data']['user_id'];
        $targetUserId = $this->positiveInt($actionData['target_user_id'] ?? null) ?? $actorUserId;
        if ($targetUserId !== $actorUserId) {
            return ['status' => 'FAILED', 'msgArr' => ['Cross-user notification dispatch is not permitted from this endpoint.'], 'data' => []];
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        $type = strtoupper($this->requiredText($actionData['notification_type'] ?? 'GENERAL', 50) ?? 'GENERAL');
        $title = $this->requiredText($actionData['title'] ?? '', 180);
        $message = $this->requiredText($actionData['message'] ?? '', 1000);
        if ($title === null || $message === null) {
            return ['status' => 'FAILED', 'msgArr' => ['title and message are required.'], 'data' => []];
        }
        $refType = $this->nullableText($actionData['reference_type'] ?? null, 30);
        $refId = $this->positiveInt($actionData['reference_id'] ?? null);
        $route = $this->defaultRouteForEvent($type, $refType, $refId);

        $result = $this->deliverToSingleUser(
            $targetUserId,
            $actorUserId,
            $tenantId,
            $type,
            $title,
            $message,
            $refType,
            $refId,
            $route,
            $type === 'ACCOUNT_SECURITY',
        );

        if ($result['notification_id'] === null) {
            return ['status' => 'FAILED', 'msgArr' => ['Unable to persist notification.'], 'data' => []];
        }

        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => $result,
        ];
    }

    /**
     * @return array{notification_id: ?int, device_attempts: int, sent_count: int, push_allowed: bool}
     */
    private function deliverToSingleUser(
        int $targetUserId,
        int $actorUserId,
        ?int $tenantId,
        string $type,
        string $title,
        string $message,
        ?string $refType,
        ?int $refId,
        string $route,
        bool $mandatorySecurity,
    ): array {
        $inAppPref = $this->dao->isNotificationEnabled($this->db, $targetUserId, $type, 'IN_APP');
        $inAppAllowed = $mandatorySecurity || $inAppPref['status'] !== 'SUCCESS' || $inAppPref['data'] === [] || (bool) ($inAppPref['data']['is_enabled'] ?? true);

        $pushPref = $this->dao->isNotificationEnabled($this->db, $targetUserId, $type, 'PUSH');
        $pushAllowed = $mandatorySecurity || $pushPref['status'] !== 'SUCCESS' || $pushPref['data'] === [] || (bool) ($pushPref['data']['is_enabled'] ?? true);

        $notificationId = null;
        if ($inAppAllowed) {
            $notif = $this->dao->insertNotification($this->db, $targetUserId, $tenantId, $type, $title, $message, $refType, $refId, $actorUserId);
            if ($notif['status'] === 'SUCCESS') {
                $notificationId = (int) ($notif['data']['id'] ?? 0);
            }
        }

        if ($notificationId === null || $notificationId <= 0) {
            return [
                'notification_id' => null,
                'device_attempts' => 0,
                'sent_count' => 0,
                'push_allowed' => $pushAllowed,
            ];
        }

        $attempts = 0;
        $sentCount = 0;

        if ($pushAllowed) {
            $devices = $this->dao->getActiveDevicesWithTokens($this->db, $targetUserId);
            if ($devices['status'] === 'SUCCESS') {
                $pushPayload = (string) json_encode([
                    'title' => $title,
                    'body' => mb_substr($message, 0, 180),
                    'notification_id' => $notificationId,
                    'notification_type' => $type,
                    'reference_type' => $refType,
                    'reference_id' => $refId,
                    'tenant_id' => $tenantId,
                    'route' => $route,
                ], JSON_UNESCAPED_SLASHES);

                foreach ($devices['data'] as $device) {
                    $deviceId = (int) $device['id'];
                    $rawToken = trim((string) ($device['push_token'] ?? ''));
                    $subscription = $this->webPush->validateSubscriptionJson($rawToken);
                    if ($subscription === null) {
                        $this->dao->markDeviceInvalid($this->db, $deviceId, $actorUserId);
                        $this->dao->insertDeliveryAttempt($this->db, $notificationId, $deviceId, 'PUSH', 'INVALID_TOKEN', 'INVALID_SUBSCRIPTION', $actorUserId);
                        continue;
                    }

                    if (!$this->webPush->isConfigured()) {
                        $this->dao->insertDeliveryAttempt($this->db, $notificationId, $deviceId, 'PUSH', 'PENDING', 'VAPID_NOT_CONFIGURED', $actorUserId);
                        $attempts++;
                        continue;
                    }

                    $dispatch = $this->webPush->sendNotification($subscription, $pushPayload);
                    $attempts++;
                    if ($dispatch['ok']) {
                        $sentCount++;
                        $this->dao->insertDeliveryAttempt($this->db, $notificationId, $deviceId, 'PUSH', 'SENT', null, $actorUserId);
                    } elseif ($dispatch['expired']) {
                        $this->dao->markDeviceInvalid($this->db, $deviceId, $actorUserId);
                        $this->dao->insertDeliveryAttempt($this->db, $notificationId, $deviceId, 'PUSH', 'INVALID_TOKEN', $dispatch['error_code'], $actorUserId);
                    } else {
                        $this->dao->insertDeliveryAttempt($this->db, $notificationId, $deviceId, 'PUSH', 'FAILED', $dispatch['error_code'], $actorUserId);
                    }
                }
            }
        }

        return [
            'notification_id' => $notificationId,
            'device_attempts' => $attempts,
            'sent_count' => $sentCount,
            'push_allowed' => $pushAllowed,
        ];
    }

    private function defaultRouteForEvent(string $type, ?string $refType, ?int $refId): string
    {
        return match ($type) {
            'ENQUIRY_RECEIVED', 'ENQUIRY_MESSAGE', 'ENQUIRY_STATUS' => '/dashboard/enquiries',
            'ORDER_CREATED', 'ORDER_STATUS' => '/dashboard/orders',
            'BUSINESS_SUBMITTED', 'SUBSCRIPTION_SUBMITTED' => '/dashboard/admin',
            'BUSINESS_APPROVED', 'BUSINESS_REJECTED', 'SUBSCRIPTION_APPROVED', 'SUBSCRIPTION_REJECTED' => '/dashboard/businesses',
            'TEAM_INVITATION', 'TEAM_MEMBERSHIP' => '/dashboard/members',
            default => $refType === 'ENQUIRY' && $refId ? '/dashboard/enquiries' : '/dashboard',
        };
    }

    private function principal(array $actionData): array
    {
        $resArr = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($resArr['status'] !== 'SUCCESS') {
            $resArr['msgArr'][] = 'Authentication is required for notification operations.';
        }
        return $resArr;
    }

    private function positiveInt(mixed $value): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return $number !== false && $number > 0 ? (int) $number : null;
    }

    private function requiredText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed !== '' && strlen($trimmed) <= $maxLength ? $trimmed : null;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed !== '' ? substr($trimmed, 0, $maxLength) : null;
    }
}
