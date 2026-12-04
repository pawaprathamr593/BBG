<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Implementations;

use App\Modules\Api\V1\Dto\In\ModerationInDto;
use App\Modules\Api\V1\Services\Interfaces\IModerationServicesV1;
use App\Services\Interfaces\IModerationServices;
use App\Utils\InDtoObjectFactory;
use Throwable;

final readonly class ModerationServicesV1 implements IModerationServicesV1
{
    public function __construct(private IModerationServices $services) {}

    public function getModeration(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(ModerationInDto::class, $input);
            $resArr = $this->services->getModeration($dto->moderationParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Moderation input mapping failed.';
        }
        return $resArr;
    }

    public function manageModeration(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(ModerationInDto::class, $input);
            $resArr = $this->services->manageModeration($dto->moderationParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Moderation input mapping failed.';
        }
        return $resArr;
    }
}
