<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class AdminDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function hasPlatformPermission(ConnectionInterface $db, int $userId, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT p.id
            FROM USER_ROLE_ASSIGNMENTS ura
            INNER JOIN ROLES r ON r.id = ura.role_id AND r.scope_type = 'PLATFORM' AND r.status = 'A'
            INNER JOIN ROLE_PERMISSIONS rp ON rp.role_id = r.id AND rp.status = 'A'
            INNER JOIN PERMISSIONS p ON p.id = rp.permission_id
                AND p.permission_code = :permission_code AND p.status = 'A'
            WHERE ura.user_id = :user_id AND ura.tenant_id IS NULL AND ura.status = 'A'
                AND (ura.expires_on IS NULL OR ura.expires_on > CURRENT_TIMESTAMP)
            LIMIT 1",
            [':user_id' => $userId, ':permission_code' => $permissionCode], 'hasPlatformPermission');
    }

    public function getUsers(ConnectionInterface $db, string $search, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [':limit' => $limit, ':offset' => $offset];
        $searchSql = '';
        if ($search !== '') {
            $searchSql = ' AND (full_name LIKE :name OR email LIKE :email OR mobile LIKE :mobile)';
            $needle = '%' . $search . '%';
            $params[':name'] = $needle;
            $params[':email'] = $needle;
            $params[':mobile'] = $needle;
        }
        return $this->many($db, "SELECT id, full_name, email, mobile, account_status,
            email_verified_on, mobile_verified_on, last_login_on, created_on
            FROM USERS WHERE status = 'A' " . $searchSql . "
            ORDER BY created_on DESC, id DESC LIMIT :limit OFFSET :offset", $params, 'getUsers');
    }

    public function countUsers(ConnectionInterface $db, string $search): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [];
        $searchSql = '';
        if ($search !== '') {
            $searchSql = ' AND (full_name LIKE :name OR email LIKE :email OR mobile LIKE :mobile)';
            $needle = '%' . $search . '%';
            $params = [':name' => $needle, ':email' => $needle, ':mobile' => $needle];
        }
        return $this->one($db, "SELECT COUNT(*) AS total FROM USERS WHERE status = 'A' " . $searchSql, $params, 'countUsers');
    }

    public function getUser(ConnectionInterface $db, int $userId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT id, full_name, email, mobile, account_status,
            email_verified_on, mobile_verified_on, last_login_on, created_on
            FROM USERS WHERE id = :id AND status = 'A' LIMIT 1", [':id' => $userId], 'getUser');
    }

    public function setUserAccountStatus(ConnectionInterface $db, int $userId, int $adminId, string $accountStatus): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE USERS SET account_status = :account_status,
                updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND status = 'A'",
                [':account_status' => $accountStatus, ':admin_id' => $adminId, ':id' => $userId])->execute();
            if ($affected !== 1) {
                $exists = $db->createCommand(
                    "SELECT id FROM USERS WHERE id = :user_id AND status = 'A' LIMIT 1",
                    [':user_id' => $userId],
                )->queryOne();
                if (!is_array($exists)) {
                    $resArr['msgArr'][] = 'User account was not found.';
                    return $resArr;
                }
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['user_id' => $userId, 'account_status' => $accountStatus];
        } catch (Throwable $exception) {
            return $this->error('setUserAccountStatus', $exception);
        }
        return $resArr;
    }

    public function getAdminBusinesses(ConnectionInterface $db, array $filters, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        [$whereSql, $params] = $this->buildAdminBusinessWhere($filters);
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;

        $sortMap = [
            'created_on' => 'bp.created_on',
            'updated_on' => 'GREATEST(bp.updated_on, t.updated_on)',
            'business_name' => 'bp.business_name',
            'approved_on' => 'bp.approved_on',
            'approval_status' => 'bp.approval_status',
            'tenant_status' => 't.tenant_status',
        ];
        $sortBy = $sortMap[$filters['sort_by'] ?? 'created_on'] ?? 'bp.created_on';
        $sortDir = strtoupper((string) ($filters['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        return $this->many($db, "SELECT bp.id AS business_id, bp.tenant_id, t.tenant_code, t.tenant_name,
            t.tenant_type, t.tenant_status, bp.business_name, bp.business_slug, bp.business_description,
            bp.primary_category_id, c.category_name, bp.business_phone, bp.whatsapp_number, bp.business_email,
            bp.logo_path, bp.cover_image_path, bp.city, bp.state, bp.country_code,
            bp.approval_status, bp.approved_by, bp.approved_on, bp.rejection_reason,
            bp.publication_status, bp.created_on, GREATEST(bp.updated_on, t.updated_on) AS updated_on,
            u.full_name AS owner_name, u.email AS owner_email, u.mobile AS owner_mobile,
            approver.full_name AS approved_by_name,
            (SELECT p.plan_name FROM TENANT_SUBSCRIPTIONS ts
                INNER JOIN PLANS p ON p.id = ts.plan_id
                WHERE ts.tenant_id = bp.tenant_id AND ts.status = 'A'
                ORDER BY FIELD(ts.subscription_status, 'ACTIVE', 'PENDING', 'REJECTED', 'EXPIRED', 'CANCELLED'),
                    ts.created_on DESC, ts.id DESC
                LIMIT 1) AS latest_plan_name,
            (SELECT CASE
                    WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP <= DATE_ADD(ts.ends_on, INTERVAL 2 DAY) THEN 'GRACE_PERIOD'
                    WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP THEN 'EXPIRED'
                    ELSE ts.subscription_status
                END
                FROM TENANT_SUBSCRIPTIONS ts
                WHERE ts.tenant_id = bp.tenant_id AND ts.status = 'A'
                ORDER BY FIELD(ts.subscription_status, 'ACTIVE', 'PENDING', 'REJECTED', 'EXPIRED', 'CANCELLED'),
                    ts.created_on DESC, ts.id DESC
                LIMIT 1) AS latest_subscription_status
            FROM BUSINESS_PROFILES bp
            INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.status = 'A'
            LEFT JOIN USERS u ON u.id = bp.created_by AND u.status = 'A'
            LEFT JOIN USERS approver ON approver.id = bp.approved_by AND approver.status = 'A'
            LEFT JOIN CATEGORIES c ON c.id = bp.primary_category_id AND c.status = 'A'
            WHERE {$whereSql}
            ORDER BY {$sortBy} {$sortDir}, bp.id DESC
            LIMIT :limit OFFSET :offset", $params, 'getAdminBusinesses');
    }

    public function countAdminBusinesses(ConnectionInterface $db, array $filters): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        [$whereSql, $params] = $this->buildAdminBusinessWhere($filters);

        return $this->one($db, "SELECT COUNT(*) AS total
            FROM BUSINESS_PROFILES bp
            INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.status = 'A'
            LEFT JOIN USERS u ON u.id = bp.created_by AND u.status = 'A'
            LEFT JOIN CATEGORIES c ON c.id = bp.primary_category_id AND c.status = 'A'
            WHERE {$whereSql}", $params, 'countAdminBusinesses');
    }

    public function getAdminBusinessStatusCounts(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN bp.approval_status = 'PENDING' THEN 1 ELSE 0 END) AS total_pending,
            SUM(CASE WHEN bp.approval_status = 'APPROVED' AND t.tenant_status = 'ACTIVE' THEN 1 ELSE 0 END) AS total_active,
            SUM(CASE WHEN bp.approval_status = 'APPROVED' THEN 1 ELSE 0 END) AS total_approved,
            SUM(CASE WHEN bp.approval_status = 'REJECTED' THEN 1 ELSE 0 END) AS total_rejected,
            SUM(CASE WHEN t.tenant_status IN ('TERMINATED', 'SUSPENDED') THEN 1 ELSE 0 END) AS total_terminated,
            SUM(CASE WHEN bp.approval_status = 'DRAFT' THEN 1 ELSE 0 END) AS total_draft
            FROM BUSINESS_PROFILES bp
            INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.status = 'A'
            WHERE bp.status = 'A'", [], 'getAdminBusinessStatusCounts');
    }

    private function buildAdminBusinessWhere(array $filters): array
    {
        $clauses = ["bp.status = 'A'", "t.status = 'A'"];
        $params = [];

        $status = strtoupper(trim((string) ($filters['status'] ?? 'ALL')));
        if ($status === 'PENDING') {
            $clauses[] = "bp.approval_status = 'PENDING'";
        } elseif ($status === 'ACTIVE') {
            $clauses[] = "bp.approval_status = 'APPROVED' AND t.tenant_status = 'ACTIVE'";
        } elseif ($status === 'APPROVED') {
            $clauses[] = "bp.approval_status = 'APPROVED'";
        } elseif ($status === 'REJECTED') {
            $clauses[] = "bp.approval_status = 'REJECTED'";
        } elseif ($status === 'TERMINATED') {
            $clauses[] = "t.tenant_status IN ('TERMINATED', 'SUSPENDED')";
        } elseif ($status === 'DRAFT') {
            $clauses[] = "bp.approval_status = 'DRAFT'";
        }

        $approvalStatus = strtoupper(trim((string) ($filters['approval_status'] ?? '')));
        if (in_array($approvalStatus, ['DRAFT', 'PENDING', 'APPROVED', 'REJECTED'], true)) {
            $clauses[] = 'bp.approval_status = :approval_status';
            $params[':approval_status'] = $approvalStatus;
        }

        $tenantStatus = strtoupper(trim((string) ($filters['tenant_status'] ?? '')));
        if (in_array($tenantStatus, ['PENDING', 'ACTIVE', 'TERMINATED', 'SUSPENDED'], true)) {
            $clauses[] = 't.tenant_status = :tenant_status';
            $params[':tenant_status'] = $tenantStatus;
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $clauses[] = '(bp.business_name LIKE :search OR bp.business_slug LIKE :search OR t.tenant_code LIKE :search OR t.tenant_name LIKE :search OR u.full_name LIKE :search OR u.email LIKE :search OR u.mobile LIKE :search OR bp.business_email LIKE :search OR bp.business_phone LIKE :search OR bp.city LIKE :search OR bp.state LIKE :search)';
            $params[':search'] = $like;
        }

        $categoryId = (int) ($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $clauses[] = 'bp.primary_category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        $registeredFrom = trim((string) ($filters['registered_from'] ?? ''));
        if ($registeredFrom !== '') {
            $clauses[] = 'bp.created_on >= :registered_from';
            $params[':registered_from'] = $registeredFrom . ' 00:00:00';
        }
        $registeredTo = trim((string) ($filters['registered_to'] ?? ''));
        if ($registeredTo !== '') {
            $clauses[] = 'bp.created_on <= :registered_to';
            $params[':registered_to'] = $registeredTo . ' 23:59:59';
        }

        $statusFrom = trim((string) ($filters['status_from'] ?? ''));
        if ($statusFrom !== '') {
            $clauses[] = 'COALESCE(bp.approved_on, GREATEST(bp.updated_on, t.updated_on)) >= :status_from';
            $params[':status_from'] = $statusFrom . ' 00:00:00';
        }
        $statusTo = trim((string) ($filters['status_to'] ?? ''));
        if ($statusTo !== '') {
            $clauses[] = 'COALESCE(bp.approved_on, GREATEST(bp.updated_on, t.updated_on)) <= :status_to';
            $params[':status_to'] = $statusTo . ' 23:59:59';
        }

        return [implode(' AND ', $clauses), $params];
    }

    public function getPendingBusinesses(ConnectionInterface $db, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT bp.id AS business_id, bp.tenant_id, bp.business_name,
            bp.business_slug, bp.primary_category_id, bp.business_phone, bp.business_email,
            bp.city, bp.state, bp.approval_status, bp.created_on, t.tenant_status
            FROM BUSINESS_PROFILES bp
            INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.status = 'A'
            WHERE bp.approval_status = 'PENDING' AND bp.status = 'A'
                AND NOT EXISTS (
                    SELECT 1 FROM TENANT_SUBSCRIPTIONS onboarding_subscription
                    WHERE onboarding_subscription.tenant_id = bp.tenant_id
                        AND onboarding_subscription.subscription_status IN ('PENDING', 'REJECTED')
                        AND onboarding_subscription.status = 'A'
                )
            ORDER BY bp.created_on ASC, bp.id ASC LIMIT :limit OFFSET :offset",
            [':limit' => $limit, ':offset' => $offset], 'getPendingBusinesses');
    }

    public function countPendingBusinesses(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT COUNT(*) AS total FROM BUSINESS_PROFILES bp
            WHERE bp.approval_status = 'PENDING' AND bp.status = 'A'
                AND NOT EXISTS (
                    SELECT 1 FROM TENANT_SUBSCRIPTIONS onboarding_subscription
                    WHERE onboarding_subscription.tenant_id = bp.tenant_id
                        AND onboarding_subscription.subscription_status IN ('PENDING', 'REJECTED')
                        AND onboarding_subscription.status = 'A'
                )", [], 'countPendingBusinesses');
    }

    public function getBusinessForReview(ConnectionInterface $db, int $businessId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT bp.*, t.tenant_code, t.tenant_name, t.tenant_type, t.tenant_status,
            t.updated_on AS tenant_updated_on,
            u.full_name AS owner_name, u.email AS owner_email, u.mobile AS owner_mobile,
            approver.full_name AS approved_by_name,
            c.category_name,
            ss.storefront_title, ss.storefront_status, ss.show_prices, ss.accept_online_orders, ss.whatsapp_enabled
            FROM BUSINESS_PROFILES bp
            INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.status = 'A'
            LEFT JOIN USERS u ON u.id = bp.created_by AND u.status = 'A'
            LEFT JOIN USERS approver ON approver.id = bp.approved_by AND approver.status = 'A'
            LEFT JOIN CATEGORIES c ON c.id = bp.primary_category_id AND c.status = 'A'
            LEFT JOIN STOREFRONT_SETTINGS ss ON ss.tenant_id = bp.tenant_id AND ss.status = 'A'
            WHERE bp.id = :id AND bp.status = 'A' LIMIT 1",
            [':id' => $businessId], 'getBusinessForReview');
    }

    public function getLatestBusinessSubscriptionSummary(ConnectionInterface $db, int $tenantId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT ts.id AS subscription_id, ts.plan_id, p.plan_code, p.plan_name,
            p.billing_cycle, ts.amount, ts.currency, ts.bcn, ts.starts_on, ts.ends_on,
            ts.approved_on, ts.created_on,
            CASE
                WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP <= DATE_ADD(ts.ends_on, INTERVAL 2 DAY) THEN 'GRACE_PERIOD'
                WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP THEN 'EXPIRED'
                ELSE ts.subscription_status
            END AS subscription_status,
            ts.subscription_status AS raw_subscription_status
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN PLANS p ON p.id = ts.plan_id
            WHERE ts.tenant_id = :tenant_id AND ts.status = 'A'
            ORDER BY FIELD(ts.subscription_status, 'ACTIVE', 'PENDING', 'REJECTED', 'EXPIRED', 'CANCELLED'),
                ts.created_on DESC, ts.id DESC
            LIMIT 1", [':tenant_id' => $tenantId], 'getLatestBusinessSubscriptionSummary');
    }

    public function setBusinessTenantStatus(
        ConnectionInterface $db,
        int $businessId,
        int $tenantId,
        int $adminId,
        string $newTenantStatus,
        array $allowedCurrentTenantStatuses,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if ($allowedCurrentTenantStatuses === []) {
            $resArr['msgArr'][] = 'Invalid business operational status transition.';
            return $resArr;
        }
        try {
            $placeholders = [];
            $params = [
                ':new_status' => $newTenantStatus,
                ':admin_id' => $adminId,
                ':tenant_id' => $tenantId,
            ];
            foreach (array_values($allowedCurrentTenantStatuses) as $idx => $status) {
                $key = ':allowed_' . $idx;
                $placeholders[] = $key;
                $params[$key] = $status;
            }
            $inList = implode(', ', $placeholders);
            $affected = $db->createCommand("UPDATE TENANTS
                SET tenant_status = :new_status,
                    updated_by = :admin_id,
                    updated_on = CURRENT_TIMESTAMP
                WHERE id = :tenant_id
                    AND tenant_status IN ({$inList})
                    AND status = 'A'", $params)->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Business operational status changed or cannot be transitioned from its current state.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'business_id' => $businessId,
                'tenant_id' => $tenantId,
                'tenant_status' => $newTenantStatus,
            ];
        } catch (Throwable $exception) {
            return $this->error('setBusinessTenantStatus', $exception);
        }
        return $resArr;
    }

    public function recordBusinessAuditLog(
        ConnectionInterface $db,
        int $tenantId,
        int $businessId,
        int $adminId,
        string $actionType,
        array $oldValues,
        array $newValues,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO AUDIT_LOGS
                (tenant_id, user_id, module_code, entity_name, entity_id, action_type,
                 old_values, new_values, occurred_on, status, created_by, updated_by)
                VALUES (:tenant_id, :user_id, 'BUSINESS', 'BUSINESS_PROFILES', :entity_id, :action_type,
                 :old_values, :new_values, CURRENT_TIMESTAMP, 'A', :created_by, :updated_by)",
                [
                    ':tenant_id' => $tenantId,
                    ':user_id' => $adminId,
                    ':entity_id' => $businessId,
                    ':action_type' => $actionType,
                    ':old_values' => json_encode($oldValues, JSON_UNESCAPED_SLASHES),
                    ':new_values' => json_encode($newValues, JSON_UNESCAPED_SLASHES),
                    ':created_by' => $adminId,
                    ':updated_by' => $adminId,
                ])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertID()];
        } catch (Throwable $exception) {
            return $this->error('recordBusinessAuditLog', $exception);
        }
        return $resArr;
    }

    public function getBusinessAuditHistory(ConnectionInterface $db, int $businessId, int $limit = 30): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT al.id, al.action_type, al.old_values, al.new_values,
            al.occurred_on, u.full_name AS actor_name, u.email AS actor_email
            FROM AUDIT_LOGS al
            LEFT JOIN USERS u ON u.id = al.user_id AND u.status = 'A'
            WHERE al.entity_name = 'BUSINESS_PROFILES'
                AND al.entity_id = :business_id
                AND al.status = 'A'
            ORDER BY al.occurred_on DESC, al.id DESC
            LIMIT :limit",
            [':business_id' => $businessId, ':limit' => $limit], 'getBusinessAuditHistory');
    }

    public function setBusinessApproval(ConnectionInterface $db, int $businessId, int $tenantId, int $adminId, string $newStatus, ?string $reason): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE BUSINESS_PROFILES
                SET approval_status = :new_status,
                    approved_by = CASE WHEN :approved_flag = 1 THEN :admin_id ELSE NULL END,
                    approved_on = CASE WHEN :approved_flag = 1 THEN CURRENT_TIMESTAMP ELSE NULL END,
                    rejection_reason = :reason,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :business_id AND tenant_id = :tenant_id
                    AND approval_status IN ('PENDING', 'REJECTED') AND status = 'A'",
                [':new_status' => $newStatus, ':approved_flag' => $newStatus === 'APPROVED' ? 1 : 0,
                 ':admin_id' => $adminId, ':reason' => $reason,
                 ':business_id' => $businessId, ':tenant_id' => $tenantId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Business application state changed or is not reviewable.';
                return $resArr;
            }
            $tenantStatus = $newStatus === 'APPROVED' ? 'ACTIVE' : 'PENDING';
            $db->createCommand("UPDATE TENANTS SET tenant_status = :tenant_status,
                updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :tenant_id AND status = 'A'",
                [':tenant_status' => $tenantStatus, ':admin_id' => $adminId, ':tenant_id' => $tenantId])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['business_id' => $businessId, 'tenant_id' => $tenantId, 'approval_status' => $newStatus];
        } catch (Throwable $exception) {
            return $this->error('setBusinessApproval', $exception);
        }
        return $resArr;
    }

    public function getAdminSubscriptions(ConnectionInterface $db, array $filters, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        [$whereSql, $params] = $this->buildAdminSubscriptionWhere($filters);
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;

        return $this->many($db, "SELECT ts.id AS subscription_id, ts.tenant_id, t.tenant_code, t.tenant_name,
            bp.id AS business_id, COALESCE(bp.business_name, t.tenant_name) AS business_name,
            owner_u.id AS owner_user_id, owner_u.full_name AS owner_name, owner_u.email AS owner_email,
            ts.plan_id, p.plan_code, p.plan_name, p.billing_cycle, ts.upgrade_from_subscription_id,
            CASE
                WHEN ts.upgrade_from_subscription_id IS NULL THEN 'INITIAL'
                WHEN prev_ts.plan_id = ts.plan_id THEN 'RENEWAL'
                ELSE 'UPGRADE'
            END AS request_type,
            CASE
                WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP <= DATE_ADD(ts.ends_on, INTERVAL 2 DAY) THEN 'GRACE_PERIOD'
                WHEN ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP THEN 'EXPIRED'
                ELSE ts.subscription_status
            END AS subscription_status,
            ts.subscription_status AS raw_subscription_status,
            ts.amount, ts.currency, ts.bcn, ts.starts_on, ts.ends_on,
            ts.approved_on, ts.approval_reason, ts.rejection_reason, ts.created_on, ts.updated_on,
            proof.id AS proof_id, proof.payment_reference, proof.submitted_on,
            proof.review_status AS latest_proof_review_status,
            (SELECT COUNT(*) FROM SUBSCRIPTION_PAYMENT_PROOFS sp
                WHERE sp.tenant_id = ts.tenant_id AND sp.subscription_id = ts.id AND sp.status = 'A') AS proof_count,
            (SELECT COUNT(*) FROM TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS att
                WHERE att.tenant_id = ts.tenant_id AND att.subscription_id = ts.id AND att.status = 'A') AS attachment_count,
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY rh
                    WHERE rh.tenant_id = ts.tenant_id AND rh.subscription_id = ts.id
                        AND rh.decision IN ('REJECTED', 'RESUBMITTED') AND rh.status = 'A'
                ) OR (
                    SELECT COUNT(*) FROM SUBSCRIPTION_PAYMENT_PROOFS sp2
                    WHERE sp2.tenant_id = ts.tenant_id AND sp2.subscription_id = ts.id AND sp2.status = 'A'
                ) > 1 THEN 1
                ELSE 0
            END AS is_resubmission,
            COALESCE(latest_review.reviewed_on, ts.approved_on) AS reviewed_on,
            latest_review.decision AS latest_decision
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN TENANTS t ON t.id = ts.tenant_id AND t.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = ts.tenant_id AND bp.status = 'A'
            LEFT JOIN USERS owner_u ON owner_u.id = COALESCE(bp.created_by, ts.created_by) AND owner_u.status = 'A'
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            LEFT JOIN TENANT_SUBSCRIPTIONS prev_ts
                ON prev_ts.id = ts.upgrade_from_subscription_id AND prev_ts.tenant_id = ts.tenant_id
            LEFT JOIN SUBSCRIPTION_PAYMENT_PROOFS proof ON proof.id = (
                SELECT MAX(proof_latest.id) FROM SUBSCRIPTION_PAYMENT_PROOFS proof_latest
                WHERE proof_latest.subscription_id = ts.id AND proof_latest.tenant_id = ts.tenant_id
                    AND proof_latest.status = 'A'
            )
            LEFT JOIN TENANT_SUBSCRIPTION_REVIEW_HISTORY latest_review ON latest_review.id = (
                SELECT MAX(rh_latest.id) FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY rh_latest
                WHERE rh_latest.subscription_id = ts.id AND rh_latest.tenant_id = ts.tenant_id
                    AND rh_latest.status = 'A'
            )
            " . $whereSql . "
            ORDER BY CASE
                WHEN ts.subscription_status = 'PENDING' THEN 0
                WHEN ts.subscription_status = 'REJECTED' THEN 1
                WHEN ts.subscription_status = 'ACTIVE' THEN 2
                ELSE 3
            END ASC, ts.updated_on DESC, ts.id DESC
            LIMIT :limit OFFSET :offset",
            $params,
            'getAdminSubscriptions',
        );
    }

    public function countAdminSubscriptions(ConnectionInterface $db, array $filters): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        [$whereSql, $params] = $this->buildAdminSubscriptionWhere($filters);

        return $this->one($db, "SELECT COUNT(*) AS total
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN TENANTS t ON t.id = ts.tenant_id AND t.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = ts.tenant_id AND bp.status = 'A'
            LEFT JOIN USERS owner_u ON owner_u.id = COALESCE(bp.created_by, ts.created_by) AND owner_u.status = 'A'
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            LEFT JOIN SUBSCRIPTION_PAYMENT_PROOFS proof ON proof.id = (
                SELECT MAX(proof_latest.id) FROM SUBSCRIPTION_PAYMENT_PROOFS proof_latest
                WHERE proof_latest.subscription_id = ts.id AND proof_latest.tenant_id = ts.tenant_id
                    AND proof_latest.status = 'A'
            )
            LEFT JOIN TENANT_SUBSCRIPTION_REVIEW_HISTORY latest_review ON latest_review.id = (
                SELECT MAX(rh_latest.id) FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY rh_latest
                WHERE rh_latest.subscription_id = ts.id AND rh_latest.tenant_id = ts.tenant_id
                    AND rh_latest.status = 'A'
            )
            " . $whereSql,
            $params,
            'countAdminSubscriptions',
        );
    }

    private function buildAdminSubscriptionWhere(array $filters): array
    {
        $clauses = ["ts.status = 'A'"];
        $params = [];

        $status = strtoupper(trim((string) ($filters['status'] ?? 'ALL')));
        switch ($status) {
            case 'PENDING':
                $clauses[] = "ts.subscription_status = 'PENDING'";
                break;
            case 'RESUBMITTED':
                $clauses[] = "ts.subscription_status = 'PENDING' AND (
                    EXISTS (
                        SELECT 1 FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY rh
                        WHERE rh.tenant_id = ts.tenant_id AND rh.subscription_id = ts.id
                            AND rh.decision IN ('REJECTED', 'RESUBMITTED') AND rh.status = 'A'
                    ) OR (
                        SELECT COUNT(*) FROM SUBSCRIPTION_PAYMENT_PROOFS sp
                        WHERE sp.tenant_id = ts.tenant_id AND sp.subscription_id = ts.id AND sp.status = 'A'
                    ) > 1
                )";
                break;
            case 'ACTIVE':
                $clauses[] = "ts.subscription_status = 'ACTIVE' AND (ts.ends_on IS NULL OR ts.ends_on >= CURRENT_TIMESTAMP)";
                break;
            case 'GRACE_PERIOD':
                $clauses[] = "ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP <= DATE_ADD(ts.ends_on, INTERVAL 2 DAY)";
                break;
            case 'EXPIRED':
                $clauses[] = "(ts.subscription_status = 'EXPIRED' OR (ts.subscription_status = 'ACTIVE' AND ts.ends_on < CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP > DATE_ADD(ts.ends_on, INTERVAL 2 DAY)))";
                break;
            case 'REJECTED':
                $clauses[] = "ts.subscription_status = 'REJECTED'";
                break;
            case 'CANCELLED':
                $clauses[] = "ts.subscription_status = 'CANCELLED'";
                break;
            default:
                break;
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $clauses[] = "(
                COALESCE(bp.business_name, t.tenant_name) LIKE :search
                OR t.tenant_code LIKE :search_code
                OR COALESCE(ts.bcn, '') LIKE :search_bcn
                OR COALESCE(owner_u.full_name, '') LIKE :search_owner
                OR COALESCE(owner_u.email, '') LIKE :search_email
            )";
            $like = '%' . $search . '%';
            $params[':search'] = $like;
            $params[':search_code'] = $like;
            $params[':search_bcn'] = $like;
            $params[':search_owner'] = $like;
            $params[':search_email'] = $like;
        }

        $tenantIdent = trim((string) ($filters['tenant_identifier'] ?? ''));
        if ($tenantIdent !== '') {
            if (ctype_digit($tenantIdent) && (int) $tenantIdent > 0) {
                $clauses[] = '(ts.tenant_id = :tenant_exact_id OR t.tenant_code LIKE :tenant_ident)';
                $params[':tenant_exact_id'] = (int) $tenantIdent;
                $params[':tenant_ident'] = '%' . $tenantIdent . '%';
            } else {
                $clauses[] = 't.tenant_code LIKE :tenant_ident';
                $params[':tenant_ident'] = '%' . $tenantIdent . '%';
            }
        }

        $planId = isset($filters['plan_id']) ? (int) $filters['plan_id'] : 0;
        if ($planId > 0) {
            $clauses[] = 'ts.plan_id = :plan_id';
            $params[':plan_id'] = $planId;
        }

        $submittedFrom = trim((string) ($filters['submitted_from'] ?? ''));
        if ($submittedFrom !== '') {
            $clauses[] = 'COALESCE(proof.submitted_on, ts.created_on) >= :submitted_from';
            $params[':submitted_from'] = $submittedFrom . ' 00:00:00';
        }

        $submittedTo = trim((string) ($filters['submitted_to'] ?? ''));
        if ($submittedTo !== '') {
            $clauses[] = 'COALESCE(proof.submitted_on, ts.created_on) <= :submitted_to';
            $params[':submitted_to'] = $submittedTo . ' 23:59:59';
        }

        $reviewedFrom = trim((string) ($filters['reviewed_from'] ?? ''));
        if ($reviewedFrom !== '') {
            $clauses[] = 'COALESCE(latest_review.reviewed_on, ts.approved_on) >= :reviewed_from';
            $params[':reviewed_from'] = $reviewedFrom . ' 00:00:00';
        }

        $reviewedTo = trim((string) ($filters['reviewed_to'] ?? ''));
        if ($reviewedTo !== '') {
            $clauses[] = 'COALESCE(latest_review.reviewed_on, ts.approved_on) <= :reviewed_to';
            $params[':reviewed_to'] = $reviewedTo . ' 23:59:59';
        }

        return ['WHERE ' . implode(' AND ', $clauses), $params];
    }

    public function getPendingSubscriptions(ConnectionInterface $db, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT ts.id AS subscription_id, ts.tenant_id, t.tenant_name,
            bp.id AS business_id, COALESCE(bp.business_name, t.tenant_name) AS business_name,
            ts.plan_id, p.plan_name, ts.subscription_status, ts.amount, ts.currency, ts.created_on,
            proof.id AS proof_id, proof.payment_reference, proof.proof_file_path,
            proof.submitted_on, proof.review_status
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN TENANTS t ON t.id = ts.tenant_id AND t.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = ts.tenant_id AND bp.status = 'A'
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            LEFT JOIN SUBSCRIPTION_PAYMENT_PROOFS proof ON proof.id = (
                SELECT MAX(proof_latest.id) FROM SUBSCRIPTION_PAYMENT_PROOFS proof_latest
                WHERE proof_latest.subscription_id = ts.id AND proof_latest.tenant_id = ts.tenant_id
                    AND proof_latest.status = 'A'
            )
            WHERE ts.subscription_status = 'PENDING' AND ts.status = 'A'
                AND EXISTS (
                    SELECT 1 FROM SUBSCRIPTION_PAYMENT_PROOFS submitted
                    WHERE submitted.tenant_id = ts.tenant_id AND submitted.subscription_id = ts.id
                        AND submitted.review_status = 'PENDING' AND submitted.status = 'A'
                )
            ORDER BY ts.created_on ASC, ts.id ASC LIMIT :limit OFFSET :offset",
            [':limit' => $limit, ':offset' => $offset], 'getPendingSubscriptions');
    }

    public function countPendingSubscriptions(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT COUNT(*) AS total FROM TENANT_SUBSCRIPTIONS ts
            WHERE ts.subscription_status = 'PENDING' AND ts.status = 'A'
                AND EXISTS (
                    SELECT 1 FROM SUBSCRIPTION_PAYMENT_PROOFS submitted
                    WHERE submitted.tenant_id = ts.tenant_id AND submitted.subscription_id = ts.id
                        AND submitted.review_status = 'PENDING' AND submitted.status = 'A'
                )", [], 'countPendingSubscriptions');
    }

    public function getSubscriptionForReview(ConnectionInterface $db, int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT ts.*, t.tenant_name, p.plan_code, p.plan_name, p.billing_cycle,
            p.description AS plan_description, t.tenant_code, t.tenant_type, t.tenant_status,
            bp.id AS business_id, bp.business_name, bp.business_slug, bp.business_description, bp.primary_category_id,
            bp.business_email, bp.business_phone, bp.whatsapp_number, bp.logo_path, bp.cover_image_path,
            bp.address_line_1, bp.address_line_2, bp.city, bp.state, bp.postal_code, bp.country_code,
            bp.latitude, bp.longitude, bp.approval_status AS business_approval_status,
            bp.publication_status AS business_publication_status, bp.rejection_reason AS business_rejection_reason,
            owner_u.id AS owner_user_id, owner_u.full_name AS owner_name,
            owner_u.email AS owner_email, owner_u.mobile AS owner_mobile,
            CASE
                WHEN ts.upgrade_from_subscription_id IS NULL THEN 'INITIAL'
                WHEN prev_ts.plan_id = ts.plan_id THEN 'RENEWAL'
                ELSE 'UPGRADE'
            END AS request_type,
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY rh
                    WHERE rh.tenant_id = ts.tenant_id AND rh.subscription_id = ts.id
                        AND rh.decision IN ('REJECTED', 'RESUBMITTED') AND rh.status = 'A'
                ) OR (
                    SELECT COUNT(*) FROM SUBSCRIPTION_PAYMENT_PROOFS sp2
                    WHERE sp2.tenant_id = ts.tenant_id AND sp2.subscription_id = ts.id AND sp2.status = 'A'
                ) > 1 THEN 1
                ELSE 0
            END AS is_resubmission,
            instructions.config_version AS payment_qr_version, instructions.payee_name AS payment_payee_name,
            instructions.upi_id AS payment_upi_id, instructions.qr_file_path AS payment_qr_file_path,
            instructions.payment_instructions
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN TENANTS t ON t.id = ts.tenant_id AND t.status = 'A'
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            LEFT JOIN BUSINESS_PROFILES bp ON bp.tenant_id = ts.tenant_id AND bp.status = 'A'
            LEFT JOIN USERS owner_u ON owner_u.id = COALESCE(bp.created_by, ts.created_by) AND owner_u.status = 'A'
            LEFT JOIN TENANT_SUBSCRIPTIONS prev_ts
                ON prev_ts.id = ts.upgrade_from_subscription_id AND prev_ts.tenant_id = ts.tenant_id
            LEFT JOIN TENANT_SUBSCRIPTION_PAYMENT_INSTRUCTIONS instructions
                ON instructions.tenant_id = ts.tenant_id AND instructions.subscription_id = ts.id
                AND instructions.status = 'A'
            WHERE ts.id = :id AND ts.status = 'A' LIMIT 1",
            [':id' => $subscriptionId], 'getSubscriptionForReview');
    }

    public function getSubscriptionComparisonContext(
        ConnectionInterface $db,
        int $tenantId,
        int $excludeSubscriptionId,
        ?int $upgradeFromSubscriptionId = null,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if ($upgradeFromSubscriptionId !== null) {
            $replaced = $this->one($db, "SELECT ts.id, ts.plan_id, p.plan_code, p.plan_name, p.billing_cycle,
                ts.subscription_status, ts.amount, ts.currency, ts.bcn, ts.starts_on, ts.ends_on
                FROM TENANT_SUBSCRIPTIONS ts
                INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
                WHERE ts.id = :id AND ts.tenant_id = :tenant_id AND ts.status = 'A' LIMIT 1",
                [':id' => $upgradeFromSubscriptionId, ':tenant_id' => $tenantId],
                'getSubscriptionComparisonContext');
            if ($replaced['status'] === 'SUCCESS' && $replaced['data'] !== []) {
                return $replaced;
            }
        }
        return $this->one($db, "SELECT ts.id, ts.plan_id, p.plan_code, p.plan_name, p.billing_cycle,
            ts.subscription_status, ts.amount, ts.currency, ts.bcn, ts.starts_on, ts.ends_on
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            WHERE ts.tenant_id = :tenant_id AND ts.id <> :exclude_id
                AND ts.subscription_status IN ('ACTIVE', 'EXPIRED') AND ts.status = 'A'
            ORDER BY CASE WHEN ts.subscription_status = 'ACTIVE' THEN 0 ELSE 1 END ASC, ts.id DESC
            LIMIT 1",
            [':tenant_id' => $tenantId, ':exclude_id' => $excludeSubscriptionId],
            'getSubscriptionComparisonContext');
    }

    public function getSubscriptionReviewAttachments(ConnectionInterface $db, int $tenantId, int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT a.id, a.tenant_id, a.subscription_id, a.review_history_id,
            a.original_file_name, a.file_path, a.mime_type, a.file_size_bytes, a.attachment_note,
            a.uploaded_by, u.full_name AS uploader_name, a.uploaded_on
            FROM TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS a
            LEFT JOIN USERS u ON u.id = a.uploaded_by AND u.status = 'A'
            WHERE a.tenant_id = :tenant_id AND a.subscription_id = :subscription_id AND a.status = 'A'
            ORDER BY a.uploaded_on DESC, a.id DESC",
            [':tenant_id' => $tenantId, ':subscription_id' => $subscriptionId],
            'getSubscriptionReviewAttachments');
    }

    public function insertSubscriptionReviewAttachment(
        ConnectionInterface $db,
        int $tenantId,
        int $subscriptionId,
        ?int $reviewHistoryId,
        string $originalFileName,
        string $filePath,
        string $mimeType,
        int $fileSizeBytes,
        ?string $attachmentNote,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS
                (tenant_id, subscription_id, review_history_id, original_file_name, file_path,
                 mime_type, file_size_bytes, attachment_note, uploaded_by, uploaded_on,
                 status, created_by, updated_by)
                VALUES (:tenant_id, :subscription_id, :history_id, :file_name, :file_path,
                 :mime_type, :file_size, :note, :admin_id, CURRENT_TIMESTAMP,
                 'A', :admin_id, :admin_id)",
                [
                    ':tenant_id' => $tenantId,
                    ':subscription_id' => $subscriptionId,
                    ':history_id' => $reviewHistoryId,
                    ':file_name' => $originalFileName,
                    ':file_path' => $filePath,
                    ':mime_type' => $mimeType,
                    ':file_size' => $fileSizeBytes,
                    ':note' => $attachmentNote,
                    ':admin_id' => $adminId,
                ])->execute();
            $id = (int) $db->getLastInsertId();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id];
        } catch (Throwable $exception) {
            return $this->error('insertSubscriptionReviewAttachment', $exception);
        }
        return $resArr;
    }

    public function linkReviewAttachmentsToHistory(
        ConnectionInterface $db,
        int $tenantId,
        int $subscriptionId,
        int $reviewHistoryId,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("UPDATE TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS
                SET review_history_id = :history_id, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE tenant_id = :tenant_id AND subscription_id = :subscription_id
                    AND review_history_id IS NULL AND status = 'A'",
                [
                    ':history_id' => $reviewHistoryId,
                    ':admin_id' => $adminId,
                    ':tenant_id' => $tenantId,
                    ':subscription_id' => $subscriptionId,
                ])->execute();
            $resArr['status'] = 'SUCCESS';
            return $resArr;
        } catch (Throwable $exception) {
            return $this->error('linkReviewAttachmentsToHistory', $exception);
        }
    }

    public function getSubscriptionProofs(ConnectionInterface $db, int $tenantId, int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT id, payment_reference, proof_file_path, submitted_on,
            reviewed_by, reviewed_on, review_status, review_notes
            FROM SUBSCRIPTION_PAYMENT_PROOFS
            WHERE tenant_id = :tenant_id AND subscription_id = :subscription_id AND status = 'A'
            ORDER BY submitted_on DESC, id DESC",
            [':tenant_id' => $tenantId, ':subscription_id' => $subscriptionId], 'getSubscriptionProofs');
    }

    public function getSubscriptionReviewHistory(ConnectionInterface $db, int $tenantId, int $subscriptionId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT h.id, h.payment_proof_id, h.decision, h.review_reason,
            h.reviewer_user_id, u.full_name AS reviewer_name, h.reviewed_on
            FROM TENANT_SUBSCRIPTION_REVIEW_HISTORY h
            LEFT JOIN USERS u ON u.id = h.reviewer_user_id AND u.status = 'A'
            WHERE h.tenant_id = :tenant_id AND h.subscription_id = :subscription_id AND h.status = 'A'
            ORDER BY h.reviewed_on DESC, h.id DESC",
            [':tenant_id' => $tenantId, ':subscription_id' => $subscriptionId], 'getSubscriptionReviewHistory');
    }

    public function getSubscriptionBcnState(ConnectionInterface $db, int $subscriptionId, int $tenantId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT subscription_status, bcn FROM TENANT_SUBSCRIPTIONS
            WHERE id = :id AND tenant_id = :tenant_id AND status = 'A' FOR UPDATE",
            [':id' => $subscriptionId, ':tenant_id' => $tenantId], 'getSubscriptionBcnState');
    }

    public function allocateBcnSerial(ConnectionInterface $db, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $counter = $db->createCommand("SELECT last_serial FROM BBG_BCN_SERIAL_COUNTER
                WHERE id = 1 AND status = 'A' FOR UPDATE")->queryOne();
            if (!is_array($counter)) {
                $resArr['msgArr'][] = 'The BCN serial counter is not configured.';
                return $resArr;
            }
            $current = (int) $counter['last_serial'];
            if ($current >= PHP_INT_MAX) {
                $resArr['msgArr'][] = 'The BCN serial counter has reached the supported limit.';
                return $resArr;
            }
            $next = $current + 1;
            $affected = $db->createCommand("UPDATE BBG_BCN_SERIAL_COUNTER
                SET last_serial = :next_serial, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = 1 AND status = 'A' AND last_serial = :current_serial",
                [':next_serial' => $next, ':admin_id' => $adminId, ':current_serial' => $current])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'The BCN serial number could not be allocated.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['serial' => $next];
        } catch (Throwable $exception) {
            return $this->error('allocateBcnSerial', $exception);
        }
        return $resArr;
    }

    public function saveSubscriptionBcn(ConnectionInterface $db, int $subscriptionId, int $tenantId, string $bcn, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE TENANT_SUBSCRIPTIONS
                SET bcn = :bcn, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND tenant_id = :tenant_id
                    AND subscription_status = 'ACTIVE' AND bcn IS NULL AND status = 'A'",
                [':bcn' => $bcn, ':admin_id' => $adminId,
                 ':id' => $subscriptionId, ':tenant_id' => $tenantId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'The BCN could not be saved for this approved subscription.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['subscription_id' => $subscriptionId, 'bcn' => $bcn];
        } catch (Throwable $exception) {
            return $this->error('saveSubscriptionBcn', $exception);
        }
        return $resArr;
    }

    public function approveSubscription(
        ConnectionInterface $db,
        int $subscriptionId,
        int $tenantId,
        int $adminId,
        string $startsOn,
        string $endsOn,
        string $approvalReason,
        ?int $upgradeFromSubscriptionId = null,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE TENANT_SUBSCRIPTIONS
                SET subscription_status = 'ACTIVE', starts_on = :starts_on, ends_on = :ends_on,
                    approved_by = :admin_id, approved_on = CURRENT_TIMESTAMP, approval_reason = :reason,
                    rejection_reason = NULL, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND tenant_id = :tenant_id
                    AND subscription_status = 'PENDING' AND status = 'A'",
                [
                    ':starts_on' => $startsOn,
                    ':ends_on' => $endsOn,
                    ':admin_id' => $adminId,
                    ':reason' => $approvalReason,
                    ':id' => $subscriptionId,
                    ':tenant_id' => $tenantId,
                ])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Subscription state changed or is not pending.';
                return $resArr;
            }
            if ($upgradeFromSubscriptionId !== null) {
                $previous = $db->createCommand(
                    "SELECT subscription_status FROM TENANT_SUBSCRIPTIONS
                     WHERE id = :previous_subscription_id AND tenant_id = :tenant_id AND status = 'A'
                     LIMIT 1",
                    [':previous_subscription_id' => $upgradeFromSubscriptionId, ':tenant_id' => $tenantId],
                )->queryOne();
                if (!is_array($previous) || !in_array($previous['subscription_status'] ?? '', ['ACTIVE', 'EXPIRED'], true)) {
                    $resArr['msgArr'][] = 'The previous subscription is no longer active or expired and could not be replaced.';
                    return $resArr;
                }
                if (($previous['subscription_status'] ?? '') === 'ACTIVE') {
                    $replaced = $db->createCommand("UPDATE TENANT_SUBSCRIPTIONS
                        SET subscription_status = 'EXPIRED', ends_on = CURRENT_TIMESTAMP,
                            updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                        WHERE id = :previous_subscription_id AND tenant_id = :tenant_id
                            AND subscription_status = 'ACTIVE' AND status = 'A'",
                        [':admin_id' => $adminId, ':previous_subscription_id' => $upgradeFromSubscriptionId,
                         ':tenant_id' => $tenantId])->execute();
                    if ($replaced !== 1) {
                        $resArr['msgArr'][] = 'The previous subscription changed while the replacement was being approved.';
                        return $resArr;
                    }
                }
            }
            $db->createCommand("UPDATE SUBSCRIPTION_PAYMENT_PROOFS
                SET review_status = 'APPROVED', review_notes = :reason, reviewed_by = :admin_id,
                    reviewed_on = CURRENT_TIMESTAMP, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE tenant_id = :tenant_id AND subscription_id = :subscription_id
                    AND review_status = 'PENDING' AND status = 'A'",
                [
                    ':reason' => $approvalReason,
                    ':admin_id' => $adminId,
                    ':tenant_id' => $tenantId,
                    ':subscription_id' => $subscriptionId,
                ])->execute();
            $db->createCommand("INSERT INTO TENANT_SUBSCRIPTION_REVIEW_HISTORY
                (tenant_id, subscription_id, payment_proof_id, decision, review_reason,
                 reviewer_user_id, reviewed_on, status, created_by, updated_by)
                SELECT :tenant_id, :subscription_id, proof.id, 'APPROVED', :reason,
                    :admin_id, CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id
                FROM SUBSCRIPTION_PAYMENT_PROOFS proof
                WHERE proof.tenant_id = :proof_tenant_id AND proof.subscription_id = :proof_subscription_id
                    AND proof.review_status = 'APPROVED' AND proof.status = 'A'
                ORDER BY proof.reviewed_on DESC, proof.id DESC LIMIT 1",
                [
                    ':tenant_id' => $tenantId,
                    ':subscription_id' => $subscriptionId,
                    ':reason' => $approvalReason,
                    ':admin_id' => $adminId,
                    ':proof_tenant_id' => $tenantId,
                    ':proof_subscription_id' => $subscriptionId,
                ])->execute();
            $reviewHistoryId = (int) $db->getLastInsertId();
            $db->createCommand("UPDATE BUSINESS_PROFILES
                SET approval_status = 'APPROVED', approved_by = :admin_id,
                    approved_on = CURRENT_TIMESTAMP, rejection_reason = NULL,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE tenant_id = :tenant_id AND status = 'A'",
                [':admin_id' => $adminId, ':tenant_id' => $tenantId])->execute();
            $businessExists = $db->createCommand("SELECT id, created_by FROM BUSINESS_PROFILES
                WHERE tenant_id = :tenant_id AND status = 'A' LIMIT 1",
                [':tenant_id' => $tenantId])->queryOne();
            if (!is_array($businessExists)) {
                $resArr['msgArr'][] = 'The subscription cannot be approved because its business profile was not found.';
                return $resArr;
            }
            $db->createCommand("UPDATE TENANTS SET tenant_status = 'ACTIVE',
                updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :tenant_id AND status = 'A'",
                [':admin_id' => $adminId, ':tenant_id' => $tenantId])->execute();

            // Provision or activate original applicant tenant ownership and active membership
            if (!empty($businessExists['created_by'])) {
                $applicantUserId = (int) $businessExists['created_by'];
                $membershipExists = $db->createCommand(
                    "SELECT id FROM TENANT_MEMBERSHIPS WHERE tenant_id = :tenant_id AND user_id = :user_id AND status = 'A' LIMIT 1",
                    [':tenant_id' => $tenantId, ':user_id' => $applicantUserId]
                )->queryOne();
                if (!is_array($membershipExists)) {
                    $db->createCommand(
                        "INSERT INTO TENANT_MEMBERSHIPS (tenant_id, user_id, membership_status, joined_on, status, created_by, updated_by)
                         VALUES (:tenant_id, :user_id, 'ACTIVE', CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id)",
                        [':tenant_id' => $tenantId, ':user_id' => $applicantUserId, ':admin_id' => $adminId]
                    )->execute();
                } else {
                    $db->createCommand(
                        "UPDATE TENANT_MEMBERSHIPS SET membership_status = 'ACTIVE', updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                         WHERE tenant_id = :tenant_id AND user_id = :user_id AND status = 'A'",
                        [':tenant_id' => $tenantId, ':user_id' => $applicantUserId, ':admin_id' => $adminId]
                    )->execute();
                }

                $roleRow = $db->createCommand(
                    "SELECT id FROM ROLES WHERE role_code = 'TENANT_OWNER' AND scope_type = 'TENANT' AND status = 'A' LIMIT 1"
                )->queryOne();
                if (is_array($roleRow) && !empty($roleRow['id'])) {
                    $roleId = (int) $roleRow['id'];
                    $assignmentExists = $db->createCommand(
                        "SELECT id FROM USER_ROLE_ASSIGNMENTS WHERE user_id = :user_id AND tenant_id = :tenant_id AND role_id = :role_id AND status = 'A' LIMIT 1",
                        [':user_id' => $applicantUserId, ':tenant_id' => $tenantId, ':role_id' => $roleId]
                    )->queryOne();
                    if (!is_array($assignmentExists)) {
                        $db->createCommand(
                            "INSERT INTO USER_ROLE_ASSIGNMENTS (user_id, role_id, tenant_id, assigned_by, assigned_on, status, created_by, updated_by)
                             VALUES (:user_id, :role_id, :tenant_id, :admin_id, CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id)",
                            [':user_id' => $applicantUserId, ':role_id' => $roleId, ':tenant_id' => $tenantId, ':admin_id' => $adminId]
                        )->execute();
                    }
                }
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'subscription_id' => $subscriptionId,
                'subscription_status' => 'ACTIVE',
                'replaced_subscription_id' => $upgradeFromSubscriptionId,
                'review_history_id' => $reviewHistoryId,
            ];
        } catch (Throwable $exception) {
            return $this->error('approveSubscription', $exception);
        }
        return $resArr;
    }

    public function rejectSubscription(ConnectionInterface $db, int $subscriptionId, int $tenantId, int $adminId, string $reason): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE TENANT_SUBSCRIPTIONS
                SET subscription_status = 'REJECTED', rejection_reason = :reason,
                    approved_by = NULL, approved_on = NULL, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND tenant_id = :tenant_id
                    AND subscription_status = 'PENDING' AND status = 'A'",
                [':reason' => $reason, ':admin_id' => $adminId, ':id' => $subscriptionId, ':tenant_id' => $tenantId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Subscription state changed or is not pending.';
                return $resArr;
            }
            $db->createCommand("UPDATE SUBSCRIPTION_PAYMENT_PROOFS
                SET review_status = 'REJECTED', review_notes = :reason, reviewed_by = :admin_id,
                    reviewed_on = CURRENT_TIMESTAMP, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE tenant_id = :tenant_id AND subscription_id = :subscription_id
                    AND review_status = 'PENDING' AND status = 'A'",
                [':reason' => $reason, ':admin_id' => $adminId, ':tenant_id' => $tenantId,
                 ':subscription_id' => $subscriptionId])->execute();
            $db->createCommand("INSERT INTO TENANT_SUBSCRIPTION_REVIEW_HISTORY
                (tenant_id, subscription_id, payment_proof_id, decision, review_reason,
                 reviewer_user_id, reviewed_on, status, created_by, updated_by)
                SELECT :tenant_id, :subscription_id, proof.id, 'REJECTED', :reason,
                    :admin_id, CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id
                FROM SUBSCRIPTION_PAYMENT_PROOFS proof
                WHERE proof.tenant_id = :proof_tenant_id AND proof.subscription_id = :proof_subscription_id
                    AND proof.review_status = 'REJECTED' AND proof.status = 'A'
                ORDER BY proof.reviewed_on DESC, proof.id DESC LIMIT 1",
                [':tenant_id' => $tenantId, ':subscription_id' => $subscriptionId, ':reason' => $reason,
                 ':admin_id' => $adminId, ':proof_tenant_id' => $tenantId,
                 ':proof_subscription_id' => $subscriptionId])->execute();
            $reviewHistoryId = (int) $db->getLastInsertId();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'subscription_id' => $subscriptionId,
                'subscription_status' => 'REJECTED',
                'review_history_id' => $reviewHistoryId,
            ];
        } catch (Throwable $exception) {
            return $this->error('rejectSubscription', $exception);
        }
        return $resArr;
    }

    public function getActivePaymentQrConfig(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT id, config_version, payee_name, upi_id, qr_file_path,
            payment_instructions, effective_from, effective_until
            FROM PLATFORM_PAYMENT_QR_CONFIG
            WHERE config_status = 'ACTIVE' AND status = 'A'
                AND effective_from <= CURRENT_TIMESTAMP
                AND (effective_until IS NULL OR effective_until > CURRENT_TIMESTAMP)
            ORDER BY config_version DESC LIMIT 1", [], 'getActivePaymentQrConfig');
    }

    public function insertPaymentQrConfig(
        ConnectionInterface $db,
        string $payeeName,
        string $upiId,
        string $qrFilePath,
        ?string $instructions,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $versionRow = $db->createCommand("SELECT COALESCE(MAX(config_version), 0) + 1 AS next_version
                FROM PLATFORM_PAYMENT_QR_CONFIG")->queryOne();
            $version = (int) ($versionRow['next_version'] ?? 1);
            $db->createCommand("UPDATE PLATFORM_PAYMENT_QR_CONFIG
                SET config_status = 'INACTIVE', effective_until = CURRENT_TIMESTAMP,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE config_status = 'ACTIVE' AND status = 'A'",
                [':admin_id' => $adminId])->execute();
            $db->createCommand("INSERT INTO PLATFORM_PAYMENT_QR_CONFIG
                (config_version, payee_name, upi_id, qr_file_path, payment_instructions,
                 config_status, effective_from, status, created_by, updated_by)
                VALUES (:version, :payee, :upi, :path, :instructions,
                 'ACTIVE', CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id)",
                [':version' => $version, ':payee' => $payeeName, ':upi' => $upiId,
                 ':path' => $qrFilePath, ':instructions' => $instructions,
                 ':admin_id' => $adminId])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId(), 'config_version' => $version];
        } catch (Throwable $exception) {
            return $this->error('insertPaymentQrConfig', $exception);
        }
        return $resArr;
    }

    public function getActiveSubscriptions(ConnectionInterface $db, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT ts.id AS subscription_id, ts.tenant_id, t.tenant_name,
            p.plan_name, ts.subscription_status, ts.starts_on, ts.ends_on, ts.renewal_due_on, ts.amount, ts.currency, ts.bcn
            FROM TENANT_SUBSCRIPTIONS ts
            INNER JOIN TENANTS t ON t.id = ts.tenant_id AND t.status = 'A'
            INNER JOIN PLANS p ON p.id = ts.plan_id AND p.status = 'A'
            WHERE ts.subscription_status = 'ACTIVE' AND ts.status = 'A'
                AND (ts.starts_on IS NULL OR ts.starts_on <= CURRENT_TIMESTAMP)
                AND (ts.ends_on IS NULL OR ts.ends_on >= CURRENT_TIMESTAMP)
            ORDER BY ts.starts_on DESC, ts.id DESC LIMIT :limit OFFSET :offset",
            [':limit' => $limit, ':offset' => $offset], 'getActiveSubscriptions');
    }

    public function countActiveSubscriptions(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT COUNT(*) AS total FROM TENANT_SUBSCRIPTIONS
            WHERE subscription_status = 'ACTIVE' AND status = 'A'
                AND (starts_on IS NULL OR starts_on <= CURRENT_TIMESTAMP)
                AND (ends_on IS NULL OR ends_on >= CURRENT_TIMESTAMP)",
            [], 'countActiveSubscriptions');
    }

    public function getAllPlans(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT p.id, p.plan_code, p.plan_name, p.description,
            p.billing_cycle, p.price, p.currency, p.plan_status, p.status, p.created_on, p.updated_on,
            GROUP_CONCAT(CONCAT(pe.entitlement_code, '=', pe.entitlement_value) ORDER BY pe.entitlement_code SEPARATOR ';') AS entitlements
            FROM PLANS p
            LEFT JOIN PLAN_ENTITLEMENTS pe ON pe.plan_id = p.id AND pe.status = 'A'
            WHERE p.status = 'A'
            GROUP BY p.id, p.plan_code, p.plan_name, p.description, p.billing_cycle, p.price, p.currency, p.plan_status, p.status, p.created_on, p.updated_on
            ORDER BY p.price ASC, p.id ASC", [], 'getAllPlans');
    }

    public function createPlan(
        ConnectionInterface $db,
        string $planCode,
        string $planName,
        ?string $description,
        string $billingCycle,
        float $price,
        string $currency,
        string $planStatus,
        array $entitlements,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $existing = $db->createCommand("SELECT id FROM PLANS WHERE plan_code = :code LIMIT 1", [':code' => $planCode])->queryOne();
            if (is_array($existing)) {
                $resArr['msgArr'][] = 'A plan with this plan_code already exists.';
                return $resArr;
            }
            $db->createCommand("INSERT INTO PLANS
                (plan_code, plan_name, description, billing_cycle, price, currency, plan_status, status, created_by, updated_by)
                VALUES (:plan_code, :plan_name, :description, :billing_cycle, :price, :currency, :plan_status, 'A', :admin_id, :admin_id)",
                [
                    ':plan_code' => $planCode,
                    ':plan_name' => $planName,
                    ':description' => $description,
                    ':billing_cycle' => $billingCycle,
                    ':price' => $price,
                    ':currency' => $currency,
                    ':plan_status' => $planStatus,
                    ':admin_id' => $adminId,
                ]
            )->execute();
            $planId = (int) $db->getLastInsertId();

            foreach ($entitlements as $code => $val) {
                $codeStr = trim((string) $code);
                $valStr = trim((string) $val);
                if ($codeStr === '') continue;
                $valueType = in_array(strtolower($valStr), ['true', 'false', '1', '0'], true) ? 'BOOLEAN' : 'STRING';
                $db->createCommand("INSERT INTO PLAN_ENTITLEMENTS
                    (plan_id, entitlement_code, entitlement_value, value_type, status, created_by, updated_by)
                    VALUES (:plan_id, :code, :val, :type, 'A', :admin_id, :admin_id)",
                    [
                        ':plan_id' => $planId,
                        ':code' => $codeStr,
                        ':val' => $valStr,
                        ':type' => $valueType,
                        ':admin_id' => $adminId,
                    ]
                )->execute();
            }

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $planId, 'plan_code' => $planCode];
        } catch (Throwable $exception) {
            return $this->error('createPlan', $exception);
        }
        return $resArr;
    }

    public function updatePlan(
        ConnectionInterface $db,
        int $planId,
        string $planName,
        ?string $description,
        float $price,
        string $planStatus,
        int $adminId,
        array $entitlements = [],
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE PLANS
                SET plan_name = :plan_name, description = :description, price = :price, plan_status = :plan_status,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND status = 'A'",
                [
                    ':id' => $planId,
                    ':plan_name' => $planName,
                    ':description' => $description,
                    ':price' => $price,
                    ':plan_status' => $planStatus,
                    ':admin_id' => $adminId,
                ])->execute();
            if ($affected < 1) {
                $exists = $this->one($db, "SELECT id FROM PLANS WHERE id = :id AND status = 'A'", [':id' => $planId], 'checkPlan');
                if ($exists['status'] !== 'SUCCESS' || $exists['data'] === []) {
                    $resArr['msgArr'][] = 'Subscription plan not found.';
                    return $resArr;
                }
            }
            if (!empty($entitlements)) {
                foreach ($entitlements as $code => $val) {
                    $codeStr = trim((string) $code);
                    $valStr = trim((string) $val);
                    if ($codeStr === '') continue;
                    $valueType = in_array(strtolower($valStr), ['true', 'false', '1', '0'], true) ? 'BOOLEAN' : 'STRING';
                    $existingEnt = $db->createCommand("SELECT id FROM PLAN_ENTITLEMENTS WHERE plan_id = :plan_id AND entitlement_code = :code LIMIT 1",
                        [':plan_id' => $planId, ':code' => $codeStr])->queryOne();
                    if (is_array($existingEnt)) {
                        $db->createCommand("UPDATE PLAN_ENTITLEMENTS
                            SET entitlement_value = :val, value_type = :type, status = 'A', updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                            WHERE id = :id",
                            [':val' => $valStr, ':type' => $valueType, ':admin_id' => $adminId, ':id' => (int) $existingEnt['id']])->execute();
                    } else {
                        $db->createCommand("INSERT INTO PLAN_ENTITLEMENTS
                            (plan_id, entitlement_code, entitlement_value, value_type, status, created_by, updated_by)
                            VALUES (:plan_id, :code, :val, :type, 'A', :admin_id, :admin_id)",
                            [':plan_id' => $planId, ':code' => $codeStr, ':val' => $valStr, ':type' => $valueType, ':admin_id' => $adminId])->execute();
                    }
                }
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $planId];
        } catch (Throwable $exception) {
            return $this->error('updatePlan', $exception);
        }
        return $resArr;
    }

    public function countModerationQueue(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT COUNT(*) AS total FROM CONTENT_REPORTS
            WHERE report_status = 'OPEN' AND status = 'A'", [], 'countModerationQueue');
    }

    public function countModerationHistory(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT COUNT(*) AS total FROM MODERATION_LOGS WHERE status = 'A'",
            [], 'countModerationHistory');
    }

    public function getCategories(ConnectionInterface $db, string $search, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [':limit' => $limit, ':offset' => $offset];
        $searchSql = '';
        if ($search !== '') {
            $searchSql = ' AND (category_name LIKE :name OR category_code LIKE :code)';
            $params[':name'] = '%' . $search . '%';
            $params[':code'] = '%' . $search . '%';
        }
        return $this->many($db, "SELECT id, parent_category_id, category_code, category_name,
            category_type, description, display_order, category_status
            FROM CATEGORIES WHERE status = 'A' " . $searchSql . "
            ORDER BY display_order ASC, category_name ASC LIMIT :limit OFFSET :offset",
            $params, 'getCategories');
    }

    public function countCategories(ConnectionInterface $db, string $search): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [];
        $searchSql = '';
        if ($search !== '') {
            $searchSql = ' AND (category_name LIKE :name OR category_code LIKE :code)';
            $params = [':name' => '%' . $search . '%', ':code' => '%' . $search . '%'];
        }
        return $this->one($db, "SELECT COUNT(*) AS total FROM CATEGORIES WHERE status = 'A' " . $searchSql, $params, 'countCategories');
    }

    public function isCategoryCodeAvailable(ConnectionInterface $db, string $code, int $excludeId = 0): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT id FROM CATEGORIES
            WHERE category_code = :code AND id <> :exclude_id AND status = 'A' LIMIT 1",
            [':code' => $code, ':exclude_id' => $excludeId], 'isCategoryCodeAvailable');
    }

    public function insertCategory(ConnectionInterface $db, ?int $parentId, string $code, string $name, string $type, string $description, int $displayOrder, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO CATEGORIES
                (parent_category_id, category_code, category_name, category_type, description,
                 display_order, category_status, status, created_by, updated_by)
                VALUES (:parent_id, :code, :name, :type, :description,
                 :display_order, 'ACTIVE', 'A', :admin_id, :admin_id)",
                [':parent_id' => $parentId, ':code' => $code, ':name' => $name, ':type' => $type,
                 ':description' => $description, ':display_order' => $displayOrder, ':admin_id' => $adminId])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertCategory', $exception);
        }
        return $resArr;
    }

    public function updateCategory(ConnectionInterface $db, int $categoryId, ?int $parentId, string $code, string $name, string $type, string $description, int $displayOrder, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE CATEGORIES
                SET parent_category_id = :parent_id, category_code = :code, category_name = :name,
                    category_type = :type, description = :description, display_order = :display_order,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND status = 'A'",
                [':parent_id' => $parentId, ':code' => $code, ':name' => $name, ':type' => $type,
                 ':description' => $description, ':display_order' => $displayOrder,
                 ':admin_id' => $adminId, ':id' => $categoryId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Category was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $categoryId];
        } catch (Throwable $exception) {
            return $this->error('updateCategory', $exception);
        }
        return $resArr;
    }

    public function hasCategoryDependencies(ConnectionInterface $db, int $categoryId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT id FROM BUSINESS_PROFILES
            WHERE primary_category_id = :business_category AND status = 'A'
            UNION ALL
            SELECT id FROM PRODUCTS WHERE global_category_id = :product_category AND status = 'A'
            UNION ALL
            SELECT id FROM CATEGORIES WHERE parent_category_id = :child_category AND status = 'A'
            LIMIT 1",
            [':business_category' => $categoryId, ':product_category' => $categoryId, ':child_category' => $categoryId], 'hasCategoryDependencies');
    }

    public function softDeleteCategory(ConnectionInterface $db, int $categoryId, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE CATEGORIES SET status = 'Z', category_status = 'INACTIVE',
                updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND status = 'A'",
                [':admin_id' => $adminId, ':id' => $categoryId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Category was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $categoryId];
        } catch (Throwable $exception) {
            return $this->error('softDeleteCategory', $exception);
        }
        return $resArr;
    }

    public function getCategoryStatistics(ConnectionInterface $db, int $categoryId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT
            (SELECT COUNT(*) FROM BUSINESS_PROFILES WHERE primary_category_id = :business_category AND status = 'A') AS business_count,
            (SELECT COUNT(*) FROM PRODUCTS WHERE global_category_id = :product_category AND status = 'A') AS product_count",
            [':business_category' => $categoryId, ':product_category' => $categoryId], 'getCategoryStatistics');
    }

    public function getAnalyticsSummary(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT
            (SELECT COUNT(*) FROM USERS WHERE status = 'A') AS total_users,
            (SELECT COUNT(*) FROM BUSINESS_PROFILES WHERE status = 'A') AS total_businesses,
            (SELECT COUNT(*) FROM BUSINESS_PROFILES WHERE approval_status = 'PENDING' AND status = 'A') AS pending_businesses,
            (SELECT COUNT(*) FROM TENANT_SUBSCRIPTIONS WHERE subscription_status = 'ACTIVE' AND status = 'A') AS active_subscriptions,
            (SELECT COUNT(*) FROM ORDERS WHERE status = 'A') AS total_orders,
            (SELECT COUNT(*) FROM CUSTOMER_ENQUIRIES WHERE status = 'A') AS total_enquiries,
            (SELECT COUNT(*) FROM PROMOTIONAL_POSTS WHERE status = 'A') AS total_promotions",
            [], 'getAnalyticsSummary');
    }

    public function getAnalyticsTrends(ConnectionInterface $db, string $startDate, string $endDate): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $params = [':start_users' => $startDate, ':end_users' => $endDate,
            ':start_business' => $startDate, ':end_business' => $endDate,
            ':start_orders' => $startDate, ':end_orders' => $endDate,
            ':start_enquiries' => $startDate, ':end_enquiries' => $endDate];
        return $this->many($db, "SELECT DATE(created_on) AS event_date, 'USERS' AS metric, COUNT(*) AS value
                FROM USERS WHERE created_on >= :start_users AND created_on < DATE_ADD(:end_users, INTERVAL 1 DAY) AND status = 'A'
                GROUP BY DATE(created_on)
            UNION ALL
            SELECT DATE(created_on), 'BUSINESSES', COUNT(*)
                FROM BUSINESS_PROFILES WHERE created_on >= :start_business AND created_on < DATE_ADD(:end_business, INTERVAL 1 DAY) AND status = 'A'
                GROUP BY DATE(created_on)
            UNION ALL
            SELECT DATE(ordered_on), 'ORDERS', COUNT(*)
                FROM ORDERS WHERE ordered_on >= :start_orders AND ordered_on < DATE_ADD(:end_orders, INTERVAL 1 DAY) AND status = 'A'
                GROUP BY DATE(ordered_on)
            UNION ALL
            SELECT DATE(created_on), 'ENQUIRIES', COUNT(*)
                FROM CUSTOMER_ENQUIRIES WHERE created_on >= :start_enquiries AND created_on < DATE_ADD(:end_enquiries, INTERVAL 1 DAY) AND status = 'A'
                GROUP BY DATE(created_on)
            ORDER BY event_date ASC, metric ASC", $params, 'getAnalyticsTrends');
    }

    public function getPlatformAnalyticsDashboard(
        ConnectionInterface $db,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $prevFrom,
        ?string $prevTo,
        array $perms,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dateClause = static function (string $col, ?string $from, ?string $to, array &$params): string {
                $parts = [];
                if ($from !== null) {
                    $parts[] = "{$col} >= :date_from";
                    $params[':date_from'] = $from . ' 00:00:00';
                }
                if ($to !== null) {
                    $parts[] = "{$col} <= :date_to";
                    $params[':date_to'] = $to . ' 23:59:59';
                }
                return $parts ? (' AND ' . implode(' AND ', $parts)) : '';
            };

            $sections = [
                'users' => null,
                'businesses' => null,
                'subscriptions' => null,
                'commerce' => null,
                'moderation' => null,
            ];

            if (!empty($perms['users'])) {
                $p = [];
                $w = $dateClause('created_on', $dateFrom, $dateTo, $p);
                $totalUsers = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM USERS WHERE status = 'A'")->queryOne() ?: [])['cnt'] ?? 0);
                $newUsers = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM USERS WHERE status = 'A' {$w}", $p)->queryOne() ?: [])['cnt'] ?? 0);
                $prevNew = null;
                if ($prevFrom !== null && $prevTo !== null) {
                    $pp = [];
                    $pw = $dateClause('created_on', $prevFrom, $prevTo, $pp);
                    $prevNew = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM USERS WHERE status = 'A' {$pw}", $pp)->queryOne() ?: [])['cnt'] ?? 0);
                }
                $statusRows = $db->createCommand(
                    "SELECT account_status AS status, COUNT(*) AS count FROM USERS WHERE status = 'A' GROUP BY account_status ORDER BY count DESC",
                )->queryAll();
                $sections['users'] = [
                    'summary' => [
                        'total_users' => $totalUsers,
                        'new_users' => $newUsers,
                        'previous_new_users' => $prevNew,
                    ],
                    'by_status' => array_map(static fn (array $r): array => [
                        'status' => (string) $r['status'],
                        'count' => (int) $r['count'],
                    ], $statusRows),
                ];
            }

            if (!empty($perms['businesses'])) {
                $p = [];
                $w = $dateClause('created_on', $dateFrom, $dateTo, $p);
                $bizSummary = $db->createCommand(
                    "SELECT COUNT(*) AS total_businesses,
                            SUM(CASE WHEN approval_status = 'APPROVED' THEN 1 ELSE 0 END) AS approved_businesses,
                            SUM(CASE WHEN approval_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_businesses,
                            SUM(CASE WHEN approval_status = 'REJECTED' THEN 1 ELSE 0 END) AS rejected_businesses
                     FROM BUSINESS_PROFILES WHERE status = 'A'",
                )->queryOne() ?: [];
                $newBiz = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM BUSINESS_PROFILES WHERE status = 'A' {$w}", $p)->queryOne() ?: [])['cnt'] ?? 0);
                $prevNewBiz = null;
                if ($prevFrom !== null && $prevTo !== null) {
                    $pp = [];
                    $pw = $dateClause('created_on', $prevFrom, $prevTo, $pp);
                    $prevNewBiz = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM BUSINESS_PROFILES WHERE status = 'A' {$pw}", $pp)->queryOne() ?: [])['cnt'] ?? 0);
                }

                $topBusinesses = $db->createCommand(
                    "SELECT bp.id, bp.business_name, bp.business_slug, bp.approval_status,
                            COALESCE(c.category_name, 'General') AS category_name,
                            (SELECT COUNT(*) FROM ORDERS o WHERE o.tenant_id = bp.tenant_id AND o.status = 'A' AND o.order_status NOT IN ('DRAFT', 'CANCELLED')) AS orders_count,
                            (SELECT COALESCE(SUM(o.grand_total), 0) FROM ORDERS o WHERE o.tenant_id = bp.tenant_id AND o.status = 'A' AND o.order_status NOT IN ('DRAFT', 'CANCELLED')) AS gmv
                     FROM BUSINESS_PROFILES bp
                     LEFT JOIN CATEGORIES c ON c.id = bp.primary_category_id
                     WHERE bp.status = 'A'
                     ORDER BY gmv DESC, orders_count DESC, bp.id DESC
                     LIMIT 10",
                )->queryAll();

                $byCategory = $db->createCommand(
                    "SELECT COALESCE(c.category_name, 'Uncategorised') AS category_name, COUNT(bp.id) AS count
                     FROM BUSINESS_PROFILES bp
                     LEFT JOIN CATEGORIES c ON c.id = bp.primary_category_id
                     WHERE bp.status = 'A'
                     GROUP BY category_name
                     ORDER BY count DESC
                     LIMIT 8",
                )->queryAll();

                $sections['businesses'] = [
                    'summary' => [
                        'total_businesses' => (int) ($bizSummary['total_businesses'] ?? 0),
                        'approved_businesses' => (int) ($bizSummary['approved_businesses'] ?? 0),
                        'pending_businesses' => (int) ($bizSummary['pending_businesses'] ?? 0),
                        'rejected_businesses' => (int) ($bizSummary['rejected_businesses'] ?? 0),
                        'new_businesses' => $newBiz,
                        'previous_new_businesses' => $prevNewBiz,
                    ],
                    'by_category' => array_map(static fn (array $r): array => [
                        'category_name' => (string) $r['category_name'],
                        'count' => (int) $r['count'],
                    ], $byCategory),
                    'top_businesses' => array_map(static fn (array $r): array => [
                        'id' => (int) $r['id'],
                        'business_name' => (string) $r['business_name'],
                        'business_slug' => (string) $r['business_slug'],
                        'approval_status' => (string) $r['approval_status'],
                        'category_name' => (string) $r['category_name'],
                        'orders_count' => (int) $r['orders_count'],
                        'gmv' => round((float) $r['gmv'], 2),
                    ], $topBusinesses),
                ];
            }

            if (!empty($perms['subscriptions'])) {
                $subSummary = $db->createCommand(
                    "SELECT COUNT(*) AS total_subscriptions,
                            SUM(CASE WHEN subscription_status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_subscriptions,
                            SUM(CASE WHEN subscription_status = 'PENDING_REVIEW' THEN 1 ELSE 0 END) AS pending_subscriptions
                     FROM TENANT_SUBSCRIPTIONS WHERE status = 'A'",
                )->queryOne() ?: [];
                $byPlan = $db->createCommand(
                    "SELECT pl.plan_name, COUNT(ts.id) AS count
                     FROM TENANT_SUBSCRIPTIONS ts
                     INNER JOIN PLANS pl ON pl.id = ts.plan_id
                     WHERE ts.status = 'A' AND ts.subscription_status = 'ACTIVE'
                     GROUP BY pl.id, pl.plan_name
                     ORDER BY count DESC",
                )->queryAll();
                $p = [];
                $w = $dateClause('created_on', $dateFrom, $dateTo, $p);
                $proofRow = $db->createCommand(
                    "SELECT SUM(CASE WHEN review_status = 'APPROVED' THEN 1 ELSE 0 END) AS approved_proofs,
                            SUM(CASE WHEN review_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_proofs
                     FROM SUBSCRIPTION_PAYMENT_PROOFS WHERE status = 'A' {$w}",
                    $p,
                )->queryOne() ?: [];

                $sections['subscriptions'] = [
                    'summary' => [
                        'total_subscriptions' => (int) ($subSummary['total_subscriptions'] ?? 0),
                        'active_subscriptions' => (int) ($subSummary['active_subscriptions'] ?? 0),
                        'pending_subscriptions' => (int) ($subSummary['pending_subscriptions'] ?? 0),
                        'approved_proofs' => (int) ($proofRow['approved_proofs'] ?? 0),
                        'pending_proofs' => (int) ($proofRow['pending_proofs'] ?? 0),
                    ],
                    'by_plan' => array_map(static fn (array $r): array => [
                        'plan_name' => (string) $r['plan_name'],
                        'count' => (int) $r['count'],
                    ], $byPlan),
                ];
            }

            if (!empty($perms['commerce'])) {
                $p = [];
                $w = $dateClause('ordered_on', $dateFrom, $dateTo, $p);
                $ordSummary = $db->createCommand(
                    "SELECT COUNT(*) AS total_orders,
                            COALESCE(SUM(grand_total), 0) AS total_gmv,
                            COALESCE(AVG(grand_total), 0) AS avg_order_value
                     FROM ORDERS WHERE status = 'A' AND order_status NOT IN ('DRAFT', 'CANCELLED') {$w}",
                    $p,
                )->queryOne() ?: [];
                $prevGmv = null;
                if ($prevFrom !== null && $prevTo !== null) {
                    $pp = [];
                    $pw = $dateClause('ordered_on', $prevFrom, $prevTo, $pp);
                    $prevRow = $db->createCommand(
                        "SELECT COALESCE(SUM(grand_total), 0) AS total_gmv
                         FROM ORDERS WHERE status = 'A' AND order_status NOT IN ('DRAFT', 'CANCELLED') {$pw}",
                        $pp,
                    )->queryOne() ?: [];
                    $prevGmv = round((float) ($prevRow['total_gmv'] ?? 0), 2);
                }

                $lifecycleRows = $db->createCommand(
                    "SELECT order_status, COUNT(*) AS count FROM ORDERS WHERE status = 'A' {$w} GROUP BY order_status",
                    $p,
                )->queryAll();
                $counts = ['DRAFT' => 0, 'PENDING' => 0, 'CONFIRMED' => 0, 'PROCESSING' => 0, 'COMPLETED' => 0, 'CANCELLED' => 0];
                $allOrders = 0;
                foreach ($lifecycleRows as $lr) {
                    $st = strtoupper((string) $lr['order_status']);
                    $cnt = (int) $lr['count'];
                    $counts[$st] = ($counts[$st] ?? 0) + $cnt;
                    $allOrders += $cnt;
                }
                $stages = [];
                foreach ($counts as $st => $cnt) {
                    $stages[] = [
                        'stage' => $st,
                        'count' => $cnt,
                        'percent' => $allOrders > 0 ? round(($cnt / $allOrders) * 100, 1) : 0.0,
                    ];
                }

                $ep = [];
                $ew = $dateClause('created_on', $dateFrom, $dateTo, $ep);
                $totalEnq = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM CUSTOMER_ENQUIRIES WHERE status = 'A' {$ew}", $ep)->queryOne() ?: [])['cnt'] ?? 0);
                $totalPromos = (int) (($db->createCommand("SELECT COUNT(*) AS cnt FROM PROMOTIONAL_POSTS WHERE status = 'A'")->queryOne() ?: [])['cnt'] ?? 0);

                $sections['commerce'] = [
                    'summary' => [
                        'total_orders' => (int) ($ordSummary['total_orders'] ?? 0),
                        'total_gmv' => round((float) ($ordSummary['total_gmv'] ?? 0), 2),
                        'avg_order_value' => round((float) ($ordSummary['avg_order_value'] ?? 0), 2),
                        'previous_gmv' => $prevGmv,
                        'total_enquiries' => $totalEnq,
                        'total_promotions' => $totalPromos,
                    ],
                    'order_lifecycle' => [
                        'total' => $allOrders,
                        'stages' => $stages,
                    ],
                ];
            }

            if (!empty($perms['moderation'])) {
                $modRows = $db->createCommand(
                    "SELECT report_status, COUNT(*) AS count FROM CONTENT_REPORTS WHERE status = 'A' GROUP BY report_status",
                )->queryAll();
                $open = 0;
                $resolved = 0;
                foreach ($modRows as $mr) {
                    $st = strtoupper((string) $mr['report_status']);
                    if ($st === 'OPEN') $open += (int) $mr['count'];
                    else $resolved += (int) $mr['count'];
                }
                $sections['moderation'] = [
                    'summary' => [
                        'open_reports' => $open,
                        'resolved_reports' => $resolved,
                        'total_reports' => $open + $resolved,
                    ],
                ];
            }

            $trendStart = $dateFrom ?? date('Y-m-d', strtotime('-29 days'));
            $trendEnd = $dateTo ?? date('Y-m-d');
            $trendsRes = $this->getAnalyticsTrends($db, $trendStart, $trendEnd);
            $trends = $trendsRes['status'] === 'SUCCESS' ? $trendsRes['data'] : [];

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [
                'sections' => $sections,
                'trends' => $trends,
            ];
            return $resArr;
        } catch (Throwable $e) {
            return $this->error('getPlatformAnalyticsDashboard', $e);
        }
    }

    public function getModerationQueue(ConnectionInterface $db, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT cr.id AS report_id, cr.tenant_id, cr.reporter_user_id,
            cr.content_type, cr.content_id, cr.report_reason, cr.report_details, cr.report_status, cr.created_on,
            u.full_name AS reporter_name
            FROM CONTENT_REPORTS cr
            INNER JOIN USERS u ON u.id = cr.reporter_user_id AND u.status = 'A'
            WHERE cr.report_status = 'OPEN' AND cr.status = 'A'
            ORDER BY cr.created_on ASC, cr.id ASC LIMIT :limit OFFSET :offset",
            [':limit' => $limit, ':offset' => $offset], 'getModerationQueue');
    }

    public function getModerationReport(ConnectionInterface $db, int $reportId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT * FROM CONTENT_REPORTS
            WHERE id = :id AND status = 'A' LIMIT 1", [':id' => $reportId], 'getModerationReport');
    }

    public function updateReportedContent(ConnectionInterface $db, string $contentType, int $contentId, int $adminId, string $actionType): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $sql = match ($actionType) {
            'UNPUBLISH_POST' => "UPDATE PROMOTIONAL_POSTS SET publication_status = 'DRAFT', updated_by = :admin_id,
                updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'",
            'UNPUBLISH_PRODUCT' => "UPDATE PRODUCTS SET publication_status = 'DRAFT', product_status = 'INACTIVE',
                updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP WHERE id = :id AND status = 'A'",
            default => null,
        };
        if ($sql === null) {
            $resArr['msgArr'][] = 'Unsupported content moderation action.';
            return $resArr;
        }
        try {
            $affected = $db->createCommand($sql, [':admin_id' => $adminId, ':id' => $contentId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Reported content was not found or already inactive.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['content_type' => $contentType, 'content_id' => $contentId];
        } catch (Throwable $exception) {
            return $this->error('updateReportedContent', $exception);
        }
        return $resArr;
    }

    public function updateReportStatus(ConnectionInterface $db, int $reportId, int $adminId, string $status): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand("UPDATE CONTENT_REPORTS
                SET report_status = :report_status, reviewed_by = :admin_id, reviewed_on = CURRENT_TIMESTAMP,
                    updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                WHERE id = :id AND report_status = 'OPEN' AND status = 'A'",
                [':report_status' => $status, ':admin_id' => $adminId, ':id' => $reportId])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Report is no longer open or was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['report_id' => $reportId, 'report_status' => $status];
        } catch (Throwable $exception) {
            return $this->error('updateReportStatus', $exception);
        }
        return $resArr;
    }

    public function insertModerationLog(ConnectionInterface $db, ?int $tenantId, int $adminId, string $targetType, int $targetId, string $actionType, string $reason): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO MODERATION_LOGS
                (tenant_id, moderator_user_id, target_type, target_id, action_type, action_reason,
                 action_on, status, created_by, updated_by)
                VALUES (:tenant_id, :admin_id, :target_type, :target_id, :action_type, :reason,
                 CURRENT_TIMESTAMP, 'A', :admin_id, :admin_id)",
                [':tenant_id' => $tenantId, ':admin_id' => $adminId, ':target_type' => $targetType,
                 ':target_id' => $targetId, ':action_type' => $actionType, ':reason' => $reason])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertModerationLog', $exception);
        }
        return $resArr;
    }

    public function getModerationHistory(ConnectionInterface $db, int $limit, int $offset): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->many($db, "SELECT ml.id, ml.tenant_id, ml.moderator_user_id,
            u.full_name AS moderator_name, ml.target_type, ml.target_id,
            ml.action_type, ml.action_reason, ml.action_on
            FROM MODERATION_LOGS ml
            INNER JOIN USERS u ON u.id = ml.moderator_user_id AND u.status = 'A'
            WHERE ml.status = 'A'
            ORDER BY ml.action_on DESC, ml.id DESC LIMIT :limit OFFSET :offset",
            [':limit' => $limit, ':offset' => $offset], 'getModerationHistory');
    }

    public function healthCheck(ConnectionInterface $db): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT 1 AS database_ok, CURRENT_TIMESTAMP AS checked_on", [], 'healthCheck');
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

    public function listPlatformContent(ConnectionInterface $db): array
    {
        return $this->many(
            $db,
            "SELECT id, content_key, title, draft_body, published_body, content_status, published_by, published_on, updated_by, updated_on
             FROM PLATFORM_CONTENT
             WHERE status = 'A'
             ORDER BY content_key ASC",
            [],
            'listPlatformContent',
        );
    }

    public function upsertPlatformContent(
        ConnectionInterface $db,
        string $contentKey,
        string $title,
        string $sanitizedBody,
        bool $publish,
        int $adminUserId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $existing = $db->createCommand(
                "SELECT id, published_body, published_by, published_on FROM PLATFORM_CONTENT WHERE content_key = :key AND status = 'A' LIMIT 1",
                [':key' => $contentKey],
            )->queryOne();

            if (is_array($existing) && !empty($existing['id'])) {
                $id = (int) $existing['id'];
                $publishedBody = $publish ? $sanitizedBody : ($existing['published_body'] ?? null);
                $contentStatus = $publish ? 'PUBLISHED' : ($publishedBody !== null ? 'PUBLISHED' : 'DRAFT');
                $db->createCommand(
                    "UPDATE PLATFORM_CONTENT
                     SET title = :title,
                         draft_body = :draft_body,
                         published_body = :published_body,
                         content_status = :content_status,
                         published_by = CASE WHEN :publish_flag = 1 THEN :published_by ELSE published_by END,
                         published_on = CASE WHEN :publish_flag2 = 1 THEN CURRENT_TIMESTAMP ELSE published_on END,
                         updated_by = :updated_by
                     WHERE id = :id",
                    [
                        ':title' => $title,
                        ':draft_body' => $sanitizedBody,
                        ':published_body' => $publishedBody,
                        ':content_status' => $contentStatus,
                        ':publish_flag' => $publish ? 1 : 0,
                        ':publish_flag2' => $publish ? 1 : 0,
                        ':published_by' => $adminUserId,
                        ':updated_by' => $adminUserId,
                        ':id' => $id,
                    ],
                )->execute();
            } else {
                $contentStatus = $publish ? 'PUBLISHED' : 'DRAFT';
                $db->createCommand(
                    "INSERT INTO PLATFORM_CONTENT
                     (content_key, title, draft_body, published_body, content_status, published_by, published_on, status, created_by, updated_by)
                     VALUES (:key, :title, :draft_body, :published_body, :content_status, :published_by, :published_on, 'A', :created_by, :updated_by)",
                    [
                        ':key' => $contentKey,
                        ':title' => $title,
                        ':draft_body' => $sanitizedBody,
                        ':published_body' => $publish ? $sanitizedBody : null,
                        ':content_status' => $contentStatus,
                        ':published_by' => $publish ? $adminUserId : null,
                        ':published_on' => $publish ? gmdate('Y-m-d H:i:s') : null,
                        ':created_by' => $adminUserId,
                        ':updated_by' => $adminUserId,
                    ],
                )->execute();
                $id = (int) $db->getLastInsertId();
            }

            $db->createCommand(
                "INSERT INTO AUDIT_LOGS (user_id, action_name, entity_type, entity_id, new_values, status, created_by, updated_by)
                 VALUES (:user_id, :action_name, 'PLATFORM_CONTENT', :entity_id, :new_values, 'A', :created_by, :updated_by)",
                [
                    ':user_id' => $adminUserId,
                    ':action_name' => $publish ? 'PLATFORM_CONTENT_PUBLISHED' : 'PLATFORM_CONTENT_DRAFT_SAVED',
                    ':entity_id' => $id,
                    ':new_values' => json_encode(['content_key' => $contentKey, 'title' => $title, 'published' => $publish], JSON_UNESCAPED_SLASHES),
                    ':created_by' => $adminUserId,
                    ':updated_by' => $adminUserId,
                ],
            )->execute();

            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id, 'content_key' => $contentKey, 'content_status' => $contentStatus];
        } catch (Throwable $exception) {
            return $this->error('upsertPlatformContent', $exception);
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
        $resArr = ['status' => 'EXCEPTION', 'msgArr' => [], 'data' => []];
        $this->logger->error('AdminDao::' . $operation . ' failed.', ['exception' => $exception]);
        $resArr['msgArr'][] = 'Administration data operation failed.';
        return $resArr;
    }
}
