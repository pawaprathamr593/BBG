<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class WorkspaceAnalyticsDao
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function getTenantSummary(ConnectionInterface $db, int $tenantId): array
    {
        try {
            $row = $db->createCommand(
                "SELECT t.id, t.tenant_name, COALESCE(bp.business_name, t.tenant_name) AS business_name,
                        bp.business_slug
                 FROM TENANTS t
                 LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = t.id AND bp.status = 'A'
                 WHERE t.id = :tenant_id AND t.status = 'A'
                 LIMIT 1",
                [':tenant_id' => $tenantId],
            )->queryOne();

            return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => is_array($row) ? $row : []];
        } catch (Throwable $e) {
            return $this->error('getTenantSummary', $e);
        }
    }

    public function getSalesAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $prevFrom,
        ?string $prevTo,
        array $filters = [],
    ): array {
        try {
            $buildWhere = static function (
                string $alias,
                ?string $from,
                ?string $to,
                bool $excludeDraftCancelled,
                array $filters,
                array &$params,
            ): string {
                $parts = ["{$alias}.tenant_id = :tenant_id", "{$alias}.status = 'A'"];
                $params = [':tenant_id' => $params[':tenant_id']];
                if ($excludeDraftCancelled) {
                    $parts[] = "{$alias}.order_status NOT IN ('DRAFT', 'CANCELLED')";
                }
                if ($from !== null) {
                    $parts[] = "{$alias}.ordered_on >= :date_from";
                    $params[':date_from'] = $from . ' 00:00:00';
                }
                if ($to !== null) {
                    $parts[] = "{$alias}.ordered_on <= :date_to";
                    $params[':date_to'] = $to . ' 23:59:59';
                }
                if (!empty($filters['order_status'])) {
                    $parts[] = "{$alias}.order_status = :order_status";
                    $params[':order_status'] = $filters['order_status'];
                }
                if (!empty($filters['payment_status'])) {
                    $parts[] = "{$alias}.payment_status = :payment_status";
                    $params[':payment_status'] = $filters['payment_status'];
                }
                if (!empty($filters['order_channel'])) {
                    $parts[] = "{$alias}.order_channel = :order_channel";
                    $params[':order_channel'] = $filters['order_channel'];
                }
                return implode(' AND ', $parts);
            };

            $currParams = [':tenant_id' => $tenantId];
            $currWhere = $buildWhere('o', $dateFrom, $dateTo, true, $filters, $currParams);

            $summary = $db->createCommand(
                "SELECT COUNT(*) AS total_orders,
                        COALESCE(SUM(o.grand_total), 0) AS total_sales,
                        COALESCE(AVG(o.grand_total), 0) AS avg_order_value,
                        COALESCE(SUM(o.discount_amount), 0) AS total_discount,
                        COALESCE(SUM(o.tax_amount), 0) AS total_tax
                 FROM ORDERS o
                 WHERE {$currWhere}",
                $currParams,
            )->queryOne() ?: [];

            $previousSummary = null;
            if ($prevFrom !== null && $prevTo !== null) {
                $prevParams = [':tenant_id' => $tenantId];
                $prevWhere = $buildWhere('o', $prevFrom, $prevTo, true, $filters, $prevParams);
                $prevRow = $db->createCommand(
                    "SELECT COUNT(*) AS total_orders,
                            COALESCE(SUM(o.grand_total), 0) AS total_sales,
                            COALESCE(AVG(o.grand_total), 0) AS avg_order_value
                     FROM ORDERS o
                     WHERE {$prevWhere}",
                    $prevParams,
                )->queryOne() ?: [];
                $previousSummary = [
                    'total_orders' => (int) ($prevRow['total_orders'] ?? 0),
                    'total_sales' => round((float) ($prevRow['total_sales'] ?? 0), 2),
                    'avg_order_value' => round((float) ($prevRow['avg_order_value'] ?? 0), 2),
                ];
            }

            $dailyTrend = $db->createCommand(
                "SELECT DATE(o.ordered_on) AS date,
                        COALESCE(SUM(o.grand_total), 0) AS sales_amount,
                        COUNT(*) AS orders_count
                 FROM ORDERS o
                 WHERE {$currWhere}
                 GROUP BY DATE(o.ordered_on)
                 ORDER BY date ASC",
                $currParams,
            )->queryAll();

            $byChannel = $db->createCommand(
                "SELECT COALESCE(NULLIF(TRIM(o.order_channel), ''), 'DIRECT') AS channel,
                        COALESCE(SUM(o.grand_total), 0) AS sales_amount,
                        COUNT(*) AS orders_count
                 FROM ORDERS o
                 WHERE {$currWhere}
                 GROUP BY channel
                 ORDER BY sales_amount DESC",
                $currParams,
            )->queryAll();

            // Historical line-item aggregation uses order_items snapshots (never current product prices)
            $topProducts = $db->createCommand(
                "SELECT oi.product_id,
                        oi.product_name_snapshot AS product_name,
                        COALESCE(SUM(oi.quantity), 0) AS units_sold,
                        COALESCE(SUM(oi.line_total), 0) AS revenue,
                        COUNT(DISTINCT oi.order_id) AS orders_count
                 FROM ORDER_ITEMS oi
                 INNER JOIN ORDERS o ON o.id = oi.order_id AND o.tenant_id = oi.tenant_id
                 WHERE {$currWhere} AND oi.status = 'A'
                 GROUP BY oi.product_id, oi.product_name_snapshot
                 ORDER BY revenue DESC
                 LIMIT 10",
                $currParams,
            )->queryAll();

            $byCategory = $db->createCommand(
                "SELECT COALESCE(c.category_name, tpc.category_name, 'Uncategorised') AS category_name,
                        COALESCE(SUM(oi.line_total), 0) AS revenue,
                        COALESCE(SUM(oi.quantity), 0) AS units_sold,
                        COUNT(DISTINCT oi.order_id) AS orders_count
                 FROM ORDER_ITEMS oi
                 INNER JOIN ORDERS o ON o.id = oi.order_id AND o.tenant_id = oi.tenant_id
                 LEFT JOIN PRODUCTS p ON p.id = oi.product_id AND p.tenant_id = oi.tenant_id
                 LEFT JOIN CATEGORIES c ON c.id = p.global_category_id
                 LEFT JOIN TENANT_PRODUCT_CATEGORIES tpc ON tpc.id = p.category_id AND tpc.tenant_id = p.tenant_id
                 WHERE {$currWhere} AND oi.status = 'A'
                 GROUP BY category_name
                 ORDER BY revenue DESC
                 LIMIT 10",
                $currParams,
            )->queryAll();

            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => [
                    'summary' => [
                        'total_orders' => (int) ($summary['total_orders'] ?? 0),
                        'total_sales' => round((float) ($summary['total_sales'] ?? 0), 2),
                        'avg_order_value' => round((float) ($summary['avg_order_value'] ?? 0), 2),
                        'total_discount' => round((float) ($summary['total_discount'] ?? 0), 2),
                        'total_tax' => round((float) ($summary['total_tax'] ?? 0), 2),
                    ],
                    'previous_summary' => $previousSummary,
                    'daily_trend' => array_map(static fn (array $r): array => [
                        'date' => (string) $r['date'],
                        'sales_amount' => round((float) $r['sales_amount'], 2),
                        'orders_count' => (int) $r['orders_count'],
                    ], $dailyTrend),
                    'by_channel' => array_map(static fn (array $r): array => [
                        'channel' => (string) $r['channel'],
                        'sales_amount' => round((float) $r['sales_amount'], 2),
                        'orders_count' => (int) $r['orders_count'],
                    ], $byChannel),
                    'top_products' => array_map(static fn (array $r): array => [
                        'product_id' => (int) $r['product_id'],
                        'product_name' => (string) $r['product_name'],
                        'units_sold' => round((float) $r['units_sold'], 2),
                        'revenue' => round((float) $r['revenue'], 2),
                        'orders_count' => (int) $r['orders_count'],
                    ], $topProducts),
                    'by_category' => array_map(static fn (array $r): array => [
                        'category_name' => (string) $r['category_name'],
                        'revenue' => round((float) $r['revenue'], 2),
                        'units_sold' => round((float) $r['units_sold'], 2),
                        'orders_count' => (int) $r['orders_count'],
                    ], $byCategory),
                ],
            ];
        } catch (Throwable $e) {
            return $this->error('getSalesAnalytics', $e);
        }
    }

    public function getFinancialAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $prevFrom,
        ?string $prevTo,
        bool $includeExpenses,
        bool $includeOrderValue,
        array $filters = [],
    ): array {
        try {
            $buildPayWhere = static function (?string $from, ?string $to, array $filters, array &$params): string {
                $parts = ["p.tenant_id = :tenant_id", "p.status = 'A'"];
                $params = [':tenant_id' => $params[':tenant_id']];
                if ($from !== null) {
                    $parts[] = "COALESCE(p.paid_on, p.created_on) >= :date_from";
                    $params[':date_from'] = $from . ' 00:00:00';
                }
                if ($to !== null) {
                    $parts[] = "COALESCE(p.paid_on, p.created_on) <= :date_to";
                    $params[':date_to'] = $to . ' 23:59:59';
                }
                if (!empty($filters['payment_status'])) {
                    $parts[] = "p.payment_status = :payment_status";
                    $params[':payment_status'] = $filters['payment_status'];
                }
                return implode(' AND ', $parts);
            };

            $currParams = [':tenant_id' => $tenantId];
            $currWhere = $buildPayWhere($dateFrom, $dateTo, $filters, $currParams);

            $paySummary = $db->createCommand(
                "SELECT
                    COALESCE(SUM(CASE WHEN p.payment_status IN ('PAID', 'CAPTURED', 'SETTLED', 'CONFIRMED') THEN p.amount ELSE 0 END), 0) AS payments_received,
                    SUM(CASE WHEN p.payment_status IN ('PAID', 'CAPTURED', 'SETTLED', 'CONFIRMED') THEN 1 ELSE 0 END) AS received_count,
                    COALESCE(SUM(CASE WHEN p.payment_status = 'PENDING' THEN p.amount ELSE 0 END), 0) AS pending_payments,
                    SUM(CASE WHEN p.payment_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count,
                    COALESCE(MAX(p.currency), 'INR') AS currency
                 FROM PAYMENTS p
                 WHERE {$currWhere}",
                $currParams,
            )->queryOne() ?: [];

            $prevPaymentsReceived = null;
            if ($prevFrom !== null && $prevTo !== null) {
                $prevParams = [':tenant_id' => $tenantId];
                $prevWhere = $buildPayWhere($prevFrom, $prevTo, $filters, $prevParams);
                $prevRow = $db->createCommand(
                    "SELECT COALESCE(SUM(CASE WHEN p.payment_status IN ('PAID', 'CAPTURED', 'SETTLED', 'CONFIRMED') THEN p.amount ELSE 0 END), 0) AS payments_received
                     FROM PAYMENTS p
                     WHERE {$prevWhere}",
                    $prevParams,
                )->queryOne() ?: [];
                $prevPaymentsReceived = round((float) ($prevRow['payments_received'] ?? 0), 2);
            }

            $refundParams = [':tenant_id' => $tenantId];
            $refundParts = ["r.tenant_id = :tenant_id", "r.status = 'A'", "r.refund_status IN ('COMPLETED', 'PROCESSED', 'REFUNDED')"];
            if ($dateFrom !== null) {
                $refundParts[] = "COALESCE(r.refunded_on, r.created_on) >= :date_from";
                $refundParams[':date_from'] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== null) {
                $refundParts[] = "COALESCE(r.refunded_on, r.created_on) <= :date_to";
                $refundParams[':date_to'] = $dateTo . ' 23:59:59';
            }
            $refundRow = $db->createCommand(
                "SELECT COALESCE(SUM(r.refund_amount), 0) AS refunds_total, COUNT(*) AS refunds_count
                 FROM REFUNDS r
                 WHERE " . implode(' AND ', $refundParts),
                $refundParams,
            )->queryOne() ?: [];

            $byMethod = $db->createCommand(
                "SELECT COALESCE(NULLIF(TRIM(p.payment_method), ''), 'OTHER') AS method,
                        COALESCE(SUM(p.amount), 0) AS amount,
                        COUNT(*) AS count
                 FROM PAYMENTS p
                 WHERE {$currWhere} AND p.payment_status IN ('PAID', 'CAPTURED', 'SETTLED', 'CONFIRMED')
                 GROUP BY method
                 ORDER BY amount DESC",
                $currParams,
            )->queryAll();

            $byStatus = $db->createCommand(
                "SELECT p.payment_status AS status,
                        COALESCE(SUM(p.amount), 0) AS amount,
                        COUNT(*) AS count
                 FROM PAYMENTS p
                 WHERE {$currWhere}
                 GROUP BY p.payment_status
                 ORDER BY amount DESC",
                $currParams,
            )->queryAll();

            $monthlyFlow = $db->createCommand(
                "SELECT DATE_FORMAT(COALESCE(p.paid_on, p.created_on), '%Y-%m') AS month,
                        COALESCE(SUM(CASE WHEN p.payment_status IN ('PAID', 'CAPTURED', 'SETTLED', 'CONFIRMED') THEN p.amount ELSE 0 END), 0) AS income
                 FROM PAYMENTS p
                 WHERE {$currWhere}
                 GROUP BY month
                 ORDER BY month ASC",
                $currParams,
            )->queryAll();

            $expensesTotal = null;
            $expensesCount = null;
            $expensesByCategory = [];
            $expensesByMonth = [];

            if ($includeExpenses) {
                $expParams = [':tenant_id' => $tenantId];
                $expParts = ["e.tenant_id = :tenant_id", "e.status = 'A'"];
                if ($dateFrom !== null) {
                    $expParts[] = "e.expense_date >= :date_from";
                    $expParams[':date_from'] = $dateFrom . ' 00:00:00';
                }
                if ($dateTo !== null) {
                    $expParts[] = "e.expense_date <= :date_to";
                    $expParams[':date_to'] = $dateTo . ' 23:59:59';
                }
                $expWhere = implode(' AND ', $expParts);
                $expSummary = $db->createCommand(
                    "SELECT COALESCE(SUM(e.amount), 0) AS total_expenses, COUNT(*) AS expenses_count
                     FROM EXPENSES e
                     WHERE {$expWhere}",
                    $expParams,
                )->queryOne() ?: [];
                $expensesTotal = round((float) ($expSummary['total_expenses'] ?? 0), 2);
                $expensesCount = (int) ($expSummary['expenses_count'] ?? 0);

                $expCatRows = $db->createCommand(
                    "SELECT COALESCE(ec.category_name, 'Uncategorised') AS category_name,
                            COALESCE(SUM(e.amount), 0) AS amount,
                            COUNT(*) AS count
                     FROM EXPENSES e
                     LEFT JOIN EXPENSE_CATEGORIES ec ON ec.id = e.expense_category_id AND ec.tenant_id = e.tenant_id
                     WHERE {$expWhere}
                     GROUP BY category_name
                     ORDER BY amount DESC",
                    $expParams,
                )->queryAll();
                $expensesByCategory = array_map(static fn (array $r): array => [
                    'category_name' => (string) $r['category_name'],
                    'amount' => round((float) $r['amount'], 2),
                    'count' => (int) $r['count'],
                ], $expCatRows);

                $expMonthRows = $db->createCommand(
                    "SELECT DATE_FORMAT(e.expense_date, '%Y-%m') AS month, COALESCE(SUM(e.amount), 0) AS expense
                     FROM EXPENSES e
                     WHERE {$expWhere}
                     GROUP BY month",
                    $expParams,
                )->queryAll();
                foreach ($expMonthRows as $em) {
                    $expensesByMonth[(string) $em['month']] = round((float) $em['expense'], 2);
                }
            }

            $recordedOrderValue = null;
            if ($includeOrderValue) {
                $ordParams = [':tenant_id' => $tenantId];
                $ordParts = ["tenant_id = :tenant_id", "status = 'A'", "order_status NOT IN ('DRAFT', 'CANCELLED')"];
                if ($dateFrom !== null) {
                    $ordParts[] = "ordered_on >= :date_from";
                    $ordParams[':date_from'] = $dateFrom . ' 00:00:00';
                }
                if ($dateTo !== null) {
                    $ordParts[] = "ordered_on <= :date_to";
                    $ordParams[':date_to'] = $dateTo . ' 23:59:59';
                }
                $ordRow = $db->createCommand(
                    "SELECT COALESCE(SUM(grand_total), 0) AS total_val FROM ORDERS WHERE " . implode(' AND ', $ordParts),
                    $ordParams,
                )->queryOne() ?: [];
                $recordedOrderValue = round((float) ($ordRow['total_val'] ?? 0), 2);
            }

            $incomeExpenseSeries = [];
            $seenMonths = [];
            foreach ($monthlyFlow as $mf) {
                $m = (string) $mf['month'];
                $seenMonths[$m] = true;
                $incomeExpenseSeries[] = [
                    'month' => $m,
                    'income' => round((float) $mf['income'], 2),
                    'expense' => $includeExpenses ? ($expensesByMonth[$m] ?? 0.0) : null,
                ];
            }
            if ($includeExpenses) {
                foreach ($expensesByMonth as $m => $expVal) {
                    if (!isset($seenMonths[$m])) {
                        $incomeExpenseSeries[] = ['month' => $m, 'income' => 0.0, 'expense' => $expVal];
                    }
                }
                usort($incomeExpenseSeries, static fn (array $a, array $b): int => strcmp($a['month'], $b['month']));
            }

            $received = round((float) ($paySummary['payments_received'] ?? 0), 2);
            $pending = round((float) ($paySummary['pending_payments'] ?? 0), 2);

            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => [
                    'currency' => (string) ($paySummary['currency'] ?? 'INR'),
                    'summary' => [
                        'payments_received' => $received,
                        'received_count' => (int) ($paySummary['received_count'] ?? 0),
                        'pending_payments' => $pending,
                        'pending_count' => (int) ($paySummary['pending_count'] ?? 0),
                        'refunds_total' => round((float) ($refundRow['refunds_total'] ?? 0), 2),
                        'refunds_count' => (int) ($refundRow['refunds_count'] ?? 0),
                        'total_expenses' => $expensesTotal,
                        'expenses_count' => $expensesCount,
                        'previous_payments_received' => $prevPaymentsReceived,
                    ],
                    'by_method' => array_map(static fn (array $r): array => [
                        'method' => (string) $r['method'],
                        'amount' => round((float) $r['amount'], 2),
                        'count' => (int) $r['count'],
                    ], $byMethod),
                    'by_status' => array_map(static fn (array $r): array => [
                        'status' => (string) $r['status'],
                        'amount' => round((float) $r['amount'], 2),
                        'count' => (int) $r['count'],
                    ], $byStatus),
                    'expense_categories' => $expensesByCategory,
                    'income_vs_expense' => $incomeExpenseSeries,
                    'financial_flow' => [
                        'recorded_order_value' => $recordedOrderValue,
                        'confirmed_payments' => $received,
                        'pending_payments' => $pending,
                        'refunds_total' => round((float) ($refundRow['refunds_total'] ?? 0), 2),
                        'total_expenses' => $expensesTotal,
                    ],
                ],
            ];
        } catch (Throwable $e) {
            return $this->error('getFinancialAnalytics', $e);
        }
    }

    public function getCustomerAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $prevFrom,
        ?string $prevTo,
    ): array {
        try {
            $totalCustomers = (int) (($db->createCommand(
                "SELECT COUNT(*) AS cnt FROM TENANT_CUSTOMERS WHERE tenant_id = :tenant_id AND status = 'A'",
                [':tenant_id' => $tenantId],
            )->queryOne() ?: [])['cnt'] ?? 0);

            $custParams = [':tenant_id' => $tenantId];
            $custParts = ["tenant_id = :tenant_id", "status = 'A'"];
            if ($dateFrom !== null) {
                $custParts[] = "created_on >= :date_from";
                $custParams[':date_from'] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== null) {
                $custParts[] = "created_on <= :date_to";
                $custParams[':date_to'] = $dateTo . ' 23:59:59';
            }
            $custWhere = implode(' AND ', $custParts);

            $newCustomers = (int) (($db->createCommand(
                "SELECT COUNT(*) AS cnt FROM TENANT_CUSTOMERS WHERE {$custWhere}",
                $custParams,
            )->queryOne() ?: [])['cnt'] ?? 0);

            $prevNewCustomers = null;
            if ($prevFrom !== null && $prevTo !== null) {
                $prevNewCustomers = (int) (($db->createCommand(
                    "SELECT COUNT(*) AS cnt FROM TENANT_CUSTOMERS
                     WHERE tenant_id = :tenant_id AND status = 'A'
                       AND created_on >= :date_from AND created_on <= :date_to",
                    [
                        ':tenant_id' => $tenantId,
                        ':date_from' => $prevFrom . ' 00:00:00',
                        ':date_to' => $prevTo . ' 23:59:59',
                    ],
                )->queryOne() ?: [])['cnt'] ?? 0);
            }

            $growthSeries = $db->createCommand(
                "SELECT DATE(created_on) AS date, COUNT(*) AS new_customers
                 FROM TENANT_CUSTOMERS
                 WHERE {$custWhere}
                 GROUP BY DATE(created_on)
                 ORDER BY date ASC",
                $custParams,
            )->queryAll();

            // Returning customers: customers with >= 2 non-draft/non-cancelled orders in tenant history
            $ordParams = [':tenant_id' => $tenantId];
            $ordParts = ["o.tenant_id = :tenant_id", "o.status = 'A'", "o.order_status NOT IN ('DRAFT', 'CANCELLED')", "o.tenant_customer_id IS NOT NULL"];
            if ($dateFrom !== null) {
                $ordParts[] = "o.ordered_on >= :date_from";
                $ordParams[':date_from'] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== null) {
                $ordParts[] = "o.ordered_on <= :date_to";
                $ordParams[':date_to'] = $dateTo . ' 23:59:59';
            }
            $ordWhere = implode(' AND ', $ordParts);

            $custOrderStats = $db->createCommand(
                "SELECT COUNT(DISTINCT o.tenant_customer_id) AS customers_with_orders,
                        SUM(CASE WHEN hist.total_orders >= 2 THEN 1 ELSE 0 END) AS returning_in_period
                 FROM (
                     SELECT DISTINCT o.tenant_customer_id
                     FROM ORDERS o
                     WHERE {$ordWhere}
                 ) active_cust
                 INNER JOIN (
                     SELECT tenant_customer_id, COUNT(*) AS total_orders
                     FROM ORDERS
                     WHERE tenant_id = :tenant_id_hist AND status = 'A'
                       AND order_status NOT IN ('DRAFT', 'CANCELLED')
                       AND tenant_customer_id IS NOT NULL
                     GROUP BY tenant_customer_id
                 ) hist ON hist.tenant_customer_id = active_cust.tenant_customer_id
                 INNER JOIN ORDERS o ON o.tenant_customer_id = active_cust.tenant_customer_id AND o.tenant_id = :tenant_id_join
                 LIMIT 1",
                // Simpler direct aggregate without extra join:
                [],
            );
            // Clean query without redundant join:
            $custOrderStats = $db->createCommand(
                "SELECT COUNT(*) AS customers_with_orders,
                        COALESCE(SUM(CASE WHEN hist.total_orders >= 2 THEN 1 ELSE 0 END), 0) AS returning_customers
                 FROM (
                     SELECT DISTINCT o.tenant_customer_id
                     FROM ORDERS o
                     WHERE {$ordWhere}
                 ) period_c
                 INNER JOIN (
                     SELECT tenant_customer_id, COUNT(*) AS total_orders
                     FROM ORDERS
                     WHERE tenant_id = :tenant_id_hist AND status = 'A'
                       AND order_status NOT IN ('DRAFT', 'CANCELLED')
                       AND tenant_customer_id IS NOT NULL
                     GROUP BY tenant_customer_id
                 ) hist ON hist.tenant_customer_id = period_c.tenant_customer_id",
                $ordParams + [':tenant_id_hist' => $tenantId],
            )->queryOne() ?: [];

            // Top customers by order value (no email/mobile PII exposed)
            $topCustomers = $db->createCommand(
                "SELECT tc.id AS customer_id,
                        tc.customer_code,
                        tc.display_name,
                        tc.customer_type,
                        COUNT(o.id) AS orders_count,
                        COALESCE(SUM(o.grand_total), 0) AS total_spent,
                        MAX(o.ordered_on) AS last_order_on
                 FROM ORDERS o
                 INNER JOIN TENANT_CUSTOMERS tc ON tc.id = o.tenant_customer_id AND tc.tenant_id = o.tenant_id
                 WHERE {$ordWhere} AND tc.status = 'A'
                 GROUP BY tc.id, tc.customer_code, tc.display_name, tc.customer_type
                 ORDER BY total_spent DESC
                 LIMIT 10",
                $ordParams,
            )->queryAll();

            $withOrders = (int) ($custOrderStats['customers_with_orders'] ?? 0);
            $returning = (int) ($custOrderStats['returning_customers'] ?? 0);

            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => [
                    'summary' => [
                        'total_customers' => $totalCustomers,
                        'new_customers' => $newCustomers,
                        'previous_new_customers' => $prevNewCustomers,
                        'customers_with_orders' => $withOrders,
                        'returning_customers' => $returning,
                        'new_ordering_customers' => max(0, $withOrders - $returning),
                    ],
                    'growth_series' => array_map(static fn (array $r): array => [
                        'date' => (string) $r['date'],
                        'new_customers' => (int) $r['new_customers'],
                    ], $growthSeries),
                    'top_customers' => array_map(static fn (array $r): array => [
                        'customer_id' => (int) $r['customer_id'],
                        'customer_code' => (string) $r['customer_code'],
                        'display_name' => (string) $r['display_name'],
                        'customer_type' => (string) $r['customer_type'],
                        'orders_count' => (int) $r['orders_count'],
                        'total_spent' => round((float) $r['total_spent'], 2),
                        'last_order_on' => (string) $r['last_order_on'],
                    ], $topCustomers),
                ],
            ];
        } catch (Throwable $e) {
            return $this->error('getCustomerAnalytics', $e);
        }
    }

    public function getProductAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
    ): array {
        try {
            $summary = $db->createCommand(
                "SELECT COUNT(*) AS total_products,
                        SUM(CASE WHEN product_status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_products,
                        SUM(CASE WHEN publication_status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published_products,
                        SUM(CASE WHEN publication_status <> 'PUBLISHED' THEN 1 ELSE 0 END) AS unpublished_products
                 FROM PRODUCTS
                 WHERE tenant_id = :tenant_id AND status = 'A'",
                [':tenant_id' => $tenantId],
            )->queryOne() ?: [];

            $categoryBreakdown = $db->createCommand(
                "SELECT COALESCE(c.category_name, tpc.category_name, 'Uncategorised') AS category_name,
                        COUNT(p.id) AS products_count,
                        SUM(CASE WHEN p.publication_status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published_count
                 FROM PRODUCTS p
                 LEFT JOIN CATEGORIES c ON c.id = p.global_category_id
                 LEFT JOIN TENANT_PRODUCT_CATEGORIES tpc ON tpc.id = p.category_id AND tpc.tenant_id = p.tenant_id
                 WHERE p.tenant_id = :tenant_id AND p.status = 'A'
                 GROUP BY category_name
                 ORDER BY products_count DESC
                 LIMIT 10",
                [':tenant_id' => $tenantId],
            )->queryAll();

            $params = [':tenant_id' => $tenantId];
            $viewDate = '';
            if ($dateFrom !== null) {
                $viewDate .= ' AND cv.viewed_on >= :date_from';
                $params[':date_from'] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== null) {
                $viewDate .= ' AND cv.viewed_on <= :date_to';
                $params[':date_to'] = $dateTo . ' 23:59:59';
            }

            $performance = $db->createCommand(
                "SELECT p.id, p.product_code, p.product_name, p.publication_status, p.product_status,
                        COALESCE(v.views_count, 0) AS views_count
                 FROM PRODUCTS p
                 LEFT JOIN (
                     SELECT cv.content_id, COUNT(*) AS views_count
                     FROM CONTENT_VIEWS cv
                     WHERE cv.tenant_id = :tenant_id_views AND cv.content_type = 'PRODUCT' AND cv.status = 'A' {$viewDate}
                     GROUP BY cv.content_id
                 ) v ON v.content_id = p.id
                 WHERE p.tenant_id = :tenant_id AND p.status = 'A'
                 ORDER BY views_count DESC, p.id DESC
                 LIMIT 10",
                $params + [':tenant_id_views' => $tenantId],
            )->queryAll();

            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => [
                    'summary' => [
                        'total_products' => (int) ($summary['total_products'] ?? 0),
                        'active_products' => (int) ($summary['active_products'] ?? 0),
                        'published_products' => (int) ($summary['published_products'] ?? 0),
                        'unpublished_products' => (int) ($summary['unpublished_products'] ?? 0),
                    ],
                    'category_breakdown' => array_map(static fn (array $r): array => [
                        'category_name' => (string) $r['category_name'],
                        'products_count' => (int) $r['products_count'],
                        'published_count' => (int) $r['published_count'],
                    ], $categoryBreakdown),
                    'product_performance' => array_map(static fn (array $r): array => [
                        'id' => (int) $r['id'],
                        'product_code' => (string) $r['product_code'],
                        'product_name' => (string) $r['product_name'],
                        'publication_status' => (string) $r['publication_status'],
                        'product_status' => (string) $r['product_status'],
                        'views_count' => (int) $r['views_count'],
                    ], $performance),
                ],
            ];
        } catch (Throwable $e) {
            return $this->error('getProductAnalytics', $e);
        }
    }

    public function getOperationsAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
        bool $includeOrders,
        bool $includeEnquiries,
    ): array {
        try {
            $orderLifecycle = null;
            $fulfilmentBreakdown = [];
            if ($includeOrders) {
                $ordParams = [':tenant_id' => $tenantId];
                $ordParts = ["tenant_id = :tenant_id", "status = 'A'"];
                if ($dateFrom !== null) {
                    $ordParts[] = "ordered_on >= :date_from";
                    $ordParams[':date_from'] = $dateFrom . ' 00:00:00';
                }
                if ($dateTo !== null) {
                    $ordParts[] = "ordered_on <= :date_to";
                    $ordParams[':date_to'] = $dateTo . ' 23:59:59';
                }
                $ordWhere = implode(' AND ', $ordParts);
                $statusRows = $db->createCommand(
                    "SELECT order_status, COUNT(*) AS count
                     FROM ORDERS
                     WHERE {$ordWhere}
                     GROUP BY order_status",
                    $ordParams,
                )->queryAll();

                $counts = [
                    'DRAFT' => 0,
                    'PENDING' => 0,
                    'CONFIRMED' => 0,
                    'PROCESSING' => 0,
                    'COMPLETED' => 0,
                    'CANCELLED' => 0,
                ];
                $totalOrdersAll = 0;
                foreach ($statusRows as $sr) {
                    $st = strtoupper((string) $sr['order_status']);
                    $cnt = (int) $sr['count'];
                    $counts[$st] = ($counts[$st] ?? 0) + $cnt;
                    $totalOrdersAll += $cnt;
                }
                $stages = [];
                foreach ($counts as $stage => $cnt) {
                    $stages[] = [
                        'stage' => $stage,
                        'count' => $cnt,
                        'percent' => $totalOrdersAll > 0 ? round(($cnt / $totalOrdersAll) * 100, 1) : 0.0,
                    ];
                }
                $orderLifecycle = [
                    'total' => $totalOrdersAll,
                    'stages' => $stages,
                ];

                $fulRows = $db->createCommand(
                    "SELECT fulfilment_status, COUNT(*) AS count
                     FROM ORDERS
                     WHERE {$ordWhere}
                     GROUP BY fulfilment_status
                     ORDER BY count DESC",
                    $ordParams,
                )->queryAll();
                $fulfilmentBreakdown = array_map(static fn (array $r): array => [
                    'status' => (string) $r['fulfilment_status'],
                    'count' => (int) $r['count'],
                ], $fulRows);
            }

            $enquiryFunnel = null;
            if ($includeEnquiries) {
                $enqParams = [':tenant_id' => $tenantId];
                $enqParts = ["tenant_id = :tenant_id", "status = 'A'"];
                if ($dateFrom !== null) {
                    $enqParts[] = "created_on >= :date_from";
                    $enqParams[':date_from'] = $dateFrom . ' 00:00:00';
                }
                if ($dateTo !== null) {
                    $enqParts[] = "created_on <= :date_to";
                    $enqParams[':date_to'] = $dateTo . ' 23:59:59';
                }
                $enqWhere = implode(' AND ', $enqParts);
                $enqRows = $db->createCommand(
                    "SELECT enquiry_status, COUNT(*) AS count
                     FROM CUSTOMER_ENQUIRIES
                     WHERE {$enqWhere}
                     GROUP BY enquiry_status",
                    $enqParams,
                )->queryAll();

                $pending = 0;
                $responded = 0;
                $closed = 0;
                foreach ($enqRows as $er) {
                    $st = strtoupper((string) $er['enquiry_status']);
                    if ($st === 'RESPONDED') $responded += (int) $er['count'];
                    elseif ($st === 'CLOSED') $closed += (int) $er['count'];
                    else $pending += (int) $er['count'];
                }
                $totalEnq = $pending + $responded + $closed;
                $respondedOrClosed = $responded + $closed;

                $enquiryFunnel = [
                    'received' => $totalEnq,
                    'pending' => $pending,
                    'responded' => $responded,
                    'closed' => $closed,
                    'response_rate' => $totalEnq > 0 ? round(($respondedOrClosed / $totalEnq) * 100, 1) : 0.0,
                ];
            }

            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => [
                    'order_lifecycle' => $orderLifecycle,
                    'fulfilment_breakdown' => $fulfilmentBreakdown,
                    'enquiry_funnel' => $enquiryFunnel,
                ],
            ];
        } catch (Throwable $e) {
            return $this->error('getOperationsAnalytics', $e);
        }
    }

    private function error(string $operation, Throwable $e): array
    {
        $this->logger->error('WorkspaceAnalyticsDao::' . $operation . ' failed.', ['exception' => $e]);
        return [
            'status' => 'EXCEPTION',
            'msgArr' => ['Analytics data query failed.'],
            'data' => [],
        ];
    }
}
