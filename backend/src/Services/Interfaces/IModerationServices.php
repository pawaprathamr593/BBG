<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

interface IModerationServices
{
    public function getModeration(array $moderationParam): array;

    public function manageModeration(array $moderationParam): array;
}
