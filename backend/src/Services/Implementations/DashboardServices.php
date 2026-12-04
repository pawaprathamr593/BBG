<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\DashboardDao;
use App\Dao\TenantDao;
use App\Dao\WorkspaceAnalyticsDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\IDashboardServices;
use App\Utils\AnalyticsExportBuilder;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class DashboardServices implements IDashboardServices
{
    public function __construct(
        private ConnectionInterface $db,
        private DashboardDao $dao,
        private TenantDao $tenantDao,
        private WorkspaceAnalyticsDao $analyticsDao,
        private IAuthServices $authServices,
        private LoggerInterface $logger,
    ) {}

    public function getDashboard(array $dashboardParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if (!isset($dashboardParam['actionType']) || !is_string($dashboardParam['actionType']) || $dashboardParam['actionType'] === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getDashboard.';
            return $resArr;
        }
        if (!isset($dashboardParam['actionData']) || !is_array($dashboardParam['actionData'])) {
            $resArr['msgArr'][] = "Missing or invalid 'actionData'.";
            return $resArr;
        }
        $actionData = $dashboardParam['actionData'];
        $actionData['action'] = (string) $dashboardParam['actionType'];
        try {
            switch ((string) $dashboardParam['actionType']) {
                case 'getConsumerDashboard':
                    $resArr = $this->getConsumerDashboard($actionData);
                    break;
                case 'getEntrepreneurDashboard':
                    $resArr = $this->getEntrepreneurDashboard($actionData);
                    break;
                case 'getBusinessAnalytics':
                    $resArr = $this->getBusinessAnalytics($actionData);
                    break;
                case 'exportBusinessAnalytics':
                    $resArr = $this->exportBusinessAnalytics($actionData);
                    break;
                default:
                    $resArr['msgArr'][] = 'Unsupported dashboard read action.';
                    break;
            }
        } catch (Throwable $exception) {
            $this->logger->error('DashboardServices::getDashboard failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Dashboard request failed unexpectedly.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function getConsumerDashboard(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'DashboardServices::getConsumerDashboard');
        }
        $result = $this->dao->getConsumerSummary($this->db, (int) $principal['data']['user_id']);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'DashboardServices::getConsumerDashboard');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = $result['data'];
        return $resArr;
    }

    private function getEntrepreneurDashboard(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'DashboardServices::getEntrepreneurDashboard');
        }
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        $membership = $this->tenantDao->getMyTenant(
            $this->db, (int) $principal['data']['user_id'], $tenantId,
        );
        if ($membership['status'] !== 'SUCCESS') {
            return $this->propagateFailure($membership, 'DashboardServices::getEntrepreneurDashboard');
        }
        if ($membership['data'] === []) {
            $resArr['msgArr'][] = 'An active membership in this tenant is required for the business dashboard.';
            return $resArr;
        }
        $result = $this->dao->getEntrepreneurSummary($this->db, $tenantId);
        if ($result['status'] !== 'SUCCESS') {
            return $this->propagateFailure($result, 'DashboardServices::getEntrepreneurDashboard');
        }
        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = ['tenant_id' => $tenantId] + $result['data'];
        return $resArr;
    }

    private function getBusinessAnalytics(array $actionData): array
    {
        $built = $this->buildAuthorizedAnalyticsPayload($actionData, false);
        if ($built['status'] !== 'SUCCESS') {
            return $built;
        }
        return $built;
    }

    private function exportBusinessAnalytics(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $format = strtolower(trim((string) ($actionData['format'] ?? 'csv')));
        if (!in_array($format, ['pdf', 'xlsx', 'excel', 'csv'], true)) {
            $resArr['msgArr'][] = 'Invalid export format. Allowed: pdf, xlsx, csv.';
            return $resArr;
        }

        $built = $this->buildAuthorizedAnalyticsPayload($actionData, true);
        if ($built['status'] !== 'SUCCESS') {
            return $built;
        }

        try {
            $data = $built['data'];
            $exportPayload = AnalyticsExportBuilder::build($format, [
                'business_name' => $data['business_name'] ?? 'Business',
                'currency' => $data['currency'] ?? 'INR',
                'timezone' => $data['reporting_period']['timezone'] ?? 'Asia/Kolkata',
                'date_from' => $data['date_from'] ?? null,
                'date_to' => $data['date_to'] ?? null,
                'generated_at' => $data['generated_at'] ?? gmdate('c'),
                'sales' => $data['sections']['sales'] ?? null,
                'financial' => $data['sections']['financial'] ?? null,
                'customers' => $data['sections']['customers'] ?? null,
                'products' => $data['sections']['products'] ?? null,
                'operations' => $data['sections']['operations'] ?? null,
                'engagement' => $data['sections']['engagement'] ?? null,
            ]);

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = $exportPayload;
            return $resArr;
        } catch (Throwable $e) {
            $this->logger->error('DashboardServices::exportBusinessAnalytics failed.', ['exception' => $e]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Unable to generate analytics export.';
            return $resArr;
        }
    }

    private function buildAuthorizedAnalyticsPayload(array $actionData, bool $requireExportPermission): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'DashboardServices::getBusinessAnalytics');
        }
        $userId = (int) $principal['data']['user_id'];
        $tenantId = $this->positiveInt($actionData['tenant_id'] ?? null);
        if ($tenantId === null) {
            $resArr['msgArr'][] = 'A valid tenant_id is required.';
            return $resArr;
        }
        // Enforce active tenant membership, report.view permission, and entitlement on backend
        $reportPerm = $this->tenantDao->hasTenantPermission($this->db, $userId, $tenantId, 'report.view');
        if ($reportPerm['status'] !== 'SUCCESS') {
            return $this->propagateFailure($reportPerm, 'DashboardServices::getBusinessAnalytics');
        }
        if ($reportPerm['data'] === []) {
            $resArr['msgArr'][] = 'An active tenant membership with report.view permission is required for business analytics.';
            return $resArr;
        }

        $entitlement = $this->tenantDao->hasTenantEntitlement($this->db, $tenantId, 'advanced.reports.enabled');
        if ($entitlement['status'] !== 'SUCCESS') {
            return $this->propagateFailure($entitlement, 'DashboardServices::getBusinessAnalytics');
        }
        if ($entitlement['data'] === []) {
            $resArr['msgArr'][] = 'An active subscription with advanced.reports.enabled entitlement is required.';
            return $resArr;
        }

        $canExport = $this->hasPerm($userId, $tenantId, 'report.create');
        if ($requireExportPermission && !$canExport) {
            $resArr['msgArr'][] = 'report.create permission is required to export analytics reports.';
            return $resArr;
        }

        $range = $this->resolveDateRange($actionData);
        if ($range['error'] !== null) {
            $resArr['msgArr'][] = $range['error'];
            return $resArr;
        }
        $dateFrom = $range['date_from'];
        $dateTo = $range['date_to'];
        $prevFrom = $range['prev_from'];
        $prevTo = $range['prev_to'];
        $periodKey = $range['period'];

        $filters = [
            'order_status' => $this->cleanFilter($actionData['order_status'] ?? null),
            'payment_status' => $this->cleanFilter($actionData['payment_status'] ?? null),
            'order_channel' => $this->cleanFilter($actionData['order_channel'] ?? null),
        ];

        $canSales = $this->hasPerm($userId, $tenantId, 'order.view');
        $canFinancial = $this->hasPerm($userId, $tenantId, 'payment.view');
        $canExpenses = $this->hasPerm($userId, $tenantId, 'expense.view');
        $canCustomers = $this->hasPerm($userId, $tenantId, 'customer.view');
        $canProducts = $this->hasPerm($userId, $tenantId, 'catalogue.view');
        $canEnquiries = $this->hasPerm($userId, $tenantId, 'enquiry.view');
        $canPromotions = $this->hasPerm($userId, $tenantId, 'promotion.view');
        $canEngagement = $canPromotions || $canEnquiries || $canProducts;

        $tenantInfo = $this->analyticsDao->getTenantSummary($this->db, $tenantId);
        $businessName = (string) ($tenantInfo['data']['business_name'] ?? 'Business');

        $sections = [
            'sales' => null,
            'financial' => null,
            'customers' => null,
            'products' => null,
            'operations' => null,
            'engagement' => null,
        ];
        $sectionErrors = [];

        if ($canSales) {
            $sales = $this->analyticsDao->getSalesAnalytics($this->db, $tenantId, $dateFrom, $dateTo, $prevFrom, $prevTo, $filters);
            if ($sales['status'] === 'SUCCESS') {
                $sections['sales'] = $sales['data'];
            } else {
                $sectionErrors['sales'] = 'Unable to load sales analytics.';
            }
        }

        if ($canFinancial) {
            $fin = $this->analyticsDao->getFinancialAnalytics(
                $this->db,
                $tenantId,
                $dateFrom,
                $dateTo,
                $prevFrom,
                $prevTo,
                $canExpenses,
                $canSales,
                $filters,
            );
            if ($fin['status'] === 'SUCCESS') {
                $sections['financial'] = $fin['data'];
            } else {
                $sectionErrors['financial'] = 'Unable to load financial analytics.';
            }
        }

        if ($canCustomers) {
            $cust = $this->analyticsDao->getCustomerAnalytics($this->db, $tenantId, $dateFrom, $dateTo, $prevFrom, $prevTo);
            if ($cust['status'] === 'SUCCESS') {
                $sections['customers'] = $cust['data'];
            } else {
                $sectionErrors['customers'] = 'Unable to load customer analytics.';
            }
        }

        if ($canProducts) {
            $prod = $this->analyticsDao->getProductAnalytics($this->db, $tenantId, $dateFrom, $dateTo);
            if ($prod['status'] === 'SUCCESS') {
                $sections['products'] = $prod['data'];
            } else {
                $sectionErrors['products'] = 'Unable to load product analytics.';
            }
        }

        if ($canSales || $canEnquiries) {
            $ops = $this->analyticsDao->getOperationsAnalytics($this->db, $tenantId, $dateFrom, $dateTo, $canSales, $canEnquiries);
            if ($ops['status'] === 'SUCCESS') {
                $sections['operations'] = $ops['data'];
            } else {
                $sectionErrors['operations'] = 'Unable to load operations analytics.';
            }
        }

        $engagementData = null;
        if ($canEngagement) {
            $eng = $this->dao->getBusinessEngagementAnalytics($this->db, $tenantId, $dateFrom, $dateTo);
            if ($eng['status'] === 'SUCCESS') {
                $engagementData = $eng['data'];
                $sections['engagement'] = $engagementData;
            } else {
                $sectionErrors['engagement'] = 'Unable to load engagement analytics.';
            }
        }

        $currency = (string) ($sections['financial']['currency'] ?? 'INR');

        $resArr['status'] = 'SUCCESS';
        $resArr['data'] = [
            'tenant_id' => $tenantId,
            'business_name' => $businessName,
            'currency' => $currency,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'generated_at' => gmdate('c'),
            'reporting_period' => [
                'preset' => $periodKey,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'previous_from' => $prevFrom,
                'previous_to' => $prevTo,
                'inclusive' => true,
                'timezone' => date_default_timezone_get() ?: 'Asia/Kolkata',
            ],
            'permissions' => [
                'dashboard' => true,
                'sales' => $canSales,
                'financial' => $canFinancial,
                'expenses' => $canExpenses,
                'customers' => $canCustomers,
                'products' => $canProducts,
                'operations' => $canSales || $canEnquiries,
                'enquiries' => $canEnquiries,
                'engagement' => $canEngagement,
                'promotions' => $canPromotions,
                'export' => $canExport,
            ],
            'sections' => $sections,
            'section_errors' => $sectionErrors,
            // Preserve existing engagement fields for backward compatibility
            'metrics' => $engagementData['metrics'] ?? [],
            'previous_metrics' => $engagementData['previous_metrics'] ?? null,
            'enquiry_breakdown' => $engagementData['enquiry_breakdown'] ?? ['PENDING' => 0, 'RESPONDED' => 0, 'CLOSED' => 0],
            'time_series' => $engagementData['time_series'] ?? [],
            'top_products' => $engagementData['top_products'] ?? [],
            'top_promotions' => $engagementData['top_promotions'] ?? [],
            'recent_activity' => $engagementData['recent_activity'] ?? [],
        ];
        return $resArr;
    }

    private function hasPerm(int $userId, int $tenantId, string $code): bool
    {
        $res = $this->tenantDao->hasTenantPermission($this->db, $userId, $tenantId, $code);
        return $res['status'] === 'SUCCESS' && $res['data'] !== [];
    }

    private function cleanFilter(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = strtoupper(trim($value));
        if ($trimmed === '' || !preg_match('/^[A-Z0-9_-]{1,30}$/', $trimmed)) {
            return null;
        }
        return $trimmed;
    }

    /**
     * @return array{period:string,date_from:?string,date_to:?string,prev_from:?string,prev_to:?string,error:?string}
     */
    private function resolveDateRange(array $actionData): array
    {
        $rawFrom = $actionData['date_from'] ?? null;
        $rawTo = $actionData['date_to'] ?? null;
        $dateFrom = $this->validDate($rawFrom);
        $dateTo = $this->validDate($rawTo);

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

        $prevFrom = null;
        $prevTo = null;
        if ($dateFrom !== null && $dateTo !== null) {
            $spanDays = max(0, (int) floor((strtotime($dateTo) - strtotime($dateFrom)) / 86400));
            $prevTo = date('Y-m-d', strtotime($dateFrom . ' -1 day'));
            $prevFrom = date('Y-m-d', strtotime($prevTo . " -{$spanDays} days"));
        }

        return [
            'period' => $period,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'prev_from' => $prevFrom,
            'prev_to' => $prevTo,
            'error' => null,
        ];
    }

    private function validDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }
        return $trimmed;
    }

    private function principal(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $resArr = $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
        if ($resArr['status'] !== 'SUCCESS') {
            $resArr['msgArr'][] = 'DashboardServices could not resolve the authenticated user.';
        }
        return $resArr;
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
