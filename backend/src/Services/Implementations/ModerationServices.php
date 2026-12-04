<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\AdminDao;
use App\Dao\ModerationDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\IModerationServices;
use App\Services\Interfaces\INotificationServices;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class ModerationServices implements IModerationServices
{
    public const CONTENT_TYPES = ['BUSINESS', 'PRODUCT', 'POST', 'REVIEW', 'COMMENT'];

    public const REPORT_REASONS = [
        ['code' => 'SPAM', 'label' => 'Spam or unsolicited promotion'],
        ['code' => 'FRAUD_OR_SCAM', 'label' => 'Fraud, scam, or deceptive billing'],
        ['code' => 'MISLEADING_INFO', 'label' => 'Misleading information or pricing'],
        ['code' => 'FAKE_OR_IMPERSONATION', 'label' => 'Fake profile or impersonation'],
        ['code' => 'INAPPROPRIATE_CONTENT', 'label' => 'Inappropriate or offensive content'],
        ['code' => 'HARASSMENT_OR_ABUSE', 'label' => 'Harassment or abusive language'],
        ['code' => 'COPYRIGHT_VIOLATION', 'label' => 'Copyright or intellectual property violation'],
        ['code' => 'PROHIBITED_CONTENT', 'label' => 'Prohibited or illegal item/service'],
        ['code' => 'FALSE_CLAIMS', 'label' => 'False or unverified claims'],
        ['code' => 'OTHER', 'label' => 'Other'],
    ];

    private const ALLOWED_TRANSITIONS = [
        'OPEN' => ['UNDER_REVIEW', 'RESOLVED', 'REJECTED', 'DISMISSED', 'ESCALATED', 'ACTION_TAKEN', 'CLOSED'],
        'PENDING' => ['UNDER_REVIEW', 'RESOLVED', 'REJECTED', 'DISMISSED', 'ESCALATED', 'ACTION_TAKEN', 'CLOSED'],
        'UNDER_REVIEW' => ['RESOLVED', 'REJECTED', 'DISMISSED', 'ESCALATED', 'ACTION_TAKEN', 'CLOSED'],
        'ESCALATED' => ['UNDER_REVIEW', 'RESOLVED', 'REJECTED', 'DISMISSED', 'ACTION_TAKEN', 'CLOSED'],
        'RESOLVED' => ['CLOSED', 'UNDER_REVIEW'],
        'ACTION_TAKEN' => ['CLOSED', 'UNDER_REVIEW'],
        'REJECTED' => ['CLOSED', 'UNDER_REVIEW'],
        'DISMISSED' => ['CLOSED', 'UNDER_REVIEW'],
        'CLOSED' => [],
    ];

    public function __construct(
        private ConnectionInterface $db,
        private ModerationDao $dao,
        private AdminDao $adminDao,
        private IAuthServices $authServices,
        private INotificationServices $notificationServices,
        private LoggerInterface $logger,
    ) {}

    public function getModeration(array $moderationParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = $moderationParam['actionType'] ?? '';
        $actionData = is_array($moderationParam['actionData'] ?? null) ? $moderationParam['actionData'] : [];
        if (!is_string($actionType) || $actionType === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getModeration.';
            return $resArr;
        }

        try {
            return match ($actionType) {
                'listReportReasons' => [
                    'status' => 'SUCCESS',
                    'msgArr' => [],
                    'data' => ['reasons' => self::REPORT_REASONS, 'content_types' => self::CONTENT_TYPES],
                ],
                'listOwnerReports' => $this->listReports($actionData, 'OWNER'),
                'getOwnerReportDetail' => $this->getReportDetail($actionData, 'OWNER'),
                'listAdminReports' => $this->listReports($actionData, 'ADMIN'),
                'getAdminReportDetail' => $this->getReportDetail($actionData, 'ADMIN'),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported getModeration actionType.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('ModerationServices::getModeration failed.', ['exception' => $exception]);
            return ['status' => 'EXCEPTION', 'msgArr' => ['Moderation read operation failed.'], 'data' => []];
        }
    }

    public function manageModeration(array $moderationParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = $moderationParam['actionType'] ?? '';
        $actionData = is_array($moderationParam['actionData'] ?? null) ? $moderationParam['actionData'] : [];
        if (!is_string($actionType) || $actionType === '') {
            $resArr['msgArr'][] = 'Invalid actionType for manageModeration.';
            return $resArr;
        }

        try {
            return match ($actionType) {
                'createReport' => $this->createReport($actionData),
                'applyOwnerModerationAction' => $this->applyModerationAction($actionData, 'OWNER'),
                'applyAdminModerationAction' => $this->applyModerationAction($actionData, 'ADMIN'),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported manageModeration actionType.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('ModerationServices::manageModeration failed.', ['exception' => $exception]);
            return ['status' => 'EXCEPTION', 'msgArr' => ['Moderation operation failed unexpectedly.'], 'data' => []];
        }
    }

    private function createReport(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'ModerationServices::createReport');
        }
        $userId = (int) $principal['data']['user_id'];

        $contentType = $this->normalizeContentType((string) ($actionData['content_type'] ?? ''));
        $contentId = $this->positiveInt($actionData['content_id'] ?? null);
        if ($contentType === null || $contentId === null) {
            $resArr['msgArr'][] = 'Valid content_type (BUSINESS, PRODUCT, POST, REVIEW, COMMENT) and content_id are required.';
            return $resArr;
        }

        $reasonCode = strtoupper($this->filterText($actionData['report_reason'] ?? '', 100));
        $allowedReasons = array_column(self::REPORT_REASONS, 'code');
        if ($reasonCode === '' || !in_array($reasonCode, $allowedReasons, true)) {
            $resArr['msgArr'][] = 'Please select a valid report_reason.';
            return $resArr;
        }

        $title = $this->requiredText($actionData['report_title'] ?? '', 200);
        if ($title === null || mb_strlen($title) < 5) {
            $resArr['msgArr'][] = 'Report title must be between 5 and 200 characters.';
            return $resArr;
        }

        $descriptionInput = $actionData['report_description'] ?? ($actionData['report_details'] ?? '');
        $description = $this->requiredText($descriptionInput, 1000);
        if ($description === null || mb_strlen($description) < 10) {
            $resArr['msgArr'][] = 'Report description must be between 10 and 1000 characters.';
            return $resArr;
        }

        $content = $this->dao->resolveReportableContent($this->db, $contentType, $contentId);
        if ($content['status'] !== 'SUCCESS') {
            return $this->propagateFailure($content, 'ModerationServices::createReport');
        }
        if ($content['data'] === []) {
            $resArr['msgArr'][] = 'Reported content was not found or is no longer published.';
            return $resArr;
        }

        $tenantId = (int) $content['data']['tenant_id'];
        $authorUserId = isset($content['data']['author_user_id']) ? (int) $content['data']['author_user_id'] : 0;
        if ($authorUserId === $userId) {
            $resArr['msgArr'][] = 'You cannot report your own content.';
            return $resArr;
        }

        $ownerPerm = $this->dao->hasTenantModerationPermission($this->db, $userId, $tenantId);
        if ($ownerPerm['status'] === 'SUCCESS' && $ownerPerm['data'] !== []) {
            $resArr['msgArr'][] = 'You cannot report content belonging to a business you manage.';
            return $resArr;
        }

        $dup = $this->dao->hasActiveUserReportForContent($this->db, $userId, $contentType, $contentId);
        if ($dup['status'] !== 'SUCCESS') {
            return $this->propagateFailure($dup, 'ModerationServices::createReport');
        }
        if ($dup['data'] !== []) {
            $resArr['msgArr'][] = 'You already have an active report under review for this content.';
            return $resArr;
        }

        $recent = $this->dao->countRecentReportsByUser($this->db, $userId, 15);
        if ($recent['status'] === 'SUCCESS' && (int) ($recent['data']['total'] ?? 0) >= 10) {
            $resArr['msgArr'][] = 'Report submission rate limit reached. Please wait before submitting another report.';
            return $resArr;
        }

        $inserted = $this->dao->insertContentReport(
            $this->db,
            $tenantId,
            $userId,
            $contentType,
            $contentId,
            $reasonCode,
            $title,
            $description,
        );
        if ($inserted['status'] !== 'SUCCESS') {
            return $this->propagateFailure($inserted, 'ModerationServices::createReport');
        }

        $reportId = (int) $inserted['data']['id'];
        $contentTitle = (string) ($content['data']['content_title'] ?? ($contentType . ' #' . $contentId));
        $this->notificationServices->dispatchEvent([
            'notification_type' => 'CONTENT_REPORTED',
            'title' => 'New content report submitted',
            'message' => sprintf('A %s report (#%d) was submitted for "%s".', strtolower($contentType), $reportId, $contentTitle),
            'tenant_id' => $tenantId,
            'actor_user_id' => $userId,
            'exclude_user_id' => $userId,
            'reference_type' => 'CONTENT_REPORT',
            'reference_id' => $reportId,
            'route' => '/dashboard/business-moderation',
            'tenant_owners' => true,
            'platform_permission' => 'admin.view',
        ]);

        return $inserted;
    }

    private function listReports(array $actionData, string $scope): array
    {
        $context = $scope === 'ADMIN'
            ? $this->adminContext($actionData, 'admin.view')
            : $this->ownerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'ModerationServices::listReports');
        }

        $tenantId = $scope === 'ADMIN' ? null : (int) $context['data']['tenant_id'];
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);

        $filters = [
            'content_type' => $this->normalizeContentType((string) ($actionData['content_type'] ?? '')),
            'report_status' => $this->normalizeFilterStatus((string) ($actionData['report_status'] ?? '')),
            'report_reason' => strtoupper($this->filterText($actionData['report_reason'] ?? '', 100)),
            'search' => $this->filterText($actionData['search'] ?? '', 120),
            'date_from' => $this->dateFilter($actionData['date_from'] ?? ''),
            'date_to' => $this->dateFilter($actionData['date_to'] ?? ''),
            'tenant_id' => $scope === 'ADMIN' ? $this->positiveInt($actionData['tenant_id'] ?? null) : null,
        ];

        $rows = $this->dao->listReports($this->db, $tenantId, $filters, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'ModerationServices::listReports');
        }
        $count = $this->dao->countReports($this->db, $tenantId, $filters);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'ModerationServices::listReports');
        }

        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'items' => $rows['data'],
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => (int) ($count['data']['total'] ?? 0),
                ],
                'scope' => $scope,
            ],
        ];
    }

    private function getReportDetail(array $actionData, string $scope): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $scope === 'ADMIN'
            ? $this->adminContext($actionData, 'admin.view')
            : $this->ownerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'ModerationServices::getReportDetail');
        }

        $reportId = $this->positiveInt($actionData['report_id'] ?? null);
        if ($reportId === null) {
            $resArr['msgArr'][] = 'A valid report_id is required.';
            return $resArr;
        }

        $tenantScope = $scope === 'ADMIN' ? null : (int) $context['data']['tenant_id'];
        $reportResult = $this->dao->getReportById($this->db, $reportId, $tenantScope);
        if ($reportResult['status'] !== 'SUCCESS') {
            return $this->propagateFailure($reportResult, 'ModerationServices::getReportDetail');
        }
        if ($reportResult['data'] === []) {
            $resArr['msgArr'][] = 'Report was not found within your authorized scope.';
            return $resArr;
        }

        $report = $reportResult['data'];
        $contentType = (string) $report['content_type'];
        $contentId = (int) $report['content_id'];

        $snapshot = $this->dao->getReportContentSnapshot($this->db, $contentType, $contentId);
        $contentData = ($snapshot['status'] === 'SUCCESS' && $snapshot['data'] !== [])
            ? [
                'available' => ($snapshot['data']['record_status'] ?? 'Z') === 'A',
                'content_id' => $contentId,
                'content_type' => $contentType,
                'content_title' => $snapshot['data']['content_title'] ?? ($contentType . ' #' . $contentId),
                'content_preview' => $snapshot['data']['content_preview'] ?? '',
                'business_name' => $snapshot['data']['business_name'] ?? ($report['business_name'] ?? null),
                'content_status' => $snapshot['data']['content_status'] ?? null,
                'secondary_status' => $snapshot['data']['secondary_status'] ?? null,
                'record_status' => $snapshot['data']['record_status'] ?? 'Z',
            ]
            : [
                'available' => false,
                'content_id' => $contentId,
                'content_type' => $contentType,
                'content_title' => $contentType . ' #' . $contentId . ' (Unavailable)',
                'content_preview' => '',
                'business_name' => $report['business_name'] ?? null,
                'content_status' => 'DELETED',
                'secondary_status' => null,
                'record_status' => 'Z',
            ];

        $historyResult = $this->dao->getReportHistory($this->db, $reportId, $contentType, $contentId, $tenantScope);
        $history = $historyResult['status'] === 'SUCCESS' ? $historyResult['data'] : [];

        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'report' => $report,
                'content' => $contentData,
                'history' => $history,
                'permitted_actions' => $this->permittedActionsFor($scope, $contentType, (string) $report['report_status'], (bool) $contentData['available'], (string) ($contentData['content_status'] ?? '')),
            ],
        ];
    }

    private function applyModerationAction(array $actionData, string $scope): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $scope === 'ADMIN'
            ? $this->adminContext($actionData, 'admin.update')
            : $this->ownerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'ModerationServices::applyModerationAction');
        }

        $moderatorId = (int) $context['data']['user_id'];
        $tenantScope = $scope === 'ADMIN' ? null : (int) $context['data']['tenant_id'];

        $reportId = $this->positiveInt($actionData['report_id'] ?? null);
        $actionType = strtoupper($this->filterText($actionData['action_type'] ?? '', 30));
        $reason = $this->requiredText($actionData['reason'] ?? '', 500);
        $internalNote = $this->nullableText($actionData['internal_note'] ?? null, 1000);

        if ($reportId === null || $actionType === '' || $reason === null) {
            $resArr['msgArr'][] = 'report_id, action_type, and a non-empty reason are required.';
            return $resArr;
        }

        $reportResult = $this->dao->getReportById($this->db, $reportId, $tenantScope);
        if ($reportResult['status'] !== 'SUCCESS') {
            return $this->propagateFailure($reportResult, 'ModerationServices::applyModerationAction');
        }
        if ($reportResult['data'] === []) {
            $resArr['msgArr'][] = 'Report was not found within your authorized scope.';
            return $resArr;
        }

        $report = $reportResult['data'];
        $currentStatus = strtoupper((string) $report['report_status']);
        $contentType = (string) $report['content_type'];
        $contentId = (int) $report['content_id'];
        $reportTenantId = (int) $report['tenant_id'];

        $snapshot = $this->dao->getReportContentSnapshot($this->db, $contentType, $contentId);
        $contentAvailable = $snapshot['status'] === 'SUCCESS'
            && $snapshot['data'] !== []
            && ($snapshot['data']['record_status'] ?? 'Z') === 'A';
        $contentStatus = (string) ($snapshot['data']['content_status'] ?? '');

        $permitted = $this->permittedActionsFor($scope, $contentType, $currentStatus, $contentAvailable, $contentStatus);
        if (!in_array($actionType, $permitted, true)) {
            $resArr['msgArr'][] = "Action '{$actionType}' is not permitted for this report state or your role.";
            return $resArr;
        }

        $newStatus = $this->targetStatusForAction($actionType, $currentStatus);
        $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
        if ($newStatus !== $currentStatus && !in_array($newStatus, $allowedNext, true)) {
            $resArr['msgArr'][] = "Invalid status transition from {$currentStatus} to {$newStatus}.";
            return $resArr;
        }

        $moderatorScope = $scope === 'ADMIN' ? 'PLATFORM_ADMIN' : 'BUSINESS_OWNER';
        $transaction = $this->db->beginTransaction();
        try {
            if (in_array($actionType, ['HIDE_CONTENT', 'UNPUBLISH_POST', 'UNPUBLISH_PRODUCT'], true)) {
                $contentRes = $this->dao->applyContentStateChange($this->db, $contentType, $contentId, $tenantScope, $moderatorId, 'HIDE');
                if ($contentRes['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($contentRes, 'ModerationServices::applyModerationAction');
                }
            } elseif ($actionType === 'RESTORE_CONTENT') {
                $contentRes = $this->dao->applyContentStateChange($this->db, $contentType, $contentId, $tenantScope, $moderatorId, 'RESTORE');
                if ($contentRes['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($contentRes, 'ModerationServices::applyModerationAction');
                }
            }

            $updated = $this->dao->updateReportModerationState(
                $this->db,
                $reportId,
                $tenantScope,
                $moderatorId,
                $currentStatus,
                $newStatus,
                $actionType === 'ADD_INTERNAL_NOTE' ? null : $reason,
                $internalNote,
                $actionType === 'ESCALATE_TO_ADMIN',
            );
            if ($updated['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($updated, 'ModerationServices::applyModerationAction');
            }

            $log = $this->dao->insertModerationLogEntry(
                $this->db,
                $reportId,
                $reportTenantId,
                $moderatorId,
                $moderatorScope,
                $contentType,
                $contentId,
                $actionType,
                $currentStatus,
                $newStatus,
                $reason,
                $internalNote,
            );
            if ($log['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($log, 'ModerationServices::applyModerationAction');
            }

            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        if ($actionType === 'ESCALATE_TO_ADMIN') {
            $this->notificationServices->dispatchEvent([
                'notification_type' => 'MODERATION_ESCALATED',
                'title' => 'Report escalated to Platform Admin',
                'message' => sprintf('Report #%d (%s) was escalated for platform review.', $reportId, strtolower($contentType)),
                'tenant_id' => $reportTenantId,
                'actor_user_id' => $moderatorId,
                'exclude_user_id' => $moderatorId,
                'reference_type' => 'CONTENT_REPORT',
                'reference_id' => $reportId,
                'route' => '/dashboard/moderation',
                'platform_permission' => 'admin.update',
            ]);
        } elseif ($scope === 'ADMIN') {
            $this->notificationServices->dispatchEvent([
                'notification_type' => 'MODERATION_UPDATED',
                'title' => 'Platform moderation decision recorded',
                'message' => sprintf('Report #%d was updated to %s by Platform Admin.', $reportId, $newStatus),
                'tenant_id' => $reportTenantId,
                'actor_user_id' => $moderatorId,
                'exclude_user_id' => $moderatorId,
                'reference_type' => 'CONTENT_REPORT',
                'reference_id' => $reportId,
                'route' => '/dashboard/business-moderation',
                'tenant_owners' => true,
            ]);
        }

        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'report_id' => $reportId,
                'previous_status' => $currentStatus,
                'report_status' => $newStatus,
                'action_type' => $actionType,
            ],
        ];
    }

    /**
     * @return string[]
     */
    private function permittedActionsFor(
        string $scope,
        string $contentType,
        string $currentStatus,
        bool $contentAvailable,
        string $contentStatus,
    ): array {
        if ($currentStatus === 'CLOSED') {
            return [];
        }

        if ($scope === 'OWNER') {
            if ($currentStatus === 'ESCALATED') {
                return ['ADD_INTERNAL_NOTE'];
            }
            $actions = [];
            if (in_array($currentStatus, ['OPEN', 'PENDING'], true)) {
                $actions[] = 'MARK_UNDER_REVIEW';
            }
            if (in_array($currentStatus, ['OPEN', 'PENDING', 'UNDER_REVIEW'], true)) {
                $actions[] = 'RESOLVE_REPORT';
                $actions[] = 'REJECT_REPORT';
                $actions[] = 'ESCALATE_TO_ADMIN';
            }
            if ($contentAvailable && $contentType !== 'BUSINESS') {
                $isHidden = in_array(strtoupper($contentStatus), ['DRAFT', 'HIDDEN', 'INACTIVE'], true);
                if (!$isHidden && in_array($currentStatus, ['OPEN', 'PENDING', 'UNDER_REVIEW'], true)) {
                    $actions[] = 'HIDE_CONTENT';
                } elseif ($isHidden) {
                    $actions[] = 'RESTORE_CONTENT';
                }
            }
            $actions[] = 'ADD_INTERNAL_NOTE';
            return array_values(array_unique($actions));
        }

        // PLATFORM ADMIN
        $actions = [];
        if (in_array($currentStatus, ['OPEN', 'PENDING', 'ESCALATED', 'RESOLVED', 'ACTION_TAKEN', 'REJECTED', 'DISMISSED'], true)) {
            $actions[] = 'MARK_UNDER_REVIEW';
        }
        if (in_array($currentStatus, ['OPEN', 'PENDING', 'UNDER_REVIEW', 'ESCALATED'], true)) {
            $actions[] = 'RESOLVE_REPORT';
            $actions[] = 'REJECT_REPORT';
            $actions[] = 'DISMISS_REPORT';
        }
        if ($contentAvailable) {
            $isHidden = in_array(strtoupper($contentStatus), ['DRAFT', 'HIDDEN', 'INACTIVE'], true);
            if (!$isHidden) {
                $actions[] = 'HIDE_CONTENT';
            } else {
                $actions[] = 'RESTORE_CONTENT';
            }
        }
        $actions[] = 'ADD_INTERNAL_NOTE';
        if (in_array($currentStatus, ['RESOLVED', 'ACTION_TAKEN', 'REJECTED', 'DISMISSED', 'UNDER_REVIEW'], true)) {
            $actions[] = 'CLOSE_REPORT';
        }
        return array_values(array_unique($actions));
    }

    private function targetStatusForAction(string $actionType, string $currentStatus): string
    {
        return match ($actionType) {
            'MARK_UNDER_REVIEW' => 'UNDER_REVIEW',
            'RESOLVE_REPORT' => 'RESOLVED',
            'REJECT_REPORT' => 'REJECTED',
            'DISMISS_REPORT' => 'DISMISSED',
            'ESCALATE_TO_ADMIN' => 'ESCALATED',
            'HIDE_CONTENT', 'UNPUBLISH_POST', 'UNPUBLISH_PRODUCT' => 'ACTION_TAKEN',
            'RESTORE_CONTENT' => 'RESOLVED',
            'CLOSE_REPORT' => 'CLOSED',
            default => $currentStatus,
        };
    }

    private function ownerContext(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'ModerationServices::ownerContext');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required for business moderation.';
            return $resArr;
        }
        $perm = $this->dao->hasTenantModerationPermission($this->db, $userId, $tenantId);
        if ($perm['status'] !== 'SUCCESS') {
            return $this->propagateFailure($perm, 'ModerationServices::ownerContext');
        }
        if ($perm['data'] === []) {
            $resArr['msgArr'][] = 'You do not have permission to moderate content for this business.';
            return $resArr;
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => $userId, 'tenant_id' => $tenantId]];
    }

    private function adminContext(array $actionData, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'ModerationServices::adminContext');
        }
        $userId = (int) $principal['data']['user_id'];
        $perm = $this->adminDao->hasPlatformPermission($this->db, $userId, $permissionCode);
        if ($perm['status'] !== 'SUCCESS') {
            return $this->propagateFailure($perm, 'ModerationServices::adminContext');
        }
        if ($perm['data'] === []) {
            $resArr['msgArr'][] = 'Platform moderation permission is required.';
            return $resArr;
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => $userId]];
    }

    private function principal(array $actionData): array
    {
        return $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
    }

    private function normalizeContentType(string $raw): ?string
    {
        $type = strtoupper(trim($raw));
        if ($type === 'PROMOTION') {
            $type = 'POST';
        }
        return in_array($type, self::CONTENT_TYPES, true) ? $type : null;
    }

    private function normalizeFilterStatus(string $raw): string
    {
        $status = strtoupper(trim($raw));
        $allowed = ['OPEN', 'PENDING', 'UNDER_REVIEW', 'ESCALATED', 'RESOLVED', 'ACTION_TAKEN', 'REJECTED', 'DISMISSED', 'CLOSED'];
        return in_array($status, $allowed, true) ? $status : '';
    }

    private function dateFilter(mixed $value): string
    {
        $raw = trim((string) $value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? $raw : '';
    }

    private function requiredText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $clean = trim((string) $value);
        if ($clean === '' || mb_strlen($clean) > $maxLength) {
            return null;
        }
        return $clean;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $clean = trim((string) $value);
        return $clean === '' ? null : mb_substr($clean, 0, $maxLength);
    }

    private function filterText(mixed $value, int $maxLength): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $maxLength) : '';
    }

    private function positiveInt(mixed $value): ?int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT);
        return $n !== false && $n > 0 ? (int) $n : null;
    }

    private function propagateFailure(array $downstream, string $context): array
    {
        $resArr = [
            'status' => $downstream['status'] ?? 'FAILED',
            'msgArr' => is_array($downstream['msgArr'] ?? null) ? $downstream['msgArr'] : [],
            'data' => [],
        ];
        if ($resArr['msgArr'] === []) {
            $resArr['msgArr'][] = $context . ' failed.';
        }
        return $resArr;
    }
}
