<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Services\Implementations;

use App\Modules\Api\V1\Dto\In\NotificationInDto;
use App\Modules\Api\V1\Services\Interfaces\INotificationServicesV1;
use App\Services\Interfaces\INotificationServices;
use App\Utils\InDtoObjectFactory;
use Throwable;

final readonly class NotificationServicesV1 implements INotificationServicesV1
{
    public function __construct(private INotificationServices $services) {}

    public function getNotifications(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(NotificationInDto::class, $input);
            $resArr = $this->services->getNotifications($dto->notificationParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Notification input mapping failed.';
        }
        return $resArr;
    }

    public function manageNotifications(array $input): array
    {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        try {
            $dto = InDtoObjectFactory::create(NotificationInDto::class, $input);
            $resArr = $this->services->manageNotifications($dto->notificationParam);
        } catch (Throwable) {
            $resArr['status'] = 'EXCEPTION';
            $resArr['msgArr'][] = 'Notification input mapping failed.';
        }
        return $resArr;
    }
}
