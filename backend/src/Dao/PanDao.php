<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class PanDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function getCurrentPanByTenant(ConnectionInterface $db, int $tenantId): array
    {
        return $this->one(
            $db,
            "SELECT ti.id, ti.tenant_id, ti.pan_owner_type, ti.pan_masked, ti.pan_holder_name,
                    ti.verification_status, ti.submitted_on, ti.verified_by, ti.verified_on,
                    ti.rejection_reason, ti.is_current,
                    doc.id AS document_id, doc.s3_object_key, doc.original_file_name,
                    doc.mime_type, doc.file_size
             FROM BUSINESS_TAX_IDENTIFIERS ti
             LEFT JOIN BUSINESS_PAN_DOCUMENTS doc
               ON doc.tax_identifier_id = ti.id
              AND doc.tenant_id = ti.tenant_id
              AND doc.is_current = 1
              AND doc.status = 'A'
             WHERE ti.tenant_id = :tenant_id
               AND ti.is_current = 1
               AND ti.status = 'A'
             ORDER BY ti.id DESC
             LIMIT 1",
            [':tenant_id' => $tenantId],
            'getCurrentPanByTenant',
        );
    }

    public function getPanById(ConnectionInterface $db, int $panId): array
    {
        return $this->one(
            $db,
            "SELECT ti.id, ti.tenant_id, ti.pan_owner_type, ti.pan_number_encrypted,
                    ti.pan_fingerprint, ti.pan_masked, ti.pan_holder_name,
                    ti.verification_status, ti.submitted_on, ti.verified_by, ti.verified_on,
                    ti.rejection_reason, ti.is_current,
                    doc.id AS document_id, doc.s3_object_key, doc.original_file_name,
                    doc.mime_type, doc.file_size
             FROM BUSINESS_TAX_IDENTIFIERS ti
             LEFT JOIN BUSINESS_PAN_DOCUMENTS doc
               ON doc.tax_identifier_id = ti.id
              AND doc.tenant_id = ti.tenant_id
              AND doc.is_current = 1
              AND doc.status = 'A'
             WHERE ti.id = :pan_id
               AND ti.status = 'A'
             LIMIT 1",
            [':pan_id' => $panId],
            'getPanById',
        );
    }

    public function listPanHistoryByTenant(ConnectionInterface $db, int $tenantId): array
    {
        return $this->all(
            $db,
            "SELECT ti.id, ti.tenant_id, ti.pan_owner_type, ti.pan_masked, ti.pan_holder_name,
                    ti.verification_status, ti.submitted_on, ti.verified_by, ti.verified_on,
                    ti.rejection_reason, ti.is_current,
                    doc.id AS document_id, doc.s3_object_key, doc.original_file_name,
                    doc.mime_type, doc.file_size
             FROM BUSINESS_TAX_IDENTIFIERS ti
             LEFT JOIN BUSINESS_PAN_DOCUMENTS doc
               ON doc.tax_identifier_id = ti.id
              AND doc.tenant_id = ti.tenant_id
              AND doc.status = 'A'
             WHERE ti.tenant_id = :tenant_id
               AND ti.status = 'A'
             ORDER BY ti.submitted_on DESC, ti.id DESC",
            [':tenant_id' => $tenantId],
            'listPanHistoryByTenant',
        );
    }

    public function markPreviousPanNotCurrent(ConnectionInterface $db, int $tenantId, int $userId): array
    {
        return $this->exec(
            $db,
            "UPDATE BUSINESS_TAX_IDENTIFIERS
             SET is_current = 0, updated_by = :user_id
             WHERE tenant_id = :tenant_id AND is_current = 1 AND status = 'A'",
            [':tenant_id' => $tenantId, ':user_id' => $userId],
            'markPreviousPanNotCurrent',
        );
    }

    public function insertPanIdentifier(
        ConnectionInterface $db,
        int $tenantId,
        string $ownerType,
        string $encryptedPan,
        string $fingerprint,
        string $maskedPan,
        ?string $holderName,
        int $userId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO BUSINESS_TAX_IDENTIFIERS
                    (tenant_id, pan_owner_type, pan_number_encrypted, pan_fingerprint, pan_masked,
                     pan_holder_name, verification_status, submitted_on, is_current, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :owner_type, :encrypted, :fingerprint, :masked,
                     :holder_name, 'PENDING', CURRENT_TIMESTAMP, 1, 'A', :user_id, :user_id)",
                [
                    ':tenant_id' => $tenantId,
                    ':owner_type' => $ownerType,
                    ':encrypted' => $encryptedPan,
                    ':fingerprint' => $fingerprint,
                    ':masked' => $maskedPan,
                    ':holder_name' => $holderName,
                    ':user_id' => $userId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertPanIdentifier', $exception);
        }
        return $resArr;
    }

    public function updatePanVerification(
        ConnectionInterface $db,
        int $panId,
        string $verificationStatus,
        int $adminUserId,
        ?string $rejectionReason,
    ): array {
        return $this->exec(
            $db,
            "UPDATE BUSINESS_TAX_IDENTIFIERS
             SET verification_status = :verification_status,
                 verified_by = :admin_user_id,
                 verified_on = CURRENT_TIMESTAMP,
                 rejection_reason = :rejection_reason,
                 updated_by = :admin_user_id
             WHERE id = :pan_id AND status = 'A'",
            [
                ':pan_id' => $panId,
                ':verification_status' => $verificationStatus,
                ':admin_user_id' => $adminUserId,
                ':rejection_reason' => $rejectionReason,
            ],
            'updatePanVerification',
        );
    }

    public function markPreviousPanDocsNotCurrent(ConnectionInterface $db, int $tenantId, int $userId): array
    {
        return $this->exec(
            $db,
            "UPDATE BUSINESS_PAN_DOCUMENTS
             SET is_current = 0, updated_by = :user_id
             WHERE tenant_id = :tenant_id AND is_current = 1 AND status = 'A'",
            [':tenant_id' => $tenantId, ':user_id' => $userId],
            'markPreviousPanDocsNotCurrent',
        );
    }

    public function insertPanDocument(
        ConnectionInterface $db,
        int $tenantId,
        int $taxIdentifierId,
        string $s3ObjectKey,
        string $fileName,
        string $mimeType,
        int $fileSize,
        int $userId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO BUSINESS_PAN_DOCUMENTS
                    (tenant_id, tax_identifier_id, document_type, s3_object_key,
                     original_file_name, mime_type, file_size, is_current, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :tax_identifier_id, 'PAN_CARD', :s3_key,
                     :file_name, :mime_type, :file_size, 1, 'A', :user_id, :user_id)",
                [
                    ':tenant_id' => $tenantId,
                    ':tax_identifier_id' => $taxIdentifierId,
                    ':s3_key' => $s3ObjectKey,
                    ':file_name' => $fileName,
                    ':mime_type' => $mimeType,
                    ':file_size' => $fileSize,
                    ':user_id' => $userId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertPanDocument', $exception);
        }
        return $resArr;
    }

    public function getPanRequirementByTenant(ConnectionInterface $db, int $tenantId): array
    {
        return $this->one(
            $db,
            "SELECT id, tenant_id, requirement_status, reason, requested_by, requested_on, due_on
             FROM BUSINESS_PAN_REQUIREMENTS
             WHERE tenant_id = :tenant_id AND status = 'A'
             LIMIT 1",
            [':tenant_id' => $tenantId],
            'getPanRequirementByTenant',
        );
    }

    public function upsertPanRequirement(
        ConnectionInterface $db,
        int $tenantId,
        string $requirementStatus,
        ?string $reason,
        ?string $dueOn,
        int $adminUserId,
    ): array {
        return $this->exec(
            $db,
            "INSERT INTO BUSINESS_PAN_REQUIREMENTS
                (tenant_id, requirement_status, reason, requested_by, requested_on, due_on,
                 status, created_by, updated_by)
             VALUES
                (:tenant_id, :requirement_status, :reason, :admin_user_id, CURRENT_TIMESTAMP, :due_on,
                 'A', :admin_user_id, :admin_user_id)
             ON DUPLICATE KEY UPDATE
                requirement_status = VALUES(requirement_status),
                reason = VALUES(reason),
                requested_by = VALUES(requested_by),
                requested_on = CURRENT_TIMESTAMP,
                due_on = VALUES(due_on),
                status = 'A',
                updated_by = VALUES(updated_by)",
            [
                ':tenant_id' => $tenantId,
                ':requirement_status' => $requirementStatus,
                ':reason' => $reason,
                ':due_on' => $dueOn,
                ':admin_user_id' => $adminUserId,
            ],
            'upsertPanRequirement',
        );
    }

    public function listPanQueue(
        ConnectionInterface $db,
        ?string $verificationStatus,
        ?string $requirementStatus,
        ?string $search,
        int $limit,
        int $offset,
    ): array {
        $where = ["bp.status = 'A'", "t.status = 'A'"];
        $params = [];

        if ($verificationStatus !== null && $verificationStatus !== '' && $verificationStatus !== 'ALL') {
            $where[] = 'ti.verification_status = :verification_status';
            $params[':verification_status'] = $verificationStatus;
        }
        if ($requirementStatus !== null && $requirementStatus !== '' && $requirementStatus !== 'ALL') {
            if ($requirementStatus === 'NOT_REVIEWED') {
                $where[] = "(req.requirement_status IS NULL OR req.requirement_status = 'NOT_REVIEWED')";
            } else {
                $where[] = 'req.requirement_status = :requirement_status';
                $params[':requirement_status'] = $requirementStatus;
            }
        }
        if ($search !== null && $search !== '') {
            $where[] = '(bp.business_name LIKE :search OR t.tenant_code LIKE :search OR ti.pan_masked LIKE :search)';
            $params[':search'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);

        return $this->all(
            $db,
            "SELECT bp.id AS business_id, bp.tenant_id, bp.business_name, bp.business_slug,
                    bp.approval_status, t.tenant_code, t.tenant_status,
                    ti.id AS pan_id, ti.pan_owner_type, ti.pan_masked, ti.pan_holder_name,
                    ti.verification_status, ti.submitted_on, ti.verified_on, ti.rejection_reason,
                    COALESCE(req.requirement_status, 'NOT_REVIEWED') AS requirement_status,
                    req.reason AS requirement_reason, req.due_on AS requirement_due_on,
                    req.requested_on AS requirement_requested_on
             FROM BUSINESS_PROFILES bp
             INNER JOIN TENANTS t ON t.id = bp.tenant_id
             LEFT JOIN BUSINESS_TAX_IDENTIFIERS ti
               ON ti.tenant_id = bp.tenant_id AND ti.is_current = 1 AND ti.status = 'A'
             LEFT JOIN BUSINESS_PAN_REQUIREMENTS req
               ON req.tenant_id = bp.tenant_id AND req.status = 'A'
             WHERE {$whereSql}
             ORDER BY
               CASE WHEN ti.verification_status = 'PENDING' THEN 0
                    WHEN req.requirement_status = 'REQUIRED' AND ti.id IS NULL THEN 1
                    ELSE 2 END,
               COALESCE(ti.submitted_on, bp.updated_on, bp.created_on) DESC,
               bp.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params,
            'listPanQueue',
        );
    }

    private function one(ConnectionInterface $db, string $sql, array $params, string $context): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $row = $db->createCommand($sql, $params)->queryOne();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = is_array($row) ? $row : [];
        } catch (Throwable $exception) {
            return $this->error($context, $exception);
        }
        return $resArr;
    }

    private function all(ConnectionInterface $db, string $sql, array $params, string $context): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $rows = $db->createCommand($sql, $params)->queryAll();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = is_array($rows) ? $rows : [];
        } catch (Throwable $exception) {
            return $this->error($context, $exception);
        }
        return $resArr;
    }

    private function exec(ConnectionInterface $db, string $sql, array $params, string $context): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand($sql, $params)->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = [];
        } catch (Throwable $exception) {
            return $this->error($context, $exception);
        }
        return $resArr;
    }

    private function error(string $context, Throwable $exception): array
    {
        $this->logger->error('PanDao::' . $context . ' failed.', ['exception' => $exception]);
        return [
            'status' => 'EXCEPTION',
            'msgArr' => ['A PAN data operation failed unexpectedly.'],
            'data' => [],
        ];
    }
}
