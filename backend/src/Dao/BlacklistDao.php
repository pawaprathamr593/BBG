<?php

declare(strict_types=1);

namespace App\Dao;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class BlacklistDao
{
    public function __construct(private LoggerInterface $logger) {}

    public function getActiveEntries(ConnectionInterface $db): array
    {
        return $this->many(
            $db,
            "SELECT id, term, normalized_term, match_mode
             FROM BLACKLISTED_WORDS
             WHERE is_active = 1 AND status = 'A'
             ORDER BY CHAR_LENGTH(normalized_term) DESC, id ASC",
            [],
            'getActiveEntries',
        );
    }

    public function listEntries(
        ConnectionInterface $db,
        array $filters,
        int $limit,
        int $offset,
    ): array {
        [$whereSql, $params] = $this->buildFilters($filters);
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;

        return $this->many(
            $db,
            "SELECT bw.id, bw.term, bw.normalized_term, bw.match_mode, bw.is_active, bw.notes,
                    bw.created_by, cu.full_name AS created_by_name, bw.created_on,
                    bw.updated_by, uu.full_name AS updated_by_name, bw.updated_on
             FROM BLACKLISTED_WORDS bw
             LEFT JOIN USERS cu ON cu.id = bw.created_by AND cu.status = 'A'
             LEFT JOIN USERS uu ON uu.id = bw.updated_by AND uu.status = 'A'
             {$whereSql}
             ORDER BY bw.is_active DESC, bw.updated_on DESC, bw.id DESC
             LIMIT :limit OFFSET :offset",
            $params,
            'listEntries',
        );
    }

    public function countEntries(ConnectionInterface $db, array $filters): array
    {
        [$whereSql, $params] = $this->buildFilters($filters);
        return $this->one(
            $db,
            "SELECT COUNT(*) AS total FROM BLACKLISTED_WORDS bw {$whereSql}",
            $params,
            'countEntries',
        );
    }

    public function getEntryById(ConnectionInterface $db, int $id): array
    {
        return $this->one(
            $db,
            "SELECT id, term, normalized_term, match_mode, is_active, notes, created_on, updated_on
             FROM BLACKLISTED_WORDS
             WHERE id = :id AND status = 'A'
             LIMIT 1",
            [':id' => $id],
            'getEntryById',
        );
    }

    public function findDuplicate(
        ConnectionInterface $db,
        string $normalizedTerm,
        string $matchMode,
        int $excludeId = 0,
    ): array {
        return $this->one(
            $db,
            "SELECT id FROM BLACKLISTED_WORDS
             WHERE normalized_term = :normalized_term
               AND match_mode = :match_mode
               AND status = 'A'
               AND id <> :exclude_id
             LIMIT 1",
            [
                ':normalized_term' => $normalizedTerm,
                ':match_mode' => $matchMode,
                ':exclude_id' => $excludeId,
            ],
            'findDuplicate',
        );
    }

    public function insertEntry(
        ConnectionInterface $db,
        string $term,
        string $normalizedTerm,
        string $matchMode,
        int $isActive,
        ?string $notes,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $db->createCommand(
                "INSERT INTO BLACKLISTED_WORDS
                    (term, normalized_term, match_mode, is_active, notes, status, created_by, updated_by)
                 VALUES
                    (:term, :normalized_term, :match_mode, :is_active, :notes, 'A', :admin_id, :admin_id)",
                [
                    ':term' => $term,
                    ':normalized_term' => $normalizedTerm,
                    ':match_mode' => $matchMode,
                    ':is_active' => $isActive,
                    ':notes' => $notes,
                    ':admin_id' => $adminId,
                ],
            )->execute();
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => (int) $db->getLastInsertId()];
        } catch (Throwable $exception) {
            return $this->error('insertEntry', $exception);
        }
        return $resArr;
    }

    public function updateEntry(
        ConnectionInterface $db,
        int $id,
        string $term,
        string $normalizedTerm,
        string $matchMode,
        int $isActive,
        ?string $notes,
        int $adminId,
    ): array {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE BLACKLISTED_WORDS
                 SET term = :term,
                     normalized_term = :normalized_term,
                     match_mode = :match_mode,
                     is_active = :is_active,
                     notes = :notes,
                     updated_by = :admin_id,
                     updated_on = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = 'A'",
                [
                    ':id' => $id,
                    ':term' => $term,
                    ':normalized_term' => $normalizedTerm,
                    ':match_mode' => $matchMode,
                    ':is_active' => $isActive,
                    ':notes' => $notes,
                    ':admin_id' => $adminId,
                ],
            )->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Blacklist entry was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id];
        } catch (Throwable $exception) {
            return $this->error('updateEntry', $exception);
        }
        return $resArr;
    }

    public function setEntryActive(ConnectionInterface $db, int $id, int $isActive, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE BLACKLISTED_WORDS
                 SET is_active = :is_active, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = 'A'",
                [':id' => $id, ':is_active' => $isActive, ':admin_id' => $adminId],
            )->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Blacklist entry was not found.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id, 'is_active' => $isActive];
        } catch (Throwable $exception) {
            return $this->error('setEntryActive', $exception);
        }
        return $resArr;
    }

    public function softDeleteEntry(ConnectionInterface $db, int $id, int $adminId): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $affected = $db->createCommand(
                "UPDATE BLACKLISTED_WORDS
                 SET status = 'Z', is_active = 0, updated_by = :admin_id, updated_on = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = 'A'",
                [':id' => $id, ':admin_id' => $adminId],
            )->execute();
            if ($affected !== 1) {
                $resArr['msgArr'][] = 'Blacklist entry was not found or already deleted.';
                return $resArr;
            }
            $resArr['status'] = 'SUCCESS';
            $resArr['data'] = ['id' => $id, 'deleted' => true];
        } catch (Throwable $exception) {
            return $this->error('softDeleteEntry', $exception);
        }
        return $resArr;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildFilters(array $filters): array
    {
        $clauses = ["bw.status = 'A'"];
        $params = [];

        if (isset($filters['is_active']) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $clauses[] = 'bw.is_active = :is_active';
            $params[':is_active'] = (int) $filters['is_active'];
        }
        if (!empty($filters['match_mode'])) {
            $clauses[] = 'bw.match_mode = :match_mode';
            $params[':match_mode'] = $filters['match_mode'];
        }
        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $clauses[] = '(bw.term LIKE :search_term OR bw.normalized_term LIKE :search_norm OR bw.notes LIKE :search_notes)';
            $params[':search_term'] = $term;
            $params[':search_norm'] = $term;
            $params[':search_notes'] = $term;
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
        $this->logger->error('BlacklistDao::' . $operation . ' failed.', ['exception' => $exception]);
        return ['status' => 'EXCEPTION', 'msgArr' => ['Database error during blacklist operation.'], 'data' => []];
    }
}
