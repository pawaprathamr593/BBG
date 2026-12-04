<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Implementations;

use App\Modules\Api\V1\Dto\In\BlacklistInDto;
use App\Modules\Api\V1\Services\Interfaces\IBlacklistServicesV1;
use App\Services\Interfaces\IBlacklistServices;
use App\Utils\InDtoObjectFactory;
use Throwable;

final readonly class BlacklistServicesV1 implements IBlacklistServicesV1
{
    public function __construct(private IBlacklistServices $services) {}

    public function getBlacklist(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(BlacklistInDto::class, $input);
            $resArr = $this->services->getBlacklist($dto->blacklistParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Blacklist input mapping failed.';
        }
        return $resArr;
    }

    public function manageBlacklist(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(BlacklistInDto::class, $input);
            $resArr = $this->services->manageBlacklist($dto->blacklistParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Blacklist input mapping failed.';
        }
        return $resArr;
    }
}
