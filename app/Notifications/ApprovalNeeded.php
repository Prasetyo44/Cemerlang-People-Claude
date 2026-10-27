<?php

namespace App\Notifications;

use App\Models\EmployeeRequest;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu penyetuju bahwa ada pengajuan yang menunggu keputusannya.
 */
class ApprovalNeeded extends Notification implements ShouldQueue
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
        $request = $this->employeeRequest->loadMissing('employee');

        return FilamentNotification::make()
            ->title("{$request->kind->getLabel()} menunggu persetujuan Anda")
            ->body("{$request->employee->name} · {$request->code}")
            ->warning()
            ->getDatabaseMessage();
    }
}
