<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\BusinessDao;
use App\Dao\SubscriptionDao;
use App\Dao\TenantDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\INotificationServices;
use App\Services\Interfaces\ISubscriptionServices;
use App\Utils\AwsS3Storage;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class SubscriptionServices implements ISubscriptionServices
{
    public function __construct(
        private ConnectionInterface $db,
        private SubscriptionDao $dao,
        private BusinessDao $businessDao,
        private TenantDao $tenantDao,
        private IAuthServices $authServices,
        private AwsS3Storage $s3Storage,
        private LoggerInterface $logger,
        private INotificationServices $notificationServices,
    ) {}

    public function getSubscription(array $subscriptionParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($subscriptionParam['actionType']) || !is_string($subscriptionParam['actionType']) || $subscriptionParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getSubscription.';
            return $resArr;
        }
        if (!isset($subscriptionParam['actionData']) || !is_array($subscriptionParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $subscriptionParam['actionData'];
        $actionData['action'] = (string) $subscriptionParam['actionType'];
        try {
            switch ((string) $subscriptionParam['actionType']) {
                case 'listActivePlans':
                    $resArr = $this->getActivePlans($actionData);
                    break;
                case 'getApplicationSubscription':
                    $resArr = $this->getApplicationSubscription($actionData);
                    break;
                case 'listApplicationSubscriptions':
                    $resArr = $this->listApplicationSubscriptions($actionData);
                    break;
                case 'getApplicationSubscriptionDetail':
                    $resArr = $this->getApplicationSubscriptionDetail($actionData);
                    break;
                case 'listMySubscriptions':
                    $resArr = $this->getMySubscriptions($actionData);
                    break;
                case 'getMySubscription':
                    $resArr = $this->getMySubscription($actionData);
                    break;
                case 'getPaymentInstructions':
                    $resArr = $this->getPaymentInstructions($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported subscription read action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('SubscriptionServices::getSubscription failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Subscription request failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    public function manageSubscription(array $subscriptionParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($subscriptionParam['actionType']) || !is_string($subscriptionParam['actionType']) || $subscriptionParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for manageSubscription.';
            return $resArr;
        }
        if (!isset($subscriptionParam['actionData']) || !is_array($subscriptionParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $subscriptionParam['actionData'];
        $actionData['action'] = (string) $subscriptionParam['actionType'];
        try {
            switch ((string) $subscriptionParam['actionType']) {
                case 'requestSubscription':
                    $resArr = $this->manageSubscriptionRequest($actionData, false);
                    break;
                case 'requestApplicationSubscription':
                    $resArr = $this->requestApplicationSubscription($actionData);
                    break;
                case 'requestApplicationSubscriptionUpgrade':
                    $resArr = $this->requestApplicationSubscriptionReplacement($actionData, 'upgrade');
                    break;
                case 'requestApplicationSubscriptionRenewal':
                    $resArr = $this->requestApplicationSubscriptionReplacement($actionData, 'renewal');
                    break;
                case 'generateApplicationProofUploadUrl':
                    $resArr = $this->generateApplicationProofUploadUrl($actionData);
                    break;
                case 'submitApplicationSubscriptionProof':
                    $resArr = $this->submitApplicationSubscriptionProof($actionData);
                    break;
                case 'cancelApplicationSubscription':
                    $resArr = $this->cancelApplicationSubscription($actionData);
                    break;
                case 'generateStagedCheckoutProofUploadUrl':
                    $resArr = $this->generateStagedCheckoutProofUploadUrl($actionData);
                    break;
                case 'submitApplicationSubscriptionCheckout':
                    $resArr = $this->submitApplicationSubscriptionCheckout($actionData);
                    break;
                case 'requestSubscriptionRenewal':
                    $resArr = $this->manageSubscriptionRequest($actionData, true);
                    break;
                case 'generateSubscriptionProofUploadUrl':
                    $resArr = $this->generateSubscriptionProofUploadUrl($actionData);
                    break;
                case 'submitSubscriptionProof':
                    $resArr = $this->manageSubscriptionProof($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported subscription management action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('SubscriptionServices::manageSubscription failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Subscription management failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function getActivePlans(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $result = $this->dao->getActivePlans($this->db);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'SubscriptionServices::getActivePlans');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $result['data']];
        return $resArr;
    }

    private function getMySubscriptions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::getMySubscriptions');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(50, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getTenantSubscriptions($this->db, $tenantId, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'SubscriptionServices::getMySubscriptions');
        }
        foreach ($rows['data'] as &$subscriptionRow) {
            if (!empty($subscriptionRow['payment_qr_file_path'])) {
                $subscriptionRow['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $subscriptionRow['payment_qr_file_path']);
            }
        }
        unset($subscriptionRow);
        $count = $this->dao->countTenantSubscriptions($this->db, $tenantId);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'SubscriptionServices::getMySubscriptions');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data'], 'pagination' => [
            'page' => $page, 'page_size' => $pageSize, 'total' => (int) ($count['data']['total'] ?? 0),
        ]];
        return $resArr;
    }

    private function getMySubscription(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'subscription.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::getMySubscription');
        }
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $result = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($result['status'] !== 'SUCCESS' || $result['data'] === []) {
            return $this->propagateFailure($result, 'SubscriptionServices::getMySubscription');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        if (!empty($resArr['data']['payment_qr_file_path'])) {
            $resArr['data']['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $resArr['data']['payment_qr_file_path']);
        }

        $proofs = $this->dao->getSubscriptionProofs($this->db, $tenantId, $subscriptionId);
        if ($proofs['status'] === 'SUCCESS') {
            foreach ($proofs['data'] as &$proof) {
                if (!empty($proof['proof_file_path'])) {
                    $proof['proof_file_url'] = $this->s3Storage->createDownloadUrl((string) $proof['proof_file_path']);
                }
                unset($proof['proof_file_path']);
            }
            unset($proof);
            $resArr['data']['proofs'] = $proofs['data'];
        } else {
            $resArr['data']['proofs'] = [];
        }

        $history = $this->dao->getSubscriptionReviewHistory($this->db, $tenantId, $subscriptionId);
        $resArr['data']['review_history'] = $history['status'] === 'SUCCESS' ? $history['data'] : [];
        unset($resArr['data']['payment_qr_file_path']);

        return $resArr;
    }

    private function getApplicationSubscriptionDetail(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->ownerOrTenantViewContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::getApplicationSubscriptionDetail');
        }
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $result = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($result['status'] !== 'SUCCESS' || $result['data'] === []) {
            return $this->propagateFailure($result, 'SubscriptionServices::getApplicationSubscriptionDetail');
        }
        $data = $result['data'];
        if (!empty($data['payment_qr_file_path'])) {
            $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['payment_qr_file_path']);
        }
        unset($data['payment_qr_file_path']);

        $proofs = $this->dao->getSubscriptionProofs($this->db, $tenantId, $subscriptionId);
        if ($proofs['status'] === 'SUCCESS') {
            foreach ($proofs['data'] as &$proof) {
                if (!empty($proof['proof_file_path'])) {
                    $proof['proof_file_url'] = $this->s3Storage->createDownloadUrl((string) $proof['proof_file_path']);
                }
                unset($proof['proof_file_path']);
            }
            unset($proof);
            $data['proofs'] = $proofs['data'];
        } else {
            $data['proofs'] = [];
        }

        $history = $this->dao->getSubscriptionReviewHistory($this->db, $tenantId, $subscriptionId);
        $data['review_history'] = $history['status'] === 'SUCCESS' ? $history['data'] : [];

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $data;
        return $resArr;
    }

    private function manageSubscriptionRequest(array $actionData, bool $renewal): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'subscription.create');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::manageSubscriptionRequest');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $planId = $this->positiveInt($actionData['plan_id'] ?? null);
        if ($renewal) {
            $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
            if ($subscriptionId === null) {
                $resArr['msgArr'][] = 'subscription_id is required for a renewal request.';
                return $resArr;
            }
            $existingSubscription = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
            if ($existingSubscription['status'] !== 'SUCCESS' || $existingSubscription['data'] === []) {
                return $this->propagateFailure($existingSubscription, 'SubscriptionServices::manageSubscriptionRequest');
            }
            if (!in_array($existingSubscription['data']['subscription_status'], ['ACTIVE', 'EXPIRED'], true)) {
                $resArr['msgArr'][] = 'Only an active or expired subscription can be renewed.';
                return $resArr;
            }
            $planId = (int) $existingSubscription['data']['plan_id'];
        }
        if ($planId === null) {
            $resArr['msgArr'][] = 'A valid plan_id is required.';
            return $resArr;
        }
        $plan = $this->dao->getPlan($this->db, $planId);
        if ($plan['status'] !== 'SUCCESS' || $plan['data'] === []) {
            return $this->propagateFailure($plan, 'SubscriptionServices::manageSubscriptionRequest');
        }
        if (!$renewal) {
            $active = $this->dao->hasActiveSubscription($this->db, $tenantId);
            if ($active['status'] !== 'SUCCESS') {
                return $this->propagateFailure($active, 'SubscriptionServices::manageSubscriptionRequest');
            }
            if ($active['data'] !== []) {
                $resArr['msgArr'][] = 'An active subscription already exists. Use the renewal request for that subscription.';
                return $resArr;
            }
        }
        $pending = $this->dao->hasPendingSubscription($this->db, $tenantId);
        if ($pending['status'] !== 'SUCCESS') {
            return $this->propagateFailure($pending, 'SubscriptionServices::manageSubscriptionRequest');
        }
        if ($pending['data'] !== []) {
            $resArr['msgArr'][] = 'A subscription request is already pending for this tenant.';
            return $resArr;
        }
        $qrConfig = $this->dao->getActivePaymentQrConfig($this->db);
        if ($qrConfig['status'] !== 'SUCCESS') {
            return $this->propagateFailure($qrConfig, 'SubscriptionServices::manageSubscriptionRequest');
        }
        if ($qrConfig['data'] === []) {
            $resArr['msgArr'][] = 'Subscription payments are not configured yet. Please contact BBG support.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $created = $this->dao->insertSubscription(
                $this->db, $tenantId, $planId, $userId,
                (string) $plan['data']['price'], (string) $plan['data']['currency'],
            );
            if ($created['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($created, 'SubscriptionServices::manageSubscriptionRequest');
            }
            $snapshot = $this->dao->insertSubscriptionPaymentInstructions(
                $this->db, $tenantId, (int) $created['data']['id'], $userId, $qrConfig['data'],
            );
            if ($snapshot['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($snapshot, 'SubscriptionServices::manageSubscriptionRequest');
            }
            $transaction->commit();
            return $created;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function generateSubscriptionProofUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::generateSubscriptionProofUploadUrl');
        }

        $tenantId = (int) $context['data']['tenant_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $fileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $mimeType = strtolower($this->requiredText($actionData['mime_type'] ?? '', 100) ?? '');
        $fileSize = $this->positiveInt($actionData['file_size_bytes'] ?? null);
        $mimeExtensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];

        if ($subscriptionId === null || $fileName === null || !isset($mimeExtensions[$mimeType])
            || $fileSize === null || $fileSize > $this->s3Storage->getMaxUploadBytes()
        ) {
            $resArr['msgArr'][] = 'A valid subscription_id, file name, supported proof MIME type and permitted file_size_bytes are required.';
            return $resArr;
        }

        $subscription = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'SubscriptionServices::generateSubscriptionProofUploadUrl');
        }
        if (!in_array($subscription['data']['subscription_status'], ['PENDING', 'REJECTED'], true)) {
            $resArr['msgArr'][] = 'Payment proof can only be uploaded for pending or rejected subscription requests.';
            return $resArr;
        }
        $pendingProof = $this->dao->hasPendingProof($this->db, $tenantId, $subscriptionId);
        if ($pendingProof['status'] !== 'SUCCESS') {
            return $this->propagateFailure($pendingProof, 'SubscriptionServices::generateSubscriptionProofUploadUrl');
        }
        if ($pendingProof['data'] !== []) {
            $resArr['msgArr'][] = 'A payment proof is already awaiting review.';
            return $resArr;
        }

        $key = 'tenants/' . $tenantId . '/subscription-proofs/' . $subscriptionId . '/'
            . bin2hex(random_bytes(16)) . '.' . $mimeExtensions[$mimeType];
        $presigned = $this->s3Storage->createUploadUrl($key, $mimeType);

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'upload_url' => $presigned['url'],
            'object_key' => $key,
            'method' => 'PUT',
            'headers' => ['Content-Type' => $mimeType],
            'expires_in' => $presigned['expires_in'],
        ];
        return $resArr;
    }

    private function manageSubscriptionProof(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->tenantContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::manageSubscriptionProof');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $proofPath = $this->requiredText($actionData['proof_file_path'] ?? '', 500);
        $expectedPrefix = 'tenants/' . $tenantId . '/subscription-proofs/';
        if ($subscriptionId === null || $proofPath === null
            || !str_starts_with($proofPath, $expectedPrefix)
            || str_starts_with($proofPath, '/') || str_contains($proofPath, '..')
            || preg_match('/^[a-z]+:\/\//i', $proofPath)
            || preg_match('/^tenants\/' . $tenantId . '\/subscription-proofs\/' . $subscriptionId . '\/[a-f0-9]{32}\.(jpg|png|webp|pdf)$/D', $proofPath) !== 1
        ) {
            $resArr['msgArr'][] = 'subscription_id and a tenant-scoped server-issued relative proof_file_path are required.';
            return $resArr;
        }
        try {
            $storedObject = $this->s3Storage->headObject($proofPath);
            $actualMimeType = strtolower((string) ($storedObject['ContentType'] ?? ''));
            $actualFileSize = (int) ($storedObject['ContentLength'] ?? 0);
            $signature = $this->s3Storage->getObjectPrefix($proofPath);
            $signatureValid = match ($actualMimeType) {
                'image/jpeg' => str_starts_with($signature, "\xFF\xD8\xFF"),
                'image/png' => str_starts_with($signature, "\x89PNG\r\n\x1A\n"),
                'image/webp' => str_starts_with($signature, 'RIFF') && substr($signature, 8, 4) === 'WEBP',
                'application/pdf' => str_starts_with($signature, '%PDF-'),
                default => false,
            };
            $expectedExtensions = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];
            $extensionMatches = ($expectedExtensions[$actualMimeType] ?? '') === strtolower(pathinfo($proofPath, PATHINFO_EXTENSION));
            if (!$signatureValid || !$extensionMatches || $actualFileSize < 1
                || $actualFileSize > $this->s3Storage->getMaxUploadBytes()) {
                $resArr['msgArr'][] = 'Uploaded subscription proof failed file type, content signature or file size verification.';
                return $resArr;
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Subscription proof S3 object verification failed.', [
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'exception' => $exception,
            ]);
            $resArr['msgArr'][] = 'Subscription proof object could not be verified in storage.';
            return $resArr;
        }
        $subscription = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'SubscriptionServices::manageSubscriptionProof');
        }
        if (!in_array($subscription['data']['subscription_status'], ['PENDING', 'REJECTED'], true)) {
            $resArr['msgArr'][] = 'Payment proof can only be submitted for pending or rejected subscription requests.';
            return $resArr;
        }
        $pendingProof = $this->dao->hasPendingProof($this->db, $tenantId, $subscriptionId);
        if ($pendingProof['status'] !== 'SUCCESS') {
            return $this->propagateFailure($pendingProof, 'SubscriptionServices::manageSubscriptionProof');
        }
        if ($pendingProof['data'] !== []) {
            $resArr['msgArr'][] = 'A payment proof is already awaiting review.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            if (($subscription['data']['subscription_status'] ?? '') === 'REJECTED') {
                $existingPending = $this->dao->hasPendingSubscriptionForUpdate($this->db, $tenantId, $subscriptionId);
                if ($existingPending['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($existingPending, 'SubscriptionServices::manageSubscriptionProof');
                }
                if ($existingPending['data'] !== []) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'Another subscription request is already awaiting review for this tenant.';
                    return $resArr;
                }
            }
            $paymentRef = $this->nullableText($actionData['payment_reference'] ?? null, 120);
            $proof = $this->dao->insertSubscriptionProof(
                $this->db, $tenantId, $subscriptionId, $userId,
                $paymentRef, $proofPath,
            );
            if ($proof['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($proof, 'SubscriptionServices::manageSubscriptionProof');
            }
            if (($subscription['data']['subscription_status'] ?? '') === 'REJECTED') {
                $reopened = $this->dao->setRejectedSubscriptionPending($this->db, $tenantId, $subscriptionId, $userId);
                if ($reopened['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($reopened, 'SubscriptionServices::manageSubscriptionProof');
                }
                $event = $this->dao->insertSubscriptionReviewEvent(
                    $this->db,
                    $tenantId,
                    $subscriptionId,
                    (int) ($proof['data']['id'] ?? 0),
                    'RESUBMITTED',
                    $paymentRef !== null ? ('Resubmitted payment proof (Ref: ' . $paymentRef . ').') : 'Resubmitted revised payment proof.',
                    $userId,
                );
                if ($event['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($event, 'SubscriptionServices::manageSubscriptionProof');
                }
            }
            $transaction->commit();
            $this->notificationServices->dispatchEvent([
                'notification_type' => 'SUBSCRIPTION_SUBMITTED',
                'title' => 'Subscription payment proof submitted',
                'message' => 'A subscription payment proof (#' . $subscriptionId . ') is awaiting review.',
                'tenant_id' => $tenantId,
                'actor_user_id' => $userId,
                'exclude_user_id' => $userId,
                'reference_type' => 'SUBSCRIPTION',
                'reference_id' => $subscriptionId,
                'route' => '/admin/subscriptions',
                'platform_permission' => 'subscription.approve',
            ]);
            return $proof;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }




    private function listApplicationSubscriptions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::listApplicationSubscriptions');
        }
        $tenantId = (int) $context['data']['application']['tenant_id'];
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(50, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $rows = $this->dao->getTenantSubscriptions($this->db, $tenantId, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'SubscriptionServices::listApplicationSubscriptions');
        }
        foreach ($rows['data'] as &$row) {
            if (!empty($row['payment_qr_file_path'])) {
                $row['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $row['payment_qr_file_path']);
            }
            unset($row['payment_qr_file_path']);
        }
        unset($row);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $rows['data']];
        return $resArr;
    }

    private function getApplicationSubscription(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::getApplicationSubscription');
        }
        $tenantId = (int) $context['data']['application']['tenant_id'];
        $rows = $this->dao->getTenantSubscriptions($this->db, $tenantId, 10, 0);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'SubscriptionServices::getApplicationSubscription');
        }
        $current = null;
        foreach ($rows['data'] as $row) {
            if (in_array($row['subscription_status'] ?? '', ['PENDING', 'REJECTED'], true)) {
                $current = $row;
                break;
            }
        }
        if ($current === null) {
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['subscription' => null];
            return $resArr;
        }
        $details = $this->dao->getTenantSubscription($this->db, $tenantId, (int) $current['id']);
        if ($details['status'] !== 'SUCCESS' || $details['data'] === []) {
            return $this->propagateFailure($details, 'SubscriptionServices::getApplicationSubscription');
        }
        $data = $details['data'];
        $data['latest_proof_review_status'] = $current['latest_proof_review_status'] ?? null;
        if (!empty($data['payment_qr_file_path'])) {
            $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['payment_qr_file_path']);
        }
        unset($data['payment_qr_file_path']);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['subscription' => $data];
        return $resArr;
    }

    private function requestApplicationSubscription(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::requestApplicationSubscription');
        }
        $application = $context['data']['application'];
        if (!in_array($application['approval_status'] ?? '', ['DRAFT', 'PENDING', 'APPROVED'], true)) {
            $resArr['msgArr'][] = 'A subscription plan can only be selected for a valid business application.';
            return $resArr;
        }
        foreach (['business_email', 'business_phone', 'address_line_1', 'city', 'state', 'postal_code'] as $requiredField) {
            if (trim((string) ($application[$requiredField] ?? '')) === '') {
                $resArr['msgArr'][] = 'Complete the business email, phone and full address before choosing a subscription plan.';
                return $resArr;
            }
        }
        $tenantId = (int) $application['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $planId = $this->positiveInt($actionData['plan_id'] ?? null);
        if ($planId === null) {
            $resArr['msgArr'][] = 'A valid plan_id is required.';
            return $resArr;
        }
        $plan = $this->dao->getPlan($this->db, $planId);
        if ($plan['status'] !== 'SUCCESS' || $plan['data'] === []) {
            return $this->propagateFailure($plan, 'SubscriptionServices::requestApplicationSubscription');
        }
        $active = $this->dao->hasActiveSubscription($this->db, $tenantId);
        if ($active['status'] !== 'SUCCESS') return $this->propagateFailure($active, 'SubscriptionServices::requestApplicationSubscription');
        if ($active['data'] !== []) {
            $resArr['msgArr'][] = 'This business already has an active subscription.';
            return $resArr;
        }
        $pending = $this->dao->hasPendingSubscription($this->db, $tenantId);
        if ($pending['status'] !== 'SUCCESS') return $this->propagateFailure($pending, 'SubscriptionServices::requestApplicationSubscription');
        if ($pending['data'] !== []) {
            $resArr['msgArr'][] = 'A subscription request already exists for this business.';
            return $resArr;
        }
        $qrConfig = $this->dao->getActivePaymentQrConfig($this->db);
        if ($qrConfig['status'] !== 'SUCCESS') return $this->propagateFailure($qrConfig, 'SubscriptionServices::requestApplicationSubscription');
        if ($qrConfig['data'] === []) {
            $resArr['msgArr'][] = 'Subscription payments are not configured yet. Please contact BBG support.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $created = $this->dao->insertSubscription(
                $this->db, $tenantId, $planId, $userId,
                (string) $plan['data']['price'], (string) $plan['data']['currency'],
            );
            if ($created['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($created, 'SubscriptionServices::requestApplicationSubscription');
            }
            $subscriptionId = (int) $created['data']['id'];
            $snapshot = $this->dao->insertSubscriptionPaymentInstructions(
                $this->db, $tenantId, $subscriptionId, $userId, $qrConfig['data'],
            );
            if ($snapshot['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($snapshot, 'SubscriptionServices::requestApplicationSubscription');
            }
            $transaction->commit();
            $details = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
            if ($details['status'] !== 'SUCCESS' || $details['data'] === []) {
                return $this->propagateFailure($details, 'SubscriptionServices::requestApplicationSubscription');
            }
            $data = $details['data'];
            if (!empty($data['payment_qr_file_path'])) {
                $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['payment_qr_file_path']);
            }
            unset($data['payment_qr_file_path']);
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => (int) $application['business_id'],
                'tenant_id' => $tenantId,
                'subscription' => $data,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) $transaction->rollBack();
            throw $exception;
        }
    }


    private function requestApplicationSubscriptionReplacement(array $actionData, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
        }
        $application = $context['data']['application'];
        if (($application['approval_status'] ?? '') !== 'APPROVED'
            || ($application['tenant_status'] ?? '') !== 'ACTIVE') {
            $resArr['msgArr'][] = 'Only an approved, active business owner can change a subscription.';
            return $resArr;
        }
        $tenantId = (int) $application['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $current = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($current['status'] !== 'SUCCESS' || $current['data'] === []) {
            return $this->propagateFailure($current, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
        }
        $currentStatus = (string) ($current['data']['subscription_status'] ?? '');
        if ($currentStatus === 'ACTIVE' && !empty($current['data']['ends_on'])) {
            $endTime = strtotime((string) $current['data']['ends_on']);
            $graceEndTime = $endTime + (2 * 86400); // 2 days grace period
            if (time() > $graceEndTime) {
                $currentStatus = 'EXPIRED';
            } elseif (time() > $endTime) {
                $currentStatus = 'GRACE_PERIOD';
            }
        }
        if ($operation === 'upgrade' && !in_array($currentStatus, ['ACTIVE', 'GRACE_PERIOD', 'EXPIRED'], true)) {
            $resArr['msgArr'][] = 'Only an active, grace period or expired subscription can be upgraded.';
            return $resArr;
        }
        if ($operation === 'renewal' && !in_array($currentStatus, ['ACTIVE', 'GRACE_PERIOD', 'EXPIRED'], true)) {
            $resArr['msgArr'][] = 'Only an active, grace period or expired subscription can be renewed.';
            return $resArr;
        }
        $planId = $operation === 'renewal'
            ? (int) $current['data']['plan_id']
            : ($this->positiveInt($actionData['plan_id'] ?? null) ?? 0);
        if ($planId < 1) {
            $resArr['msgArr'][] = 'A valid plan_id is required for an upgrade.';
            return $resArr;
        }
        if ($operation === 'upgrade' && $planId === (int) $current['data']['plan_id']) {
            $resArr['msgArr'][] = 'Choose a different plan to upgrade your subscription.';
            return $resArr;
        }
        $plan = $this->dao->getPlan($this->db, $planId);
        if ($plan['status'] !== 'SUCCESS' || $plan['data'] === []) {
            return $this->propagateFailure($plan, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
        }
        $pending = $this->dao->hasPendingSubscription($this->db, $tenantId);
        if ($pending['status'] !== 'SUCCESS') {
            return $this->propagateFailure($pending, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
        }
        if ($pending['data'] !== []) {
            $resArr['msgArr'][] = 'A subscription change request is already awaiting review.';
            return $resArr;
        }
        $qrConfig = $this->dao->getActivePaymentQrConfig($this->db);
        if ($qrConfig['status'] !== 'SUCCESS') {
            return $this->propagateFailure($qrConfig, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
        }
        if ($qrConfig['data'] === []) {
            $resArr['msgArr'][] = 'Subscription payments are not configured yet. Please contact BBG support.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $created = $this->dao->insertSubscription(
                $this->db, $tenantId, $planId, $userId,
                (string) $plan['data']['price'], (string) $plan['data']['currency'], $subscriptionId,
            );
            if ($created['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($created, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
            }
            $newSubscriptionId = (int) $created['data']['id'];
            $snapshot = $this->dao->insertSubscriptionPaymentInstructions(
                $this->db, $tenantId, $newSubscriptionId, $userId, $qrConfig['data'],
            );
            if ($snapshot['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($snapshot, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
            }
            $transaction->commit();
            $details = $this->dao->getTenantSubscription($this->db, $tenantId, $newSubscriptionId);
            if ($details['status'] !== 'SUCCESS' || $details['data'] === []) {
                return $this->propagateFailure($details, 'SubscriptionServices::requestApplicationSubscriptionReplacement');
            }
            $data = $details['data'];
            if (!empty($data['payment_qr_file_path'])) {
                $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['payment_qr_file_path']);
            }
            unset($data['payment_qr_file_path']);
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'tenant_id' => $tenantId,
                'replaces_subscription_id' => $subscriptionId,
                'subscription' => $data,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) $transaction->rollBack();
            throw $exception;
        }
    }

    private function generateApplicationProofUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::generateApplicationProofUploadUrl');
        }
        $tenantId = (int) $context['data']['application']['tenant_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $fileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $mimeType = strtolower($this->requiredText($actionData['mime_type'] ?? '', 100) ?? '');
        $fileSize = $this->positiveInt($actionData['file_size_bytes'] ?? null);
        $mimeExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        if ($subscriptionId === null || $fileName === null || !isset($mimeExtensions[$mimeType])
            || $fileSize === null || $fileSize > $this->s3Storage->getMaxUploadBytes()) {
            $resArr['msgArr'][] = 'A valid subscription_id, file name, supported proof MIME type and permitted file_size_bytes are required.';
            return $resArr;
        }
        $subscription = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'SubscriptionServices::generateApplicationProofUploadUrl');
        }
        if (!in_array($subscription['data']['subscription_status'], ['PENDING', 'REJECTED'], true)) {
            $resArr['msgArr'][] = 'Payment proof can only be uploaded for pending or rejected subscription requests.';
            return $resArr;
        }
        $pendingProof = $this->dao->hasPendingProof($this->db, $tenantId, $subscriptionId);
        if ($pendingProof['status'] !== 'SUCCESS') return $this->propagateFailure($pendingProof, 'SubscriptionServices::generateApplicationProofUploadUrl');
        if ($pendingProof['data'] !== []) {
            $resArr['msgArr'][] = 'A payment proof is already awaiting review.';
            return $resArr;
        }
        $key = 'tenants/' . $tenantId . '/subscription-proofs/' . $subscriptionId . '/'
            . bin2hex(random_bytes(16)) . '.' . $mimeExtensions[$mimeType];
        $presigned = $this->s3Storage->createUploadUrl($key, $mimeType);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'upload_url' => $presigned['url'], 'object_key' => $key, 'method' => 'PUT',
            'headers' => ['Content-Type' => $mimeType], 'expires_in' => $presigned['expires_in'],
        ];
        return $resArr;
    }

    private function submitApplicationSubscriptionProof(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->applicationOwnerContext($actionData);
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::submitApplicationSubscriptionProof');
        }
        $application = $context['data']['application'];
        $tenantId = (int) $application['tenant_id'];
        $businessId = (int) $application['business_id'];
        $userId = (int) $context['data']['user_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        $proofPath = $this->requiredText($actionData['proof_file_path'] ?? '', 500);
        $expectedPattern = '/^tenants\/' . $tenantId . '\/subscription-proofs\/(?:' . ($subscriptionId ?? 0) . '|staged)\/[a-f0-9]{32}\.(jpg|png|webp|pdf)$/D';
        if ($subscriptionId === null || $proofPath === null || preg_match($expectedPattern, $proofPath) !== 1) {
            $resArr['msgArr'][] = 'A subscription_id and server-issued proof_file_path are required.';
            return $resArr;
        }
        $verification = $this->verifyStoredProofObject($proofPath, $tenantId, $subscriptionId);
        if ($verification['status'] !== 'SUCCESS') {
            return $verification;
        }
        $subscription = $this->dao->getTenantSubscription($this->db, $tenantId, $subscriptionId);
        if ($subscription['status'] !== 'SUCCESS' || $subscription['data'] === []) {
            return $this->propagateFailure($subscription, 'SubscriptionServices::submitApplicationSubscriptionProof');
        }
        $currentStatus = (string) ($subscription['data']['subscription_status'] ?? '');
        if (!in_array($currentStatus, ['PENDING', 'REJECTED'], true)) {
            $resArr['msgArr'][] = 'Payment proof can only be submitted for pending or rejected subscription requests.';
            return $resArr;
        }
        $pendingProof = $this->dao->hasPendingProof($this->db, $tenantId, $subscriptionId);
        if ($pendingProof['status'] !== 'SUCCESS') return $this->propagateFailure($pendingProof, 'SubscriptionServices::submitApplicationSubscriptionProof');
        if ($pendingProof['data'] !== []) {
            $resArr['msgArr'][] = 'A payment proof is already awaiting review.';
            return $resArr;
        }

        $newPlanId = null;
        $newAmount = null;
        $newCurrency = null;
        $newPlanName = null;
        $requestedPlanId = $this->positiveInt($actionData['plan_id'] ?? null);
        if ($currentStatus === 'REJECTED' && $requestedPlanId !== null && $requestedPlanId !== (int) ($subscription['data']['plan_id'] ?? 0)) {
            $plan = $this->dao->getPlan($this->db, $requestedPlanId);
            if ($plan['status'] !== 'SUCCESS' || $plan['data'] === []) {
                return $this->propagateFailure($plan, 'SubscriptionServices::submitApplicationSubscriptionProof');
            }
            $newPlanId = $requestedPlanId;
            $newAmount = (string) $plan['data']['price'];
            $newCurrency = (string) $plan['data']['currency'];
            $newPlanName = (string) $plan['data']['plan_name'];
        }

        $qrConfig = $currentStatus === 'REJECTED' ? $this->dao->getActivePaymentQrConfig($this->db) : ['status' => 'SUCCESS', 'data' => []];
        $paymentRef = $this->nullableText($actionData['payment_reference'] ?? null, 120);

        $transaction = $this->db->beginTransaction();
        try {
            if ($currentStatus === 'REJECTED') {
                $existingPending = $this->dao->hasPendingSubscriptionForUpdate($this->db, $tenantId, $subscriptionId);
                if ($existingPending['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($existingPending, 'SubscriptionServices::submitApplicationSubscriptionProof');
                }
                if ($existingPending['data'] !== []) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'Another subscription request is already awaiting review for this business.';
                    return $resArr;
                }
            }
            $proof = $this->dao->insertSubscriptionProof(
                $this->db, $tenantId, $subscriptionId, $userId,
                $paymentRef, $proofPath,
            );
            if ($proof['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($proof, 'SubscriptionServices::submitApplicationSubscriptionProof');
            }
            $proofId = (int) ($proof['data']['id'] ?? 0);
            if ($currentStatus === 'REJECTED') {
                $reopened = $this->dao->setRejectedSubscriptionPending(
                    $this->db, $tenantId, $subscriptionId, $userId,
                    $newPlanId, $newAmount, $newCurrency,
                );
                if ($reopened['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($reopened, 'SubscriptionServices::submitApplicationSubscriptionProof');
                }
                if ($qrConfig['status'] === 'SUCCESS' && $qrConfig['data'] !== []) {
                    $snapshot = $this->dao->upsertSubscriptionPaymentInstructions(
                        $this->db, $tenantId, $subscriptionId, $userId, $qrConfig['data'],
                    );
                    if ($snapshot['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $this->propagateFailure($snapshot, 'SubscriptionServices::submitApplicationSubscriptionProof');
                    }
                }
                $noteParts = ['Owner resubmitted revised payment proof'];
                if ($newPlanName !== null) {
                    $noteParts[] = 'switched plan to ' . $newPlanName;
                }
                if ($paymentRef !== null) {
                    $noteParts[] = 'Ref: ' . $paymentRef;
                }
                $event = $this->dao->insertSubscriptionReviewEvent(
                    $this->db, $tenantId, $subscriptionId, $proofId,
                    'RESUBMITTED', implode(' · ', $noteParts), $userId,
                );
                if ($event['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($event, 'SubscriptionServices::submitApplicationSubscriptionProof');
                }
            }
            if (($application['approval_status'] ?? '') === 'DRAFT') {
                $submitted = $this->businessDao->setBusinessApplicationPendingAfterPayment($this->db, $tenantId, $businessId, $userId);
                if ($submitted['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($submitted, 'SubscriptionServices::submitApplicationSubscriptionProof');
                }
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => $businessId, 'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId, 'proof_id' => $proofId,
                'approval_status' => 'PENDING', 'subscription_status' => 'PENDING',
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) $transaction->rollBack();
            throw $exception;
        }
    }

    private function generateStagedCheckoutProofUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->ownerOrTenantWriteContext($actionData, 'subscription.create');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::generateStagedCheckoutProofUploadUrl');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $fileName = $this->requiredText($actionData['original_file_name'] ?? '', 255);
        $mimeType = strtolower($this->requiredText($actionData['mime_type'] ?? '', 100) ?? '');
        $fileSize = $this->positiveInt($actionData['file_size_bytes'] ?? null);
        $mimeExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        if ($fileName === null || !isset($mimeExtensions[$mimeType])
            || $fileSize === null || $fileSize > $this->s3Storage->getMaxUploadBytes()) {
            $resArr['msgArr'][] = 'A valid file name, supported proof MIME type (JPG, PNG, WEBP, PDF) and permitted file_size_bytes are required.';
            return $resArr;
        }
        $pending = $this->dao->hasPendingSubscription($this->db, $tenantId);
        if ($pending['status'] !== 'SUCCESS') {
            return $this->propagateFailure($pending, 'SubscriptionServices::generateStagedCheckoutProofUploadUrl');
        }
        if ($pending['data'] !== []) {
            $resArr['msgArr'][] = 'A subscription request is already awaiting review for this business. Cancel the pending request or wait for admin review before submitting another.';
            return $resArr;
        }
        $key = 'tenants/' . $tenantId . '/subscription-proofs/staged/'
            . bin2hex(random_bytes(16)) . '.' . $mimeExtensions[$mimeType];
        $presigned = $this->s3Storage->createUploadUrl($key, $mimeType);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'upload_url' => $presigned['url'],
            'object_key' => $key,
            'method' => 'PUT',
            'headers' => ['Content-Type' => $mimeType],
            'expires_in' => $presigned['expires_in'],
        ];
        return $resArr;
    }

    private function submitApplicationSubscriptionCheckout(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->ownerOrTenantWriteContext($actionData, 'subscription.create');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $application = $context['data']['application'] ?? null;
        if (is_array($application) && !in_array($application['approval_status'] ?? '', ['APPROVED', 'PENDING', 'DRAFT'], true)) {
            $resArr['msgArr'][] = 'Subscription checkout is only available for an eligible business workspace.';
            return $resArr;
        }
        $planId = $this->positiveInt($actionData['plan_id'] ?? null);
        $proofPath = $this->requiredText($actionData['proof_file_path'] ?? '', 500);
        $paymentRef = $this->nullableText($actionData['payment_reference'] ?? null, 120);
        $expectedPattern = '/^tenants\/' . $tenantId . '\/subscription-proofs\/staged\/[a-f0-9]{32}\.(jpg|png|webp|pdf)$/D';
        if ($planId === null || $proofPath === null || preg_match($expectedPattern, $proofPath) !== 1) {
            $resArr['msgArr'][] = 'A valid plan_id and server-issued staged proof_file_path are required to submit a subscription request.';
            return $resArr;
        }
        $verification = $this->verifyStoredProofObject($proofPath, $tenantId, null);
        if ($verification['status'] !== 'SUCCESS') {
            return $verification;
        }
        $plan = $this->dao->getPlan($this->db, $planId);
        if ($plan['status'] !== 'SUCCESS' || $plan['data'] === []) {
            return $this->propagateFailure($plan, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
        }
        $qrConfig = $this->dao->getActivePaymentQrConfig($this->db);
        if ($qrConfig['status'] !== 'SUCCESS') {
            return $this->propagateFailure($qrConfig, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
        }
        if ($qrConfig['data'] === []) {
            $resArr['msgArr'][] = 'Subscription payments are not configured yet. Please contact BBG support.';
            return $resArr;
        }

        $replacesSubscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($replacesSubscriptionId !== null) {
            $current = $this->dao->getTenantSubscription($this->db, $tenantId, $replacesSubscriptionId);
            if ($current['status'] !== 'SUCCESS' || $current['data'] === []) {
                return $this->propagateFailure($current, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }
            $currentStatus = (string) ($current['data']['subscription_status'] ?? '');
            if (!in_array($currentStatus, ['ACTIVE', 'GRACE_PERIOD', 'EXPIRED'], true)) {
                $resArr['msgArr'][] = 'Only an active, grace-period or expired subscription can be renewed or upgraded.';
                return $resArr;
            }
        } else {
            $latestReplaceable = $this->dao->getLatestReplaceableSubscription($this->db, $tenantId);
            if ($latestReplaceable['status'] !== 'SUCCESS') {
                return $this->propagateFailure($latestReplaceable, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }
            if ($latestReplaceable['data'] !== []) {
                $replacesSubscriptionId = (int) $latestReplaceable['data']['id'];
            }
        }

        $transaction = $this->db->beginTransaction();
        try {
            $existingPending = $this->dao->hasPendingSubscriptionForUpdate($this->db, $tenantId);
            if ($existingPending['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($existingPending, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }
            if ($existingPending['data'] !== []) {
                $transaction->rollBack();
                $resArr['msgArr'][] = 'A subscription request is already awaiting review for this business.';
                return $resArr;
            }

            $created = $this->dao->insertSubscription(
                $this->db,
                $tenantId,
                $planId,
                $userId,
                (string) $plan['data']['price'],
                (string) $plan['data']['currency'],
                $replacesSubscriptionId,
            );
            if ($created['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($created, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }
            $newSubscriptionId = (int) $created['data']['id'];

            $snapshot = $this->dao->insertSubscriptionPaymentInstructions(
                $this->db, $tenantId, $newSubscriptionId, $userId, $qrConfig['data'],
            );
            if ($snapshot['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($snapshot, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }

            $proof = $this->dao->insertSubscriptionProof(
                $this->db, $tenantId, $newSubscriptionId, $userId, $paymentRef, $proofPath,
            );
            if ($proof['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($proof, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }

            if (is_array($application) && ($application['approval_status'] ?? '') === 'DRAFT' && !empty($application['business_id'])) {
                $submitted = $this->businessDao->setBusinessApplicationPendingAfterPayment(
                    $this->db, $tenantId, (int) $application['business_id'], $userId,
                );
                if ($submitted['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($submitted, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
                }
            }

            $transaction->commit();

            $details = $this->dao->getTenantSubscription($this->db, $tenantId, $newSubscriptionId);
            if ($details['status'] !== 'SUCCESS' || $details['data'] === []) {
                return $this->propagateFailure($details, 'SubscriptionServices::submitApplicationSubscriptionCheckout');
            }
            $data = $details['data'];
            if (!empty($data['payment_qr_file_path'])) {
                $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['payment_qr_file_path']);
            }
            unset($data['payment_qr_file_path']);

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'tenant_id' => $tenantId,
                'replaces_subscription_id' => $replacesSubscriptionId,
                'proof_id' => (int) ($proof['data']['id'] ?? 0),
                'subscription' => $data,
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function verifyStoredProofObject(string $proofPath, int $tenantId, ?int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $storedObject = $this->s3Storage->headObject($proofPath);
            $actualMimeType = strtolower((string) ($storedObject['ContentType'] ?? ''));
            $actualFileSize = (int) ($storedObject['ContentLength'] ?? 0);
            $signature = $this->s3Storage->getObjectPrefix($proofPath);
            $signatureValid = match ($actualMimeType) {
                'image/jpeg' => str_starts_with($signature, "\xFF\xD8\xFF"),
                'image/png' => str_starts_with($signature, "\x89PNG\r\n\x1A\n"),
                'image/webp' => str_starts_with($signature, 'RIFF') && substr($signature, 8, 4) === 'WEBP',
                'application/pdf' => str_starts_with($signature, '%PDF-'),
                default => false,
            };
            $expectedExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
            if (!$signatureValid || ($expectedExtensions[$actualMimeType] ?? '') !== strtolower(pathinfo($proofPath, PATHINFO_EXTENSION))
                || $actualFileSize < 1 || $actualFileSize > $this->s3Storage->getMaxUploadBytes()) {
                $resArr['msgArr'][] = 'Uploaded subscription proof failed file type, content signature or file size verification.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            return $resArr;
        } catch (Throwable $exception) {
            $this->logger->warning('Subscription proof S3 object verification failed.', [
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'exception' => $exception,
            ]);
            $resArr['msgArr'][] = 'Subscription proof object could not be verified in storage.';
            return $resArr;
        }
    }

    private function ownerOrTenantViewContext(array $actionData): array
    {
        $ownerCtx = $this->applicationOwnerContext($actionData);
        if ($ownerCtx['status'] === 'SUCCESS') {
            $ownerCtx['data']['tenant_id'] = (int) $ownerCtx['data']['application']['tenant_id'];
            return $ownerCtx;
        }
        return $this->tenantContext($actionData, 'subscription.view');
    }

    private function ownerOrTenantWriteContext(array $actionData, string $permissionCode): array
    {
        $ownerCtx = $this->applicationOwnerContext($actionData);
        if ($ownerCtx['status'] === 'SUCCESS') {
            $ownerCtx['data']['tenant_id'] = (int) $ownerCtx['data']['application']['tenant_id'];
            return $ownerCtx;
        }
        return $this->tenantContext($actionData, $permissionCode);
    }

    private function applicationOwnerContext(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'SubscriptionServices::applicationOwnerContext');
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $application = $this->businessDao->getOwnedBusinessApplication(
            $this->db, (int) $principal['data']['user_id'], $tenantId,
        );
        if ($application['status'] !== 'SUCCESS' || $application['data'] === []
            || ($businessId !== null && (int) $application['data']['business_id'] !== $businessId)) {
            $resArr['msgArr'][] = 'The authenticated user does not own this business application.';
            return $resArr;
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['user_id' => (int) $principal['data']['user_id'], 'application' => $application['data']];
        return $resArr;
    }

    private function tenantContext(array $actionData, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'SubscriptionServices::tenantContext');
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
            return $this->propagateFailure($permission, 'SubscriptionServices::tenantContext');
        }
        if ($permission['data'] === []) {
            $resArr['msgArr'][] = 'The required subscription permission is missing for this tenant.';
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

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : (strlen($text) <= $maxLength ? $text : null);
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

    private function getPaymentInstructions(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'SubscriptionServices::getPaymentInstructions');
        }
        $qrConfig = $this->dao->getActivePaymentQrConfig($this->db);
        if ($qrConfig['status'] !== 'SUCCESS') {
            return $this->propagateFailure($qrConfig, 'SubscriptionServices::getPaymentInstructions');
        }
        if ($qrConfig['data'] === []) {
            $resArr['msgArr'][] = 'Payment instructions are not configured yet.';
            return $resArr;
        }
        $data = $qrConfig['data'];
        if (!empty($data['qr_file_path'])) {
            $data['payment_qr_url'] = $this->s3Storage->createDownloadUrl((string) $data['qr_file_path']);
        }
        unset($data['qr_file_path']);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $data;
        return $resArr;
    }

    private function cancelApplicationSubscription(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->ownerOrTenantWriteContext($actionData, 'subscription.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'SubscriptionServices::cancelApplicationSubscription');
        }
        $tenantId = (int) $context['data']['tenant_id'];
        $userId = (int) $context['data']['user_id'];
        $subscriptionId = $this->positiveInt($actionData['subscription_id'] ?? null);
        if ($subscriptionId === null) {
            $resArr['msgArr'][] = 'A valid subscription_id is required.';
            return $resArr;
        }
        $transaction = $this->db->beginTransaction();
        try {
            $result = $this->dao->cancelPendingSubscription($this->db, $tenantId, $subscriptionId, $userId);
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'SubscriptionServices::cancelApplicationSubscription');
            }
            $event = $this->dao->insertSubscriptionReviewEvent(
                $this->db,
                $tenantId,
                $subscriptionId,
                null,
                'CANCELLED',
                'Cancelled by business owner before review.',
                $userId,
            );
            if ($event['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($event, 'SubscriptionServices::cancelApplicationSubscription');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = $result['data'];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }
}
