<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class ModerationDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function resolveReportableContent(ConnectionInterface $db, string $contentType, int $contentId): array
    {
        $sql = match ($contentType) {
            'BUSINESS' => "SELECT bp.id AS content_id, bp.tenant_id, bp.business_name AS content_title,
                    LEFT(COALESCE(bp.business_description, ''), 240) AS content_preview,
                    bp.business_name, bp.created_by AS author_user_id,
                    bp.publication_status AS content_status, bp.approval_status
                FROM BUSINESS_PROFILES bp
                INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                WHERE bp.id = :content_id AND bp.approval_status = 'APPROVED'
                    AND bp.publication_status = 'PUBLISHED' AND bp.status = 'A'
                LIMIT 1",
            'PRODUCT' => "SELECT p.id AS content_id, p.tenant_id, p.product_name AS content_title,
                    LEFT(COALESCE(p.short_description, p.description, ''), 240) AS content_preview,
                    bp.business_name, p.created_by AS author_user_id,
                    p.publication_status AS content_status, p.product_status AS secondary_status
                FROM PRODUCTS p
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = p.tenant_id AND bp.status = 'A'
                INNER JOIN TENANTS t ON t.id = p.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                WHERE p.id = :content_id AND p.product_status = 'ACTIVE'
                    AND p.publication_status = 'PUBLISHED' AND p.status = 'A'
                LIMIT 1",
            'POST' => "SELECT pp.id AS content_id, pp.tenant_id, pp.post_title AS content_title,
                    LEFT(COALESCE(pp.post_summary, pp.post_body, ''), 240) AS content_preview,
                    bp.business_name, pp.created_by AS author_user_id,
                    pp.publication_status AS content_status, NULL AS secondary_status
                FROM PROMOTIONAL_POSTS pp
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = pp.tenant_id AND bp.status = 'A'
                INNER JOIN TENANTS t ON t.id = pp.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                WHERE pp.id = :content_id AND pp.publication_status = 'PUBLISHED'
                    AND pp.status = 'A'
                LIMIT 1",
            'REVIEW' => "SELECT pr.id AS content_id, pr.tenant_id,
                    COALESCE(NULLIF(TRIM(pr.review_title), ''), CONCAT('Review #', pr.id)) AS content_title,
                    LEFT(COALESCE(pr.review_text, ''), 240) AS content_preview,
                    bp.business_name, pr.user_id AS author_user_id,
                    pr.review_status AS content_status, NULL AS secondary_status
                FROM PRODUCT_REVIEWS pr
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = pr.tenant_id AND bp.status = 'A'
                INNER JOIN TENANTS t ON t.id = pr.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                WHERE pr.id = :content_id AND pr.review_status = 'PUBLISHED' AND pr.status = 'A'
                LIMIT 1",
            'COMMENT' => "SELECT c.id AS content_id, c.tenant_id,
                    CONCAT('Comment #', c.id) AS content_title,
                    LEFT(COALESCE(c.comment_text, ''), 240) AS content_preview,
                    bp.business_name, c.user_id AS author_user_id,
                    c.moderation_status AS content_status, NULL AS secondary_status
                FROM COMMENTS c
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = c.tenant_id AND bp.status = 'A'
                INNER JOIN TENANTS t ON t.id = c.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                WHERE c.id = :content_id AND c.moderation_status = 'VISIBLE' AND c.status = 'A'
                LIMIT 1",
            default => null,
        };
        if ($sql === null) {
            return ['status' => 'FAILED', 'msgArr' => ['Unsupported content_type.'], 'data' => []];
        }
        return $this->one($db, $sql, [':content_id' => $contentId], 'resolveReportableContent');
    }

    public function getReportContentSnapshot(ConnectionInterface $db, string $contentType, int $contentId): array
    {
        $sql = match ($contentType) {
            'BUSINESS' => "SELECT bp.id AS content_id, bp.tenant_id, bp.business_name AS content_title,
                    LEFT(COALESCE(bp.business_description, ''), 400) AS content_preview,
                    bp.business_name, bp.publication_status AS content_status,
                    bp.approval_status AS secondary_status, bp.status AS record_status
                FROM BUSINESS_PROFILES bp
                WHERE bp.id = :content_id LIMIT 1",
            'PRODUCT' => "SELECT p.id AS content_id, p.tenant_id, p.product_name AS content_title,
                    LEFT(COALESCE(p.short_description, p.description, ''), 400) AS content_preview,
                    bp.business_name, p.publication_status AS content_status,
                    p.product_status AS secondary_status, p.status AS record_status
                FROM PRODUCTS p
                LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = p.tenant_id AND bp.status = 'A'
                WHERE p.id = :content_id LIMIT 1",
            'POST' => "SELECT pp.id AS content_id, pp.tenant_id, pp.post_title AS content_title,
                    LEFT(COALESCE(pp.post_summary, pp.post_body, ''), 400) AS content_preview,
                    bp.business_name, pp.publication_status AS content_status,
                    NULL AS secondary_status, pp.status AS record_status
                FROM PROMOTIONAL_POSTS pp
                LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = pp.tenant_id AND bp.status = 'A'
                WHERE pp.id = :content_id LIMIT 1",
            'REVIEW' => "SELECT pr.id AS content_id, pr.tenant_id,
                    COALESCE(NULLIF(TRIM(pr.review_title), ''), CONCAT('Review #', pr.id)) AS content_title,
                    LEFT(COALESCE(pr.review_text, ''), 400) AS content_preview,
                    bp.business_name, pr.review_status AS content_status,
                    NULL AS secondary_status, pr.status AS record_status
                FROM PRODUCT_REVIEWS pr
                LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = pr.tenant_id AND bp.status = 'A'
                WHERE pr.id = :content_id LIMIT 1",
            'COMMENT' => "SELECT c.id AS content_id, c.tenant_id,
                    CONCAT('Comment #', c.id) AS content_title,
                    LEFT(COALESCE(c.comment_text, ''), 400) AS content_preview,
                    bp.business_name, c.moderation_status AS content_status,
                    NULL AS secondary_status, c.status AS record_status
                FROM COMMENTS c
                LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = c.tenant_id AND bp.status = 'A'
                WHERE c.id = :content_id LIMIT 1",
            default => null,
        };
        if ($sql === null) {
            return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => []];
        }
        return $this->one($db, $sql, [':content_id' => $contentId], 'getReportContentSnapshot');
    }

    public function countRecentReportsByUser(ConnectionInterface $db, int $userId, int $minutes): array
    {
        return $this->one(
            $db,
            "SELECT COUNT(*) AS total FROM CONTENT_REPORTS
             WHERE reporter_user_id = :user_id AND status = 'A'
               AND created_on >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL :minutes MINUTE)",
            [':user_id' => $userId, ':minutes' => max(1, $minutes)],
            'countRecentReportsByUser',
        );
    }

    public function hasActiveUserReportForContent(
        ConnectionInterface $db,
        int $userId,
        string $contentType,
        int $contentId,
    ): array {
        return $this->one(
            $db,
            "SELECT id, report_status FROM CONTENT_REPORTS
             WHERE reporter_user_id = :user_id
               AND content_type = :content_type
               AND content_id = :content_id
               AND report_status IN ('OPEN', 'PENDING', 'UNDER_REVIEW', 'ESCALATED')
               AND status = 'A'
             ORDER BY id DESC LIMIT 1",
            [
                ':user_id' => $userId,
                ':content_type' => $contentType,
                ':content_id' => $contentId,
            ],
            'hasActiveUserReportForContent',
        );
    }

    public function insertContentReport(
        ConnectionInterface $db,
        int $tenantId,
        int $reporterUserId,
        string $contentType,
        int $contentId,
        string $reason,
        string $title,
        string $details,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO CONTENT_REPORTS
                    (tenant_id, reporter_user_id, content_type, content_id, report_reason,
                     report_title, report_details, report_status, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :reporter_user_id, :content_type, :content_id, :report_reason,
                     :report_title, :report_details, 'OPEN', 'A', :created_by, :updated_by)",
                [
                    ':tenant_id' => $tenantId,
                    ':reporter_user_id' => $reporterUserId,
                    ':content_type' => $contentType,
                    ':content_id' => $contentId,
                    ':report_reason' => $reason,
                    ':report_title' => $title,
                    ':report_details' => $details,
                    ':created_by' => $reporterUserId,
                    ':updated_by' => $reporterUserId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'id' => (int) $db->getLastInsertId(),
                'report_status' => 'OPEN',
            ];
        } catch (Throwable $exception) {
            return $this->error('insertContentReport', $exception);
        }
        return $resArr;
    }

    public function hasTenantModerationPermission(ConnectionInterface $db, int $userId, int $tenantId): array
    {
        return $this->one(
            $db,
            "SELECT tm.id
             FROM TENANT_MEMBERSHIPS tm
             INNER JOIN TENANTS t ON t.id = tm.tenant_id AND t.status = 'A'
             LEFT JOIN USER_ROLE_ASSIGNMENTS ura ON ura.user_id = tm.user_id
                AND ura.tenant_id = tm.tenant_id AND ura.status = 'A'
             LEFT JOIN ROLES r ON r.id = ura.role_id AND r.status = 'A'
             LEFT JOIN ROLE_PERMISSIONS rp ON rp.role_id = r.id AND rp.status = 'A'
             LEFT JOIN PERMISSIONS p ON p.id = rp.permission_id AND p.status = 'A'
             WHERE tm.tenant_id = :tenant_id
               AND tm.user_id = :user_id
               AND tm.membership_status = 'ACTIVE'
               AND tm.status = 'A'
               AND (
                   r.role_code IN ('TENANT_OWNER', 'BUSINESS_MANAGER')
                   OR p.permission_code IN ('business.update', 'tenant.manage')
               )
             LIMIT 1",
            [':tenant_id' => $tenantId, ':user_id' => $userId],
            'hasTenantModerationPermission',
        );
    }

    public function listReports(
        ConnectionInterface $db,
        ?int $tenantId,
        array $filters,
        int $limit,
        int $offset,
    ): array {
        [$whereSql, $params] = $this->buildReportFilters($tenantId, $filters);
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;

        $sql = "SELECT
                cr.id AS report_id,
                cr.tenant_id,
                cr.reporter_user_id,
                u.full_name AS reporter_name,
                cr.content_type,
                cr.content_id,
                cr.report_reason,
                cr.report_title,
                cr.report_details,
                cr.report_status,
                cr.resolution_reason,
                cr.reviewed_by,
                ru.full_name AS reviewer_name,
                cr.reviewed_on,
                cr.escalated_on,
                cr.created_on,
                cr.updated_on,
                bp.business_name,
                CASE cr.content_type
                    WHEN 'BUSINESS' THEN (SELECT bp2.business_name FROM BUSINESS_PROFILES bp2 WHERE bp2.id = cr.content_id LIMIT 1)
                    WHEN 'PRODUCT' THEN (SELECT p.product_name FROM PRODUCTS p WHERE p.id = cr.content_id LIMIT 1)
                    WHEN 'POST' THEN (SELECT pp.post_title FROM PROMOTIONAL_POSTS pp WHERE pp.id = cr.content_id LIMIT 1)
                    WHEN 'REVIEW' THEN (SELECT COALESCE(NULLIF(TRIM(pr.review_title), ''), CONCAT('Review #', pr.id)) FROM PRODUCT_REVIEWS pr WHERE pr.id = cr.content_id LIMIT 1)
                    WHEN 'COMMENT' THEN (SELECT LEFT(c.comment_text, 90) FROM COMMENTS c WHERE c.id = cr.content_id LIMIT 1)
                    ELSE NULL
                END AS content_title
            FROM CONTENT_REPORTS cr
            INNER JOIN USERS u ON u.id = cr.reporter_user_id AND u.status = 'A'
            LEFT JOIN USERS ru ON ru.id = cr.reviewed_by AND ru.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = cr.tenant_id AND bp.status = 'A'
            {$whereSql}
            ORDER BY
                CASE cr.report_status
                    WHEN 'ESCALATED' THEN 1
                    WHEN 'OPEN' THEN 2
                    WHEN 'UNDER_REVIEW' THEN 3
                    ELSE 4
                END ASC,
                cr.created_on DESC,
                cr.id DESC
            LIMIT :limit OFFSET :offset";

        return $this->many($db, $sql, $params, 'listReports');
    }

    public function countReports(ConnectionInterface $db, ?int $tenantId, array $filters): array
    {
        [$whereSql, $params] = $this->buildReportFilters($tenantId, $filters);
        $sql = "SELECT COUNT(*) AS total
            FROM CONTENT_REPORTS cr
            INNER JOIN USERS u ON u.id = cr.reporter_user_id AND u.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = cr.tenant_id AND bp.status = 'A'
            {$whereSql}";
        return $this->one($db, $sql, $params, 'countReports');
    }

    public function getReportById(ConnectionInterface $db, int $reportId, ?int $tenantId): array
    {
        $params = [':id' => $reportId];
        $tenantClause = '';
        if ($tenantId !== null) {
            $tenantClause = ' AND cr.tenant_id = :tenant_id';
            $params[':tenant_id'] = $tenantId;
        }
        $sql = "SELECT
                cr.id AS report_id,
                cr.tenant_id,
                cr.reporter_user_id,
                u.full_name AS reporter_name,
                cr.content_type,
                cr.content_id,
                cr.report_reason,
                cr.report_title,
                cr.report_details,
                cr.report_status,
                cr.resolution_reason,
                cr.internal_note,
                cr.reviewed_by,
                ru.full_name AS reviewer_name,
                cr.reviewed_on,
                cr.escalated_on,
                cr.escalated_by,
                cr.created_on,
                cr.updated_on,
                bp.business_name
            FROM CONTENT_REPORTS cr
            INNER JOIN USERS u ON u.id = cr.reporter_user_id AND u.status = 'A'
            LEFT JOIN USERS ru ON ru.id = cr.reviewed_by AND ru.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = cr.tenant_id AND bp.status = 'A'
            WHERE cr.id = :id AND cr.status = 'A'{$tenantClause}
            LIMIT 1";
        return $this->one($db, $sql, $params, 'getReportById');
    }

    public function getReportHistory(
        ConnectionInterface $db,
        int $reportId,
        string $contentType,
        int $contentId,
        ?int $tenantId,
    ): array {
        $params = [
            ':report_id' => $reportId,
            ':target_type' => $contentType,
            ':target_id' => $contentId,
        ];
        $tenantClause = '';
        if ($tenantId !== null) {
            $tenantClause = ' AND ml.tenant_id = :tenant_id';
            $params[':tenant_id'] = $tenantId;
        }
        $sql = "SELECT
                ml.id,
                ml.report_id,
                ml.tenant_id,
                ml.moderator_user_id,
                u.full_name AS moderator_name,
                ml.moderator_scope,
                ml.target_type,
                ml.target_id,
                ml.action_type,
                ml.previous_status,
                ml.new_status,
                ml.action_reason,
                ml.internal_note,
                ml.action_on
            FROM MODERATION_LOGS ml
            INNER JOIN USERS u ON u.id = ml.moderator_user_id AND u.status = 'A'
            WHERE ml.status = 'A'
              AND (ml.report_id = :report_id OR (ml.report_id IS NULL AND ml.target_type = :target_type AND ml.target_id = :target_id))
              {$tenantClause}
            ORDER BY ml.action_on DESC, ml.id DESC";
        return $this->many($db, $sql, $params, 'getReportHistory');
    }

    public function applyContentStateChange(
        ConnectionInterface $db,
        string $contentType,
        int $contentId,
        ?int $tenantId,
        int $moderatorId,
        string $mode,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $tenantFilter = $tenantId !== null ? ' AND tenant_id = :tenant_id' : '';
        $sql = match ($contentType . ':' . $mode) {
            'PRODUCT:HIDE' => "UPDATE PRODUCTS SET publication_status = 'DRAFT', product_status = 'INACTIVE', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'PRODUCT:RESTORE' => "UPDATE PRODUCTS SET publication_status = 'PUBLISHED', product_status = 'ACTIVE', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'POST:HIDE' => "UPDATE PROMOTIONAL_POSTS SET publication_status = 'DRAFT', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'POST:RESTORE' => "UPDATE PROMOTIONAL_POSTS SET publication_status = 'PUBLISHED', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'COMMENT:HIDE' => "UPDATE COMMENTS SET moderation_status = 'HIDDEN', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'COMMENT:RESTORE' => "UPDATE COMMENTS SET moderation_status = 'VISIBLE', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'REVIEW:HIDE' => "UPDATE PRODUCT_REVIEWS SET review_status = 'HIDDEN', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'REVIEW:RESTORE' => "UPDATE PRODUCT_REVIEWS SET review_status = 'PUBLISHED', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'{$tenantFilter}",
            'BUSINESS:HIDE' => "UPDATE BUSINESS_PROFILES SET publication_status = 'DRAFT', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'",
            'BUSINESS:RESTORE' => "UPDATE BUSINESS_PROFILES SET publication_status = 'PUBLISHED', updated_by = :mod_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'",
            default => null,
        };
        if ($sql === null) {
            $resArr['msgArr'][] = 'Unsupported content moderation state change.';
            return $resArr;
        }
        $params = [':mod_id' => $moderatorId, ':id' => $contentId];
        if ($tenantId !== null && $contentType !== 'BUSINESS') {
            $params[':tenant_id'] = $tenantId;
        }
        try {
            $affected = $db->createCommand($sql, $params)->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Target content was not found or is already deleted.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['content_type' => $contentType, 'content_id' => $contentId, 'mode' => $mode];
        } catch (Throwable $exception) {
            return $this->error('applyContentStateChange', $exception);
        }
        return $resArr;
    }

    public function updateReportModerationState(
        ConnectionInterface $db,
        int $reportId,
        ?int $tenantId,
        int $moderatorId,
        string $expectedCurrentStatus,
        string $newStatus,
        ?string $resolutionReason,
        ?string $internalNote,
        bool $markEscalated = false,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [
            ':report_status' => $newStatus,
            ':mod_id' => $moderatorId,
            ':id' => $reportId,
            ':expected_status' => $expectedCurrentStatus,
        ];
        $sets = [
            'report_status = :report_status',
            'reviewed_by = :mod_id',
            'reviewed_on = CURRENT_TIMESTAMP',
            'updated_by = :mod_id',
            'updated_on = CURRENT_TIMESTAMP',
        ];
        if ($resolutionReason !== null) {
            $sets[] = 'resolution_reason = :resolution_reason';
            $params[':resolution_reason'] = $resolutionReason;
        }
        if ($internalNote !== null) {
            $sets[] = 'internal_note = :internal_note';
            $params[':internal_note'] = $internalNote;
        }
        if ($markEscalated) {
            $sets[] = 'escalated_on = CURRENT_TIMESTAMP';
            $sets[] = 'escalated_by = :mod_id';
        }
        $tenantClause = '';
        if ($tenantId !== null) {
            $tenantClause = ' AND tenant_id = :tenant_id';
            $params[':tenant_id'] = $tenantId;
        }
        try {
            $affected = $db->createCommand(
                'UPDATE CONTENT_REPORTS SET ' . implode(', ', $sets)
                . " WHERE id = :id AND report_status = :expected_status AND status = 'A'{$tenantClause}",
                $params,
            )->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Report status changed concurrently or was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['report_id' => $reportId, 'report_status' => $newStatus];
        } catch (Throwable $exception) {
            return $this->error('updateReportModerationState', $exception);
        }
        return $resArr;
    }

    public function insertModerationLogEntry(
        ConnectionInterface $db,
        int $reportId,
        ?int $tenantId,
        int $moderatorId,
        string $moderatorScope,
        string $targetType,
        int $targetId,
        string $actionType,
        string $previousStatus,
        string $newStatus,
        string $reason,
        ?string $internalNote,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO MODERATION_LOGS
                    (tenant_id, report_id, moderator_user_id, moderator_scope, target_type, target_id,
                     action_type, previous_status, new_status, action_reason, internal_note,
                     action_on, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :report_id, :moderator_id, :moderator_scope, :target_type, :target_id,
                     :action_type, :previous_status, :new_status, :reason, :internal_note,
                     CURRENT_TIMESTAMP, 'A', :moderator_id, :moderator_id)",
                [
                    ':tenant_id' => $tenantId,
                    ':report_id' => $reportId,
                    ':moderator_id' => $moderatorId,
                    ':moderator_scope' => $moderatorScope,
                    ':target_type' => $targetType,
                    ':target_id' => $targetId,
                    ':action_type' => $actionType,
                    ':previous_status' => $previousStatus,
                    ':new_status' => $newStatus,
                    ':reason' => $reason,
                    ':internal_note' => $internalNote,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertModerationLogEntry', $exception);
        }
        return $resArr;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildReportFilters(?int $tenantId, array $filters): array
    {
        $clauses = ["cr.status = 'A'"];
        $params = [];

        if ($tenantId !== null) {
            $clauses[] = 'cr.tenant_id = :tenant_id';
            $params[':tenant_id'] = $tenantId;
        } elseif (!empty($filters['tenant_id'])) {
            $clauses[] = 'cr.tenant_id = :filter_tenant_id';
            $params[':filter_tenant_id'] = (int) $filters['tenant_id'];
        }

        if (!empty($filters['content_type'])) {
            $clauses[] = 'cr.content_type = :content_type';
            $params[':content_type'] = $filters['content_type'];
        }
        if (!empty($filters['report_status'])) {
            $clauses[] = 'cr.report_status = :report_status';
            $params[':report_status'] = $filters['report_status'];
        }
        if (!empty($filters['report_reason'])) {
            $clauses[] = 'cr.report_reason = :report_reason';
            $params[':report_reason'] = $filters['report_reason'];
        }
        if (!empty($filters['date_from'])) {
            $clauses[] = 'cr.created_on >= :date_from';
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $clauses[] = 'cr.created_on <= :date_to';
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $clauses[] = "(
                CAST(cr.id AS CHAR) LIKE :search_id
                OR cr.report_title LIKE :search_title
                OR cr.report_details LIKE :search_details
                OR bp.business_name LIKE :search_biz
                OR u.full_name LIKE :search_user
                OR (cr.content_type = 'PRODUCT' AND EXISTS (SELECT 1 FROM PRODUCTS p WHERE p.id = cr.content_id AND p.product_name LIKE :search_prod))
                OR (cr.content_type = 'POST' AND EXISTS (SELECT 1 FROM PROMOTIONAL_POSTS pp WHERE pp.id = cr.content_id AND pp.post_title LIKE :search_post))
            )";
            $params[':search_id'] = $term;
            $params[':search_title'] = $term;
            $params[':search_details'] = $term;
            $params[':search_biz'] = $term;
            $params[':search_user'] = $term;
            $params[':search_prod'] = $term;
            $params[':search_post'] = $term;
        }

        return ['WHERE ' . implode(' AND ', $clauses), $params];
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
        $this->logger->error('ModerationDao::' . $operation . ' failed.', ['exception' => $exception]);
        return ['status' => 'EXCEPTION', 'msgArr' => ['Database error during moderation operation.'], 'data' => []];
    }
}
