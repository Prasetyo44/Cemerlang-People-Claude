<?php

namespace App\Notifications;

use App\Enums\RequestStatus;
use App\Models\EmployeeRequest;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu pemohon bahwa pengajuannya sudah disetujui atau ditolak.
 */
class RequestDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public EmployeeRequest $employeeRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $request = $this->employeeRequest;
        $notification = FilamentNotification::make()
            ->title("{$request->kind->getLabel()} {$request->code} {$request->status->getLabel()}");

        return ($request->status === RequestStatus::Approved ? $notification->success() : $notification->danger())
            ->getDatabaseMessage();
    }
}
