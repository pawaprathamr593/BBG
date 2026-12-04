<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class EnquiryDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function getCustomerIdentity(ConnectionInterface $db, int $userId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        return $this->one($db, "SELECT id FROM CUSTOMER_IDENTITIES
            WHERE user_id = :user_id AND identity_status = 'ACTIVE' AND status = 'A'
            ORDER BY id DESC LIMIT 1", [':user_id' => $userId], 'getCustomerIdentity');
    }

    public function insertCustomerIdentity(ConnectionInterface $db, int $userId, string $fullName, ?string $email, ?string $mobile): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO CUSTOMER_IDENTITIES
                (user_id, full_name, email, mobile, identity_status, status, created_by, updated_by)
                VALUES (:user_id, :full_name, :email, :mobile, 'ACTIVE', 'A', :user_id, :user_id)",
                [':user_id' => $userId, ':full_name' => $fullName, ':email' => $email, ':mobile' => $mobile])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertCustomerIdentity', $exception);
        }
        return $resArr;
    }

    public function getEligibleTenant(ConnectionInterface $db, ?int $tenantId, ?string $businessSlug = null): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        if ($tenantId !== null) {
            return $this->one($db, "SELECT t.id FROM TENANTS t
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = t.id
                    AND bp.approval_status = 'APPROVED' AND bp.publication_status = 'PUBLISHED' AND bp.status = 'A'
                INNER JOIN STOREFRONT_SETTINGS ss ON ss.tenant_id = t.id
                    AND ss.storefront_status = 'ACTIVE' AND ss.whatsapp_enabled = 1 AND ss.status = 'A'
                WHERE t.id = :tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                LIMIT 1", [':tenant_id' => $tenantId], 'getEligibleTenant');
        }
        if ($businessSlug !== null && $businessSlug !== '') {
            return $this->one($db, "SELECT t.id FROM TENANTS t
                INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = t.id
                    AND bp.business_slug = :business_slug
                    AND bp.approval_status = 'APPROVED' AND bp.publication_status = 'PUBLISHED' AND bp.status = 'A'
                INNER JOIN STOREFRONT_SETTINGS ss ON ss.tenant_id = t.id
                    AND ss.storefront_status = 'ACTIVE' AND ss.whatsapp_enabled = 1 AND ss.status = 'A'
                WHERE t.tenant_status = 'ACTIVE' AND t.status = 'A'
                LIMIT 1", [':business_slug' => $businessSlug], 'getEligibleTenant');
        }
        $resArr['msgArr'][] = 'A valid tenant_id or business_slug is required.';
        return $resArr;
    }

    public function countRecentUserEnquiriesForTenant(ConnectionInterface $db, int $tenantId, int $userId, int $minutes = 60): array
    {
        return $this->one(
            $db,
            "SELECT COUNT(*) AS total
             FROM CUSTOMER_ENQUIRIES
             WHERE tenant_id = :tenant_id AND created_by = :user_id AND status = 'A'
               AND created_on >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL :minutes MINUTE)",
            [':tenant_id' => $tenantId, ':user_id' => $userId, ':minutes' => $minutes],
            'countRecentUserEnquiriesForTenant',
        );
    }

    public function countRecentIdentityEnquiriesForTenant(ConnectionInterface $db, int $tenantId, int $identityId, int $minutes = 60): array
    {
        return $this->one(
            $db,
            "SELECT COUNT(*) AS total
             FROM CUSTOMER_ENQUIRIES
             WHERE tenant_id = :tenant_id AND customer_identity_id = :identity_id AND status = 'A'
               AND created_on >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL :minutes MINUTE)",
            [':tenant_id' => $tenantId, ':identity_id' => $identityId, ':minutes' => $minutes],
            'countRecentIdentityEnquiriesForTenant',
        );
    }

    public function findRecentLeadEnquiry(
        ConnectionInterface $db,
        int $tenantId,
        int $tenantCustomerId,
        ?int $productId,
        string $subjectPrefix,
        int $minutes = 15,
    ): array {
        $productSql = $productId !== null ? 'product_id = :product_id' : 'product_id IS NULL';
        $params = [
            ':tenant_id' => $tenantId,
            ':tenant_customer_id' => $tenantCustomerId,
            ':prefix' => $subjectPrefix . '%',
            ':minutes' => $minutes,
        ];
        if ($productId !== null) {
            $params[':product_id'] = $productId;
        }
        return $this->one(
            $db,
            "SELECT id, enquiry_number
             FROM CUSTOMER_ENQUIRIES
             WHERE tenant_id = :tenant_id
               AND tenant_customer_id = :tenant_customer_id
               AND {$productSql}
               AND subject LIKE :prefix
               AND status = 'A'
               AND created_on >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL :minutes MINUTE)
             ORDER BY id DESC LIMIT 1",
            $params,
            'findRecentLeadEnquiry',
        );
    }

    public function insertEnquiry(
        ConnectionInterface $db,
        int $tenantId,
        ?int $identityId,
        string $number,
        string $subject,
        string $message,
        ?int $userId,
        ?int $productId = null,
        ?int $tenantCustomerId = null,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO CUSTOMER_ENQUIRIES
                (tenant_id, customer_identity_id, tenant_customer_id, product_id, enquiry_number, subject, message,
                 enquiry_status, status, created_by, updated_by)
                VALUES (:tenant_id, :identity_id, :tenant_customer_id, :product_id, :number, :subject, :message,
                 'PENDING', 'A', :created_by, :updated_by)",
                [
                    ':tenant_id' => $tenantId,
                    ':identity_id' => $identityId,
                    ':tenant_customer_id' => $tenantCustomerId,
                    ':product_id' => $productId,
                    ':number' => $number,
                    ':subject' => $subject,
                    ':message' => $message,
                    ':created_by' => $userId,
                    ':updated_by' => $userId,
                ])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertEnquiry', $exception);
        }
        return $resArr;
    }

    public function getPublishedProductForTenant(ConnectionInterface $db, int $tenantId, int $productId): array
    {
        return $this->one(
            $db,
            "SELECT id, product_name
             FROM PRODUCTS
             WHERE id = :product_id AND tenant_id = :tenant_id
               AND product_status = 'ACTIVE' AND publication_status = 'PUBLISHED' AND status = 'A'
             LIMIT 1",
            [':product_id' => $productId, ':tenant_id' => $tenantId],
            'getPublishedProductForTenant',
        );
    }

    public function insertMessage(ConnectionInterface $db, int $tenantId, int $enquiryId, ?int $userId, string $senderType, string $message): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand("INSERT INTO ENQUIRY_MESSAGES
                (tenant_id, enquiry_id, sender_user_id, sender_type, message, sent_on, status, created_by, updated_by)
                VALUES (:tenant_id, :enquiry_id, :user_id, :sender_type, :message, CURRENT_TIMESTAMP, 'A', :created_by, :updated_by)",
                [':tenant_id' => $tenantId, ':enquiry_id' => $enquiryId, ':user_id' => $userId,
                 ':sender_type' => $senderType, ':message' => $message,
                 ':created_by' => $userId, ':updated_by' => $userId])->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertMessage', $exception);
        }
        return $resArr;
    }

    public function getMyEnquiries(
        ConnectionInterface $db,
        int $identityId,
        int $limit,
        int $offset,
        string $statusFilter = 'ALL',
        string $search = '',
    ): array {
        $params = [':identity_id' => $identityId, ':limit' => $limit, ':offset' => $offset];
        $where = "e.customer_identity_id = :identity_id AND e.status = 'A'";
        if (in_array($statusFilter, ['PENDING', 'RESPONDED', 'CLOSED'], true)) {
            $where .= " AND e.enquiry_status = :status_filter";
            $params[':status_filter'] = $statusFilter;
        } elseif ($statusFilter === 'UNREAD') {
            $where .= " AND EXISTS (
                SELECT 1 FROM ENQUIRY_MESSAGES emu
                WHERE emu.enquiry_id = e.id AND emu.status = 'A'
                  AND emu.sender_type = 'TENANT'
                  AND emu.id > COALESCE(e.customer_last_read_msg_id, 0)
            )";
        }
        if ($search !== '') {
            $where .= " AND (bp.business_name LIKE :search OR e.subject LIKE :search OR e.enquiry_number LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        return $this->many($db, "SELECT e.id, e.tenant_id, e.product_id, e.enquiry_number, e.subject,
            e.enquiry_status, e.responded_on, e.closed_on, e.created_on,
            e.customer_last_read_msg_id, e.tenant_last_read_msg_id,
            bp.business_name, bp.business_slug, bp.logo_path AS business_logo_path,
            p.product_name,
            (SELECT lm.id FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS latest_message_id,
            (SELECT lm.message FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_message,
            (SELECT lm.sent_on FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_message_on,
            (SELECT lm.sender_type FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_sender_type,
            (SELECT COUNT(*) FROM ENQUIRY_MESSAGES um
             WHERE um.enquiry_id = e.id AND um.status = 'A' AND um.sender_type = 'TENANT'
               AND um.id > COALESCE(e.customer_last_read_msg_id, 0)) AS unread_count
            FROM CUSTOMER_ENQUIRIES e
            INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = e.tenant_id AND bp.status = 'A'
            LEFT JOIN PRODUCTS p ON p.id = e.product_id AND p.status = 'A'
            WHERE {$where}
            ORDER BY COALESCE((SELECT MAX(lm2.sent_on) FROM ENQUIRY_MESSAGES lm2 WHERE lm2.enquiry_id = e.id AND lm2.status = 'A'), e.created_on) DESC, e.id DESC
            LIMIT :limit OFFSET :offset",
            $params, 'getMyEnquiries');
    }

    public function countMyEnquiries(
        ConnectionInterface $db,
        int $identityId,
        string $statusFilter = 'ALL',
        string $search = '',
    ): array {
        $params = [':identity_id' => $identityId];
        $where = "e.customer_identity_id = :identity_id AND e.status = 'A'";
        if (in_array($statusFilter, ['PENDING', 'RESPONDED', 'CLOSED'], true)) {
            $where .= " AND e.enquiry_status = :status_filter";
            $params[':status_filter'] = $statusFilter;
        } elseif ($statusFilter === 'UNREAD') {
            $where .= " AND EXISTS (
                SELECT 1 FROM ENQUIRY_MESSAGES emu
                WHERE emu.enquiry_id = e.id AND emu.status = 'A'
                  AND emu.sender_type = 'TENANT'
                  AND emu.id > COALESCE(e.customer_last_read_msg_id, 0)
            )";
        }
        if ($search !== '') {
            $where .= " AND (bp.business_name LIKE :search OR e.subject LIKE :search OR e.enquiry_number LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        return $this->one($db, "SELECT COUNT(*) AS total
            FROM CUSTOMER_ENQUIRIES e
            INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = e.tenant_id AND bp.status = 'A'
            WHERE {$where}",
            $params, 'countMyEnquiries');
    }

    public function getMyEnquiry(ConnectionInterface $db, int $identityId, int $enquiryId): array
    {
        return $this->one($db, "SELECT e.id, e.tenant_id, e.product_id, e.enquiry_number, e.subject, e.message,
            e.enquiry_status, e.responded_on, e.closed_on, e.created_on,
            e.customer_last_read_msg_id, e.tenant_last_read_msg_id,
            bp.business_name, bp.business_slug, bp.logo_path AS business_logo_path,
            p.product_name
            FROM CUSTOMER_ENQUIRIES e
            INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = e.tenant_id AND bp.status = 'A'
            LEFT JOIN PRODUCTS p ON p.id = e.product_id AND p.status = 'A'
            WHERE e.id = :id AND e.customer_identity_id = :identity_id AND e.status = 'A'
            LIMIT 1", [':id' => $enquiryId, ':identity_id' => $identityId], 'getMyEnquiry');
    }

    public function getTenantEnquiries(
        ConnectionInterface $db,
        int $tenantId,
        int $limit,
        int $offset,
        string $statusFilter = 'ALL',
        string $search = '',
    ): array {
        $params = [':tenant_id' => $tenantId, ':limit' => $limit, ':offset' => $offset];
        $where = "e.tenant_id = :tenant_id AND e.status = 'A'";
        if (in_array($statusFilter, ['PENDING', 'RESPONDED', 'CLOSED'], true)) {
            $where .= " AND e.enquiry_status = :status_filter";
            $params[':status_filter'] = $statusFilter;
        } elseif ($statusFilter === 'UNREAD') {
            $where .= " AND EXISTS (
                SELECT 1 FROM ENQUIRY_MESSAGES emu
                WHERE emu.enquiry_id = e.id AND emu.status = 'A'
                  AND emu.sender_type = 'CUSTOMER'
                  AND emu.id > COALESCE(e.tenant_last_read_msg_id, 0)
            )";
        }
        if ($search !== '') {
            $where .= " AND (ci.full_name LIKE :search OR e.subject LIKE :search OR e.enquiry_number LIKE :search OR p.product_name LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        return $this->many($db, "SELECT e.id, e.product_id, e.enquiry_number, e.subject, e.enquiry_status,
            e.responded_on, e.closed_on, e.created_on,
            e.customer_last_read_msg_id, e.tenant_last_read_msg_id,
            ci.full_name AS customer_name,
            p.product_name,
            (SELECT lm.id FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS latest_message_id,
            (SELECT lm.message FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_message,
            (SELECT lm.sent_on FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_message_on,
            (SELECT lm.sender_type FROM ENQUIRY_MESSAGES lm WHERE lm.enquiry_id = e.id AND lm.status = 'A' ORDER BY lm.id DESC LIMIT 1) AS last_sender_type,
            (SELECT COUNT(*) FROM ENQUIRY_MESSAGES um
             WHERE um.enquiry_id = e.id AND um.status = 'A' AND um.sender_type = 'CUSTOMER'
               AND um.id > COALESCE(e.tenant_last_read_msg_id, 0)) AS unread_count
            FROM CUSTOMER_ENQUIRIES e
            LEFT JOIN CUSTOMER_IDENTITIES ci ON ci.id = e.customer_identity_id AND ci.status = 'A'
            LEFT JOIN PRODUCTS p ON p.id = e.product_id AND p.status = 'A'
            WHERE {$where}
            ORDER BY COALESCE((SELECT MAX(lm2.sent_on) FROM ENQUIRY_MESSAGES lm2 WHERE lm2.enquiry_id = e.id AND lm2.status = 'A'), e.created_on) DESC, e.id DESC
            LIMIT :limit OFFSET :offset",
            $params, 'getTenantEnquiries');
    }

    public function countTenantEnquiries(
        ConnectionInterface $db,
        int $tenantId,
        string $statusFilter = 'ALL',
        string $search = '',
    ): array {
        $params = [':tenant_id' => $tenantId];
        $where = "e.tenant_id = :tenant_id AND e.status = 'A'";
        if (in_array($statusFilter, ['PENDING', 'RESPONDED', 'CLOSED'], true)) {
            $where .= " AND e.enquiry_status = :status_filter";
            $params[':status_filter'] = $statusFilter;
        } elseif ($statusFilter === 'UNREAD') {
            $where .= " AND EXISTS (
                SELECT 1 FROM ENQUIRY_MESSAGES emu
                WHERE emu.enquiry_id = e.id AND emu.status = 'A'
                  AND emu.sender_type = 'CUSTOMER'
                  AND emu.id > COALESCE(e.tenant_last_read_msg_id, 0)
            )";
        }
        if ($search !== '') {
            $where .= " AND (ci.full_name LIKE :search OR e.subject LIKE :search OR e.enquiry_number LIKE :search OR p.product_name LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        return $this->one($db, "SELECT COUNT(*) AS total
            FROM CUSTOMER_ENQUIRIES e
            LEFT JOIN CUSTOMER_IDENTITIES ci ON ci.id = e.customer_identity_id AND ci.status = 'A'
            LEFT JOIN PRODUCTS p ON p.id = e.product_id AND p.status = 'A'
            WHERE {$where}", $params, 'countTenantEnquiries');
    }

    public function getTenantEnquiry(ConnectionInterface $db, int $tenantId, int $enquiryId): array
    {
        return $this->one($db, "SELECT e.id, e.tenant_id, e.product_id, e.customer_identity_id, e.enquiry_number,
            e.subject, e.message, e.enquiry_status, e.responded_on, e.closed_on, e.created_on,
            e.customer_last_read_msg_id, e.tenant_last_read_msg_id,
            ci.full_name AS customer_name,
            p.product_name
            FROM CUSTOMER_ENQUIRIES e
            LEFT JOIN CUSTOMER_IDENTITIES ci ON ci.id = e.customer_identity_id AND ci.status = 'A'
            LEFT JOIN PRODUCTS p ON p.id = e.product_id AND p.status = 'A'
            WHERE e.id = :id AND e.tenant_id = :tenant_id AND e.status = 'A' LIMIT 1",
            [':id' => $enquiryId, ':tenant_id' => $tenantId], 'getTenantEnquiry');
    }

    public function getMessages(
        ConnectionInterface $db,
        int $tenantId,
        int $enquiryId,
        ?int $afterMessageId = null,
        ?int $beforeMessageId = null,
        int $limit = 100,
    ): array {
        $params = [':tenant_id' => $tenantId, ':enquiry_id' => $enquiryId, ':limit' => $limit];
        $where = "em.tenant_id = :tenant_id AND em.enquiry_id = :enquiry_id AND em.status = 'A'";
        if ($afterMessageId !== null && $afterMessageId > 0) {
            $where .= " AND em.id > :after_id";
            $params[':after_id'] = $afterMessageId;
        }
        if ($beforeMessageId !== null && $beforeMessageId > 0) {
            $where .= " AND em.id < :before_id";
            $params[':before_id'] = $beforeMessageId;
        }
        return $this->many($db, "SELECT em.id, em.enquiry_id, em.sender_user_id, em.sender_type,
            em.message, em.sent_on, u.full_name AS sender_name
            FROM ENQUIRY_MESSAGES em
            LEFT JOIN USERS u ON u.id = em.sender_user_id AND u.status = 'A'
            WHERE {$where}
            ORDER BY em.id ASC
            LIMIT :limit",
            $params, 'getMessages');
    }

    public function updateReadCursor(
        ConnectionInterface $db,
        int $tenantId,
        int $enquiryId,
        string $viewerRole,
        int $lastReadMsgId,
        int $userId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $column = $viewerRole === 'CUSTOMER' ? 'customer_last_read_msg_id' : 'tenant_last_read_msg_id';
        try {
            $db->createCommand(
                "UPDATE CUSTOMER_ENQUIRIES
                 SET {$column} = GREATEST(COALESCE({$column}, 0), :msg_id),
                     updated_by = :user_id
                 WHERE id = :id AND tenant_id = :tenant_id AND status = 'A'",
                [
                    ':msg_id' => $lastReadMsgId,
                    ':user_id' => $userId,
                    ':id' => $enquiryId,
                    ':tenant_id' => $tenantId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['enquiry_id' => $enquiryId, 'last_read_msg_id' => $lastReadMsgId];
        } catch (Throwable $exception) {
            return $this->error('updateReadCursor', $exception);
        }
        return $resArr;
    }

    public function updateEnquiryStatus(ConnectionInterface $db, int $tenantId, int $enquiryId, int $userId, string $oldStatus, string $newStatus): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $timestamps = match ($newStatus) {
                'RESPONDED' => ', responded_on = CURRENT_TIMESTAMP',
                'CLOSED' => ', closed_on = CURRENT_TIMESTAMP',
                default => '',
            };
            $affected = $db->createCommand("UPDATE CUSTOMER_ENQUIRIES
                SET enquiry_status = :new_status, updated_by = :user_id, updated_on = CURRENT_TIMESTAMP" . $timestamps . "
                WHERE id = :id AND tenant_id = :tenant_id AND enquiry_status = :old_status AND status = 'A'",
                [':new_status' => $newStatus, ':user_id' => $userId, ':id' => $enquiryId,
                 ':tenant_id' => $tenantId, ':old_status' => $oldStatus])->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Enquiry status changed before this action could be completed.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $enquiryId];
        } catch (Throwable $exception) {
            return $this->error('updateEnquiryStatus', $exception);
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
        $resArr = ['status' => 'EXCEPTION', 'msgArr' => [], 'data' => []];
        $this->logger->error('EnquiryDao::' . $operation . ' failed.', ['exception' => $exception]);
        $resArr['msgArr'][] = 'Enquiry data operation failed.';
        return $resArr;
    }
}
