<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

interface IBlacklistServices
{
    public function getBlacklist(array $blacklistParam): array;

    public function manageBlacklist(array $blacklistParam): array;

    /**
     * Validate a map of [fieldName => ?string] against active blacklisted words/phrases.
     *
     * @param array<string, string|null> $fields
     * @return array{valid: bool, code?: string, message?: string, errors: array<string, array<string, mixed>>}
     */
    public function validateFields(array $fields): array;

    /**
     * Build a standard BBG FAILED $resArr payload from a failed validateFields() result.
     */
    public function buildFailureResponse(array $validation): array;
}
