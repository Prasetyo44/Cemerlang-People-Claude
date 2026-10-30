<?php

namespace App\Listeners;

use App\Http\Resources\NotificationResource;
use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Services\PushSender;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Setiap notifikasi yang masuk lonceng web juga dikirim ke HP karyawan, bila HP-nya sudah mendaftarkan token push.
 */
class SendPushForDatabaseNotification
{
    public function __construct(private PushSender $sender) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! $event->response instanceof DatabaseNotification) {
            return;
        }

        $device = $event->notifiable->device;

        if ($device === null || blank($device->fcm_token) || ! $this->sender->isConfigured()) {
            return;
        }

        $payload = (new NotificationResource($event->response))->resolve();

        SendPushNotification::dispatchAfterResponse($device->id, $payload['title'], $payload['body'], array_filter([
            'notification_id' => $payload['id'],
            'screen' => $payload['screen'],
        ]));
    }
}
