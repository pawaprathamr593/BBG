<?php

declare(strict_types=1);

use App\Modules\Api\V1\Services\Implementations\NotificationServicesV1;
use App\Modules\Api\V1\Services\Interfaces\INotificationServicesV1;
use App\Services\Implementations\NotificationServices;
use App\Services\Interfaces\INotificationServices;

return [
    INotificationServices::class => NotificationServices::class,
    INotificationServicesV1::class => NotificationServicesV1::class,
];
