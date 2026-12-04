<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Interfaces;

interface IBlacklistServicesV1
{
    public function getBlacklist(array $input): array;

    public function manageBlacklist(array $input): array;
}
