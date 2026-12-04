<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Interfaces;

interface IModerationServicesV1
{
    public function getModeration(array $input): array;

    public function manageModeration(array $input): array;
}
