<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Interfaces;

interface INotificationServicesV1
{
    public function getNotifications(array $input): array;

    public function manageNotifications(array $input): array;
}
