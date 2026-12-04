<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\CustomerDao;
use App\Dao\EnquiryDao;
use App\Dao\TenantDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\IBlacklistServices;
use App\Services\Interfaces\IEnquiryServices;
use App\Services\Interfaces\INotificationServices;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class EnquiryServices implements IEnquiryServices
{
    public function __construct(
        private ConnectionInterface $db,
        private EnquiryDao $dao,
        private CustomerDao $customerDao,
        private TenantDao $tenantDao,
        private IAuthServices $authServices,
        private LoggerInterface $logger,
        private INotificationServices $notificationServices,
        private IBlacklistServices $blacklistServices,
    ) {}

    public function getEnquiry(array $enquiryParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($enquiryParam['actionType']) || !is_string($enquiryParam['actionType']) || $enquiryParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getEnquiry.';
            return $resArr;
        }
        if (!isset($enquiryParam['actionData']) || !is_array($enquiryParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $enquiryParam['actionData'];
        $actionData['action'] = (string) $enquiryParam['actionType'];
        try {
            switch ((string) $enquiryParam['actionType']) {
                case 'listMyEnquiries':
                    $resArr = $this->getMyEnquiries($actionData);
                    break;
                case 'getMyEnquiry':
                    $resArr = $this->getMyEnquiry($actionData);
                    break;
                case 'listTenantEnquiries':
                    $resArr = $this->getTenantEnquiries($actionData);
                    break;
                case 'getTenantEnquiry':
                    $resArr = $this->getTenantEnquiry($actionData);
                    break;
                case 'getEnquiryUpdates':
                    $resArr = $this->getEnquiryUpdates($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported enquiry read action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('EnquiryServices::getEnquiry failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Enquiry request failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    public function manageEnquiry(array $enquiryParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($enquiryParam['actionType']) || !is_string($enquiryParam['actionType']) || $enquiryParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for manageEnquiry.';
            return $resArr;
        }
        if (!isset($enquiryParam['actionData']) || !is_array($enquiryParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $enquiryParam['actionData'];
        $actionData['action'] = (string) $enquiryParam['actionType'];
        try {
            switch ((string) $enquiryParam['actionType']) {
                case 'createCustomerEnquiry':
                    $resArr = $this->manageCustomerEnquiry($actionData);
                    break;
                case 'respondToEnquiry':
                    $resArr = $this->manageTenantEnquiry($actionData, 'respond');
                    break;
                case 'closeEnquiry':
                    $resArr = $this->manageTenantEnquiry($actionData, 'close');
                    break;
                case 'reopenEnquiry':
                    $resArr = $this->manageTenantEnquiry($actionData, 'reopen');
                    break;
                case 'replyToMyEnquiry':
                    $resArr = $this->replyToMyEnquiry($actionData);
                    break;
                case 'markEnquiryRead':
                    $resArr = $this->markEnquiryRead($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported enquiry management action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('EnquiryServices::manageEnquiry failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Enquiry management failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function getMyEnquiries(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $identity = $this->customerIdentity($actionData);
        if ($identity['status'] !== 'SUCCESS') {
            return $this->propagateFailure($identity, 'EnquiryServices::getMyEnquiries');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(50, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $statusFilter = strtoupper(trim((string) ($actionData['status_filter'] ?? 'ALL')));
        $search = $this->filterText($actionData['search'] ?? '', 120);
        $rows = $this->dao->getMyEnquiries($this->db, (int) $identity['data']['id'], $pageSize, ($page - 1) * $pageSize, $statusFilter, $search);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'EnquiryServices::getMyEnquiries');
        }
        $count = $this->dao->countMyEnquiries($this->db, (int) $identity['data']['id'], $statusFilter, $search);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'EnquiryServices::getMyEnquiries');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getMyEnquiry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $identity = $this->customerIdentity($actionData);
        if ($identity['status'] !== 'SUCCESS') {
            return $this->propagateFailure($identity, 'EnquiryServices::getMyEnquiry');
        }
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        if ($enquiryId === null) {
            $resArr['msgArr'][] = 'A valid enquiry_id is required.';
            return $resArr;
        }
        $enquiry = $this->dao->getMyEnquiry($this->db, (int) $identity['data']['id'], $enquiryId);
        if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
            return $this->propagateFailure($enquiry, 'EnquiryServices::getMyEnquiry');
        }
        $afterId = $this->positiveInt($actionData['after_message_id'] ?? null);
        $beforeId = $this->positiveInt($actionData['before_message_id'] ?? null);
        $messages = $this->dao->getMessages($this->db, (int) $enquiry['data']['tenant_id'], $enquiryId, $afterId, $beforeId);
        if ($messages['status'] !== 'SUCCESS') {
            return $this->propagateFailure($messages, 'EnquiryServices::getMyEnquiry');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['enquiry' => $enquiry['data'], 'messages' => $messages['data']];
        return $resArr;
    }

    private function getTenantEnquiries(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'enquiry.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'EnquiryServices::getTenantEnquiries');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(50, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $statusFilter = strtoupper(trim((string) ($actionData['status_filter'] ?? 'ALL')));
        $search = $this->filterText($actionData['search'] ?? '', 120);
        $rows = $this->dao->getTenantEnquiries($this->db, $tenantId, $pageSize, ($page - 1) * $pageSize, $statusFilter, $search);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'EnquiryServices::getTenantEnquiries');
        }
        $count = $this->dao->countTenantEnquiries($this->db, $tenantId, $statusFilter, $search);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'EnquiryServices::getTenantEnquiries');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getTenantEnquiry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'enquiry.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'EnquiryServices::getTenantEnquiry');
        }
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        if ($enquiryId === null) {
            $resArr['msgArr'][] = 'A valid enquiry_id is required.';
            return $resArr;
        }
        $enquiry = $this->dao->getTenantEnquiry($this->db, (int) $context['data']['tenant_id'], $enquiryId);
        if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
            return $this->propagateFailure($enquiry, 'EnquiryServices::getTenantEnquiry');
        }
        $afterId = $this->positiveInt($actionData['after_message_id'] ?? null);
        $beforeId = $this->positiveInt($actionData['before_message_id'] ?? null);
        $messages = $this->dao->getMessages($this->db, (int) $context['data']['tenant_id'], $enquiryId, $afterId, $beforeId);
        if ($messages['status'] !== 'SUCCESS') {
            return $this->propagateFailure($messages, 'EnquiryServices::getTenantEnquiry');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['enquiry' => $enquiry['data'], 'messages' => $messages['data']];
        return $resArr;
    }

    private function manageCustomerEnquiry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $token = trim((string) ($actionData['_accessToken'] ?? ''));
        $userId = null;
        $fullName = '';
        $email = null;
        $mobile = null;

        if ($token !== '') {
            $principal = $this->principal($actionData);
            if ($principal['status'] !== 'SUCCESS') {
                return $this->propagateFailure($principal, 'EnquiryServices::manageCustomerEnquiry');
            }
            $profile = $this->authServices->getAuth([
                'actionType' => 'getProfile',
                'actionData' => ['action' => 'getProfile', '_accessToken' => $token],
            ]);
            if ($profile['status'] !== 'SUCCESS') {
                return $this->propagateFailure($profile, 'EnquiryServices::manageCustomerEnquiry');
            }
            $userId = (int) $principal['data']['user_id'];
            $fullName = trim((string) ($profile['data']['full_name'] ?? ''));
            $email = $this->nullableText($profile['data']['email'] ?? null);
            $mobile = $this->nullableText($profile['data']['mobile'] ?? null);
        } else {
            $fullName = $this->filterText($actionData['full_name'] ?? '', 150);
            $rawMobile = $this->nullableText($actionData['mobile'] ?? null);
            $rawEmail = $this->nullableText($actionData['email'] ?? null);
            $mobileDigits = $rawMobile !== null ? (preg_replace('/\D+/', '', $rawMobile) ?? '') : '';
            $mobile = ($rawMobile !== null && strlen($mobileDigits) >= 8 && strlen($mobileDigits) <= 15)
                ? mb_substr(trim($rawMobile), 0, 25)
                : null;
            if ($rawMobile !== null && $mobile === null) {
                $resArr['msgArr'][] = 'Enter a valid mobile number (8 to 15 digits).';
                return $resArr;
            }
            $email = ($rawEmail !== null && filter_var($rawEmail, FILTER_VALIDATE_EMAIL) !== false)
                ? strtolower(mb_substr(trim($rawEmail), 0, 190))
                : null;
            if ($rawEmail !== null && $email === null) {
                $resArr['msgArr'][] = 'Enter a valid email address.';
                return $resArr;
            }
            if ($fullName === '' || ($mobile === null && $email === null)) {
                $resArr['msgArr'][] = 'Your name and at least a valid mobile number or email address are required.';
                return $resArr;
            }
        }

        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        $businessSlug = $this->nullableText($actionData['business_slug'] ?? null);
        $message = $this->requiredText($actionData['message'] ?? '', 5000);
        if (($tenantId === null && $businessSlug === null) || $message === null) {
            $resArr['msgArr'][] = 'A valid business and a non-empty message are required.';
            return $resArr;
        }
        $blacklist = $this->blacklistServices->validateFields([
            'subject' => is_scalar($actionData['subject'] ?? null) ? (string) $actionData['subject'] : null,
            'message' => $message,
        ]);
        if (!$blacklist['valid']) {
            return $this->blacklistServices->buildFailureResponse($blacklist);
        }
        $tenant = $this->dao->getEligibleTenant($this->db, $tenantId, $businessSlug);
        if ($tenant['status'] !== 'SUCCESS' || $tenant['data'] === []) {
            $resArr['msgArr'][] = 'This business is not currently accepting web enquiries.';
            return $resArr;
        }
        $tenantId = (int) $tenant['data']['id'];

        if ($userId !== null) {
            $recentCount = $this->dao->countRecentUserEnquiriesForTenant($this->db, $tenantId, $userId, 60);
            if ($recentCount['status'] === 'SUCCESS' && (int) ($recentCount['data']['total'] ?? 0) >= 5) {
                $resArr['msgArr'][] = 'Enquiry rate limit reached. Please wait before sending another enquiry.';
                return $resArr;
            }
        }

        $productId = $this->positiveInt($actionData['product_id'] ?? null);
        if ($productId !== null) {
            $product = $this->dao->getPublishedProductForTenant($this->db, $tenantId, $productId);
            if ($product['status'] !== 'SUCCESS' || $product['data'] === []) {
                $resArr['msgArr'][] = 'Selected product was not found for this business.';
                return $resArr;
            }
        }

        $subject = $this->filterText($actionData['subject'] ?? '', 180);
        $number = 'ENQ-' . gmdate('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $transaction = $this->db->beginTransaction();
        try {
            $customer = $this->customerDao->resolveOrCreateTenantCustomerForLead(
                $this->db,
                $tenantId,
                $userId,
                $fullName !== '' ? $fullName : ($userId !== null ? 'Customer ' . $userId : 'Storefront Visitor'),
                $email,
                $mobile,
            );
            if ($customer['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($customer, 'EnquiryServices::manageCustomerEnquiry');
            }
            $identityId = isset($customer['data']['customer_identity_id'])
                ? (int) $customer['data']['customer_identity_id']
                : null;
            $tenantCustomerId = isset($customer['data']['tenant_customer_id'])
                ? (int) $customer['data']['tenant_customer_id']
                : null;

            if ($userId === null && $identityId !== null) {
                $recentAnon = $this->dao->countRecentIdentityEnquiriesForTenant($this->db, $tenantId, $identityId, 60);
                if ($recentAnon['status'] === 'SUCCESS' && (int) ($recentAnon['data']['total'] ?? 0) >= 5) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'Enquiry rate limit reached. Please wait before sending another enquiry.';
                    return $resArr;
                }
            }

            $created = $this->dao->insertEnquiry(
                $this->db,
                $tenantId,
                $identityId,
                $number,
                $subject,
                $message,
                $userId,
                $productId,
                $tenantCustomerId,
            );
            if ($created['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($created, 'EnquiryServices::manageCustomerEnquiry');
            }
            $enquiryId = (int) $created['data']['id'];
            $messageResult = $this->dao->insertMessage($this->db, $tenantId, $enquiryId, $userId, 'CUSTOMER', $message);
            if ($messageResult['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($messageResult, 'EnquiryServices::manageCustomerEnquiry');
            }
            $initialMsgId = (int) ($messageResult['data']['id'] ?? 0);
            if ($initialMsgId > 0 && $userId !== null) {
                $this->dao->updateReadCursor($this->db, $tenantId, $enquiryId, 'CUSTOMER', $initialMsgId, $userId);
            }
            $transaction->commit();
            $this->notificationServices->dispatchEvent([
                'notification_type' => 'ENQUIRY_RECEIVED',
                'title' => 'New customer enquiry',
                'message' => 'Enquiry ' . $number . ' received: ' . $subject,
                'tenant_id' => $tenantId,
                'actor_user_id' => $userId,
                'exclude_user_id' => $userId,
                'reference_type' => 'ENQUIRY',
                'reference_id' => $enquiryId,
                'route' => '/dashboard/enquiries',
                'tenant_permission' => 'enquiry.view',
                'tenant_owners' => true,
            ]);
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'id' => $enquiryId,
                'enquiry_number' => $number,
                'enquiry_status' => 'PENDING',
                'message_id' => $initialMsgId,
                'tenant_customer_id' => $tenantCustomerId,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function manageTenantEnquiry(array $actionData, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'enquiry.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'EnquiryServices::manageTenantEnquiry');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        if ($enquiryId === null) {
            $resArr['msgArr'][] = 'A valid enquiry_id is required.';
            return $resArr;
        }
        $enquiry = $this->dao->getTenantEnquiry($this->db, $tenantId, $enquiryId);
        if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
            return $this->propagateFailure($enquiry, 'EnquiryServices::manageTenantEnquiry');
        }
        $oldStatus = (string) $enquiry['data']['enquiry_status'];
        if ($operation === 'reopen') {
            if ($oldStatus !== 'CLOSED') {
                $resArr['msgArr'][] = 'Only closed enquiries can be reopened.';
                return $resArr;
            }
            return $this->dao->updateEnquiryStatus($this->db, $tenantId, $enquiryId, $userId, $oldStatus, 'PENDING');
        }
        if ($oldStatus === 'CLOSED') {
            $resArr['msgArr'][] = 'Closed enquiries cannot be changed.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $newMessageId = null;
            if ($operation === 'respond') {
                $message = $this->requiredText($actionData['message'] ?? '', 5000);
                if ($message === null) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'A non-empty response message is required.';
                    return $resArr;
                }
                $blacklist = $this->blacklistServices->validateFields(['message' => $message]);
                if (!$blacklist['valid']) {
                    $transaction->rollBack();
                    return $this->blacklistServices->buildFailureResponse($blacklist);
                }
                $messageResult = $this->dao->insertMessage($this->db, $tenantId, $enquiryId, $userId, 'TENANT', $message);
                if ($messageResult['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($messageResult, 'EnquiryServices::manageTenantEnquiry');
                }
                $newMessageId = (int) ($messageResult['data']['id'] ?? 0);
                if ($newMessageId > 0) {
                    $this->dao->updateReadCursor($this->db, $tenantId, $enquiryId, 'TENANT', $newMessageId, $userId);
                }
                $updated = $this->dao->updateEnquiryStatus($this->db, $tenantId, $enquiryId, $userId, $oldStatus, 'RESPONDED');
            } else {
                $updated = $this->dao->updateEnquiryStatus($this->db, $tenantId, $enquiryId, $userId, $oldStatus, 'CLOSED');
            }
            if ($updated['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($updated, 'EnquiryServices::manageTenantEnquiry');
            }
            $transaction->commit();
            $customerUserId = isset($enquiry['data']['user_id']) ? (int) $enquiry['data']['user_id'] : 0;
            if ($customerUserId > 0) {
                $this->notificationServices->dispatchEvent([
                    'notification_type' => $operation === 'respond' ? 'ENQUIRY_MESSAGE' : 'ENQUIRY_STATUS',
                    'title' => $operation === 'respond' ? 'New reply to your enquiry' : 'Enquiry closed',
                    'message' => $operation === 'respond'
                        ? ('You received a reply on enquiry ' . (string) ($enquiry['data']['enquiry_number'] ?? ('#' . $enquiryId)) . '.')
                        : ('Enquiry ' . (string) ($enquiry['data']['enquiry_number'] ?? ('#' . $enquiryId)) . ' has been marked as closed.'),
                    'tenant_id' => $tenantId,
                    'actor_user_id' => $userId,
                    'exclude_user_id' => $userId,
                    'reference_type' => 'ENQUIRY',
                    'reference_id' => $enquiryId,
                    'route' => '/enquiries',
                    'user_ids' => [$customerUserId],
                ]);
            }
            if ($newMessageId !== null) {
                $updated['data']['message_id'] = $newMessageId;
            }
            return $updated;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function replyToMyEnquiry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $identity = $this->customerIdentity($actionData);
        if ($identity['status'] !== 'SUCCESS') {
            return $this->propagateFailure($identity, 'EnquiryServices::replyToMyEnquiry');
        }
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        $message = $this->requiredText($actionData['message'] ?? '', 5000);
        if ($enquiryId === null || $message === null) {
            $resArr['msgArr'][] = 'enquiry_id and a non-empty message are required.';
            return $resArr;
        }
        $enquiry = $this->dao->getMyEnquiry($this->db, (int) $identity['data']['id'], $enquiryId);
        if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
            $resArr['msgArr'][] = 'Enquiry not found.';
            return $resArr;
        }
        if ((string) $enquiry['data']['enquiry_status'] === 'CLOSED') {
            $resArr['msgArr'][] = 'Closed enquiries cannot receive new messages.';
            return $resArr;
        }
        $tenantId = (int) $enquiry['data']['tenant_id'];
        $userId = (int) $identity['data']['user_id'];
        $blacklist = $this->blacklistServices->validateFields(['message' => $message]);
        if (!$blacklist['valid']) {
            return $this->blacklistServices->buildFailureResponse($blacklist);
        }
        $inserted = $this->dao->insertMessage($this->db, $tenantId, $enquiryId, $userId, 'CUSTOMER', $message);
        if ($inserted['status'] !== 'SUCCESS') {
            return $this->propagateFailure($inserted, 'EnquiryServices::replyToMyEnquiry');
        }
        $msgId = (int) ($inserted['data']['id'] ?? 0);
        if ($msgId > 0) {
            $this->dao->updateReadCursor($this->db, $tenantId, $enquiryId, 'CUSTOMER', $msgId, $userId);
        }
        $this->notificationServices->dispatchEvent([
            'notification_type' => 'ENQUIRY_MESSAGE',
            'title' => 'Customer replied to enquiry',
            'message' => 'New message on enquiry ' . (string) ($enquiry['data']['enquiry_number'] ?? ('#' . $enquiryId)) . '.',
            'tenant_id' => $tenantId,
            'actor_user_id' => $userId,
            'exclude_user_id' => $userId,
            'reference_type' => 'ENQUIRY',
            'reference_id' => $enquiryId,
            'route' => '/dashboard/enquiries',
            'tenant_permission' => 'enquiry.view',
            'tenant_owners' => true,
        ]);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['enquiry_id' => $enquiryId, 'message_id' => $msgId];
        return $resArr;
    }

    private function markEnquiryRead(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        $lastReadMsgId = $this->positiveInt($actionData['last_read_message_id'] ?? null);
        if ($enquiryId === null || $lastReadMsgId === null) {
            $resArr['msgArr'][] = 'enquiry_id and last_read_message_id are required.';
            return $resArr;
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId !== null) {
            $context = $this->tenantContext($actionData, 'enquiry.view');
            if ($context['status'] !== 'SUCCESS') {
                return $this->propagateFailure($context, 'EnquiryServices::markEnquiryRead');
            }
            $enquiry = $this->dao->getTenantEnquiry($this->db, $tenantId, $enquiryId);
            if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
                $resArr['msgArr'][] = 'Enquiry not found for this tenant.';
                return $resArr;
            }
            return $this->dao->updateReadCursor($this->db, $tenantId, $enquiryId, 'TENANT', $lastReadMsgId, (int) $context['data']['user_id']);
        }
        $identity = $this->customerIdentity($actionData);
        if ($identity['status'] !== 'SUCCESS') {
            return $this->propagateFailure($identity, 'EnquiryServices::markEnquiryRead');
        }
        $enquiry = $this->dao->getMyEnquiry($this->db, (int) $identity['data']['id'], $enquiryId);
        if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
            $resArr['msgArr'][] = 'Enquiry not found.';
            return $resArr;
        }
        return $this->dao->updateReadCursor($this->db, (int) $enquiry['data']['tenant_id'], $enquiryId, 'CUSTOMER', $lastReadMsgId, (int) $identity['data']['user_id']);
    }

    private function getEnquiryUpdates(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $enquiryId = $this->positiveInt($actionData['enquiry_id'] ?? null);
        if ($enquiryId === null) {
            $resArr['msgArr'][] = 'enquiry_id is required.';
            return $resArr;
        }
        $afterId = $this->positiveInt($actionData['after_message_id'] ?? null) ?? 0;
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId !== null) {
            $context = $this->tenantContext($actionData, 'enquiry.view');
            if ($context['status'] !== 'SUCCESS') {
                return $this->propagateFailure($context, 'EnquiryServices::getEnquiryUpdates');
            }
            $enquiry = $this->dao->getTenantEnquiry($this->db, $tenantId, $enquiryId);
            if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
                $resArr['msgArr'][] = 'Enquiry not found for this tenant.';
                return $resArr;
            }
        } else {
            $identity = $this->customerIdentity($actionData);
            if ($identity['status'] !== 'SUCCESS') {
                return $this->propagateFailure($identity, 'EnquiryServices::getEnquiryUpdates');
            }
            $enquiry = $this->dao->getMyEnquiry($this->db, (int) $identity['data']['id'], $enquiryId);
            if ($enquiry['status'] !== 'SUCCESS' || $enquiry['data'] === []) {
                $resArr['msgArr'][] = 'Enquiry not found.';
                return $resArr;
            }
            $tenantId = (int) $enquiry['data']['tenant_id'];
        }
        $messages = $this->dao->getMessages($this->db, $tenantId, $enquiryId, $afterId);
        if ($messages['status'] !== 'SUCCESS') {
            return $this->propagateFailure($messages, 'EnquiryServices::getEnquiryUpdates');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'enquiry_status' => $enquiry['data']['enquiry_status'],
            'customer_last_read_msg_id' => $enquiry['data']['customer_last_read_msg_id'] ?? null,
            'tenant_last_read_msg_id' => $enquiry['data']['tenant_last_read_msg_id'] ?? null,
            'messages' => $messages['data'],
        ];
        return $resArr;
    }

    private function customerIdentity(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'EnquiryServices::customerIdentity');
        }
        $identity = $this->dao->getCustomerIdentity($this->db, (int) $principal['data']['user_id']);
        if ($identity['status'] !== 'SUCCESS') {
            return $this->propagateFailure($identity, 'EnquiryServices::customerIdentity');
        }
        if ($identity['data'] === []) {
            $profile = $this->authServices->getAuth([
                'actionType' => 'getProfile',
                'actionData' => ['action' => 'getProfile', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
            ]);
            if ($profile['status'] !== 'SUCCESS') {
                return $this->propagateFailure($profile, 'EnquiryServices::customerIdentity');
            }
            $identity = $this->dao->insertCustomerIdentity(
                $this->db, (int) $principal['data']['user_id'], (string) ($profile['data']['full_name'] ?? ''),
                $this->nullableText($profile['data']['email'] ?? null), $this->nullableText($profile['data']['mobile'] ?? null),
            );
            if ($identity['status'] !== 'SUCCESS') {
                return $this->propagateFailure($identity, 'EnquiryServices::customerIdentity');
            }
            $identity['data'] = ['id' => (int) $identity['data']['id']];
        }
        $identity['data']['user_id'] = (int) $principal['data']['user_id'];
        return $identity;
    }

    private function principal(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $resArr = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($resArr['status'] !== 'SUCCESS') {
            $resArr['msgArr'][] = 'EnquiryServices could not resolve the authenticated user.';
        }
        return $resArr;
    }

    private function tenantContext(array $actionData, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'EnquiryServices::tenantContext');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $permission = $this->tenantDao->hasTenantPermission(
            $this->db, (int) $principal['data']['user_id'], $tenantId, $permissionCode,
        );
        if ($permission['status'] !== 'SUCCESS') {
            return $this->propagateFailure($permission, 'EnquiryServices::tenantContext');
        }
        if ($permission['data'] === []) {
            $resArr['msgArr'][] = 'The required enquiry permission is missing for this tenant.';
            return $resArr;
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['tenant_id' => $tenantId, 'user_id' => (int) $principal['data']['user_id']];
        return $resArr;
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

    private function filterText(mixed $value, int $maxLength): string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return '';
        }
        return substr(trim((string) $value), 0, $maxLength);
    }

    private function nullableText(mixed $value): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    }

    private function positiveInt(mixed $value): ?int
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return $number !== false && $number > 0 ? (int) $number : null;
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
}
