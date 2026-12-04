<?php

declare(strict_types=1);

use App\Modules\Api\V1\Services\Implementations\BlacklistServicesV1;
use App\Modules\Api\V1\Services\Interfaces\IBlacklistServicesV1;
use App\Services\Implementations\BlacklistServices;
use App\Services\Interfaces\IBlacklistServices;

return [
    IBlacklistServices::class => BlacklistServices::class,
    IBlacklistServicesV1::class => BlacklistServicesV1::class,
];
