<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\AdminDao;
use App\Dao\PanDao;
use App\Services\Interfaces\IAdminServices;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\INotificationServices;
use App\Utils\AnalyticsExportBuilder;
use App\Utils\AwsS3Storage;
use App\Utils\PanCrypto;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class AdminServices implements IAdminServices
{
    public function __construct(
        private ConnectionInterface $db,
        private AdminDao $dao,
        private PanDao $panDao,
        private IAuthServices $authServices,
        private AwsS3Storage $s3Storage,
        private PanCrypto $panCrypto,
        private LoggerInterface $logger,
        private INotificationServices $notificationServices,
    ) {}

    public function getAdmin(array $adminParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($adminParam['actionType']) || !is_string($adminParam['actionType']) || $adminParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getAdmin.';
            return $resArr;
        }
        if (!isset($adminParam['actionData']) || !is_array($adminParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $adminParam['actionData'];
        $actionData['action'] = (string) $adminParam['actionType'];
        try {
            switch ((string) $adminParam['actionType']) {
                case 'listPlatformUsers':
                    $resArr = $this->getPlatformUsers($actionData);
                    break;
                case 'getPlatformUser':
                    $resArr = $this->getPlatformUser($actionData);
                    break;
                case 'listAdminBusinesses':
                    $resArr = $this->listAdminBusinesses($actionData);
                    break;
                case 'listPendingBusinesses':
                    $resArr = $this->getPendingBusinesses($actionData);
                    break;
                case 'getBusinessForReview':
                    $resArr = $this->getBusinessForReview($actionData);
                    break;
                case 'listAdminSubscriptions':
                    $resArr = $this->listAdminSubscriptions($actionData);
                    break;
                case 'listPendingSubscriptions':
                    $resArr = $this->getPendingSubscriptions($actionData);
                    break;
                case 'getCurrentPaymentQrConfig':
                    $resArr = $this->getCurrentPaymentQrConfig($actionData);
                    break;
                case 'getSubscriptionForReview':
                    $resArr = $this->getSubscriptionForReview($actionData);
                    break;
                case 'listActiveSubscriptions':
                    $resArr = $this->getActiveSubscriptions($actionData);
                    break;
                case 'listAdminCategories':
                    $resArr = $this->getAdminCategories($actionData);
                    break;
                case 'getCategoryStatistics':
                    $resArr = $this->getCategoryStatistics($actionData);
                    break;
                case 'getAdminAnalyticsSummary':
                    $resArr = $this->getAdminAnalyticsSummary($actionData);
                    break;
                case 'getAdminAnalyticsTrends':
                    $resArr = $this->getAdminAnalyticsTrends($actionData);
                    break;
                case 'getPlatformAnalyticsDashboard':
                    $resArr = $this->getPlatformAnalyticsDashboard($actionData);
                    break;
                case 'exportPlatformAnalytics':
                    $resArr = $this->exportPlatformAnalytics($actionData);
                    break;
                case 'listModerationQueue':
                    $resArr = $this->getModerationQueue($actionData);
                    break;
                case 'listModerationHistory':
                    $resArr = $this->getModerationHistory($actionData);
                    break;
                case 'getSafeSystemHealth':
                    $resArr = $this->getSafeSystemHealth($actionData);
                    break;
                case 'listAdminPlans':
                    $resArr = $this->listAdminPlans($actionData);
                    break;
                case 'listAdminPanQueue':
                    $resArr = $this->listAdminPanQueue($actionData);
                    break;
                case 'getAdminPanDetail':
                    $resArr = $this->getAdminPanDetail($actionData);
                    break;
                case 'listPlatformContent':
                    $resArr = $this->listPlatformContent($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported administration read action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('AdminServices::getAdmin failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Administration request failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    public function manageAdmin(array $adminParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($adminParam['actionType']) || !is_string($adminParam['actionType']) || $adminParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for manageAdmin.';
            return $resArr;
        }
        if (!isset($adminParam['actionData']) || !is_array($adminParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $adminParam['actionData'];
        $actionData['action'] = (string) $adminParam['actionType'];
        try {
            switch ((string) $adminParam['actionType']) {
                case 'suspendPlatformUser':
                    $resArr = $this->managePlatformUser($actionData, 'SUSPENDED');
                    break;
                case 'savePlatformContent':
                    $resArr = $this->savePlatformContent($actionData);
                    break;
                case 'restorePlatformUser':
                    $resArr = $this->managePlatformUser($actionData, 'ACTIVE');
                    break;
                case 'approveBusiness':
                    $resArr = $this->manageBusinessDecision($actionData, 'APPROVED');
                    break;
                case 'rejectBusiness':
                    $resArr = $this->manageBusinessDecision($actionData, 'REJECTED');
                    break;
                case 'reopenBusinessReview':
                    $resArr = $this->manageBusinessDecision($actionData, 'PENDING');
                    break;
                case 'terminateBusiness':
                    $resArr = $this->terminateBusiness($actionData);
                    break;
                case 'reactivateBusiness':
                    $resArr = $this->reactivateBusiness($actionData);
                    break;
                case 'approveSubscription':
                    $resArr = $this->manageSubscriptionDecision($actionData, true);
                    break;
                case 'rejectSubscription':
                    $resArr = $this->manageSubscriptionDecision($actionData, false);
                    break;
                case 'generateAdminSubscriptionAttachmentUploadUrl':
                    $resArr = $this->generateAdminSubscriptionAttachmentUploadUrl($actionData);
                    break;
                case 'saveAdminSubscriptionAttachment':
                    $resArr = $this->saveAdminSubscriptionAttachment($actionData);
                    break;
                case 'generatePaymentQrUploadUrl':
                    $resArr = $this->generatePaymentQrUploadUrl($actionData);
                    break;
                case 'savePaymentQrConfig':
                    $resArr = $this->savePaymentQrConfig($actionData);
                    break;
                case 'createCategory':
                    $resArr = $this->manageCategory($actionData, 'create');
                    break;
                case 'updateCategory':
                    $resArr = $this->manageCategory($actionData, 'update');
                    break;
                case 'deleteCategory':
                    $resArr = $this->manageCategory($actionData, 'delete');
                    break;
                case 'applyModerationAction':
                    $resArr = $this->manageModerationAction($actionData);
                    break;
                case 'createAdminPlan':
                    $resArr = $this->createAdminPlan($actionData);
                    break;
                case 'updateAdminPlan':
                    $resArr = $this->updateAdminPlan($actionData);
                    break;
                case 'verifyBusinessPan':
                    $resArr = $this->decideBusinessPan($actionData, 'VERIFIED');
                    break;
                case 'rejectBusinessPan':
                    $resArr = $this->decideBusinessPan($actionData, 'REJECTED');
                    break;
                case 'setBusinessPanRequirement':
                    $resArr = $this->setBusinessPanRequirement($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported administration management action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('AdminServices::manageAdmin failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Administration management failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function getPlatformUsers(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'user.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getPlatformUsers');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $search = $this->filterText($actionData['search'] ?? '', 100);
        $rows = $this->dao->getUsers($this->db, $search, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getPlatformUsers');
        }
        $count = $this->dao->countUsers($this->db, $search);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getPlatformUsers');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getPlatformUser(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'user.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getPlatformUser');
        }
        $userId = $this->positiveInt($actionData['user_id'] ?? null);
        if ($userId === null) {
            $resArr['msgArr'][] = 'A valid user_id is required.';
            return $resArr;
        }
        $result = $this->dao->getUser($this->db, $userId);
        if ($result['status'] !== 'SUCCESS' || $result['data'] === []) {
            return $this->propagateFailure($result, 'AdminServices::getPlatformUser');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function managePlatformUser(array $actionData, string $newStatus): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'user.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::managePlatformUser');
        }
        $userId = $this->positiveInt($actionData['user_id'] ?? null);
        $adminId = (int) $context['data']['user_id'];
        if ($userId === null || $userId === $adminId) {
            $resArr['msgArr'][] = 'A valid user_id other than the current administrator is required.';
            return $resArr;
        }
        return $this->dao->setUserAccountStatus($this->db, $userId, $adminId, $newStatus);
    }

    private function listAdminBusinesses(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::listAdminBusinesses');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $allowedStatuses = ['ALL', 'PENDING', 'ACTIVE', 'APPROVED', 'REJECTED', 'TERMINATED', 'DRAFT'];
        $rawStatus = strtoupper(trim((string) ($actionData['status'] ?? 'ALL')));
        $status = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'ALL';

        $allowedSortBy = ['created_on', 'updated_on', 'business_name', 'approved_on', 'approval_status', 'tenant_status'];
        $rawSortBy = strtolower(trim((string) ($actionData['sort_by'] ?? 'created_on')));
        $sortBy = in_array($rawSortBy, $allowedSortBy, true) ? $rawSortBy : 'created_on';
        $sortDir = strtoupper(trim((string) ($actionData['sort_dir'] ?? 'DESC'))) === 'ASC' ? 'ASC' : 'DESC';

        $filters = [
            'status' => $status,
            'approval_status' => $this->filterText($actionData['approval_status'] ?? '', 20),
            'tenant_status' => $this->filterText($actionData['tenant_status'] ?? '', 20),
            'search' => $this->filterText($actionData['search'] ?? '', 150),
            'category_id' => $this->positiveInt($actionData['category_id'] ?? null) ?? 0,
            'registered_from' => $this->validDateOnly($actionData['registered_from'] ?? null),
            'registered_to' => $this->validDateOnly($actionData['registered_to'] ?? null),
            'status_from' => $this->validDateOnly($actionData['status_from'] ?? null),
            'status_to' => $this->validDateOnly($actionData['status_to'] ?? null),
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
        ];

        $rows = $this->dao->getAdminBusinesses($this->db, $filters, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::listAdminBusinesses');
        }
        $count = $this->dao->countAdminBusinesses($this->db, $filters);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::listAdminBusinesses');
        }
        $statusCounts = $this->dao->getAdminBusinessStatusCounts($this->db);

        $items = [];
        foreach ($rows['data'] as $row) {
            if (!empty($row['logo_path'])) {
                $row['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $row['logo_path']);
            }
            if (!empty($row['cover_image_path'])) {
                $row['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $row['cover_image_path']);
            }
            unset($row['logo_path'], $row['cover_image_path']);
            $items[] = $row;
        }

        $countsRow = ($statusCounts['status'] === 'SUCCESS' && is_array($statusCounts['data'])) ? $statusCounts['data'] : [];
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => (int) ($count['data']['total'] ?? 0),
            ],
            'counts' => [
                'all' => (int) ($countsRow['total_all'] ?? 0),
                'pending' => (int) ($countsRow['total_pending'] ?? 0),
                'active' => (int) ($countsRow['total_active'] ?? 0),
                'approved' => (int) ($countsRow['total_approved'] ?? 0),
                'rejected' => (int) ($countsRow['total_rejected'] ?? 0),
                'terminated' => (int) ($countsRow['total_terminated'] ?? 0),
                'draft' => (int) ($countsRow['total_draft'] ?? 0),
            ],
        ];
        return $resArr;
    }

    private function getPendingBusinesses(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getPendingBusinesses');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getPendingBusinesses($this->db, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getPendingBusinesses');
        }
        $count = $this->dao->countPendingBusinesses($this->db);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getPendingBusinesses');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getBusinessForReview(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getBusinessForReview');
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        if ($businessId === null) {
            $resArr['msgArr'][] = 'A valid business_id is required.';
            return $resArr;
        }
        $result = $this->dao->getBusinessForReview($this->db, $businessId);
        if ($result['status'] !== 'SUCCESS' || $result['data'] === []) {
            return $this->propagateFailure($result, 'AdminServices::getBusinessForReview');
        }
        $detail = $result['data'];
        if (!empty($detail['logo_path'])) {
            $detail['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $detail['logo_path']);
        }
        if (!empty($detail['cover_image_path'])) {
            $detail['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $detail['cover_image_path']);
        }
        unset($detail['logo_path'], $detail['cover_image_path']);

        $tenantId = (int) ($detail['tenant_id'] ?? 0);
        $detail['subscription_summary'] = null;
        if ($tenantId > 0) {
            $subRes = $this->dao->getLatestBusinessSubscriptionSummary($this->db, $tenantId);
            if ($subRes['status'] === 'SUCCESS' && is_array($subRes['data']) && $subRes['data'] !== []) {
                $detail['subscription_summary'] = $subRes['data'];
            }
        }

        $auditHistory = [];
        $auditRes = $this->dao->getBusinessAuditHistory($this->db, $businessId);
        if ($auditRes['status'] === 'SUCCESS' && is_array($auditRes['data'])) {
            foreach ($auditRes['data'] as $entry) {
                $oldVals = is_string($entry['old_values'] ?? null)
                    ? (json_decode($entry['old_values'], true) ?: [])
                    : (is_array($entry['old_values'] ?? null) ? $entry['old_values'] : []);
                $newVals = is_string($entry['new_values'] ?? null)
                    ? (json_decode($entry['new_values'], true) ?: [])
                    : (is_array($entry['new_values'] ?? null) ? $entry['new_values'] : []);
                $auditHistory[] = [
                    'action_type' => (string) ($entry['action_type'] ?? ''),
                    'actor_name' => (string) ($entry['actor_name'] ?? 'Platform Admin'),
                    'actor_email' => (string) ($entry['actor_email'] ?? ''),
                    'occurred_on' => (string) ($entry['occurred_on'] ?? ''),
                    'reason' => isset($newVals['reason']) ? (string) $newVals['reason'] : null,
                    'previous_approval_status' => isset($oldVals['approval_status']) ? (string) $oldVals['approval_status'] : null,
                    'new_approval_status' => isset($newVals['approval_status']) ? (string) $newVals['approval_status'] : null,
                    'previous_tenant_status' => isset($oldVals['tenant_status']) ? (string) $oldVals['tenant_status'] : null,
                    'new_tenant_status' => isset($newVals['tenant_status']) ? (string) $newVals['tenant_status'] : null,
                ];
            }
        }
        $detail['audit_history'] = $auditHistory;

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $detail;
        return $resArr;
    }

    private function manageBusinessDecision(array $actionData, string $newStatus): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::manageBusinessDecision');
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        if ($businessId === null) {
            $resArr['msgArr'][] = 'A valid business_id is required.';
            return $resArr;
        }
        $business = $this->dao->getBusinessForReview($this->db, $businessId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'AdminServices::manageBusinessDecision');
        }
        $oldStatus = (string) $business['data']['approval_status'];
        $oldTenantStatus = (string) ($business['data']['tenant_status'] ?? '');
        if ($newStatus === 'PENDING' && $oldStatus !== 'REJECTED') {
            $resArr['msgArr'][] = 'Only rejected business applications can be reopened.';
            return $resArr;
        }
        if ($newStatus !== 'PENDING' && $oldStatus !== 'PENDING') {
            $resArr['msgArr'][] = 'Only pending business applications can be approved or rejected.';
            return $resArr;
        }
        $reason = $this->nullableText($actionData['reason'] ?? null, 500);
        if ($newStatus === 'REJECTED' && $reason === null) {
            $resArr['msgArr'][] = 'A rejection reason is required.';
            return $resArr;
        }
        $tenantId = (int) $business['data']['tenant_id'];
        $adminId = (int) $context['data']['user_id'];
        $newTenantStatus = $newStatus === 'APPROVED' ? 'ACTIVE' : 'PENDING';
        $actionType = $newStatus === 'APPROVED' ? 'APPROVE' : ($newStatus === 'REJECTED' ? 'REJECT' : 'REOPEN');

        $transaction = $this->db->beginTransaction();
        try {
            $result = $this->dao->setBusinessApproval(
                $this->db, $businessId, $tenantId, $adminId, $newStatus, $reason,
            );
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'AdminServices::manageBusinessDecision');
            }
            $audit = $this->dao->recordBusinessAuditLog(
                $this->db,
                $tenantId,
                $businessId,
                $adminId,
                $actionType,
                ['approval_status' => $oldStatus, 'tenant_status' => $oldTenantStatus],
                ['approval_status' => $newStatus, 'tenant_status' => $newTenantStatus, 'reason' => $reason],
            );
            if ($audit['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($audit, 'AdminServices::manageBusinessDecision');
            }
            $transaction->commit();
            $businessName = (string) ($business['data']['business_name'] ?? ('Business #' . $businessId));
            $notifType = $newStatus === 'APPROVED' ? 'BUSINESS_APPROVED' : ($newStatus === 'REJECTED' ? 'BUSINESS_REJECTED' : 'BUSINESS_SUBMITTED');
            $notifTitle = match ($newStatus) {
                'APPROVED' => 'Business application approved',
                'REJECTED' => 'Business application needs attention',
                default => 'Business application reopened',
            };
            $notifMessage = match ($newStatus) {
                'APPROVED' => $businessName . ' has been approved and is now active.',
                'REJECTED' => $businessName . ' was rejected: ' . ($reason ?? 'See review notes.'),
                default => $businessName . ' was reopened for review.',
            };
            $this->notificationServices->dispatchEvent([
                'notification_type' => $notifType,
                'title' => $notifTitle,
                'message' => $notifMessage,
                'tenant_id' => $tenantId,
                'actor_user_id' => $adminId,
                'exclude_user_id' => $adminId,
                'reference_type' => 'BUSINESS',
                'reference_id' => $businessId,
                'route' => '/workspace',
                'tenant_owners' => true,
            ]);
            return $result;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function terminateBusiness(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::terminateBusiness');
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        if ($businessId === null) {
            $resArr['msgArr'][] = 'A valid business_id is required.';
            return $resArr;
        }
        $reason = $this->nullableText($actionData['reason'] ?? null, 500);
        if ($reason === null) {
            $resArr['msgArr'][] = 'A termination reason is required.';
            return $resArr;
        }
        $business = $this->dao->getBusinessForReview($this->db, $businessId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'AdminServices::terminateBusiness');
        }
        $approvalStatus = strtoupper((string) ($business['data']['approval_status'] ?? ''));
        $currentTenantStatus = strtoupper((string) ($business['data']['tenant_status'] ?? ''));
        if ($currentTenantStatus === 'TERMINATED') {
            $resArr['msgArr'][] = 'This business is already terminated.';
            return $resArr;
        }
        if ($approvalStatus !== 'APPROVED' || $currentTenantStatus !== 'ACTIVE') {
            $resArr['msgArr'][] = 'Only approved, active businesses can be terminated.';
            return $resArr;
        }

        $tenantId = (int) $business['data']['tenant_id'];
        $adminId = (int) $context['data']['user_id'];
        $transaction = $this->db->beginTransaction();
        try {
            $result = $this->dao->setBusinessTenantStatus(
                $this->db,
                $businessId,
                $tenantId,
                $adminId,
                'TERMINATED',
                ['ACTIVE'],
            );
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'AdminServices::terminateBusiness');
            }
            $audit = $this->dao->recordBusinessAuditLog(
                $this->db,
                $tenantId,
                $businessId,
                $adminId,
                'TERMINATE',
                ['approval_status' => $approvalStatus, 'tenant_status' => $currentTenantStatus],
                ['approval_status' => $approvalStatus, 'tenant_status' => 'TERMINATED', 'reason' => $reason],
            );
            if ($audit['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($audit, 'AdminServices::terminateBusiness');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => $businessId,
                'tenant_id' => $tenantId,
                'approval_status' => $approvalStatus,
                'tenant_status' => 'TERMINATED',
                'reason' => $reason,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function reactivateBusiness(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::reactivateBusiness');
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        if ($businessId === null) {
            $resArr['msgArr'][] = 'A valid business_id is required.';
            return $resArr;
        }
        $reason = $this->nullableText($actionData['reason'] ?? null, 500);
        $business = $this->dao->getBusinessForReview($this->db, $businessId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'AdminServices::reactivateBusiness');
        }
        $approvalStatus = strtoupper((string) ($business['data']['approval_status'] ?? ''));
        $currentTenantStatus = strtoupper((string) ($business['data']['tenant_status'] ?? ''));
        if ($currentTenantStatus === 'ACTIVE') {
            $resArr['msgArr'][] = 'This business is already active.';
            return $resArr;
        }
        if ($approvalStatus !== 'APPROVED' || !in_array($currentTenantStatus, ['TERMINATED', 'SUSPENDED'], true)) {
            $resArr['msgArr'][] = 'Only terminated or suspended approved businesses can be reactivated.';
            return $resArr;
        }

        $tenantId = (int) $business['data']['tenant_id'];
        $adminId = (int) $context['data']['user_id'];
        $transaction = $this->db->beginTransaction();
        try {
            $result = $this->dao->setBusinessTenantStatus(
                $this->db,
                $businessId,
                $tenantId,
                $adminId,
                'ACTIVE',
                ['TERMINATED', 'SUSPENDED'],
            );
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'AdminServices::reactivateBusiness');
            }
            $audit = $this->dao->recordBusinessAuditLog(
                $this->db,
                $tenantId,
                $businessId,
                $adminId,
                'REACTIVATE',
                ['approval_status' => $approvalStatus, 'tenant_status' => $currentTenantStatus],
                ['approval_status' => $approvalStatus, 'tenant_status' => 'ACTIVE', 'reason' => $reason],
            );
            if ($audit['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($audit, 'AdminServices::reactivateBusiness');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => $businessId,
                'tenant_id' => $tenantId,
                'approval_status' => $approvalStatus,
                'tenant_status' => 'ACTIVE',
                'reason' => $reason,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function listAdminSubscriptions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::listAdminSubscriptions');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $allowedStatuses = ['ALL', 'PENDING', 'RESUBMITTED', 'ACTIVE', 'GRACE_PERIOD', 'EXPIRED', 'REJECTED', 'CANCELLED'];
        $rawStatus = strtoupper(trim((string) ($actionData['status'] ?? 'ALL')));
        $status = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'ALL';

        $filters = [
            'status' => $status,
            'search' => $this->filterText($actionData['search'] ?? ($actionData['business_name'] ?? ''), 150),
            'tenant_identifier' => $this->filterText($actionData['tenant_identifier'] ?? '', 60),
            'plan_id' => $this->positiveInt($actionData['plan_id'] ?? null) ?? 0,
            'submitted_from' => $this->validDateOnly($actionData['submitted_from'] ?? null),
            'submitted_to' => $this->validDateOnly($actionData['submitted_to'] ?? null),
            'reviewed_from' => $this->validDateOnly($actionData['reviewed_from'] ?? null),
            'reviewed_to' => $this->validDateOnly($actionData['reviewed_to'] ?? null),
        ];

        $rows = $this->dao->getAdminSubscriptions($this->db, $filters, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::listAdminSubscriptions');
        }
        $count = $this->dao->countAdminSubscriptions($this->db, $filters);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::listAdminSubscriptions');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'items' => $rows['data'],
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => (int) ($count['data']['total'] ?? 0),
            ],
        ];
        return $resArr;
    }

    private function validDateOnly(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $date = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return '';
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : '';
    }

    private function getPendingSubscriptions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getPendingSubscriptions');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getPendingSubscriptions($this->db, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getPendingSubscriptions');
        }
        $count = $this->dao->countPendingSubscriptions($this->db);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getPendingSubscriptions');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getSubscriptionForReview(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getSubscriptionForReview');
        }
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $subscription = $this->dao->getSubscriptionForReview($this->db, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'AdminServices::getSubscriptionForReview');
        }
        $tenantId = (int) $subscription['data']['tenant_id'];
        $proofs = $this->dao->getSubscriptionProofs($this->db, $tenantId, $subscriptionId);
        if ($proofs['status'] !== 'SUCCESS') {
            return $this->propagateFailure($proofs, 'AdminServices::getSubscriptionForReview');
        }
        foreach ($proofs['data'] as $idx => &$proof) {
            $proof['is_latest'] = $idx === 0;
            if (!empty($proof['proof_file_path'])) {
                $proof['proof_file_url'] = $this->s3Storage->createDownloadUrl((string) $proof['proof_file_path']);
            }
            unset($proof['proof_file_path']);
        }
        unset($proof);
        if (!empty($subscription['data']['payment_qr_file_path'])) {
            $subscription['data']['payment_qr_file_url'] = $this->s3Storage->createDownloadUrl((string) $subscription['data']['payment_qr_file_path']);
        }
        unset($subscription['data']['payment_qr_file_path']);
        if (!empty($subscription['data']['logo_path'])) {
            $subscription['data']['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $subscription['data']['logo_path']);
        }
        unset($subscription['data']['logo_path']);
        if (!empty($subscription['data']['cover_image_path'])) {
            $subscription['data']['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $subscription['data']['cover_image_path']);
        }
        unset($subscription['data']['cover_image_path']);

        $attachments = $this->dao->getSubscriptionReviewAttachments($this->db, $tenantId, $subscriptionId);
        if ($attachments['status'] !== 'SUCCESS') {
            return $this->propagateFailure($attachments, 'AdminServices::getSubscriptionForReview');
        }
        $attachmentsByHistoryId = [];
        foreach ($attachments['data'] as &$att) {
            if (!empty($att['file_path'])) {
                $att['file_url'] = $this->s3Storage->createDownloadUrl((string) $att['file_path']);
            }
            unset($att['file_path']);
            $histId = isset($att['review_history_id']) && $att['review_history_id'] !== null
                ? (int) $att['review_history_id']
                : 0;
            if ($histId > 0) {
                $attachmentsByHistoryId[$histId][] = $att;
            }
        }
        unset($att);

        $history = $this->dao->getSubscriptionReviewHistory($this->db, $tenantId, $subscriptionId);
        if ($history['status'] !== 'SUCCESS') {
            return $this->propagateFailure($history, 'AdminServices::getSubscriptionForReview');
        }
        foreach ($history['data'] as &$histItem) {
            $hId = (int) ($histItem['id'] ?? 0);
            $histItem['attachments'] = $attachmentsByHistoryId[$hId] ?? [];
        }
        unset($histItem);

        $upgradeFromId = $this->positiveInt($subscription['data']['upgrade_from_subscription_id'] ?? null);
        $comparison = $this->dao->getSubscriptionComparisonContext(
            $this->db,
            $tenantId,
            $subscriptionId,
            $upgradeFromId,
        );
        $currentSubscription = ($comparison['status'] === 'SUCCESS' && $comparison['data'] !== [])
            ? $comparison['data']
            : null;

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'subscription' => $subscription['data'],
            'current_subscription' => $currentSubscription,
            'proofs' => $proofs['data'],
            'attachments' => $attachments['data'],
            'review_history' => $history['data'],
        ];
        return $resArr;
    }

    private function generateAdminSubscriptionAttachmentUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::generateAdminSubscriptionAttachmentUploadUrl');
        }
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $fileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $mimeType = strtolower($this->requiredText($actionData['mime_type'] ?? '', 100) ?? '');
        $fileSize = $this->positiveInt($actionData['file_size_bytes'] ?? null);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

        if ($subscriptionId === null || $fileName === null || !isset($extensions[$mimeType])
            || $fileSize === null || $fileSize > $this->s3Storage->getMaxUploadBytes()) {
            $resArr['msgArr'][] = 'A valid subscription_id, file name, supported MIME type (JPG, PNG, WEBP, PDF) and file size up to 10 MB are required.';
            return $resArr;
        }
        $subscription = $this->dao->getSubscriptionForReview($this->db, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'AdminServices::generateAdminSubscriptionAttachmentUploadUrl');
        }
        $tenantId = (int) $subscription['data']['tenant_id'];
        $key = 'tenants/' . $tenantId . '/subscription-review-attachments/' . $subscriptionId . '/'
            . bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        $upload = $this->s3Storage->createUploadUrl($key, $mimeType);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'upload_url' => $upload['url'],
            'object_key' => $key,
            'method' => 'PUT',
            'headers' => ['Content-Type' => $mimeType],
            'expires_in' => $upload['expires_in'],
        ];
        return $resArr;
    }

    private function saveAdminSubscriptionAttachment(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::saveAdminSubscriptionAttachment');
        }
        $adminId = (int) $context['data']['user_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $originalFileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $filePath = $this->requiredText($actionData['file_path'] ?? '', 500);
        $attachmentNote = $this->nullableText($actionData['attachment_note'] ?? null, 500);
        $reviewHistoryId = $this->positiveInt($actionData['review_history_id'] ?? null);

        if ($subscriptionId === null || $originalFileName === null || $filePath === null) {
            $resArr['msgArr'][] = 'Valid subscription_id, original_file_name and server-issued file_path are required.';
            return $resArr;
        }
        $subscription = $this->dao->getSubscriptionForReview($this->db, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'AdminServices::saveAdminSubscriptionAttachment');
        }
        $tenantId = (int) $subscription['data']['tenant_id'];
        $verified = $this->verifyAdminAttachmentObject($filePath, $tenantId, $subscriptionId);
        if ($verified['status'] !== 'SUCCESS') {
            return $verified;
        }

        $transaction = $this->db->beginTransaction();
        try {
            $inserted = $this->dao->insertSubscriptionReviewAttachment(
                $this->db,
                $tenantId,
                $subscriptionId,
                $reviewHistoryId,
                $originalFileName,
                $filePath,
                (string) $verified['data']['mime_type'],
                (int) $verified['data']['file_size_bytes'],
                $attachmentNote,
                $adminId,
            );
            if ($inserted['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($inserted, 'AdminServices::saveAdminSubscriptionAttachment');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'id' => (int) $inserted['data']['id'],
                'subscription_id' => $subscriptionId,
                'tenant_id' => $tenantId,
                'original_file_name' => $originalFileName,
                'mime_type' => (string) $verified['data']['mime_type'],
                'file_size_bytes' => (int) $verified['data']['file_size_bytes'],
                'attachment_note' => $attachmentNote,
                'file_url' => $this->s3Storage->createDownloadUrl($filePath),
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function verifyAdminAttachmentObject(string $filePath, int $tenantId, int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $pattern = '/^tenants\/' . $tenantId . '\/subscription-review-attachments\/' . $subscriptionId . '\/[a-f0-9]{32}\.(jpg|png|webp|pdf)$/D';
        if (str_starts_with($filePath, '/') || str_contains($filePath, '..')
            || preg_match('/^[a-z]+:\/\//i', $filePath)
            || preg_match($pattern, $filePath) !== 1) {
            $resArr['msgArr'][] = 'A tenant-scoped server-issued review attachment path is required.';
            return $resArr;
        }
        try {
            $stored = $this->s3Storage->headObject($filePath);
            $mime = strtolower((string) ($stored['ContentType'] ?? ''));
            $bytes = (int) ($stored['ContentLength'] ?? 0);
            $signature = $this->s3Storage->getObjectPrefix($filePath);
            $valid = match ($mime) {
                'image/jpeg' => str_starts_with($signature, "\xFF\xD8\xFF"),
                'image/png' => str_starts_with($signature, "\x89PNG\r\n\x1A\n"),
                'image/webp' => str_starts_with($signature, 'RIFF') && substr($signature, 8, 4) === 'WEBP',
                'application/pdf' => str_starts_with($signature, '%PDF-'),
                default => false,
            };
            $expectedExt = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
                default => '',
            };
            if (!$valid || $expectedExt !== strtolower(pathinfo($filePath, PATHINFO_EXTENSION))
                || $bytes < 1 || $bytes > $this->s3Storage->getMaxUploadBytes()) {
                $resArr['msgArr'][] = 'The uploaded review attachment failed file type, content signature or file size verification.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'mime_type' => $mime,
                'file_size_bytes' => $bytes,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            $this->logger->warning('Admin subscription review attachment verification failed.', [
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'exception' => $exception,
            ]);
            $resArr['msgArr'][] = 'The uploaded review attachment could not be verified in storage.';
            return $resArr;
        }
    }

    private function listAdminPlans(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::listAdminPlans');
        }
        $result = $this->dao->getAllPlans($this->db);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::listAdminPlans');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $result['data']];
        return $resArr;
    }

    private function createAdminPlan(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::createAdminPlan');
        }
        $adminId = (int) $context['data']['user_id'];
        $planCode = strtoupper(trim((string) ($actionData['plan_code'] ?? '')));
        $planName = $this->requiredText($actionData['plan_name'] ?? '', 100);
        $description = $this->nullableText($actionData['description'] ?? null, 500);
        $billingCycle = strtoupper(trim((string) ($actionData['billing_cycle'] ?? 'QUARTERLY')));
        $price = isset($actionData['price']) && is_numeric($actionData['price']) && (float) $actionData['price'] >= 0
            ? (float) $actionData['price']
            : null;
        $currency = strtoupper(trim((string) ($actionData['currency'] ?? 'INR')));
        $planStatus = strtoupper(trim((string) ($actionData['plan_status'] ?? 'ACTIVE')));
        $entitlements = is_array($actionData['entitlements'] ?? null) ? $actionData['entitlements'] : [];

        if ($planCode === '' || strlen($planCode) > 50 || !preg_match('/^[A-Z0-9_]+$/', $planCode)) {
            $resArr['msgArr'][] = 'A valid alphanumeric plan_code is required (uppercase letters, numbers, underscores).';
            return $resArr;
        }
        if ($planName === null || $price === null || !in_array($billingCycle, ['QUARTERLY', 'YEARLY', 'MONTHLY'], true)) {
            $resArr['msgArr'][] = 'Valid plan_name, non-negative price, and valid billing_cycle (QUARTERLY/YEARLY) are required.';
            return $resArr;
        }
        if (!in_array($planStatus, ['ACTIVE', 'INACTIVE'], true)) {
            $planStatus = 'ACTIVE';
        }

        $result = $this->dao->createPlan(
            $this->db, $planCode, $planName, $description, $billingCycle,
            $price, $currency, $planStatus, $entitlements, $adminId,
        );
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::createAdminPlan');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function updateAdminPlan(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::updateAdminPlan');
        }
        $adminId = (int) $context['data']['user_id'];
        $planId = $this->positiveInt($actionData['plan_id'] ?? null);
        if ($planId === null) {
            $resArr['msgArr'][] = 'A valid plan_id is required.';
            return $resArr;
        }
        $planName = $this->requiredText($actionData['plan_name'] ?? '', 100);
        $description = $this->nullableText($actionData['description'] ?? null, 500);
        $price = isset($actionData['price']) && is_numeric($actionData['price']) && (float) $actionData['price'] >= 0
            ? (float) $actionData['price']
            : null;
        $planStatus = strtoupper(trim((string) ($actionData['plan_status'] ?? 'ACTIVE')));
        $entitlements = is_array($actionData['entitlements'] ?? null) ? $actionData['entitlements'] : [];
        if ($planName === null || $price === null || !in_array($planStatus, ['ACTIVE', 'INACTIVE'], true)) {
            $resArr['msgArr'][] = 'Valid plan_name, non-negative price, and plan_status (ACTIVE/INACTIVE) are required.';
            return $resArr;
        }
        $result = $this->dao->updatePlan($this->db, $planId, $planName, $description, $price, $planStatus, $adminId, $entitlements);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::updateAdminPlan');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function getCurrentPaymentQrConfig(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getCurrentPaymentQrConfig');
        }
        $result = $this->dao->getActivePaymentQrConfig($this->db);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::getCurrentPaymentQrConfig');
        }
        if ($result['data'] !== []) {
            $result['data']['qr_url'] = $this->s3Storage->createDownloadUrl((string) $result['data']['qr_file_path']);
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function generatePaymentQrUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::generatePaymentQrUploadUrl');
        }
        $fileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $mimeType = strtolower($this->requiredText($actionData['mime_type'] ?? '', 100) ?? '');
        $fileSize = $this->positiveInt($actionData['file_size_bytes'] ?? null);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($fileName === null || !isset($extensions[$mimeType]) || $fileSize === null
            || $fileSize > $this->s3Storage->getMaxUploadBytes()) {
            $resArr['msgArr'][] = 'A valid QR image (JPG, PNG or WEBP) up to 10 MB is required.';
            return $resArr;
        }
        $key = 'platform/payment-qr/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        $upload = $this->s3Storage->createUploadUrl($key, $mimeType);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'upload_url' => $upload['url'], 'object_key' => $key, 'method' => 'PUT',
            'headers' => ['Content-Type' => $mimeType], 'expires_in' => $upload['expires_in'],
        ];
        return $resArr;
    }

    private function savePaymentQrConfig(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::savePaymentQrConfig');
        }
        $payee = $this->requiredText($actionData['payee_name'] ?? '', 150);
        $upi = $this->requiredText($actionData['upi_id'] ?? '', 150);
        $path = $this->requiredText($actionData['qr_file_path'] ?? '', 500);
        $instructions = $this->nullableText($actionData['payment_instructions'] ?? null, 1000);
        if ($payee === null || $upi === null || $path === null
            || preg_match('/^platform\/payment-qr\/[a-f0-9]{32}\.(jpg|png|webp)$/D', $path) !== 1
            || !preg_match('/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+$/', $upi)) {
            $resArr['msgArr'][] = 'Valid payee_name, UPI ID and server-issued QR image path are required.';
            return $resArr;
        }
        try {
            $stored = $this->s3Storage->headObject($path);
            $mime = strtolower((string) ($stored['ContentType'] ?? ''));
            $bytes = (int) ($stored['ContentLength'] ?? 0);
            $signature = $this->s3Storage->getObjectPrefix($path);
            $valid = match ($mime) {
                'image/jpeg' => str_starts_with($signature, "\xFF\xD8\xFF"),
                'image/png' => str_starts_with($signature, "\x89PNG\r\n\x1A\n"),
                'image/webp' => str_starts_with($signature, 'RIFF') && substr($signature, 8, 4) === 'WEBP',
                default => false,
            };
            if (!$valid || $bytes < 1 || $bytes > $this->s3Storage->getMaxUploadBytes()
                || pathinfo($path, PATHINFO_EXTENSION) !== match ($mime) {
                    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => '',
                }) {
                $resArr['msgArr'][] = 'The uploaded QR image failed storage verification.';
                return $resArr;
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Platform payment QR verification failed.', ['exception' => $exception]);
            $resArr['msgArr'][] = 'The uploaded QR image could not be verified in storage.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $result = $this->dao->insertPaymentQrConfig(
                $this->db, $payee, $upi, $path, $instructions, (int) $context['data']['user_id'],
            );
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'AdminServices::savePaymentQrConfig');
            }
            $transaction->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) $transaction->rollBack();
            throw $exception;
        }
    }

    private function getActiveSubscriptions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getActiveSubscriptions');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getActiveSubscriptions($this->db, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getActiveSubscriptions');
        }
        $count = $this->dao->countActiveSubscriptions($this->db);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getActiveSubscriptions');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function manageSubscriptionDecision(array $actionData, bool $approve): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'subscription.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::manageSubscriptionDecision');
        }
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $subscription = $this->dao->getSubscriptionForReview($this->db, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'AdminServices::manageSubscriptionDecision');
        }
        $subscriptionData = $subscription['data'];
        $currentStatus = (string) ($subscriptionData['subscription_status'] ?? '');
        if ($currentStatus !== 'PENDING') {
            if ($approve && $currentStatus === 'ACTIVE' && is_string($subscriptionData['bcn'] ?? null)
                && $subscriptionData['bcn'] !== '') {
                return [
                    'status' => 'SUCCESS',
                    'msgArr' => [],
                    'data' => [
                        'subscription_id' => $subscriptionId,
                        'subscription_status' => 'ACTIVE',
                        'bcn' => $subscriptionData['bcn'],
                    ],
                ];
            }
            $resArr['msgArr'][] = 'Only pending subscriptions can be approved or rejected.';
            return $resArr;
        }
        $tenantId = (int) $subscriptionData['tenant_id'];
        $adminId = (int) $context['data']['user_id'];
        $reason = $this->requiredText($actionData['reason'] ?? '', 500);
        if ($reason === null) {
            $resArr['msgArr'][] = $approve
                ? 'An approval reason or verification comment is required.'
                : 'A rejection reason is required.';
            return $resArr;
        }
        $planId = $approve ? $this->positiveInt($subscriptionData['plan_id'] ?? null) : null;
        if ($approve && $planId === null) {
            $resArr['msgArr'][] = 'The subscription has no valid plan ID and cannot be approved.';
            return $resArr;
        }

        $inlineAttachmentPath = $this->nullableText($actionData['attachment_file_path'] ?? null, 500);
        $inlineAttachmentName = $this->nullableText($actionData['attachment_original_file_name'] ?? null, 255);
        $inlineAttachmentNote = $this->nullableText($actionData['attachment_note'] ?? null, 500);
        $inlineVerified = null;
        if ($inlineAttachmentPath !== null) {
            if ($inlineAttachmentName === null) {
                $resArr['msgArr'][] = 'attachment_original_file_name is required when attaching a supporting document.';
                return $resArr;
            }
            $verified = $this->verifyAdminAttachmentObject($inlineAttachmentPath, $tenantId, $subscriptionId);
            if ($verified['status'] !== 'SUCCESS') {
                return $verified;
            }
            $inlineVerified = $verified['data'];
        }

        $transaction = $this->db->beginTransaction();
        try {
            $billingCycle = (string) ($subscriptionData['billing_cycle'] ?? 'QUARTERLY');
            $startsOn = '';
            $endsOn = '';
            if ($approve) {
                $proofs = $this->dao->getSubscriptionProofs($this->db, $tenantId, $subscriptionId);
                if ($proofs['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($proofs, 'AdminServices::manageSubscriptionDecision');
                }
                $hasPendingProof = false;
                foreach ($proofs['data'] as $proof) {
                    if (($proof['review_status'] ?? '') === 'PENDING') {
                        $hasPendingProof = true;
                        break;
                    }
                }
                if (!$hasPendingProof) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'A pending payment proof must be reviewed before approving the subscription.';
                    return $resArr;
                }
                // Authoritative approval instant generated server-side in UTC (client cannot override starts_on)
                $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $startsOn = $now->format('Y-m-d H:i:s');

                $calculatedEnd = $this->calculateSubscriptionEnd($now, $billingCycle);

                $overrideEndsOn = $this->dateTimeText($actionData['ends_on'] ?? null);
                if ($overrideEndsOn !== null && $overrideEndsOn !== $calculatedEnd->format('Y-m-d H:i:s')) {
                    if (strtotime($overrideEndsOn) <= strtotime($startsOn)) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'The subscription end date must be later than the approval start date.';
                        return $resArr;
                    }
                    $endsOn = $overrideEndsOn;
                } else {
                    $endsOn = $calculatedEnd->format('Y-m-d H:i:s');
                }
                $upgradeFromSubscriptionId = $this->positiveInt($subscriptionData['upgrade_from_subscription_id'] ?? null);
                if ($upgradeFromSubscriptionId !== null) {
                    if ($upgradeFromSubscriptionId === $subscriptionId) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'A subscription cannot replace itself.';
                        return $resArr;
                    }
                    $previous = $this->dao->getSubscriptionForReview($this->db, $upgradeFromSubscriptionId);
                    if ($previous['status'] !== 'SUCCESS' || $previous['data'] === []
                        || (int) $previous['data']['tenant_id'] !== $tenantId
                        || !in_array($previous['data']['subscription_status'] ?? '', ['ACTIVE', 'EXPIRED'], true)) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'The subscription being replaced is no longer eligible.';
                        return $resArr;
                    }
                }
                $result = $this->dao->approveSubscription(
                    $this->db,
                    $subscriptionId,
                    $tenantId,
                    $adminId,
                    $startsOn,
                    $endsOn,
                    $reason,
                    $upgradeFromSubscriptionId,
                );
            } else {
                $result = $this->dao->rejectSubscription($this->db, $subscriptionId, $tenantId, $adminId, $reason);
            }

            if ($result['status'] !== 'SUCCESS') {
                if ($approve) {
                    $latest = $this->dao->getSubscriptionBcnState($this->db, $subscriptionId, $tenantId);
                    $latestData = $latest['data'] ?? [];
                    if ($latest['status'] === 'SUCCESS'
                        && ($latestData['subscription_status'] ?? '') === 'ACTIVE'
                        && is_string($latestData['bcn'] ?? null) && $latestData['bcn'] !== '') {
                        $transaction->rollBack();
                        return [
                            'status' => 'SUCCESS',
                            'msgArr' => [],
                            'data' => [
                                'subscription_id' => $subscriptionId,
                                'subscription_status' => 'ACTIVE',
                                'bcn' => $latestData['bcn'],
                            ],
                        ];
                    }
                }
                $transaction->rollBack();
                return $this->propagateFailure($result, 'AdminServices::manageSubscriptionDecision');
            }

            $reviewHistoryId = (int) ($result['data']['review_history_id'] ?? 0);
            if ($reviewHistoryId > 0) {
                $linked = $this->dao->linkReviewAttachmentsToHistory(
                    $this->db,
                    $tenantId,
                    $subscriptionId,
                    $reviewHistoryId,
                    $adminId,
                );
                if ($linked['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($linked, 'AdminServices::manageSubscriptionDecision');
                }
                if ($inlineAttachmentPath !== null && $inlineAttachmentName !== null && is_array($inlineVerified)) {
                    $savedAtt = $this->dao->insertSubscriptionReviewAttachment(
                        $this->db,
                        $tenantId,
                        $subscriptionId,
                        $reviewHistoryId,
                        $inlineAttachmentName,
                        $inlineAttachmentPath,
                        (string) $inlineVerified['mime_type'],
                        (int) $inlineVerified['file_size_bytes'],
                        $inlineAttachmentNote,
                        $adminId,
                    );
                    if ($savedAtt['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $this->propagateFailure($savedAtt, 'AdminServices::manageSubscriptionDecision');
                    }
                }
            }

            if ($approve) {
                $serialResult = $this->dao->allocateBcnSerial($this->db, $adminId);
                if ($serialResult['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($serialResult, 'AdminServices::manageSubscriptionDecision');
                }
                $expiry = new DateTimeImmutable($endsOn);
                $planSegment = str_pad((string) $planId, 2, '0', STR_PAD_LEFT);
                $serialSegment = str_pad((string) $serialResult['data']['serial'], 5, '0', STR_PAD_LEFT);
                $bcn = 'BCN-' . $expiry->format('ym') . $planSegment . '-' . $serialSegment;
                $savedBcn = $this->dao->saveSubscriptionBcn($this->db, $subscriptionId, $tenantId, $bcn, $adminId);
                if ($savedBcn['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($savedBcn, 'AdminServices::manageSubscriptionDecision');
                }
                $result['data']['bcn'] = $bcn;
                $result['data']['starts_on'] = $startsOn;
                $result['data']['ends_on'] = $endsOn;
                $result['data']['billing_cycle'] = $billingCycle;
                $result['data']['approval_reason'] = $reason;
            } else {
                $result['data']['rejection_reason'] = $reason;
            }

            $transaction->commit();
            $this->notificationServices->dispatchEvent([
                'notification_type' => $approve ? 'SUBSCRIPTION_APPROVED' : 'SUBSCRIPTION_REJECTED',
                'title' => $approve ? 'Subscription approved' : 'Subscription payment proof rejected',
                'message' => $approve
                    ? 'Your subscription #' . $subscriptionId . ' is now active.'
                    : ('Your subscription #' . $subscriptionId . ' was rejected: ' . $reason),
                'tenant_id' => $tenantId,
                'actor_user_id' => $adminId,
                'exclude_user_id' => $adminId,
                'reference_type' => 'SUBSCRIPTION',
                'reference_id' => $subscriptionId,
                'route' => '/dashboard/subscription',
                'tenant_owners' => true,
            ]);
            return $result;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function getAdminCategories(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getAdminCategories');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $search = $this->filterText($actionData['search'] ?? '', 100);
        $rows = $this->dao->getCategories($this->db, $search, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getAdminCategories');
        }
        $count = $this->dao->countCategories($this->db, $search);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getAdminCategories');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getCategoryStatistics(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getCategoryStatistics');
        }
        $categoryId = $this->positiveInt($actionData['category_id'] ?? null);
        if ($categoryId === null) {
            $resArr['msgArr'][] = 'A valid category_id is required.';
            return $resArr;
        }
        $result = $this->dao->getCategoryStatistics($this->db, $categoryId);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::getCategoryStatistics');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function manageCategory(array $actionData, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $permissionCode = match ($operation) {
            'create' => 'admin.create',
            'update' => 'admin.update',
            'delete' => 'admin.delete',
            default => '',
        };
        $context = $this->platformContext($actionData, $permissionCode);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::manageCategory');
        }
        $adminId = (int) $context['data']['user_id'];
        $categoryId = $this->positiveInt($actionData['category_id'] ?? null);
        if ($operation !== 'create' && $categoryId === null) {
            $resArr['msgArr'][] = 'A valid category_id is required.';
            return $resArr;
        }
        if ($operation === 'delete') {
            $dependencies = $this->dao->hasCategoryDependencies($this->db, $categoryId);
            if ($dependencies['status'] !== 'SUCCESS') {
                return $this->propagateFailure($dependencies, 'AdminServices::manageCategory');
            }
            if ($dependencies['data'] !== []) {
                $resArr['msgArr'][] = 'Category cannot be deleted while active businesses or products reference it.';
                return $resArr;
            }
            return $this->dao->softDeleteCategory($this->db, $categoryId, $adminId);
        }
        $code = strtoupper($this->requiredText($actionData['category_code'] ?? '', 50) ?? '');
        $name = $this->requiredText($actionData['category_name'] ?? '', 120);
        $type = strtoupper($this->requiredText($actionData['category_type'] ?? '', 20) ?? '');
        $description = $this->filterText($actionData['description'] ?? '', 500);
        $parentId = $this->positiveInt($actionData['parent_category_id'] ?? null);
        $displayOrder = $this->integerValue($actionData['display_order'] ?? 0);
        if ($code === '' || $name === null || !in_array($type, ['BUSINESS', 'PRODUCT'], true)
            || $displayOrder === null || $displayOrder < 0
        ) {
            $resArr['msgArr'][] = 'category_code, category_name, category_type (BUSINESS or PRODUCT) and non-negative display_order are required.';
            return $resArr;
        }
        if ($parentId !== null && $categoryId !== null && $parentId === $categoryId) {
            $resArr['msgArr'][] = 'A category cannot be its own parent.';
            return $resArr;
        }
        $codeCheck = $this->dao->isCategoryCodeAvailable($this->db, $code, $categoryId ?? 0);
        if ($codeCheck['status'] !== 'SUCCESS') {
            return $this->propagateFailure($codeCheck, 'AdminServices::manageCategory');
        }
        if ($codeCheck['data'] !== []) {
            $resArr['msgArr'][] = 'category_code is already in use.';
            return $resArr;
        }
        if ($operation === 'create') {
            return $this->dao->insertCategory($this->db, $parentId, $code, $name, $type, $description, $displayOrder, $adminId);
        }
        return $this->dao->updateCategory($this->db, $categoryId, $parentId, $code, $name, $type, $description, $displayOrder, $adminId);
    }

    private function getAdminAnalyticsSummary(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'report.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getAdminAnalyticsSummary');
        }
        $result = $this->dao->getAnalyticsSummary($this->db);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::getAdminAnalyticsSummary');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function getAdminAnalyticsTrends(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'report.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getAdminAnalyticsTrends');
        }
        $startDate = $this->dateText($actionData['start_date'] ?? null);
        $endDate = $this->dateText($actionData['end_date'] ?? null);
        if ($startDate === null || $endDate === null || $endDate < $startDate
            || (strtotime($endDate) - strtotime($startDate)) > (366 * 86400)
        ) {
            $resArr['msgArr'][] = 'Valid start_date and end_date within a 366-day range are required.';
            return $resArr;
        }
        $result = $this->dao->getAnalyticsTrends($this->db, $startDate, $endDate);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::getAdminAnalyticsTrends');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $result['data']];
        return $resArr;
    }

    private function getPlatformAnalyticsDashboard(array $actionData): array
    {
        return $this->buildPlatformAnalyticsPayload($actionData, false);
    }

    private function exportPlatformAnalytics(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $format = strtolower(trim((string) ($actionData['format'] ?? 'csv')));
        if (!in_array($format, ['pdf', 'xlsx', 'excel', 'csv'], true)) {
            $resArr['msgArr'][] = 'Invalid export format. Allowed: pdf, xlsx, csv.';
            return $resArr;
        }
        $built = $this->buildPlatformAnalyticsPayload($actionData, true);
        if ($built['status'] !== 'SUCCESS') {
            return $built;
        }

        try {
            $d = $built['data'];
            $sec = $d['sections'] ?? [];
            $exportReport = [
                'business_name' => 'BBG Platform Administration',
                'currency' => 'INR',
                'timezone' => $d['reporting_period']['timezone'] ?? 'UTC',
                'date_from' => $d['reporting_period']['date_from'] ?? null,
                'date_to' => $d['reporting_period']['date_to'] ?? null,
                'generated_at' => $d['generated_at'] ?? gmdate('c'),
                'sales' => !empty($sec['commerce']) ? [
                    'summary' => [
                        'total_sales' => $sec['commerce']['summary']['total_gmv'] ?? 0,
                        'total_orders' => $sec['commerce']['summary']['total_orders'] ?? 0,
                        'avg_order_value' => $sec['commerce']['summary']['avg_order_value'] ?? 0,
                    ],
                    'daily_trend' => [],
                ] : null,
                'customers' => !empty($sec['users']) ? [
                    'summary' => [
                        'total_customers' => $sec['users']['summary']['total_users'] ?? 0,
                        'new_customers' => $sec['users']['summary']['new_users'] ?? 0,
                        'returning_customers' => 0,
                    ],
                    'top_customers' => [],
                ] : null,
                'operations' => !empty($sec['commerce']['order_lifecycle']) ? [
                    'order_lifecycle' => $sec['commerce']['order_lifecycle'],
                    'enquiry_funnel' => null,
                ] : null,
            ];
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = AnalyticsExportBuilder::build($format, $exportReport);
            return $resArr;
        } catch (Throwable $e) {
            $this->logger->error('AdminServices::exportPlatformAnalytics failed.', ['exception' => $e]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Unable to export platform analytics.';
            return $resArr;
        }
    }

    private function buildPlatformAnalyticsPayload(array $actionData, bool $requireExport): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'report.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::buildPlatformAnalyticsPayload');
        }
        $userId = (int) $context['data']['user_id'];
        $canExport = $this->hasPlatformPerm($userId, 'report.create');
        if ($requireExport && !$canExport) {
            $resArr['msgArr'][] = 'report.create platform permission is required to export analytics.';
            return $resArr;
        }

        $range = $this->resolveAnalyticsDateRange($actionData);
        if ($range['error'] !== null) {
            $resArr['msgArr'][] = $range['error'];
            return $resArr;
        }

        $perms = [
            'dashboard' => true,
            'users' => $this->hasPlatformPerm($userId, 'user.view'),
            'businesses' => $this->hasPlatformPerm($userId, 'business.view'),
            'subscriptions' => $this->hasPlatformPerm($userId, 'subscription.view'),
            'commerce' => $this->hasPlatformPerm($userId, 'order.view') || $this->hasPlatformPerm($userId, 'admin.view'),
            'moderation' => $this->hasPlatformPerm($userId, 'admin.view'),
            'export' => $canExport,
        ];

        $dash = $this->dao->getPlatformAnalyticsDashboard(
            $this->db,
            $range['date_from'],
            $range['date_to'],
            $range['prev_from'],
            $range['prev_to'],
            $perms,
        );
        if ($dash['status'] !== 'SUCCESS') {
            return $this->propagateFailure($dash, 'AdminServices::buildPlatformAnalyticsPayload');
        }

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'currency' => 'INR',
            'generated_at' => gmdate('c'),
            'reporting_period' => [
                'preset' => $range['period'],
                'date_from' => $range['date_from'],
                'date_to' => $range['date_to'],
                'previous_from' => $range['prev_from'],
                'previous_to' => $range['prev_to'],
                'inclusive' => true,
                'timezone' => date_default_timezone_get() ?: 'UTC',
            ],
            'permissions' => $perms,
            'sections' => $dash['data']['sections'] ?? [],
            'trends' => $dash['data']['trends'] ?? [],
        ];
        return $resArr;
    }

    private function hasPlatformPerm(int $userId, string $code): bool
    {
        $res = $this->dao->hasPlatformPermission($this->db, $userId, $code);
        return $res['status'] === 'SUCCESS' && $res['data'] !== [];
    }

    /**
     * @return array{period:string,date_from:?string,date_to:?string,prev_from:?string,prev_to:?string,error:?string}
     */
    private function resolveAnalyticsDateRange(array $actionData): array
    {
        $rawFrom = $actionData['date_from'] ?? null;
        $rawTo = $actionData['date_to'] ?? null;
        $dateFrom = $this->dateText($rawFrom);
        $dateTo = $this->dateText($rawTo);
        if (($rawFrom !== null && $rawFrom !== '' && $dateFrom === null)
            || ($rawTo !== null && $rawTo !== '' && $dateTo === null)
        ) {
            return ['period' => 'custom', 'date_from' => null, 'date_to' => null, 'prev_from' => null, 'prev_to' => null, 'error' => 'Invalid date format. Use YYYY-MM-DD.'];
        }
        if (($dateFrom !== null && $dateTo === null) || ($dateFrom === null && $dateTo !== null)) {
            return ['period' => 'custom', 'date_from' => null, 'date_to' => null, 'prev_from' => null, 'prev_to' => null, 'error' => 'Both start and end dates are required for a custom range.'];
        }
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            return ['period' => 'custom', 'date_from' => null, 'date_to' => null, 'prev_from' => null, 'prev_to' => null, 'error' => 'Start date cannot be after end date.'];
        }

        $period = strtolower(trim((string) ($actionData['period'] ?? '30d')));
        $today = date('Y-m-d');
        if ($dateFrom === null && $dateTo === null) {
            switch ($period) {
                case 'today':
                    $dateFrom = $today;
                    $dateTo = $today;
                    break;
                case 'yesterday':
                    $y = date('Y-m-d', strtotime('-1 day'));
                    $dateFrom = $y;
                    $dateTo = $y;
                    break;
                case '7d':
                case '30d':
                case '90d':
                    $days = (int) substr($period, 0, -1) - 1;
                    $dateTo = $today;
                    $dateFrom = date('Y-m-d', strtotime("-{$days} days"));
                    break;
                case 'this_month':
                    $dateFrom = date('Y-m-01');
                    $dateTo = $today;
                    break;
                case 'previous_month':
                    $dateFrom = date('Y-m-01', strtotime('first day of last month'));
                    $dateTo = date('Y-m-t', strtotime('last day of last month'));
                    break;
                case 'this_year':
                    $dateFrom = date('Y-01-01');
                    $dateTo = $today;
                    break;
                case 'all':
                    return ['period' => 'all', 'date_from' => null, 'date_to' => null, 'prev_from' => null, 'prev_to' => null, 'error' => null];
                default:
                    $period = '30d';
                    $dateTo = $today;
                    $dateFrom = date('Y-m-d', strtotime('-29 days'));
                    break;
            }
        } else {
            $period = 'custom';
        }

        $spanDays = max(0, (int) floor((strtotime($dateTo) - strtotime($dateFrom)) / 86400));
        $prevTo = date('Y-m-d', strtotime($dateFrom . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($prevTo . " -{$spanDays} days"));

        return [
            'period' => $period,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'prev_from' => $prevFrom,
            'prev_to' => $prevTo,
            'error' => null,
        ];
    }

    private function getModerationQueue(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getModerationQueue');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getModerationQueue($this->db, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getModerationQueue');
        }
        $count = $this->dao->countModerationQueue($this->db);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getModerationQueue');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getModerationHistory(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getModerationHistory');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getModerationHistory($this->db, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::getModerationHistory');
        }
        $count = $this->dao->countModerationHistory($this->db);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'AdminServices::getModerationHistory');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function manageModerationAction(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::manageModerationAction');
        }
        $reportId = $this->positiveInt($actionData['report_id'] ?? null);
        $actionType = strtoupper($this->filterText($actionData['action_type'] ?? '', 30));
        $reason = $this->requiredText($actionData['reason'] ?? '', 500);
        if ($reportId === null || $reason === null
            || !in_array($actionType, ['UNPUBLISH_POST', 'UNPUBLISH_PRODUCT', 'DISMISS_REPORT'], true)
        ) {
            $resArr['msgArr'][] = 'report_id, reason and a supported action_type are required.';
            return $resArr;
        }
        $report = $this->dao->getModerationReport($this->db, $reportId);
        if ($report['status'] !== 'SUCCESS' || $report['data'] === []) {
            return $this->propagateFailure($report, 'AdminServices::manageModerationAction');
        }
        if (($report['data']['report_status'] ?? '') !== 'OPEN') {
            $resArr['msgArr'][] = 'Only open reports can be moderated.';
            return $resArr;
        }
        $contentType = (string) $report['data']['content_type'];
        if (($actionType === 'UNPUBLISH_POST' && $contentType !== 'POST')
            || ($actionType === 'UNPUBLISH_PRODUCT' && $contentType !== 'PRODUCT')
        ) {
            $resArr['msgArr'][] = 'Moderation action does not match the reported content type.';
            return $resArr;
        }
        $adminId = (int) $context['data']['user_id'];
        $tenantId = $report['data']['tenant_id'] === null ? null : (int) $report['data']['tenant_id'];
        $transaction = $this->db->beginTransaction();
        try {
            if ($actionType !== 'DISMISS_REPORT') {
                $contentResult = $this->dao->updateReportedContent(
                    $this->db, $contentType, (int) $report['data']['content_id'], $adminId, $actionType,
                );
                if ($contentResult['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($contentResult, 'AdminServices::manageModerationAction');
                }
            }
            $reportStatus = $actionType === 'DISMISS_REPORT' ? 'DISMISSED' : 'RESOLVED';
            $statusResult = $this->dao->updateReportStatus($this->db, $reportId, $adminId, $reportStatus);
            if ($statusResult['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($statusResult, 'AdminServices::manageModerationAction');
            }
            $log = $this->dao->insertModerationLog(
                $this->db, $tenantId, $adminId, $contentType, (int) $report['data']['content_id'], $actionType, $reason,
            );
            if ($log['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($log, 'AdminServices::manageModerationAction');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['report_id' => $reportId, 'report_status' => $reportStatus, 'action_type' => $actionType];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function getSafeSystemHealth(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getSafeSystemHealth');
        }
        $result = $this->dao->healthCheck($this->db);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'AdminServices::getSafeSystemHealth');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'database_status' => ((int) ($result['data']['database_ok'] ?? 0)) === 1 ? 'UP' : 'UNKNOWN',
            'checked_on' => $result['data']['checked_on'] ?? null,
            'php_version' => PHP_VERSION,
        ];
        return $resArr;
    }

    private function platformContext(array $actionData, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'AdminServices::platformContext');
        }
        $permission = $this->dao->hasPlatformPermission($this->db, (int) $principal['data']['user_id'], $permissionCode);
        if ($permission['status'] !== 'SUCCESS') {
            return $this->propagateFailure($permission, 'AdminServices::platformContext');
        }
        if ($permission['data'] === []) {
            $resArr['msgArr'][] = 'Platform permission is required for this operation.';
            return $resArr;
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['user_id' => (int) $principal['data']['user_id']];
        return $resArr;
    }

    private function dateTimeText(mixed $value): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable((string) $value))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    private function dateText(mixed $value): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
        return $date !== false && $date->format('Y-m-d') === (string) $value ? (string) $value : null;
    }

    private function requiredText(mixed $value, int $maxLength): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text !== '' && strlen($text) <= $maxLength ? $text : null;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : (strlen($text) <= $maxLength ? $text : null);
    }

    private function filterText(mixed $value, int $maxLength): string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return '';
        }
        return substr(trim((string) $value), 0, $maxLength);
    }

    private function positiveInt(mixed $value): ?int
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return $number !== false && $number > 0 ? (int) $number : null;
    }

    private function integerValue(mixed $value): ?int
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return null;
        }
        return (int) $value;
    }

    public function calculateSubscriptionEnd(DateTimeImmutable $start, string $billingCycle): DateTimeImmutable
    {
        $cycle = strtoupper(trim($billingCycle));
        $months = match ($cycle) {
            'MONTHLY' => 1,
            'QUARTERLY' => 3,
            'HALF_YEARLY' => 6,
            'YEARLY', 'ANNUAL' => 12,
            default => 3,
        };

        $startDay = (int) $start->format('d');
        $startMonth = (int) $start->format('m');
        $startYear = (int) $start->format('Y');

        $targetTotalMonths = ($startYear * 12) + ($startMonth - 1) + $months;
        $targetYear = intdiv($targetTotalMonths, 12);
        $targetMonth = ($targetTotalMonths % 12) + 1;

        $daysInTargetMonth = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $targetYear, $targetMonth), $start->getTimezone()))->format('t');
        $targetDay = min($startDay, $daysInTargetMonth);

        return $start->setDate($targetYear, $targetMonth, $targetDay);
    }

    private function propagateFailure(array $downstream, string $context): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $downstream['msgArr'][] = $context . ' returned a non-success response.';
        if (($downstream['status'] ?? '') === 'SUCCESS') {
            $downstream['status'] = 'FAILED';
            $downstream['data'] = [];
        }
        return $downstream;
    }

    private function listAdminPanQueue(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::listAdminPanQueue');
        }
        $verificationStatus = strtoupper(trim((string) ($actionData['verification_status'] ?? 'ALL')));
        $requirementStatus = strtoupper(trim((string) ($actionData['requirement_status'] ?? 'ALL')));
        $search = $this->nullableText($actionData['search'] ?? null, 120);
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 25) ?? 25);

        $rows = $this->panDao->listPanQueue(
            $this->db,
            $verificationStatus,
            $requirementStatus,
            $search,
            $pageSize,
            ($page - 1) * $pageSize,
        );
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::listAdminPanQueue');
        }

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'items' => $rows['data'],
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'count' => count($rows['data']),
            ],
        ];
        return $resArr;
    }

    private function getAdminPanDetail(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::getAdminPanDetail');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }

        $current = $this->panDao->getCurrentPanByTenant($this->db, $tenantId);
        if ($current['status'] !== 'SUCCESS') {
            return $this->propagateFailure($current, 'AdminServices::getAdminPanDetail');
        }
        $history = $this->panDao->listPanHistoryByTenant($this->db, $tenantId);
        if ($history['status'] !== 'SUCCESS') {
            return $this->propagateFailure($history, 'AdminServices::getAdminPanDetail');
        }
        $req = $this->panDao->getPanRequirementByTenant($this->db, $tenantId);
        if ($req['status'] !== 'SUCCESS') {
            return $this->propagateFailure($req, 'AdminServices::getAdminPanDetail');
        }

        $currentRow = $current['data'];
        if ($currentRow !== [] && !empty($currentRow['s3_object_key'])) {
            try {
                $currentRow['document_download_url'] = $this->s3Storage->createDownloadUrl((string) $currentRow['s3_object_key']);
            } catch (Throwable) {
                $currentRow['document_download_url'] = null;
            }
            unset($currentRow['s3_object_key']);
        }

        $includeFullPan = filter_var($actionData['include_full_pan'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($includeFullPan && $currentRow !== [] && !empty($currentRow['id'])) {
            $approveContext = $this->platformContext($actionData, 'business.approve');
            if ($approveContext['status'] !== 'SUCCESS') {
                return $this->propagateFailure($approveContext, 'AdminServices::getAdminPanDetail');
            }
            $fullRow = $this->panDao->getPanById($this->db, (int) $currentRow['id']);
            if ($fullRow['status'] === 'SUCCESS' && !empty($fullRow['data']['pan_number_encrypted'])) {
                try {
                    $currentRow['pan_full'] = $this->panCrypto->decrypt((string) $fullRow['data']['pan_number_encrypted']);
                } catch (Throwable) {
                    $resArr['msgArr'][] = 'Unable to decrypt PAN record with the configured key.';
                    return $resArr;
                }
            }
        }

        $safeHistory = array_map(static function (array $row): array {
            unset($row['s3_object_key'], $row['pan_number_encrypted'], $row['pan_fingerprint']);
            return $row;
        }, $history['data']);

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'current' => $currentRow !== [] ? $currentRow : null,
            'history' => $safeHistory,
            'requirement' => $req['data'] !== [] ? $req['data'] : [
                'tenant_id' => $tenantId,
                'requirement_status' => 'NOT_REVIEWED',
                'reason' => null,
                'due_on' => null,
                'requested_on' => null,
            ],
        ];
        return $resArr;
    }

    private function decideBusinessPan(array $actionData, string $decision): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::decideBusinessPan');
        }
        $adminUserId = (int) $context['data']['user_id'];
        $panId = $this->positiveInt($actionData['pan_id'] ?? null);
        if ($panId === null) {
            $resArr['msgArr'][] = 'A valid pan_id is required.';
            return $resArr;
        }
        $reason = $this->nullableText($actionData['reason'] ?? $actionData['rejection_reason'] ?? null, 1000);
        if ($decision === 'REJECTED' && $reason === null) {
            $resArr['msgArr'][] = 'A rejection reason is required when rejecting PAN.';
            return $resArr;
        }

        $panRow = $this->panDao->getPanById($this->db, $panId);
        if ($panRow['status'] !== 'SUCCESS' || $panRow['data'] === []) {
            $resArr['msgArr'][] = 'PAN submission record not found.';
            return $resArr;
        }
        if (strtoupper((string) ($panRow['data']['verification_status'] ?? '')) !== 'PENDING') {
            $resArr['msgArr'][] = 'Only PENDING PAN submissions can be verified or rejected.';
            return $resArr;
        }

        $update = $this->panDao->updatePanVerification(
            $this->db,
            $panId,
            $decision,
            $adminUserId,
            $decision === 'REJECTED' ? $reason : null,
        );
        if ($update['status'] !== 'SUCCESS') {
            return $this->propagateFailure($update, 'AdminServices::decideBusinessPan');
        }

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'pan_id' => $panId,
            'tenant_id' => (int) $panRow['data']['tenant_id'],
            'verification_status' => $decision,
            'rejection_reason' => $decision === 'REJECTED' ? $reason : null,
        ];
        return $resArr;
    }

    private function setBusinessPanRequirement(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'business.approve');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::setBusinessPanRequirement');
        }
        $adminUserId = (int) $context['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $requirementStatus = strtoupper(trim((string) ($actionData['requirement_status'] ?? '')));
        if (!in_array($requirementStatus, ['REQUIRED', 'NOT_REQUIRED'], true)) {
            $resArr['msgArr'][] = 'requirement_status must be REQUIRED or NOT_REQUIRED.';
            return $resArr;
        }
        $reason = $this->nullableText($actionData['reason'] ?? null, 1000);
        $dueOn = $this->nullableText($actionData['due_on'] ?? null, 20);
        if ($requirementStatus === 'REQUIRED') {
            if ($reason === null) {
                $resArr['msgArr'][] = 'A reason is required when requiring PAN from an existing business.';
                return $resArr;
            }
            if ($dueOn === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn)) {
                $resArr['msgArr'][] = 'A valid due_on date (YYYY-MM-DD) is required when requiring PAN.';
                return $resArr;
            }
        } else {
            $dueOn = null;
        }

        $saved = $this->panDao->upsertPanRequirement(
            $this->db,
            $tenantId,
            $requirementStatus,
            $reason,
            $dueOn,
            $adminUserId,
        );
        if ($saved['status'] !== 'SUCCESS') {
            return $this->propagateFailure($saved, 'AdminServices::setBusinessPanRequirement');
        }

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'tenant_id' => $tenantId,
            'requirement_status' => $requirementStatus,
            'reason' => $reason,
            'due_on' => $dueOn,
        ];
        return $resArr;
    }

    private function listPlatformContent(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::listPlatformContent');
        }
        $rows = $this->dao->listPlatformContent($this->db);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'AdminServices::listPlatformContent');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data']];
        return $resArr;
    }

    private function savePlatformContent(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->platformContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'AdminServices::savePlatformContent');
        }
        $adminUserId = (int) $context['data']['user_id'];
        $contentKey = strtolower(trim((string) ($actionData['content_key'] ?? '')));
        if ($contentKey === '' || !preg_match('/^[a-z0-9._-]{2,100}$/', $contentKey)) {
            $resArr['msgArr'][] = 'A valid content_key (lowercase alphanumeric, ., _, -) is required.';
            return $resArr;
        }
        $title = $this->nullableText($actionData['title'] ?? null, 180);
        if ($title === null) {
            $resArr['msgArr'][] = 'A non-empty title is required.';
            return $resArr;
        }
        $rawBody = is_scalar($actionData['body'] ?? null) ? (string) $actionData['body'] : '';
        $sanitizedBody = $this->sanitizePlatformHtml($rawBody);
        $publish = (bool) ($actionData['publish'] ?? false);

        return $this->dao->upsertPlatformContent(
            $this->db,
            $contentKey,
            $title,
            $sanitizedBody,
            $publish,
            $adminUserId,
        );
    }

    private function sanitizePlatformHtml(string $raw): string
    {
        $withoutDangerousTags = preg_replace('/<(script|style|iframe|object|embed|svg|form|input)[^>]*>.*?<\/\1>/is', '', $raw) ?? $raw;
        $stripped = strip_tags($withoutDangerousTags, '<p><br><strong><em><ul><ol><li><a>');
        $cleanedAttrs = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $stripped) ?? $stripped;
        return trim((string) (preg_replace('/javascript\s*:/i', '', $cleanedAttrs) ?? $cleanedAttrs));
    }
}
