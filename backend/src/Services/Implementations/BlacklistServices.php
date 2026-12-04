<?php

declare(strict_types=1);

namespace App\Services\Implementations;

use App\Dao\AdminDao;
use App\Dao\BlacklistDao;
use App\Services\Interfaces\IAuthServices;
use App\Services\Interfaces\IBlacklistServices;
use Normalizer;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final class BlacklistServices implements IBlacklistServices
{
    public const MATCH_MODES = ['EXACT_WORD', 'PHRASE', 'SUBSTRING'];
    private const CACHE_TTL_SECONDS = 300;
    private const CACHE_FILE_NAME = 'bbg_active_blacklist_v1.json';

    /** @var array<int, array{id: int, term: string, normalized_term: string, match_mode: string}>|null */
    private ?array $memoryCache = null;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BlacklistDao $dao,
        private readonly AdminDao $adminDao,
        private readonly IAuthServices $authServices,
        private readonly LoggerInterface $logger,
    ) {}

    public function getBlacklist(array $blacklistParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = $blacklistParam['actionType'] ?? '';
        $actionData = is_array($blacklistParam['actionData'] ?? null) ? $blacklistParam['actionData'] : [];
        if (!is_string($actionType) || $actionType === '') {
            $resArr['msgArr'][] = 'Invalid actionType for getBlacklist.';
            return $resArr;
        }

        try {
            return match ($actionType) {
                'listBlacklist' => $this->listBlacklist($actionData),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported getBlacklist actionType.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('BlacklistServices::getBlacklist failed.', ['exception' => $exception]);
            return ['status' => 'EXCEPTION', 'msgArr' => ['Blacklist read operation failed.'], 'data' => []];
        }
    }

    public function manageBlacklist(array $blacklistParam): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $actionType = $blacklistParam['actionType'] ?? '';
        $actionData = is_array($blacklistParam['actionData'] ?? null) ? $blacklistParam['actionData'] : [];
        if (!is_string($actionType) || $actionType === '') {
            $resArr['msgArr'][] = 'Invalid actionType for manageBlacklist.';
            return $resArr;
        }

        try {
            return match ($actionType) {
                'validateContent' => $this->validateContentEndpoint($actionData),
                'createBlacklistEntry' => $this->createEntry($actionData),
                'updateBlacklistEntry' => $this->updateEntry($actionData),
                'toggleBlacklistEntry' => $this->toggleEntry($actionData),
                'deleteBlacklistEntry' => $this->deleteEntry($actionData),
                default => ['status' => 'FAILED', 'msgArr' => ['Unsupported manageBlacklist actionType.'], 'data' => []],
            };
        } catch (Throwable $exception) {
            $this->logger->error('BlacklistServices::manageBlacklist failed.', ['exception' => $exception]);
            return ['status' => 'EXCEPTION', 'msgArr' => ['Blacklist operation failed unexpectedly.'], 'data' => []];
        }
    }

    public function validateFields(array $fields): array
    {
        $entries = $this->getCachedActiveEntries();
        if ($entries === []) {
            return ['valid' => true, 'errors' => []];
        }

        $errors = [];
        foreach ($fields as $fieldName => $value) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $matches = $this->matchText($value, $entries);
            if ($matches !== []) {
                $detectedTerms = array_values(array_unique(array_column($matches, 'term')));
                $errors[(string) $fieldName] = [
                    'message' => 'Please edit the restricted content.',
                    'detected_terms' => $detectedTerms,
                    'matches' => $matches,
                ];
            }
        }

        if ($errors === []) {
            return ['valid' => true, 'errors' => []];
        }

        return [
            'valid' => false,
            'code' => 'BLACKLISTED_CONTENT',
            'message' => 'Your content contains restricted words or phrases. Please edit the highlighted content before submitting.',
            'errors' => $errors,
        ];
    }

    public function buildFailureResponse(array $validation): array
    {
        $summaryTerms = [];
        foreach (($validation['errors'] ?? []) as $fieldError) {
            foreach (($fieldError['detected_terms'] ?? []) as $term) {
                $summaryTerms[] = $term;
            }
        }
        $summaryTerms = array_values(array_unique($summaryTerms));

        $msg = (string) ($validation['message'] ?? 'Your content contains restricted words or phrases.');
        if ($summaryTerms !== []) {
            $msg .= ' Restricted terms: ' . implode(', ', $summaryTerms) . '.';
        }

        return [
            'status' => 'FAILED',
            'code' => 'BLACKLISTED_CONTENT',
            'msgArr' => [$msg],
            'data' => [
                'code' => 'BLACKLISTED_CONTENT',
                'message' => (string) ($validation['message'] ?? $msg),
                'errors' => $validation['errors'] ?? [],
            ],
        ];
    }

    public function invalidateCache(): void
    {
        $this->memoryCache = null;
        $cachePath = $this->cacheFilePath();
        if (is_file($cachePath)) {
            @unlink($cachePath);
        }
    }

    /**
     * Normalize text for matching while building a character-index map back to original UTF-16/codepoint offsets.
     *
     * @param array<int, array{term: string, normalized_term: string, match_mode: string}> $entries
     * @return array<int, array{term: string, matched_text: string, start: int, end: int}>
     */
    public function matchText(string $text, array $entries): array
    {
        if (trim($text) === '' || $entries === []) {
            return [];
        }

        // Strip invisible zero-width chars only in normalized copy, keeping codepoint index map to original string
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars) || $chars === []) {
            return [];
        }

        $normChars = [];
        $origStarts = [];
        $origEnds = [];
        $prevWasSpace = false;

        foreach ($chars as $idx => $ch) {
            if (preg_match('/^\p{Cf}$/u', $ch) === 1) {
                continue;
            }

            $n = $this->normalizeChar($ch);
            if ($n === ' ') {
                if ($prevWasSpace || $normChars === []) {
                    continue;
                }
                $prevWasSpace = true;
            } else {
                $prevWasSpace = false;
            }

            $normChars[] = $n;
            $origStarts[] = $idx;
            $origEnds[] = $idx + 1;
        }

        if ($normChars === []) {
            return [];
        }

        $normStr = implode('', $normChars);
        // Alphanumeric-only token map for phrase/punctuated-evasion matching
        $tokenRegex = '/[\p{L}\p{N}]+/u';
        preg_match_all($tokenRegex, $normStr, $tokenMatches, PREG_OFFSET_CAPTURE);

        // Build UTF-8 byte-offset -> char-index lookup for $normStr
        $tokens = [];
        $byteToChar = [];
        $bytePos = 0;
        foreach ($normChars as $cIdx => $c) {
            $byteToChar[$bytePos] = $cIdx;
            $bytePos += strlen($c);
        }
        $byteToChar[$bytePos] = count($normChars);

        foreach ($tokenMatches[0] as [$tok, $bStart]) {
            $bEnd = $bStart + strlen($tok);
            $cStart = $byteToChar[$bStart] ?? 0;
            $cEnd = $byteToChar[$bEnd] ?? count($normChars);
            $tokens[] = [
                'text' => $tok,
                'orig_start' => $origStarts[$cStart],
                'orig_end' => $origEnds[$cEnd - 1],
            ];
        }

        $found = [];
        $seenRanges = [];

        foreach ($entries as $entry) {
            $mode = strtoupper((string) ($entry['match_mode'] ?? 'EXACT_WORD'));
            $normTerm = (string) ($entry['normalized_term'] ?? '');
            $displayTerm = (string) ($entry['term'] ?? $normTerm);
            if ($normTerm === '') {
                continue;
            }

            if ($mode === 'SUBSTRING') {
                $offset = 0;
                $normLen = mb_strlen($normTerm, 'UTF-8');
                while (($pos = mb_strpos($normStr, $normTerm, $offset, 'UTF-8')) !== false) {
                    $endIdx = $pos + $normLen - 1;
                    $oStart = $origStarts[$pos] ?? 0;
                    $oEnd = $origEnds[$endIdx] ?? ($oStart + 1);
                    $key = $oStart . ':' . $oEnd;
                    if (!isset($seenRanges[$key])) {
                        $seenRanges[$key] = true;
                        $found[] = [
                            'term' => $displayTerm,
                            'matched_text' => implode('', array_slice($chars, $oStart, $oEnd - $oStart)),
                            'start' => $oStart,
                            'end' => $oEnd,
                        ];
                    }
                    $offset = $pos + $normLen;
                }
                continue;
            }

            // EXACT_WORD or PHRASE: match on normalized word tokens (handles punctuation & extra spaces)
            preg_match_all($tokenRegex, $normTerm, $termTokenMatches);
            $termTokens = $termTokenMatches[0] ?? [];
            $termCount = count($termTokens);
            if ($termCount === 0) {
                continue;
            }

            $tokenTotal = count($tokens);
            for ($i = 0; $i <= $tokenTotal - $termCount; $i++) {
                $allMatch = true;
                for ($j = 0; $j < $termCount; $j++) {
                    if ($tokens[$i + $j]['text'] !== $termTokens[$j]) {
                        $allMatch = false;
                        break;
                    }
                }
                if ($allMatch) {
                    $oStart = $tokens[$i]['orig_start'];
                    $oEnd = $tokens[$i + $termCount - 1]['orig_end'];
                    $key = $oStart . ':' . $oEnd;
                    if (!isset($seenRanges[$key])) {
                        $seenRanges[$key] = true;
                        $found[] = [
                            'term' => $displayTerm,
                            'matched_text' => implode('', array_slice($chars, $oStart, $oEnd - $oStart)),
                            'start' => $oStart,
                            'end' => $oEnd,
                        ];
                    }
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        return $found;
    }

    public function normalizeString(string $raw): string
    {
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($raw, Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $raw = $normalized;
            }
        }
        $raw = (string) preg_replace('/\p{Cf}+/u', '', $raw);
        $chars = preg_split('//u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) {
            return '';
        }
        $out = '';
        $prevSpace = false;
        foreach ($chars as $ch) {
            $n = $this->normalizeChar($ch);
            if ($n === ' ') {
                if ($prevSpace || $out === '') {
                    continue;
                }
                $prevSpace = true;
            } else {
                $prevSpace = false;
            }
            $out .= $n;
        }
        return trim($out);
    }

    private function normalizeChar(string $ch): string
    {
        if (class_exists(Normalizer::class)) {
            $n = Normalizer::normalize($ch, Normalizer::FORM_KC);
            if (is_string($n) && $n !== '') {
                $ch = $n;
            }
        }
        if (preg_match('/^\s$/u', $ch) === 1) {
            return ' ';
        }
        $lower = mb_strtolower($ch, 'UTF-8');
        return match ($lower) {
            '@' => 'a',
            '4' => 'a',
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '$', '5' => 's',
            '7' => 't',
            default => $lower,
        };
    }

    private function validateContentEndpoint(array $actionData): array
    {
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BlacklistServices::validateContent');
        }
        $fields = is_array($actionData['fields'] ?? null) ? $actionData['fields'] : [];
        $sanitized = [];
        foreach ($fields as $key => $val) {
            if (is_string($key) && is_scalar($val)) {
                $sanitized[$key] = mb_substr((string) $val, 0, 10000);
            }
        }
        $validation = $this->validateFields($sanitized);
        if ($validation['valid']) {
            return [
                'status' => 'SUCCESS',
                'msgArr' => [],
                'data' => ['valid' => true, 'errors' => []],
            ];
        }
        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => $validation,
        ];
    }

    private function listBlacklist(array $actionData): array
    {
        $context = $this->adminContext($actionData, 'admin.view');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'BlacklistServices::listBlacklist');
        }
        $page = $this->positiveInt($actionData['page'] ?? 1) ?? 1;
        $pageSize = min(100, $this->positiveInt($actionData['page_size'] ?? 20) ?? 20);
        $filters = [
            'search' => $this->filterText($actionData['search'] ?? '', 100),
            'match_mode' => $this->normalizeMatchMode((string) ($actionData['match_mode'] ?? ''), true),
            'is_active' => $actionData['is_active'] ?? null,
        ];
        $rows = $this->dao->listEntries($this->db, $filters, $pageSize, ($page - 1) * $pageSize);
        if ($rows['status'] !== 'SUCCESS') {
            return $this->propagateFailure($rows, 'BlacklistServices::listBlacklist');
        }
        $count = $this->dao->countEntries($this->db, $filters);
        if ($count['status'] !== 'SUCCESS') {
            return $this->propagateFailure($count, 'BlacklistServices::listBlacklist');
        }
        return [
            'status' => 'SUCCESS',
            'msgArr' => [],
            'data' => [
                'items' => $rows['data'],
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => (int) ($count['data']['total'] ?? 0),
                ],
            ],
        ];
    }

    private function createEntry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->adminContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'BlacklistServices::createEntry');
        }
        $adminId = (int) $context['data']['user_id'];
        $term = $this->requiredText($actionData['term'] ?? '', 200);
        $matchMode = $this->normalizeMatchMode((string) ($actionData['match_mode'] ?? 'EXACT_WORD'));
        if ($term === null || $matchMode === null) {
            $resArr['msgArr'][] = 'A valid restricted term and match_mode (EXACT_WORD, PHRASE, SUBSTRING) are required.';
            return $resArr;
        }
        $normalized = $this->normalizeString($term);
        if ($normalized === '' || mb_strlen($normalized, 'UTF-8') < 2) {
            $resArr['msgArr'][] = 'Restricted term must contain at least 2 searchable characters.';
            return $resArr;
        }
        $dup = $this->dao->findDuplicate($this->db, $normalized, $matchMode);
        if ($dup['status'] !== 'SUCCESS') {
            return $this->propagateFailure($dup, 'BlacklistServices::createEntry');
        }
        if ($dup['data'] !== []) {
            $resArr['msgArr'][] = 'This restricted term and matching mode already exists.';
            return $resArr;
        }
        $isActive = isset($actionData['is_active']) ? ((int) (bool) $actionData['is_active']) : 1;
        $notes = $this->nullableText($actionData['notes'] ?? null, 500);

        $created = $this->dao->insertEntry($this->db, $term, $normalized, $matchMode, $isActive, $notes, $adminId);
        if ($created['status'] === 'SUCCESS') {
            $this->invalidateCache();
        }
        return $created;
    }

    private function updateEntry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->adminContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'BlacklistServices::updateEntry');
        }
        $adminId = (int) $context['data']['user_id'];
        $id = $this->positiveInt($actionData['id'] ?? null);
        $term = $this->requiredText($actionData['term'] ?? '', 200);
        $matchMode = $this->normalizeMatchMode((string) ($actionData['match_mode'] ?? 'EXACT_WORD'));
        if ($id === null || $term === null || $matchMode === null) {
            $resArr['msgArr'][] = 'Valid id, term, and match_mode are required.';
            return $resArr;
        }
        $normalized = $this->normalizeString($term);
        if ($normalized === '' || mb_strlen($normalized, 'UTF-8') < 2) {
            $resArr['msgArr'][] = 'Restricted term must contain at least 2 searchable characters.';
            return $resArr;
        }
        $dup = $this->dao->findDuplicate($this->db, $normalized, $matchMode, $id);
        if ($dup['status'] !== 'SUCCESS') {
            return $this->propagateFailure($dup, 'BlacklistServices::updateEntry');
        }
        if ($dup['data'] !== []) {
            $resArr['msgArr'][] = 'Another entry with this restricted term and matching mode already exists.';
            return $resArr;
        }
        $isActive = isset($actionData['is_active']) ? ((int) (bool) $actionData['is_active']) : 1;
        $notes = $this->nullableText($actionData['notes'] ?? null, 500);

        $updated = $this->dao->updateEntry($this->db, $id, $term, $normalized, $matchMode, $isActive, $notes, $adminId);
        if ($updated['status'] === 'SUCCESS') {
            $this->invalidateCache();
        }
        return $updated;
    }

    private function toggleEntry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->adminContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'BlacklistServices::toggleEntry');
        }
        $id = $this->positiveInt($actionData['id'] ?? null);
        if ($id === null) {
            $resArr['msgArr'][] = 'Valid blacklist entry id is required.';
            return $resArr;
        }
        $isActive = isset($actionData['is_active']) ? ((int) (bool) $actionData['is_active']) : 0;
        $res = $this->dao->setEntryActive($this->db, $id, $isActive, (int) $context['data']['user_id']);
        if ($res['status'] === 'SUCCESS') {
            $this->invalidateCache();
        }
        return $res;
    }

    private function deleteEntry(array $actionData): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $context = $this->adminContext($actionData, 'admin.update');
        if ($context['status'] !== 'SUCCESS') {
            return $this->propagateFailure($context, 'BlacklistServices::deleteEntry');
        }
        $id = $this->positiveInt($actionData['id'] ?? null);
        if ($id === null) {
            $resArr['msgArr'][] = 'Valid blacklist entry id is required.';
            return $resArr;
        }
        $res = $this->dao->softDeleteEntry($this->db, $id, (int) $context['data']['user_id']);
        if ($res['status'] === 'SUCCESS') {
            $this->invalidateCache();
        }
        return $res;
    }

    /**
     * @return array<int, array{id: int, term: string, normalized_term: string, match_mode: string}>
     */
    private function getCachedActiveEntries(): array
    {
        if ($this->memoryCache !== null) {
            return $this->memoryCache;
        }

        $cachePath = $this->cacheFilePath();
        if (is_file($cachePath)) {
            $mtime = @filemtime($cachePath);
            if ($mtime !== false && (time() - $mtime) < self::CACHE_TTL_SECONDS) {
                $raw = @file_get_contents($cachePath);
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $this->memoryCache = $decoded;
                        return $this->memoryCache;
                    }
                }
            }
        }

        $rows = $this->dao->getActiveEntries($this->db);
        $entries = $rows['status'] === 'SUCCESS' && is_array($rows['data']) ? $rows['data'] : [];
        $this->memoryCache = $entries;
        @file_put_contents($cachePath, json_encode($entries, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $entries;
    }

    private function cacheFilePath(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . self::CACHE_FILE_NAME;
    }

    private function adminContext(array $actionData, string $permissionCode): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $principal = $this->principal($actionData);
        if ($principal['status'] !== 'SUCCESS') {
            return $this->propagateFailure($principal, 'BlacklistServices::adminContext');
        }
        $userId = (int) $principal['data']['user_id'];
        $perm = $this->adminDao->hasPlatformPermission($this->db, $userId, $permissionCode);
        if ($perm['status'] !== 'SUCCESS') {
            return $this->propagateFailure($perm, 'BlacklistServices::adminContext');
        }
        if ($perm['data'] === []) {
            $resArr['msgArr'][] = 'Platform admin permission is required to manage blacklisted words.';
            return $resArr;
        }
        return ['status' => 'SUCCESS', 'msgArr' => [], 'data' => ['user_id' => $userId]];
    }

    private function principal(array $actionData): array
    {
        return $this->authServices->getAuth([
            'actionType' => 'getPrincipal',
            'actionData' => ['action' => 'getPrincipal', '_accessToken' => (string) ($actionData['_accessToken'] ?? '')],
        ]);
    }

    private function normalizeMatchMode(string $raw, bool $allowEmpty = false): ?string
    {
        $mode = strtoupper(trim($raw));
        if ($allowEmpty && $mode === '') {
            return '';
        }
        return in_array($mode, self::MATCH_MODES, true) ? $mode : null;
    }

    private function requiredText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $clean = trim((string) $value);
        return ($clean === '' || mb_strlen($clean, 'UTF-8') > $maxLength) ? null : $clean;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $clean = trim((string) $value);
        return $clean === '' ? null : mb_substr($clean, 0, $maxLength, 'UTF-8');
    }

    private function filterText(mixed $value, int $maxLength): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $maxLength, 'UTF-8') : '';
    }

    private function positiveInt(mixed $value): ?int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT);
        return $n !== false && $n > 0 ? (int) $n : null;
    }

    private function propagateFailure(array $downstream, string $context): array
    {
        $resArr = [
            'status' => $downstream['status'] ?? 'FAILED',
            'msgArr' => is_array($downstream['msgArr'] ?? null) ? $downstream['msgArr'] : [],
            'data' => [],
        ];
        if ($resArr['msgArr'] === []) {
            $resArr['msgArr'][] = $context . ' failed.';
        }
        return $resArr;
    }
}
