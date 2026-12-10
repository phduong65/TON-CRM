<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\Notification;
use App\Services\PushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendHrPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $notificationId) {}

    public function handle(PushNotificationService $push): void
    {
        $notification = Notification::find($this->notificationId);
        if ($notification?->type === 'hr_announcement') {
            $id = $notification->data['announcement_id'] ?? null;
            if (! $id || ! Announcement::whereKey($id)->where('status', 'sent')->exists()) {
                return;
            }
        }
        if ($notification) {
            $push->sendToUser($notification->user_id, $notification->title, $notification->body ?? '',
                [...($notification->data ?? []), 'type' => $notification->type], $notification->actionUrl());
        }
    }
}
