<?php

namespace App\Jobs;

use App\Services\FcmPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * @param  array<int>  $userIds
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $userIds,
        public string $title,
        public string $body,
        public array $data = []
    ) {}

    public function handle(FcmPushService $pushService): void
    {
        $pushService->sendToUserIds(
            $this->userIds,
            $this->title,
            $this->body,
            $this->data
        );
    }
}
