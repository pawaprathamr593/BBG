<?php

declare(strict_types=1);

use App\Modules\Api\V1\Services\Implementations\ModerationServicesV1;
use App\Modules\Api\V1\Services\Interfaces\IModerationServicesV1;
use App\Services\Implementations\ModerationServices;
use App\Services\Interfaces\IModerationServices;

return [
    IModerationServices::class => ModerationServices::class,
    IModerationServicesV1::class => ModerationServicesV1::class,
];
