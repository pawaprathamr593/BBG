<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

interface INotificationServices
{
    public function getNotifications(array $notificationParam): array;

    public function manageNotifications(array $notificationParam): array;

    /**
     * Central server-side event notification dispatcher (persists in-app + dispatches VAPID Web Push).
     */
    public function dispatchEvent(array $event): void;
}
