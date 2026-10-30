<?php

namespace App\Jobs;

use App\Models\UserDevice;
use App\Services\PushSender;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Satu kiriman push ke HP. Dijalankan setelah halaman selesai dimuat, supaya pengumuman ke ratusan karyawan tidak membuat layar menunggu.
 */
class SendPushNotification
{
    use Dispatchable;

    /**
     * @param  array<string, string>  $data
     */
    public function __construct(public int $deviceId, public string $title, public ?string $body, public array $data) {}

    public function handle(PushSender $sender): void
    {
        $device = UserDevice::query()->find($this->deviceId);

        if ($device !== null) {
            $sender->send($device, $this->title, $this->body, $this->data);
        }
    }
}
