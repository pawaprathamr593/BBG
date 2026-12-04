<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class DashboardDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function getConsumerSummary(ConnectionInterface $db, int $userId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT
            (SELECT COUNT(*) FROM ORDERS o
                INNER JOIN TENANT_CUSTOMERS tc ON tc.id = o.tenant_customer_id AND tc.status = 'A'
                INNER JOIN CUSTOMER_IDENTITIES ci ON ci.id = tc.customer_identity_id AND ci.status = 'A'
                WHERE ci.user_id = :orders_user AND o.status = 'A') AS total_orders,
            (SELECT COUNT(*) FROM ORDERS o
                INNER JOIN TENANT_CUSTOMERS tc ON tc.id = o.tenant_customer_id AND tc.status = 'A'
                INNER JOIN CUSTOMER_IDENTITIES ci ON ci.id = tc.customer_identity_id AND ci.status = 'A'
                WHERE ci.user_id = :active_orders_user AND o.order_status IN ('PLACED', 'REQUESTED')
                    AND o.status = 'A') AS active_orders,
            (SELECT COUNT(*) FROM ORDERS o
                INNER JOIN TENANT_CUSTOMERS tc ON tc.id = o.tenant_customer_id AND tc.status = 'A'
                INNER JOIN CUSTOMER_IDENTITIES ci ON ci.id = tc.customer_identity_id AND ci.status = 'A'
                WHERE ci.user_id = :paid_orders_user AND o.payment_status = 'PAID' AND o.status = 'A') AS paid_orders,
            (SELECT COUNT(*) FROM CUSTOMER_ENQUIRIES e
                INNER JOIN CUSTOMER_IDENTITIES ci ON ci.id = e.customer_identity_id AND ci.status = 'A'
                WHERE ci.user_id = :enquiries_user AND e.enquiry_status IN ('PENDING', 'RESPONDED')
                    AND e.status = 'A') AS open_enquiries",
            [':orders_user' => $userId, ':active_orders_user' => $userId,
             ':paid_orders_user' => $userId, ':enquiries_user' => $userId], 'getConsumerSummary');
    }

    public function getEntrepreneurSummary(ConnectionInterface $db, int $tenantId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT
            (SELECT COUNT(*) FROM PRODUCTS WHERE tenant_id = :products_tenant AND status = 'A') AS total_products,
            (SELECT COUNT(*) FROM PROMOTIONAL_POSTS WHERE tenant_id = :promotions_tenant
                AND publication_status = 'PUBLISHED' AND status = 'A') AS published_promotions,
            (SELECT COUNT(*) FROM ORDERS WHERE tenant_id = :orders_tenant
                AND order_status IN ('PLACED', 'REQUESTED') AND status = 'A') AS pending_orders,
            (SELECT COUNT(*) FROM CUSTOMER_ENQUIRIES WHERE tenant_id = :enquiries_tenant
                AND enquiry_status IN ('PENDING', 'RESPONDED') AND status = 'A') AS open_enquiries,
            (SELECT COUNT(*) FROM TENANT_SUBSCRIPTIONS WHERE tenant_id = :subscriptions_tenant
                AND subscription_status = 'ACTIVE' AND status = 'A'
                AND (starts_on IS NULL OR starts_on <= CURRENT_TIMESTAMP)
                AND (ends_on IS NULL OR DATE_ADD(ends_on, INTERVAL 2 DAY) >= CURRENT_TIMESTAMP)) AS active_subscriptions,
            (SELECT p.plan_name FROM TENANT_SUBSCRIPTIONS ts
                INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
                WHERE ts.tenant_id = :plan_tenant AND ts.subscription_status = 'ACTIVE' AND ts.status = 'A'
                    AND (ts.starts_on IS NULL OR ts.starts_on <= CURRENT_TIMESTAMP)
                    AND (ts.ends_on IS NULL OR DATE_ADD(ts.ends_on, INTERVAL 2 DAY) >= CURRENT_TIMESTAMP)
                ORDER BY ts.starts_on DESC, ts.id DESC LIMIT 1) AS current_plan",
            [':products_tenant' => $tenantId, ':promotions_tenant' => $tenantId,
             ':orders_tenant' => $tenantId, ':enquiries_tenant' => $tenantId,
             ':subscriptions_tenant' => $tenantId, ':plan_tenant' => $tenantId], 'getEntrepreneurSummary');
    }

    public function getBusinessEngagementAnalytics(
        ConnectionInterface $db,
        int $tenantId,
        ?string $dateFrom,
        ?string $dateTo,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $dateClause = static function (string $col) use ($dateFrom, $dateTo): string {
            $parts = [];
            if ($dateFrom !== null) {
                $parts[] = "{$col} >= :date_from";
            }
            if ($dateTo !== null) {
                $parts[] = "{$col} <= :date_to";
            }
            return $parts ? (' AND ' . implode(' AND ', $parts)) : '';
        };
        $baseParams = [':tenant_id' => $tenantId];
        if ($dateFrom !== null) {
            $baseParams[':date_from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== null) {
            $baseParams[':date_to'] = $dateTo . ' 23:59:59';
        }

        try {
            $queryCounts = function (?string $from, ?string $to) use ($db, $tenantId): array {
                $clause = static function (string $col) use ($from, $to): string {
                    $parts = [];
                    if ($from !== null) {
                        $parts[] = "{$col} >= :date_from";
                    }
                    if ($to !== null) {
                        $parts[] = "{$col} <= :date_to";
                    }
                    return $parts ? (' AND ' . implode(' AND ', $parts)) : '';
                };
                $params = [':tenant_id' => $tenantId];
                if ($from !== null) {
                    $params[':date_from'] = $from . ' 00:00:00';
                }
                if ($to !== null) {
                    $params[':date_to'] = $to . ' 23:59:59';
                }

                $enquiries = $db->createCommand(
                    "SELECT COUNT(*) AS total_count, COUNT(DISTINCT customer_identity_id) AS unique_count
                     FROM CUSTOMER_ENQUIRIES
                     WHERE tenant_id = :tenant_id AND status = 'A'" . $clause('created_on'),
                    $params,
                )->queryOne() ?: [];

                $reviews = $db->createCommand(
                    "SELECT COUNT(*) AS total_count, COUNT(DISTINCT user_id) AS unique_count
                     FROM PRODUCT_REVIEWS
                     WHERE tenant_id = :tenant_id AND review_status = 'PUBLISHED' AND status = 'A'"
                    . $clause('created_on'),
                    $params,
                )->queryOne() ?: [];

                $whatsapp = $db->createCommand(
                    "SELECT COUNT(*) AS total_count, COUNT(DISTINCT user_id) AS unique_count
                     FROM WHATSAPP_INITIATION_EVENTS
                     WHERE tenant_id = :tenant_id AND status = 'A'"
                    . $clause('initiated_on'),
                    $params,
                )->queryOne() ?: [];

                $comments = $db->createCommand(
                    "SELECT COUNT(*) AS total_count, COUNT(DISTINCT user_id) AS unique_count
                     FROM COMMENTS
                     WHERE tenant_id = :tenant_id AND content_type = 'POST'
                       AND moderation_status = 'VISIBLE' AND status = 'A'"
                    . $clause('created_on'),
                    $params,
                )->queryOne() ?: [];

                $reactions = $db->createCommand(
                    "SELECT COUNT(*) AS total_count, COUNT(DISTINCT user_id) AS unique_count
                     FROM CONTENT_LIKES
                     WHERE tenant_id = :tenant_id AND content_type = 'POST' AND status = 'A'"
                    . $clause('created_on'),
                    $params,
                )->queryOne() ?: [];

                $productViews = $db->createCommand(
                    "SELECT COUNT(*) AS total_count,
                            COUNT(DISTINCT COALESCE(CONCAT('U:', user_id), CONCAT('V:', visitor_key))) AS unique_count
                     FROM CONTENT_VIEWS
                     WHERE tenant_id = :tenant_id AND content_type = 'PRODUCT' AND status = 'A'"
                    . $clause('viewed_on'),
                    $params,
                )->queryOne() ?: [];

                $promotionViews = $db->createCommand(
                    "SELECT COUNT(*) AS total_count,
                            COUNT(DISTINCT COALESCE(CONCAT('U:', user_id), CONCAT('V:', visitor_key))) AS unique_count
                     FROM CONTENT_VIEWS
                     WHERE tenant_id = :tenant_id AND content_type = 'POST' AND status = 'A'"
                    . $clause('viewed_on'),
                    $params,
                )->queryOne() ?: [];

                return [
                    'enquiries' => [
                        'total' => (int) ($enquiries['total_count'] ?? 0),
                        'unique' => (int) ($enquiries['unique_count'] ?? 0),
                    ],
                    'product_reviews' => [
                        'total' => (int) ($reviews['total_count'] ?? 0),
                        'unique' => (int) ($reviews['unique_count'] ?? 0),
                    ],
                    'whatsapp_initiations' => [
                        'total' => (int) ($whatsapp['total_count'] ?? 0),
                        'unique' => (int) ($whatsapp['unique_count'] ?? 0),
                    ],
                    'promotion_comments' => [
                        'total' => (int) ($comments['total_count'] ?? 0),
                        'unique' => (int) ($comments['unique_count'] ?? 0),
                    ],
                    'promotion_reactions' => [
                        'total' => (int) ($reactions['total_count'] ?? 0),
                        'unique' => (int) ($reactions['unique_count'] ?? 0),
                    ],
                    'product_views' => [
                        'total' => (int) ($productViews['total_count'] ?? 0),
                        'unique' => (int) ($productViews['unique_count'] ?? 0),
                    ],
                    'promotion_views' => [
                        'total' => (int) ($promotionViews['total_count'] ?? 0),
                        'unique' => (int) ($promotionViews['unique_count'] ?? 0),
                    ],
                ];
            };

            $currentMetrics = $queryCounts($dateFrom, $dateTo);

            // Enquiry status breakdown
            $enqBreakdownRows = $db->createCommand(
                "SELECT enquiry_status, COUNT(*) AS cnt
                 FROM CUSTOMER_ENQUIRIES
                 WHERE tenant_id = :tenant_id AND status = 'A'" . $dateClause('created_on') . "
                 GROUP BY enquiry_status",
                $baseParams,
            )->queryAll() ?: [];
            $enquiryBreakdown = ['PENDING' => 0, 'RESPONDED' => 0, 'CLOSED' => 0];
            foreach ($enqBreakdownRows as $r) {
                $st = strtoupper((string) ($r['enquiry_status'] ?? ''));
                if (isset($enquiryBreakdown[$st])) {
                    $enquiryBreakdown[$st] = (int) ($r['cnt'] ?? 0);
                }
            }

            // Daily time series
            $seriesMap = [];
            $addSeries = function (array $rows, string $field) use (&$seriesMap): void {
                foreach ($rows as $row) {
                    $day = (string) ($row['day'] ?? '');
                    if ($day === '') {
                        continue;
                    }
                    if (!isset($seriesMap[$day])) {
                        $seriesMap[$day] = [
                            'date' => $day,
                            'product_views' => 0,
                            'promotion_views' => 0,
                            'enquiries' => 0,
                            'product_reviews' => 0,
                            'whatsapp_initiations' => 0,
                        ];
                    }
                    $seriesMap[$day][$field] = (int) ($row['cnt'] ?? 0);
                }
            };

            $addSeries($db->createCommand(
                "SELECT DATE(viewed_on) AS day, COUNT(*) AS cnt FROM CONTENT_VIEWS
                 WHERE tenant_id = :tenant_id AND content_type = 'PRODUCT' AND status = 'A'" . $dateClause('viewed_on') . "
                 GROUP BY DATE(viewed_on) ORDER BY day ASC",
                $baseParams,
            )->queryAll() ?: [], 'product_views');

            $addSeries($db->createCommand(
                "SELECT DATE(viewed_on) AS day, COUNT(*) AS cnt FROM CONTENT_VIEWS
                 WHERE tenant_id = :tenant_id AND content_type = 'POST' AND status = 'A'" . $dateClause('viewed_on') . "
                 GROUP BY DATE(viewed_on) ORDER BY day ASC",
                $baseParams,
            )->queryAll() ?: [], 'promotion_views');

            $addSeries($db->createCommand(
                "SELECT DATE(created_on) AS day, COUNT(*) AS cnt FROM CUSTOMER_ENQUIRIES
                 WHERE tenant_id = :tenant_id AND status = 'A'" . $dateClause('created_on') . "
                 GROUP BY DATE(created_on) ORDER BY day ASC",
                $baseParams,
            )->queryAll() ?: [], 'enquiries');

            $addSeries($db->createCommand(
                "SELECT DATE(created_on) AS day, COUNT(*) AS cnt FROM PRODUCT_REVIEWS
                 WHERE tenant_id = :tenant_id AND review_status = 'PUBLISHED' AND status = 'A'" . $dateClause('created_on') . "
                 GROUP BY DATE(created_on) ORDER BY day ASC",
                $baseParams,
            )->queryAll() ?: [], 'product_reviews');

            $addSeries($db->createCommand(
                "SELECT DATE(initiated_on) AS day, COUNT(*) AS cnt FROM WHATSAPP_INITIATION_EVENTS
                 WHERE tenant_id = :tenant_id AND status = 'A'" . $dateClause('initiated_on') . "
                 GROUP BY DATE(initiated_on) ORDER BY day ASC",
                $baseParams,
            )->queryAll() ?: [], 'whatsapp_initiations');

            ksort($seriesMap);

            // Top products (scoped to tenant, active/published, soft-delete safe)
            $topProducts = $db->createCommand(
                "SELECT p.id, p.product_name,
                        (SELECT COUNT(*) FROM CONTENT_VIEWS cv
                         WHERE cv.tenant_id = p.tenant_id AND cv.content_type = 'PRODUCT'
                           AND cv.content_id = p.id AND cv.status = 'A') AS views_count,
                        (SELECT COUNT(*) FROM CUSTOMER_ENQUIRIES ce
                         WHERE ce.tenant_id = p.tenant_id AND ce.product_id = p.id AND ce.status = 'A') AS enquiries_count,
                        (SELECT COUNT(*) FROM PRODUCT_REVIEWS pr
                         WHERE pr.tenant_id = p.tenant_id AND pr.product_id = p.id
                           AND pr.review_status = 'PUBLISHED' AND pr.status = 'A') AS reviews_count
                 FROM PRODUCTS p
                 WHERE p.tenant_id = :tenant_id AND p.status = 'A' AND p.product_status = 'ACTIVE'
                 ORDER BY views_count DESC, enquiries_count DESC, p.id DESC
                 LIMIT 8",
                [':tenant_id' => $tenantId],
            )->queryAll() ?: [];

            // Top promotions
            $topPromotions = $db->createCommand(
                "SELECT pp.id, pp.post_title,
                        (SELECT COUNT(*) FROM CONTENT_VIEWS cv
                         WHERE cv.tenant_id = pp.tenant_id AND cv.content_type = 'POST'
                           AND cv.content_id = pp.id AND cv.status = 'A') AS views_count,
                        (SELECT COUNT(*) FROM COMMENTS cm
                         WHERE cm.tenant_id = pp.tenant_id AND cm.content_type = 'POST'
                           AND cm.content_id = pp.id AND cm.moderation_status = 'VISIBLE' AND cm.status = 'A') AS comments_count,
                        (SELECT COUNT(*) FROM CONTENT_LIKES cl
                         WHERE cl.tenant_id = pp.tenant_id AND cl.content_type = 'POST'
                           AND cl.content_id = pp.id AND cl.status = 'A') AS reactions_count
                 FROM PROMOTIONAL_POSTS pp
                 WHERE pp.tenant_id = :tenant_id AND pp.status = 'A'
                 ORDER BY views_count DESC, reactions_count DESC, pp.id DESC
                 LIMIT 8",
                [':tenant_id' => $tenantId],
            )->queryAll() ?: [];

            // Sanitized recent activity (no customer PII or private message contents)
            $recentActivity = $db->createCommand(
                "SELECT 'ENQUIRY' AS event_type, CONCAT('New enquiry ', enquiry_number) AS title, created_on AS occurred_on
                 FROM CUSTOMER_ENQUIRIES WHERE tenant_id = :t1 AND status = 'A'
                 UNION ALL
                 SELECT 'WHATSAPP' AS event_type, CONCAT('WhatsApp connect from ', source_surface) AS title, initiated_on AS occurred_on
                 FROM WHATSAPP_INITIATION_EVENTS WHERE tenant_id = :t2 AND status = 'A'
                 UNION ALL
                 SELECT 'REVIEW' AS event_type, 'New product review submitted' AS title, created_on AS occurred_on
                 FROM PRODUCT_REVIEWS WHERE tenant_id = :t3 AND review_status = 'PUBLISHED' AND status = 'A'
                 UNION ALL
                 SELECT 'COMMENT' AS event_type, 'New promotion comment' AS title, created_on AS occurred_on
                 FROM COMMENTS WHERE tenant_id = :t4 AND content_type = 'POST' AND moderation_status = 'VISIBLE' AND status = 'A'
                 UNION ALL
                 SELECT 'REACTION' AS event_type, 'New promotion reaction' AS title, created_on AS occurred_on
                 FROM CONTENT_LIKES WHERE tenant_id = :t5 AND content_type = 'POST' AND status = 'A'
                 ORDER BY occurred_on DESC
                 LIMIT 12",
                [':t1' => $tenantId, ':t2' => $tenantId, ':t3' => $tenantId, ':t4' => $tenantId, ':t5' => $tenantId],
            )->queryAll() ?: [];

            $previousMetrics = null;
            if ($dateFrom !== null && $dateTo !== null) {
                $fromTs = strtotime($dateFrom);
                $toTs = strtotime($dateTo);
                if ($fromTs !== false && $toTs !== false && $toTs >= $fromTs) {
                    $spanDays = max(1, (int) round(($toTs - $fromTs) / 86400) + 1);
                    $prevTo = gmdate('Y-m-d', strtotime($dateFrom . ' -1 day'));
                    $prevFrom = gmdate('Y-m-d', strtotime($prevTo . ' -' . ($spanDays - 1) . ' days'));
                    $previousMetrics = $queryCounts($prevFrom, $prevTo);
                }
            }

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'metrics' => $currentMetrics,
                'previous_metrics' => $previousMetrics,
                'enquiry_breakdown' => $enquiryBreakdown,
                'time_series' => array_values($seriesMap),
                'top_products' => $topProducts,
                'top_promotions' => $topPromotions,
                'recent_activity' => $recentActivity,
            ];
        } catch (Throwable $exception) {
            $this->logger->error('DashboardDao::getBusinessEngagementAnalytics failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Dashboard analytics query failed.';
            $resArr['data'] = [];
        }
        return $resArr;
    }

    private function one(ConnectionInterface $db, string $sql, array $params, string $operation): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $row = $db->createCommand($sql, $params)->queryOne();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = is_array($row) ? $row : [];
        } catch (Throwable $exception) {
            $this->logger->error('DashboardDao::' . $operation . ' failed.', ['exception' => $exception]);
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Dashboard data operation failed.';
            $resArr['data'] = [];
        }
        return $resArr;
    }
}
