<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\BusinessDao;
use App\Dao\PanDao;
use App\Dao\TenantDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\IBlacklistServices;
use App\Services\Interfaces\IBusinessServices;
use App\Services\Interfaces\INotificationServices;
use App\Utils\AwsS3Storage;
use App\Utils\PanCrypto;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class BusinessServices implements IBusinessServices
{
    public function __construct(
        private ConnectionInterface $db,
        private BusinessDao $dao,
        private PanDao $panDao,
        private TenantDao $tenantDao,
        private IAuthServices $authServices,
        private AwsS3Storage $s3Storage,
        private PanCrypto $panCrypto,
        private LoggerInterface $logger,
        private INotificationServices $notificationServices,
        private IBlacklistServices $blacklistServices,
    ) {}

    public function getBusiness(array $businessParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($businessParam['actionType'])) {
            $resArr['msgArr'][] = "Missing required key 'actionType'.";
            return $resArr;
        }
        if (!isset($businessParam['actionData']) || !is_array($businessParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        if (!is_string($businessParam['actionType'] ?? null) || $businessParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Unsupported actionType for getBusiness.';
            return $resArr;
        }
        $actionData = $businessParam['actionData'];
        $actionData['action'] = (string) $businessParam['actionType'];
        try {
            switch ((string) $businessParam['actionType']) {
                case 'getMyBusinessApplication':
                    $resArr = $this->getBusinessApplication($actionData);
                    break;
                case 'listMyBusinessApplications':
                    $resArr = $this->getMyBusinessApplications($actionData);
                    break;
                case 'getMyBusinessProfile':
                    $resArr = $this->getBusinessProfile($actionData);
                    break;
                case 'getBusinessVerification':
                    $resArr = $this->getBusinessVerification($actionData);
                    break;
                case 'getMyStorefront':
                    $resArr = $this->getMyStorefront($actionData);
                    break;
                case 'getOwnedStorefront':
                    $resArr = $this->getOwnedStorefront($actionData);
                    break;
                case 'getMyBusinessPan':
                    $resArr = $this->getMyBusinessPan($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported business read action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('BusinessServices::getBusiness failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Business request failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    public function manageBusiness(array $businessParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($businessParam['actionType'])) {
            $resArr['msgArr'][] = "Missing required key 'actionType'.";
            return $resArr;
        }
        if (!isset($businessParam['actionData']) || !is_array($businessParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        if (!is_string($businessParam['actionType'] ?? null) || $businessParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Unsupported actionType for manageBusiness.';
            return $resArr;
        }
        $actionData = $businessParam['actionData'];
        $actionData['action'] = (string) $businessParam['actionType'];
        try {
            switch ((string) $businessParam['actionType']) {
                case 'submitBusinessApplication':
                    $resArr = $this->manageBusinessApplication($actionData, 'submit');
                    break;
                case 'saveBusinessApplicationDraft':
                    $resArr = $this->saveBusinessApplicationDraft($actionData);
                    break;
                case 'updateBusinessApplication':
                    $resArr = $this->manageBusinessApplication($actionData, 'update');
                    break;
                case 'resubmitBusinessApplication':
                    $resArr = $this->manageBusinessApplication($actionData, 'resubmit');
                    break;
                case 'updateMyBusinessProfile':
                    $resArr = $this->manageBusinessProfile($actionData);
                    break;
                case 'updateMyStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'update');
                    break;
                case 'publishMyStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'publish');
                    break;
                case 'unpublishMyStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'unpublish');
                    break;
                case 'updateOwnedStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'update', true);
                    break;
                case 'publishOwnedStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'publish', true);
                    break;
                case 'unpublishOwnedStorefront':
                    $resArr = $this->manageMyStorefront($actionData, 'unpublish', true);
                    break;
                case 'generateBusinessMediaUploadUrl':
                    $resArr = $this->generateBusinessMediaUploadUrl($actionData);
                    break;
                case 'generatePanDocumentUploadUrl':
                    $resArr = $this->generatePanDocumentUploadUrl($actionData);
                    break;
                case 'saveBusinessPan':
                    $resArr = $this->saveBusinessPan($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported business management action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('BusinessServices::manageBusiness failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Business management failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function getBusinessApplication(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::getBusinessApplication');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? 0) ?? 0;
        if ($tenantId > 0) {
            $access = $this->requireTenantPermission((int) $principal['data']['user_id'], $tenantId, 'business.view', 'BusinessServices::getBusinessApplication');
            if ($access['status'] !== 'SUCCESS') {
                $owned = $this->dao->getMyBusinessApplication($this->db, (int) $principal['data']['user_id'], $tenantId);
                if ($owned['status'] !== 'SUCCESS' || $owned['data'] === []) {
                    return $access;
                }
            }
        }
        $result = $this->dao->getMyBusinessApplication($this->db, (int) $principal['data']['user_id'], $tenantId);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'BusinessServices::getBusinessApplication');
        }
        if ($result['data'] === []) {
            $resArr['msgArr'][] = 'No business application is associated with the authenticated user.';
            return $resArr;
        }
        $app = $result['data'];
        if (!empty($app['logo_path'])) {
            $app['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $app['logo_path']);
        }
        if (!empty($app['cover_image_path'])) {
            $app['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $app['cover_image_path']);
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $app;
        return $resArr;
    }


    private function getMyBusinessApplications(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::getMyBusinessApplications');
        }
        $result = $this->dao->getMyBusinessApplications($this->db, (int) $principal['data']['user_id']);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'BusinessServices::getMyBusinessApplications');
        }
        $items = $result['data'];
        foreach ($items as &$item) {
            if (!empty($item['logo_path'])) {
                $item['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $item['logo_path']);
            }
            if (!empty($item['cover_image_path'])) {
                $item['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $item['cover_image_path']);
            }
        }
        unset($item);
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['items' => $items];
        return $resArr;
    }

    private function getBusinessProfile(array $actionData): array
    {
        return $this->getBusinessApplication($actionData);
    }

    private function getBusinessVerification(array $actionData): array
    {
        $resArr = $this->getBusinessApplication($actionData);
        if ($resArr['status'] === 'SUCCESS') {
            $resArr['data'] = [
                'tenant_id' => $resArr['data']['tenant_id'],
                'tenant_status' => $resArr['data']['tenant_status'],
                'approval_status' => $resArr['data']['approval_status'],
                'approved_on' => $resArr['data']['approved_on'],
                'rejection_reason' => $resArr['data']['rejection_reason'],
                'publication_status' => $resArr['data']['publication_status'],
            ];
        }
        return $resArr;
    }


    private function saveBusinessApplicationDraft(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::saveBusinessApplicationDraft');
        }
        $userId = (int) $principal['data']['user_id'];
        $businessName = $this->requiredText($actionData['business_name'] ?? '', 180);
        $businessSlugInput = $this->requiredText($actionData['business_slug'] ?? '', 200);
        $tenantTypeInput = $this->requiredText($actionData['tenant_type'] ?? 'BUSINESS', 40);
        if ($businessName === null || $businessSlugInput === null || $tenantTypeInput === null) {
            $resArr['msgArr'][] = 'Business name, storefront slug and tenant type are required to save a draft.';
            return $resArr;
        }
        $businessSlug = strtolower($businessSlugInput);
        $tenantType = strtoupper($tenantTypeInput);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $businessSlug)) {
            $resArr['msgArr'][] = 'A URL-safe business_slug is required.';
            return $resArr;
        }
        $businessId = $this->positiveInt($actionData['business_id'] ?? 0) ?? 0;
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? 0) ?? 0;
        if (($businessId === 0) !== ($tenantId === 0)) {
            $resArr['msgArr'][] = 'business_id and tenant_id must be supplied together when updating a draft.';
            return $resArr;
        }
        $categoryId = $this->positiveInt($actionData['primary_category_id'] ?? 0);
        $description = $this->optionalText($actionData['business_description'] ?? '', 5000);
        $blacklist = $this->blacklistServices->validateFields([
            'business_name' => $businessName,
            'business_description' => $description,
        ]);
        if (!$blacklist['valid']) {
            return $this->blacklistServices->buildFailureResponse($blacklist);
        }
        $phone = $this->optionalText($actionData['business_phone'] ?? '', 25) ?? '';
        $whatsapp = $this->optionalText($actionData['whatsapp_number'] ?? '', 25) ?? '';
        $email = $this->optionalText($actionData['business_email'] ?? '', 190) ?? '';
        $address1 = $this->optionalText($actionData['address_line_1'] ?? '', 190) ?? '';
        $address2 = $this->optionalText($actionData['address_line_2'] ?? '', 190) ?? '';
        $city = $this->optionalText($actionData['city'] ?? '', 100) ?? '';
        $state = $this->optionalText($actionData['state'] ?? '', 100) ?? '';
        $postal = $this->optionalText($actionData['postal_code'] ?? '', 15) ?? '';
        $country = strtoupper($this->optionalText($actionData['country_code'] ?? 'IN', 2) ?? 'IN');
        $latitude = isset($actionData['latitude']) && is_numeric($actionData['latitude']) ? (float) $actionData['latitude'] : null;
        $longitude = isset($actionData['longitude']) && is_numeric($actionData['longitude']) ? (float) $actionData['longitude'] : null;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $resArr['msgArr'][] = 'A valid business_email is required.';
            return $resArr;
        }
        if (($latitude !== null && ($latitude < -90 || $latitude > 90))
            || ($longitude !== null && ($longitude < -180 || $longitude > 180))) {
            $resArr['msgArr'][] = 'Latitude or longitude is outside the valid coordinate range.';
            return $resArr;
        }
        if (strlen($country) !== 2) {
            $resArr['msgArr'][] = 'country_code must contain two characters.';
            return $resArr;
        }
        $slugResult = $this->dao->isBusinessSlugAvailable($this->db, $businessSlug, $businessId);
        if ($slugResult['status'] !== 'SUCCESS') {
            return $this->propagateFailure($slugResult, 'BusinessServices::saveBusinessApplicationDraft');
        }
        if ($slugResult['data'] !== []) {
            $resArr['msgArr'][] = 'business_slug is already in use.';
            return $resArr;
        }

        if ($businessId > 0) {
            $owned = $this->dao->getOwnedBusinessApplication($this->db, $userId, $tenantId);
            if ($owned['status'] !== 'SUCCESS' || $owned['data'] === []
                || (int) $owned['data']['business_id'] !== $businessId
                || ($owned['data']['approval_status'] ?? '') !== 'DRAFT') {
                $resArr['msgArr'][] = 'Only the owner can update an editable business draft.';
                return $resArr;
            }
            return $this->dao->updateBusinessApplicationDraft(
                $this->db, $tenantId, $businessId, $userId, $businessName, $businessSlug,
                $description ?? '', $categoryId, $phone, $whatsapp, $email, $address1, $address2,
                $city, $state, $postal, $country, $latitude, $longitude,
            );
        }

        if ($operation === 'update') {
            $blacklist = $this->blacklistServices->validateFields([
                'title' => is_scalar($actionData['title'] ?? null) ? (string) $actionData['title'] : null,
                'tagline' => is_scalar($actionData['tagline'] ?? null) ? (string) $actionData['tagline'] : null,
                'about_text' => is_scalar($actionData['about_text'] ?? null) ? (string) $actionData['about_text'] : null,
            ]);
            if (!$blacklist['valid']) {
                return $this->blacklistServices->buildFailureResponse($blacklist);
            }
        }
        $transaction = $this->db->beginTransaction();
        try {
            $tenantCode = 'TEN-' . strtoupper(bin2hex(random_bytes(8)));
            $tenant = $this->dao->insertTenant($this->db, $tenantCode, $businessName, $tenantType, $userId);
            if ($tenant['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($tenant, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $newTenantId = (int) $tenant['data']['id'];
            $membership = $this->dao->insertMembership($this->db, $newTenantId, $userId);
            if ($membership['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($membership, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $role = $this->dao->ensureTenantOwnerRole($this->db);
            if ($role['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($role, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $assignment = $this->dao->insertOwnerAssignment($this->db, $newTenantId, $userId, (int) $role['data']['id']);
            if ($assignment['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($assignment, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $profile = $this->dao->insertBusinessProfile(
                $this->db, $newTenantId, $businessName, $businessSlug, $description ?? '', $categoryId,
                $phone, $whatsapp, $email, $address1, $address2, $city, $state, $postal, $country,
                $latitude, $longitude, $userId, 'DRAFT',
            );
            if ($profile['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($profile, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $storefront = $this->dao->insertStorefrontSettings($this->db, $newTenantId, $userId);
            if ($storefront['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($storefront, 'BusinessServices::saveBusinessApplicationDraft');
            }
            $transaction->commit();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => (int) $profile['data']['id'],
                'tenant_id' => $newTenantId,
                'approval_status' => 'DRAFT',
            ];
            return $resArr;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) $transaction->rollBack();
            throw $exception;
        }
    }

    private function manageBusinessApplication(array $actionData, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::manageBusinessApplication');
        }
        $userId = (int) $principal['data']['user_id'];
        $businessName = $this->requiredText($actionData['business_name'] ?? '', 180);
        $businessSlugInput = $this->requiredText($actionData['business_slug'] ?? '', 200);
        $tenantTypeInput = $this->requiredText($actionData['tenant_type'] ?? '', 40);
        if ($businessName === null || $businessSlugInput === null || $tenantTypeInput === null) {
            $resArr['msgArr'][] = 'Business name, slug and tenant type are required.';
            return $resArr;
        }
        $businessSlug = strtolower($businessSlugInput);
        $tenantType = strtoupper($tenantTypeInput);
        if ($businessSlug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $businessSlug)) {
            $resArr['msgArr'][] = 'A URL-safe business_slug is required.';
            return $resArr;
        }

        $businessId = $this->positiveInt($actionData['business_id'] ?? 0) ?? 0;
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? 0) ?? 0;
        $resubmit = $operation === 'resubmit';
        $submittingDraft = $operation === 'submit' && ($businessId > 0 || $tenantId > 0);
        if ($operation !== 'submit' && ($businessId === 0 || $tenantId === 0)) {
            $resArr['msgArr'][] = 'business_id and tenant_id are required to update or resubmit an application.';
            return $resArr;
        }
        if ($operation !== 'submit' && !$submittingDraft) {
            $access = $this->requireTenantPermission($userId, $tenantId, 'business.update', 'BusinessServices::manageBusinessApplication');
            if ($access['status'] !== 'SUCCESS') {
                $existingCheck = $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
                if ($existingCheck['status'] !== 'SUCCESS' || $existingCheck['data'] === []) {
                    return $access;
                }
            }
        }
        $categoryId = $this->positiveInt($actionData['primary_category_id'] ?? 0);
        $description = $this->optionalText($actionData['business_description'] ?? '', 5000);
        $blacklist = $this->blacklistServices->validateFields([
            'business_name' => $businessName,
            'business_description' => $description,
        ]);
        if (!$blacklist['valid']) {
            return $this->blacklistServices->buildFailureResponse($blacklist);
        }
        $phone = $this->optionalText($actionData['business_phone'] ?? '', 25) ?? '';
        $whatsapp = $this->optionalText($actionData['whatsapp_number'] ?? '', 25) ?? '';
        $email = $this->optionalText($actionData['business_email'] ?? '', 190) ?? '';
        $address1 = $this->optionalText($actionData['address_line_1'] ?? '', 190) ?? '';
        $address2 = $this->optionalText($actionData['address_line_2'] ?? '', 190) ?? '';
        $city = $this->optionalText($actionData['city'] ?? '', 100) ?? '';
        $state = $this->optionalText($actionData['state'] ?? '', 100) ?? '';
        $postal = $this->optionalText($actionData['postal_code'] ?? '', 15) ?? '';
        $country = strtoupper($this->optionalText($actionData['country_code'] ?? 'IN', 2) ?? 'IN');
        $latitude = isset($actionData['latitude']) && is_numeric($actionData['latitude']) ? (float) $actionData['latitude'] : null;
        $longitude = isset($actionData['longitude']) && is_numeric($actionData['longitude']) ? (float) $actionData['longitude'] : null;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $resArr['msgArr'][] = 'A valid business_email is required.';
            return $resArr;
        }
        if (($latitude !== null && ($latitude < -90 || $latitude > 90))
            || ($longitude !== null && ($longitude < -180 || $longitude > 180))
        ) {
            $resArr['msgArr'][] = 'Latitude or longitude is outside the valid coordinate range.';
            return $resArr;
        }
        if ($country === '' || strlen($country) !== 2) {
            $resArr['msgArr'][] = 'country_code must contain two characters.';
            return $resArr;
        }

        try {
            $slugResult = $this->dao->isBusinessSlugAvailable($this->db, $businessSlug, $businessId);
            if ($slugResult['status'] !== 'SUCCESS') {
                return $this->propagateFailure($slugResult, 'BusinessServices::manageBusinessApplication');
            }
            if ($slugResult['data'] !== []) {
                $resArr['msgArr'][] = 'business_slug is already in use.';
                return $resArr;
            }

            $panInput = $this->extractPanSubmissionPayload($actionData);
            if ($operation === 'submit') {
                if ($panInput['has_any']) {
                    $panValidation = $this->validatePanInput($panInput, $userId, $tenantId);
                    if ($panValidation['status'] !== 'SUCCESS') {
                        return $panValidation;
                    }
                } elseif ($submittingDraft) {
                    $existingPan = $this->panDao->getCurrentPanByTenant($this->db, $tenantId);
                    if ($existingPan['status'] !== 'SUCCESS') {
                        return $this->propagateFailure($existingPan, 'BusinessServices::manageBusinessApplication');
                    }
                    $panStatus = strtoupper((string) ($existingPan['data']['verification_status'] ?? ''));
                    if ($existingPan['data'] === [] || !in_array($panStatus, ['PENDING', 'VERIFIED'], true)) {
                        $resArr['msgArr'][] = 'PAN details and PAN card document are required before final business submission.';
                        return $resArr;
                    }
                } else {
                    $resArr['msgArr'][] = 'PAN ownership type, valid PAN number, and PAN card document are required before final business submission.';
                    return $resArr;
                }
            }

            if ($operation !== 'submit' || $submittingDraft) {
                $existing = $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
                if ($existing['status'] !== 'SUCCESS') {
                    return $this->propagateFailure($existing, 'BusinessServices::manageBusinessApplication');
                }
                $allowedStatus = $operation === 'resubmit'
                    ? ['REJECTED']
                    : ($submittingDraft ? ['DRAFT'] : ['PENDING']);
                if ($existing['data'] === [] || (int) $existing['data']['business_id'] !== $businessId
                    || !in_array($existing['data']['approval_status'], $allowedStatus, true)
                ) {
                    $resArr['msgArr'][] = $submittingDraft
                        ? 'Only a saved draft owned by you can be submitted.'
                        : 'Only the authenticated tenant owner can update a pending or rejected application.';
                    return $resArr;
                }
                if ($operation === 'update') {
            $blacklist = $this->blacklistServices->validateFields([
                'title' => is_scalar($actionData['title'] ?? null) ? (string) $actionData['title'] : null,
                'tagline' => is_scalar($actionData['tagline'] ?? null) ? (string) $actionData['tagline'] : null,
                'about_text' => is_scalar($actionData['about_text'] ?? null) ? (string) $actionData['about_text'] : null,
            ]);
            if (!$blacklist['valid']) {
                return $this->blacklistServices->buildFailureResponse($blacklist);
            }
        }
        $transaction = $this->db->beginTransaction();
                try {
                    $transitionToPending = $resubmit || $submittingDraft;
                    $update = $this->dao->updateBusinessApplication(
                        $this->db, $tenantId, $businessId, $userId, $businessName, $businessSlug,
                        $description ?? '', $categoryId, $phone, $whatsapp, $email, $address1, $address2,
                        $city, $state, $postal, $country, $latitude, $longitude, $transitionToPending,
                    );
                    if ($update['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $this->propagateFailure($update, 'BusinessServices::manageBusinessApplication');
                    }
                    if ($panInput['has_any']) {
                        $panSave = $this->persistPanSubmission($tenantId, $userId, $panInput);
                        if ($panSave['status'] !== 'SUCCESS') {
                            $transaction->rollBack();
                            return $panSave;
                        }
                    }
                    $transaction->commit();
                    if ($transitionToPending) {
                        $this->notificationServices->dispatchEvent([
                            'notification_type' => 'BUSINESS_SUBMITTED',
                            'title' => 'Business application submitted',
                            'message' => $businessName . ' was submitted for verification review.',
                            'tenant_id' => $tenantId,
                            'actor_user_id' => $userId,
                            'exclude_user_id' => $userId,
                            'reference_type' => 'BUSINESS',
                            'reference_id' => $businessId,
                            'route' => '/admin/businesses',
                            'platform_permission' => 'business.approve',
                        ]);
                    }
                    $resArr['status'] = 'SUCCESS';
                    $resArr['data'] = [
                        'business_id' => $businessId,
                        'tenant_id' => $tenantId,
                        'approval_status' => $transitionToPending ? 'PENDING' : $existing['data']['approval_status'],
                    ];
                    return $resArr;
                } catch (Throwable $exception) {
                    if ($transaction->isActive()) {
                        $transaction->rollBack();
                    }
                    throw $exception;
                }
            }

            // A user may own multiple businesses. Each submission creates a separate tenant.

            if ($operation === 'update') {
            $blacklist = $this->blacklistServices->validateFields([
                'title' => is_scalar($actionData['title'] ?? null) ? (string) $actionData['title'] : null,
                'tagline' => is_scalar($actionData['tagline'] ?? null) ? (string) $actionData['tagline'] : null,
                'about_text' => is_scalar($actionData['about_text'] ?? null) ? (string) $actionData['about_text'] : null,
            ]);
            if (!$blacklist['valid']) {
                return $this->blacklistServices->buildFailureResponse($blacklist);
            }
        }
        $transaction = $this->db->beginTransaction();
            try {
                $tenantCode = 'TEN-' . strtoupper(bin2hex(random_bytes(8)));
                $tenant = $this->dao->insertTenant($this->db, $tenantCode, $businessName, $tenantType, $userId);
                if ($tenant['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($tenant, 'BusinessServices::manageBusinessApplication');
                }
                $newTenantId = (int) $tenant['data']['id'];
                $membership = $this->dao->insertMembership($this->db, $newTenantId, $userId);
                if ($membership['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($membership, 'BusinessServices::manageBusinessApplication');
                }
                $role = $this->dao->ensureTenantOwnerRole($this->db);
                if ($role['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($role, 'BusinessServices::manageBusinessApplication');
                }
                $assignment = $this->dao->insertOwnerAssignment($this->db, $newTenantId, $userId, (int) $role['data']['id']);
                if ($assignment['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($assignment, 'BusinessServices::manageBusinessApplication');
                }
                $profile = $this->dao->insertBusinessProfile(
                    $this->db, $newTenantId, $businessName, $businessSlug, $description ?? '', $categoryId,
                    $phone, $whatsapp, $email, $address1, $address2, $city, $state, $postal, $country, $latitude, $longitude, $userId,
                );
                if ($profile['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($profile, 'BusinessServices::manageBusinessApplication');
                }
                $storefront = $this->dao->insertStorefrontSettings($this->db, $newTenantId, $userId);
                if ($storefront['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($storefront, 'BusinessServices::manageBusinessApplication');
                }
                if ($panInput['has_any']) {
                    $panSave = $this->persistPanSubmission($newTenantId, $userId, $panInput);
                    if ($panSave['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $panSave;
                    }
                }
                $transaction->commit();
                $this->notificationServices->dispatchEvent([
                    'notification_type' => 'BUSINESS_SUBMITTED',
                    'title' => 'New business application submitted',
                    'message' => $businessName . ' was submitted for verification review.',
                    'tenant_id' => $newTenantId,
                    'actor_user_id' => $userId,
                    'exclude_user_id' => $userId,
                    'reference_type' => 'BUSINESS',
                    'reference_id' => (int) $profile['data']['id'],
                    'route' => '/admin/businesses',
                    'platform_permission' => 'business.approve',
                ]);
                $resArr['status'] = 'SUCCESS';
                $resArr['data'] = ['business_id' => (int) $profile['data']['id'], 'tenant_id' => $newTenantId, 'approval_status' => 'PENDING'];
                return $resArr;
            } catch (Throwable $exception) {
                if ($transaction->isActive()) {
                    $transaction->rollBack();
                }
                throw $exception;
            }
        } catch (Throwable $exception) {
            $this->logger->error('BusinessServices::manageBusinessApplication failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Business application could not be saved.';
            $resArr['data'] = [];
            return $resArr;
        }
    }


    private function getOwnedStorefront(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::getOwnedStorefront');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $userId = (int) $principal['data']['user_id'];
        $business = $this->dao->getOwnedBusinessApplication($this->db, $userId, $tenantId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'BusinessServices::getOwnedStorefront');
        }
        if (($business['data']['approval_status'] ?? '') !== 'APPROVED'
            || ($business['data']['tenant_status'] ?? '') !== 'ACTIVE') {
            $resArr['msgArr'][] = 'Only an approved, active business owner can configure its storefront.';
            return $resArr;
        }
        $entitlement = $this->requireTenantEntitlement($tenantId, 'STOREFRONT_ACCESS', 'BusinessServices::getOwnedStorefront');
        if ($entitlement['status'] !== 'SUCCESS') return $entitlement;
        $settings = $this->dao->getStorefrontSettings($this->db, $tenantId);
        if ($settings['status'] !== 'SUCCESS') {
            return $this->propagateFailure($settings, 'BusinessServices::getOwnedStorefront');
        }
        if ($settings['data'] === []) {
            $created = $this->dao->insertStorefrontSettings($this->db, $tenantId, (int) $principal['data']['user_id']);
            if ($created['status'] === 'SUCCESS') {
                $settings = $this->dao->getStorefrontSettings($this->db, $tenantId);
            }
        }
        if ($settings['data'] === [] || $settings['status'] !== 'SUCCESS') {
            return $this->propagateFailure($settings, 'BusinessServices::getOwnedStorefront');
        }
        $businessData = $business['data'];
        if (!empty($businessData['logo_path'])) {
            $businessData['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $businessData['logo_path']);
        }
        if (!empty($businessData['cover_image_path'])) {
            $businessData['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $businessData['cover_image_path']);
        }
        $settingsData = $settings['data'];
        $settingsData['publication_status'] = $businessData['publication_status'] ?? 'DRAFT';
        $settingsData['approval_status'] = $businessData['approval_status'] ?? 'PENDING';
        $settingsData['business_name'] = $businessData['business_name'] ?? '';
        $settingsData['business_slug'] = $businessData['business_slug'] ?? '';
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['business' => $businessData, 'storefront' => $settingsData];
        return $resArr;
    }

    private function getMyStorefront(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::getMyStorefront');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $access = $this->requireTenantPermission((int) $principal['data']['user_id'], $tenantId, 'business.view', 'BusinessServices::getMyStorefront');
        if ($access['status'] !== 'SUCCESS') return $access;
        $entitlement = $this->requireTenantEntitlement($tenantId, 'STOREFRONT_ACCESS', 'BusinessServices::getMyStorefront');
        if ($entitlement['status'] !== 'SUCCESS') return $entitlement;
        $business = $this->dao->getMyBusinessApplication($this->db, (int) $principal['data']['user_id'], $tenantId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'BusinessServices::getMyStorefront');
        }
        $settings = $this->dao->getStorefrontSettings($this->db, $tenantId);
        if ($settings['status'] !== 'SUCCESS') {
            return $this->propagateFailure($settings, 'BusinessServices::getMyStorefront');
        }
        if ($settings['data'] === []) {
            $created = $this->dao->insertStorefrontSettings($this->db, $tenantId, (int) $principal['data']['user_id']);
            if ($created['status'] === 'SUCCESS') {
                $settings = $this->dao->getStorefrontSettings($this->db, $tenantId);
            }
        }
        if ($settings['data'] === [] || $settings['status'] !== 'SUCCESS') {
            $resArr['msgArr'][] = 'Storefront settings were not found.';
            return $resArr;
        }
        $businessData = $business['data'];
        if (!empty($businessData['logo_path'])) {
            $businessData['logo_url'] = $this->s3Storage->resolveDownloadUrl((string) $businessData['logo_path']);
        }
        if (!empty($businessData['cover_image_path'])) {
            $businessData['cover_image_url'] = $this->s3Storage->resolveDownloadUrl((string) $businessData['cover_image_path']);
        }
        $settingsData = $settings['data'];
        $settingsData['publication_status'] = $businessData['publication_status'] ?? 'DRAFT';
        $settingsData['approval_status'] = $businessData['approval_status'] ?? 'PENDING';
        $settingsData['business_name'] = $businessData['business_name'] ?? '';
        $settingsData['business_slug'] = $businessData['business_slug'] ?? '';
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['business' => $businessData, 'storefront' => $settingsData];
        return $resArr;
    }

    private function manageMyStorefront(array $actionData, string $operation, bool $ownerScoped = false): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::manageMyStorefront');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        if (!$ownerScoped) {
            $access = $this->requireTenantPermission($userId, $tenantId, 'business.update', 'BusinessServices::manageMyStorefront');
            if ($access['status'] !== 'SUCCESS') return $access;
        }
        $entitlement = $this->requireTenantEntitlement($tenantId, 'STOREFRONT_ACCESS', 'BusinessServices::manageMyStorefront');
        if ($entitlement['status'] !== 'SUCCESS') return $entitlement;
        $business = $ownerScoped
            ? $this->dao->getOwnedBusinessApplication($this->db, $userId, $tenantId)
            : $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
        if ($business['status'] !== 'SUCCESS' || $business['data'] === []) {
            return $this->propagateFailure($business, 'BusinessServices::manageMyStorefront');
        }
        if (($business['data']['approval_status'] ?? '') !== 'APPROVED'
            || ($ownerScoped && ($business['data']['tenant_status'] ?? '') !== 'ACTIVE')) {
            $resArr['msgArr'][] = 'Only an approved, active business can manage or publish its storefront.';
            return $resArr;
        }
        if ($operation === 'unpublish') {
            $publish = false;
        } else {
            $publish = $operation === 'publish';
        }

        if ($operation === 'update') {
            $blacklist = $this->blacklistServices->validateFields([
                'title' => is_scalar($actionData['title'] ?? null) ? (string) $actionData['title'] : null,
                'tagline' => is_scalar($actionData['tagline'] ?? null) ? (string) $actionData['tagline'] : null,
                'about_text' => is_scalar($actionData['about_text'] ?? null) ? (string) $actionData['about_text'] : null,
            ]);
            if (!$blacklist['valid']) {
                return $this->blacklistServices->buildFailureResponse($blacklist);
            }
        }
        $transaction = $this->db->beginTransaction();
        try {
            if ($operation === 'update') {
                $settings = $this->dao->getStorefrontSettings($this->db, $tenantId);
                if ($settings['status'] !== 'SUCCESS' || $settings['data'] === []) {
                    $transaction->rollBack();
                    return $this->propagateFailure($settings, 'BusinessServices::manageMyStorefront');
                }
                $showPrices = $this->booleanValue($actionData['show_prices'] ?? $settings['data']['show_prices']);
                $acceptOrders = $this->booleanValue($actionData['accept_online_orders'] ?? $settings['data']['accept_online_orders']);
                $whatsappEnabled = $this->booleanValue($actionData['whatsapp_enabled'] ?? $settings['data']['whatsapp_enabled']);
                if ($showPrices === null || $acceptOrders === null || $whatsappEnabled === null) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'show_prices, accept_online_orders and whatsapp_enabled must be boolean values.';
                    return $resArr;
                }
                $whatsappInput = array_key_exists('whatsapp_number', $actionData)
                    ? $this->optionalText($actionData['whatsapp_number'], 25)
                    : (string) ($settings['data']['whatsapp_number'] ?? '');
                if (array_key_exists('whatsapp_number', $actionData)
                    && is_scalar($actionData['whatsapp_number'])
                    && strlen(trim((string) $actionData['whatsapp_number'])) > 25
                ) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'whatsapp_number must not exceed 25 characters.';
                    return $resArr;
                }
                $whatsapp = $whatsappInput;
                if ($whatsapp !== null && !preg_match('/^\\+?[0-9]{8,15}$/', $whatsapp)) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'whatsapp_number must contain 8 to 15 digits with an optional leading plus sign.';
                    return $resArr;
                }
                if ($whatsappEnabled === 1 && ($whatsapp === null || trim($whatsapp) === '')) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'A WhatsApp number is required when whatsapp_enabled is true.';
                    return $resArr;
                }
                $titleInput = $actionData['storefront_title'] ?? $settings['data']['storefront_title'];
                $descriptionInput = $actionData['storefront_description'] ?? $settings['data']['storefront_description'];
                $themeInput = $actionData['theme_code'] ?? $settings['data']['theme_code'];
                if ((array_key_exists('storefront_title', $actionData) && !is_scalar($titleInput))
                    || (array_key_exists('storefront_description', $actionData) && !is_scalar($descriptionInput))
                    || (array_key_exists('theme_code', $actionData) && !is_scalar($themeInput))
                    || (array_key_exists('whatsapp_number', $actionData) && !is_scalar($actionData['whatsapp_number']))
                    || (is_scalar($titleInput) && strlen(trim((string) $titleInput)) > 180)
                    || (is_scalar($descriptionInput) && strlen(trim((string) $descriptionInput)) > 500)
                    || (is_scalar($themeInput) && strlen(trim((string) $themeInput)) > 50)
                ) {
                    $transaction->rollBack();
                    $resArr['msgArr'][] = 'Storefront title, description or theme_code exceeds its allowed length.';
                    return $resArr;
                }
                $hasLogo = array_key_exists('logo_path', $actionData);
                $hasCover = array_key_exists('cover_image_path', $actionData);
                $logoPath = $hasLogo ? trim((string) ($actionData['logo_path'] ?? '')) : null;
                $coverImagePath = $hasCover ? trim((string) ($actionData['cover_image_path'] ?? '')) : null;
                if ($hasLogo && $logoPath !== '' && $logoPath !== null) {
                    if (!str_starts_with($logoPath, "tenants/{$tenantId}/")) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'Invalid logo_path for this business workspace.';
                        return $resArr;
                    }
                    try {
                        $this->s3Storage->headObject($logoPath);
                    } catch (Throwable) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'Logo file not found or upload incomplete on S3.';
                        return $resArr;
                    }
                }
                if ($hasCover && $coverImagePath !== '' && $coverImagePath !== null) {
                    if (!str_starts_with($coverImagePath, "tenants/{$tenantId}/")) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'Invalid cover_image_path for this business workspace.';
                        return $resArr;
                    }
                    try {
                        $this->s3Storage->headObject($coverImagePath);
                    } catch (Throwable) {
                        $transaction->rollBack();
                        $resArr['msgArr'][] = 'Cover image file not found or upload incomplete on S3.';
                        return $resArr;
                    }
                }

                $updated = $this->dao->updateStorefrontSettings(
                    $this->db, $tenantId, $userId,
                    $this->optionalText($titleInput, 180),
                    $this->optionalText($descriptionInput, 500),
                    $this->optionalText($themeInput, 50),
                    $showPrices, $acceptOrders, $whatsappEnabled,
                );
                if ($updated['status'] !== 'SUCCESS') {
                    $transaction->rollBack();
                    return $this->propagateFailure($updated, 'BusinessServices::manageMyStorefront');
                }
                if ($hasLogo || $hasCover) {
                    $mediaUpdate = $this->dao->updateBusinessMediaPaths(
                        $this->db,
                        $tenantId,
                        $userId,
                        $hasLogo,
                        $logoPath,
                        $hasCover,
                        $coverImagePath,
                    );
                    if ($mediaUpdate['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $this->propagateFailure($mediaUpdate, 'BusinessServices::manageMyStorefront');
                    }
                }
                if (array_key_exists('whatsapp_number', $actionData)) {
                    $whatsappUpdate = $this->dao->updateWhatsAppNumber($this->db, $tenantId, $userId, $whatsapp);
                    if ($whatsappUpdate['status'] !== 'SUCCESS') {
                        $transaction->rollBack();
                        return $this->propagateFailure($whatsappUpdate, 'BusinessServices::manageMyStorefront');
                    }
                }
                $transaction->commit();
                $this->notificationServices->dispatchEvent([
                    'notification_type' => 'BUSINESS_SUBMITTED',
                    'title' => 'New business application submitted',
                    'message' => $businessName . ' was submitted for verification review.',
                    'tenant_id' => $newTenantId,
                    'actor_user_id' => $userId,
                    'exclude_user_id' => $userId,
                    'reference_type' => 'BUSINESS',
                    'reference_id' => (int) $profile['data']['id'],
                    'route' => '/admin/businesses',
                    'platform_permission' => 'business.approve',
                ]);
                $resArr['status'] = 'SUCCESS';
                $resArr['data'] = ['tenant_id' => $tenantId];
                return $resArr;
            }

            $result = $this->dao->setStorefrontPublication($this->db, $tenantId, $userId, $publish);
            if ($result['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $this->propagateFailure($result, 'BusinessServices::manageMyStorefront');
            }
            $transaction->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            $this->logger->error('BusinessServices::manageMyStorefront failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Storefront operation failed unexpectedly.';
            $resArr['data'] = [];
            return $resArr;
        }
    }

    private function manageBusinessProfile(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::manageBusinessProfile');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        $businessId = $this->positiveInt($actionData['business_id'] ?? null);
        $businessName = $this->requiredText($actionData['business_name'] ?? '', 180);
        if ($tenantId === null || $businessId === null || $businessName === null) {
            $resArr['msgArr'][] = 'tenant_id, business_id and business_name are required.';
            return $resArr;
        }
        $blacklist = $this->blacklistServices->validateFields([
            'business_name' => $businessName,
            'business_description' => is_scalar($actionData['business_description'] ?? null) ? (string) $actionData['business_description'] : null,
        ]);
        if (!$blacklist['valid']) {
            return $this->blacklistServices->buildFailureResponse($blacklist);
        }
        $access = $this->requireTenantPermission((int) $principal['data']['user_id'], $tenantId, 'business.update', 'BusinessServices::manageBusinessProfile');
        if ($access['status'] !== 'SUCCESS') return $access;
        $entitlement = $this->requireTenantEntitlement($tenantId, 'business.profile', 'BusinessServices::manageBusinessProfile');
        if ($entitlement['status'] !== 'SUCCESS') return $entitlement;
        $existing = $this->dao->getMyBusinessApplication($this->db, (int) $principal['data']['user_id'], $tenantId);
        if ($existing['status'] !== 'SUCCESS') {
            return $this->propagateFailure($existing, 'BusinessServices::manageBusinessProfile');
        }
        if ($existing['data'] === [] || (int) $existing['data']['business_id'] !== $businessId
            || $existing['data']['approval_status'] !== 'APPROVED'
        ) {
            $resArr['msgArr'][] = 'Only a tenant member with business.update can update an approved business profile.';
            return $resArr;
        }
        $email = $this->optionalText($actionData['business_email'] ?? '', 190) ?? '';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $resArr['msgArr'][] = 'A valid business_email is required.';
            return $resArr;
        }

        $logoPath = isset($actionData['logo_path']) ? trim((string) $actionData['logo_path']) : null;
        $coverImagePath = isset($actionData['cover_image_path']) ? trim((string) $actionData['cover_image_path']) : null;
        if ($logoPath !== null && $logoPath !== '' && str_starts_with($logoPath, 'tenants/')) {
            try {
                $this->s3Storage->headObject($logoPath);
            } catch (Throwable) {
                $resArr['msgArr'][] = 'Logo file not found or upload incomplete on S3.';
                return $resArr;
            }
        }
        if ($coverImagePath !== null && $coverImagePath !== '' && str_starts_with($coverImagePath, 'tenants/')) {
            try {
                $this->s3Storage->headObject($coverImagePath);
            } catch (Throwable) {
                $resArr['msgArr'][] = 'Cover image file not found or upload incomplete on S3.';
                return $resArr;
            }
        }

        $resArr = $this->dao->updateBusinessProfile(
            $this->db, $tenantId, $businessId, (int) $principal['data']['user_id'], $businessName,
            $this->optionalText($actionData['business_description'] ?? '', 5000) ?? '',
            $this->optionalText($actionData['business_phone'] ?? '', 25) ?? '',
            $this->optionalText($actionData['whatsapp_number'] ?? '', 25) ?? '',
            $email,
            $this->optionalText($actionData['address_line_1'] ?? '', 190) ?? '',
            $this->optionalText($actionData['address_line_2'] ?? '', 190) ?? '',
            $this->optionalText($actionData['city'] ?? '', 100) ?? '',
            $this->optionalText($actionData['state'] ?? '', 100) ?? '',
            $this->optionalText($actionData['postal_code'] ?? '', 15) ?? '',
            $logoPath,
            $coverImagePath,
        );
        if ($resArr['status'] !== 'SUCCESS') {
            return $this->propagateFailure($resArr, 'BusinessServices::manageBusinessProfile');
        }
        return $resArr;
    }

    private function requireTenantPermission(int $userId, int $tenantId, string $permissionCode, string $context): array
    {
        $permission = $this->tenantDao->hasTenantPermission($this->db, $userId, $tenantId, $permissionCode);
        if ($permission['status'] !== 'SUCCESS') {
            return $this->propagateFailure($permission, $context);
        }
        if ($permission['data'] === []) {
            return ['status' => 'FAILED', 'msgArr' => [$permissionCode . ' permission is required for this tenant.'], 'data' => []];
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
    }

    private function requireTenantEntitlement(int $tenantId, string $entitlementCode, string $context): array
    {
        $entitlement = $this->tenantDao->hasTenantEntitlement($this->db, $tenantId, $entitlementCode);
        if ($entitlement['status'] !== 'SUCCESS') {
            return $this->propagateFailure($entitlement, $context);
        }
        if ($entitlement['data'] === []) {
            return ['status' => 'FAILED', 'msgArr' => ['An active subscription with ' . $entitlementCode . ' entitlement is required.'], 'data' => []];
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
    }

    private function principal(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $resArr = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($resArr['status'] !== 'SUCCESS') {
            $resArr['msgArr'][] = 'BusinessServices could not resolve the authenticated user.';
        }
        return $resArr;
    }

    private function booleanValue(mixed $value): ?int
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($value === 0 || $value === 1 || $value === '0' || $value === '1') {
            return (int) $value;
        }
        return null;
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

    private function optionalText(mixed $value, int $maxLength): ?string
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return strlen($text) <= $maxLength ? $text : null;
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

    private function generateBusinessMediaUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::generateBusinessMediaUploadUrl');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }

        $access = $this->requireTenantPermission($userId, $tenantId, 'business.update', 'BusinessServices::generateBusinessMediaUploadUrl');
        if ($access['status'] !== 'SUCCESS') return $access;

        $mediaType = strtolower(trim((string) ($actionData['media_type'] ?? 'logo')));
        if (!in_array($mediaType, ['logo', 'cover'], true)) {
            $resArr['msgArr'][] = 'media_type must be either "logo" or "cover".';
            return $resArr;
        }

        $mimeType = strtolower(trim((string) ($actionData['mime_type'] ?? $actionData['content_type'] ?? 'image/jpeg')));
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($allowedMimes[$mimeType])) {
            $resArr['msgArr'][] = 'Unsupported media type. Allowed: image/jpeg, image/png, image/webp.';
            return $resArr;
        }

        $fileSize = $this->positiveInt($actionData['file_size'] ?? 0);
        $maxBytes = $this->s3Storage->getMaxUploadBytes();
        if ($fileSize !== null && $fileSize > $maxBytes) {
            $resArr['msgArr'][] = 'Image exceeds maximum permitted file size of ' . round($maxBytes / (1024 * 1024)) . 'MB.';
            return $resArr;
        }

        $ext = $allowedMimes[$mimeType];
        $key = sprintf('tenants/%d/branding/%s_%s.%s', $tenantId, $mediaType, bin2hex(random_bytes(16)), $ext);

        try {
            $upload = $this->s3Storage->createUploadUrl($key, $mimeType);
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'upload_url' => $upload['url'],
                'object_key' => $key,
                'expires_in' => $upload['expires_in'],
                'required_headers' => [
                    'Content-Type' => $mimeType,
                ],
            ];
            return $resArr;
        } catch (Throwable $e) {
            $this->logger->error('BusinessServices::generateBusinessMediaUploadUrl failed.', ['exception' => $e]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Unable to generate S3 upload URL for business media.';
            return $resArr;
        }
    }

    private function getMyBusinessPan(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::getMyBusinessPan');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $access = $this->requireTenantPermission($userId, $tenantId, 'business.view', 'BusinessServices::getMyBusinessPan');
        if ($access['status'] !== 'SUCCESS') {
            $owned = $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
            if ($owned['status'] !== 'SUCCESS' || $owned['data'] === []) {
                return $access;
            }
        }

        $current = $this->panDao->getCurrentPanByTenant($this->db, $tenantId);
        if ($current['status'] !== 'SUCCESS') {
            return $this->propagateFailure($current, 'BusinessServices::getMyBusinessPan');
        }
        $history = $this->panDao->listPanHistoryByTenant($this->db, $tenantId);
        if ($history['status'] !== 'SUCCESS') {
            return $this->propagateFailure($history, 'BusinessServices::getMyBusinessPan');
        }
        $req = $this->panDao->getPanRequirementByTenant($this->db, $tenantId);
        if ($req['status'] !== 'SUCCESS') {
            return $this->propagateFailure($req, 'BusinessServices::getMyBusinessPan');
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

    private function generatePanDocumentUploadUrl(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::generatePanDocumentUploadUrl');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? 0) ?? 0;

        if ($tenantId > 0) {
            $access = $this->requireTenantPermission($userId, $tenantId, 'business.update', 'BusinessServices::generatePanDocumentUploadUrl');
            if ($access['status'] !== 'SUCCESS') {
                $owned = $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
                if ($owned['status'] !== 'SUCCESS' || $owned['data'] === []) {
                    return $access;
                }
            }
        }

        $mimeType = strtolower(trim((string) ($actionData['mime_type'] ?? $actionData['content_type'] ?? '')));
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowedMimes[$mimeType])) {
            $resArr['msgArr'][] = 'Unsupported PAN document type. Allowed: JPG, PNG, WEBP, or PDF.';
            return $resArr;
        }

        $fileSize = $this->positiveInt($actionData['file_size'] ?? 0);
        $maxBytes = min(5 * 1024 * 1024, $this->s3Storage->getMaxUploadBytes());
        if ($fileSize === null || $fileSize > $maxBytes) {
            $resArr['msgArr'][] = 'PAN document must be between 1 byte and 5MB.';
            return $resArr;
        }

        $ext = $allowedMimes[$mimeType];
        $key = $tenantId > 0
            ? sprintf('tenants/%d/pan/pan_card_%s.%s', $tenantId, bin2hex(random_bytes(16)), $ext)
            : sprintf('tenants/staging/%d/pan/pan_card_%s.%s', $userId, bin2hex(random_bytes(16)), $ext);

        try {
            $upload = $this->s3Storage->createUploadUrl($key, $mimeType);
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'upload_url' => $upload['url'],
                'object_key' => $key,
                'expires_in' => $upload['expires_in'],
                'required_headers' => [
                    'Content-Type' => $mimeType,
                ],
            ];
            return $resArr;
        } catch (Throwable $e) {
            $this->logger->error('BusinessServices::generatePanDocumentUploadUrl failed.', ['exception' => $e]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Unable to generate private upload URL for PAN document.';
            return $resArr;
        }
    }

    private function saveBusinessPan(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BusinessServices::saveBusinessPan');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $access = $this->requireTenantPermission($userId, $tenantId, 'business.update', 'BusinessServices::saveBusinessPan');
        if ($access['status'] !== 'SUCCESS') {
            $owned = $this->dao->getMyBusinessApplication($this->db, $userId, $tenantId);
            if ($owned['status'] !== 'SUCCESS' || $owned['data'] === []) {
                return $access;
            }
        }

        $panInput = $this->extractPanSubmissionPayload($actionData);
        $validation = $this->validatePanInput($panInput, $userId, $tenantId);
        if ($validation['status'] !== 'SUCCESS') {
            return $validation;
        }

        if ($operation === 'update') {
            $blacklist = $this->blacklistServices->validateFields([
                'title' => is_scalar($actionData['title'] ?? null) ? (string) $actionData['title'] : null,
                'tagline' => is_scalar($actionData['tagline'] ?? null) ? (string) $actionData['tagline'] : null,
                'about_text' => is_scalar($actionData['about_text'] ?? null) ? (string) $actionData['about_text'] : null,
            ]);
            if (!$blacklist['valid']) {
                return $this->blacklistServices->buildFailureResponse($blacklist);
            }
        }
        $transaction = $this->db->beginTransaction();
        try {
            $saved = $this->persistPanSubmission($tenantId, $userId, $panInput);
            if ($saved['status'] !== 'SUCCESS') {
                $transaction->rollBack();
                return $saved;
            }
            $transaction->commit();
            return $saved;
        } catch (Throwable $exception) {
            if ($transaction->isActive()) {
                $transaction->rollBack();
            }
            $this->logger->error('BusinessServices::saveBusinessPan failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Unable to save PAN submission.';
            return $resArr;
        }
    }

    private function extractPanSubmissionPayload(array $actionData): array
    {
        $ownerType = strtoupper(trim((string) ($actionData['pan_owner_type'] ?? '')));
        $panNumber = PanCrypto::normalize((string) ($actionData['pan_number'] ?? ''));
        $holderName = $this->optionalText($actionData['pan_holder_name'] ?? '', 180) ?? '';
        $objectKey = trim((string) ($actionData['s3_object_key'] ?? $actionData['pan_document_key'] ?? ''));
        $fileName = $this->optionalText($actionData['original_file_name'] ?? $actionData['pan_document_name'] ?? '', 255) ?? 'pan-document';
        $mimeType = strtolower(trim((string) ($actionData['mime_type'] ?? $actionData['pan_document_mime'] ?? '')));
        $fileSize = $this->positiveInt($actionData['file_size'] ?? $actionData['pan_document_size'] ?? 0) ?? 0;

        $hasAny = $ownerType !== '' || $panNumber !== '' || $holderName !== '' || $objectKey !== '';

        return [
            'has_any' => $hasAny,
            'pan_owner_type' => $ownerType,
            'pan_number' => $panNumber,
            'pan_holder_name' => $ownerType === 'INDIVIDUAL' ? $holderName : null,
            's3_object_key' => $objectKey,
            'original_file_name' => $fileName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
        ];
    }

    private function validatePanInput(array $panInput, int $userId, int $tenantId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $ownerType = $panInput['pan_owner_type'];
        if (!in_array($ownerType, ['BUSINESS', 'INDIVIDUAL'], true)) {
            $resArr['msgArr'][] = 'pan_owner_type must be either BUSINESS or INDIVIDUAL.';
            return $resArr;
        }
        if (!PanCrypto::isValidFormat($panInput['pan_number'])) {
            $resArr['msgArr'][] = 'pan_number must match the valid 10-character PAN format (e.g. ABCDE1234F).';
            return $resArr;
        }
        if ($ownerType === 'INDIVIDUAL' && ($panInput['pan_holder_name'] === null || trim($panInput['pan_holder_name']) === '')) {
            $resArr['msgArr'][] = 'pan_holder_name is required when PAN ownership type is INDIVIDUAL.';
            return $resArr;
        }
        $key = $panInput['s3_object_key'];
        $validPrefix = ($tenantId > 0 && str_starts_with($key, 'tenants/' . $tenantId . '/pan/'))
            || str_starts_with($key, 'tenants/staging/' . $userId . '/pan/');
        if ($key === '' || !$validPrefix) {
            $resArr['msgArr'][] = 'A valid private PAN document upload key is required.';
            return $resArr;
        }
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (!in_array($panInput['mime_type'], $allowedMimes, true)) {
            $resArr['msgArr'][] = 'PAN document mime_type must be JPG, PNG, WEBP, or PDF.';
            return $resArr;
        }

        try {
            $head = $this->s3Storage->headObject($key);
            $actualBytes = (int) ($head['ContentLength'] ?? 0);
            $maxBytes = min(5 * 1024 * 1024, $this->s3Storage->getMaxUploadBytes());
            if ($actualBytes < 1 || $actualBytes > $maxBytes) {
                $resArr['msgArr'][] = 'Uploaded PAN document size is invalid or exceeds 5MB.';
                return $resArr;
            }
            $prefix = $this->s3Storage->getObjectPrefix($key, 16);
            if (!$this->isValidPanMagicBytes($prefix, $panInput['mime_type'])) {
                $resArr['msgArr'][] = 'Uploaded PAN document content does not match its declared file type.';
                return $resArr;
            }
        } catch (Throwable) {
            $resArr['msgArr'][] = 'Uploaded PAN document could not be verified in secure storage.';
            return $resArr;
        }

        $resArr['status'] = 'SUCCESS';
        return $resArr;
    }

    private function isValidPanMagicBytes(string $bytes, string $mimeType): bool
    {
        return match ($mimeType) {
            'image/jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'image/png' => str_starts_with($bytes, "\x89PNG\r\n\x1A\n"),
            'image/webp' => strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP',
            'application/pdf' => str_starts_with($bytes, '%PDF-'),
            default => false,
        };
    }

    private function persistPanSubmission(int $tenantId, int $userId, array $panInput): array
    {
        $encrypted = $this->panCrypto->encrypt($panInput['pan_number']);
        $fingerprint = $this->panCrypto->fingerprint($panInput['pan_number']);
        $masked = PanCrypto::mask($panInput['pan_number']);

        $markPrev = $this->panDao->markPreviousPanNotCurrent($this->db, $tenantId, $userId);
        if ($markPrev['status'] !== 'SUCCESS') {
            return $this->propagateFailure($markPrev, 'BusinessServices::persistPanSubmission');
        }
        $markPrevDocs = $this->panDao->markPreviousPanDocsNotCurrent($this->db, $tenantId, $userId);
        if ($markPrevDocs['status'] !== 'SUCCESS') {
            return $this->propagateFailure($markPrevDocs, 'BusinessServices::persistPanSubmission');
        }

        $inserted = $this->panDao->insertPanIdentifier(
            $this->db,
            $tenantId,
            $panInput['pan_owner_type'],
            $encrypted,
            $fingerprint,
            $masked,
            $panInput['pan_holder_name'],
            $userId,
        );
        if ($inserted['status'] !== 'SUCCESS') {
            return $this->propagateFailure($inserted, 'BusinessServices::persistPanSubmission');
        }
        $taxIdentifierId = (int) $inserted['data']['id'];

        $doc = $this->panDao->insertPanDocument(
            $this->db,
            $tenantId,
            $taxIdentifierId,
            $panInput['s3_object_key'],
            $panInput['original_file_name'],
            $panInput['mime_type'],
            $panInput['file_size'],
            $userId,
        );
        if ($doc['status'] !== 'SUCCESS') {
            return $this->propagateFailure($doc, 'BusinessServices::persistPanSubmission');
        }

        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'id' => $taxIdentifierId,
                'tenant_id' => $tenantId,
                'pan_owner_type' => $panInput['pan_owner_type'],
                'pan_masked' => $masked,
                'pan_holder_name' => $panInput['pan_holder_name'],
                'verification_status' => 'PENDING',
            ],
        ];
    }
}
