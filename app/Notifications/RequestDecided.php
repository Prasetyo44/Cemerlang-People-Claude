<?php

namespace App\Notifications;

use App\Contracts\Approvable;
use App\Enums\RequestStatus;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu pemohon bahwa pengajuannya sudah disetujui atau ditolak.
 */
class RequestDecided extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Approvable&Model  $subject
     */
    public function __construct(public Model $subject) {}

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
        /** @var Approvable&Model $subject */
        $subject = $this->subject;
        $notification = FilamentNotification::make()
            ->title("{$subject->approvalKind()->getLabel()} {$subject->code} {$subject->status->getLabel()}")
            ->actions([Action::make('open')->label('Buka')->url($subject->approvalUrl())]);

        return ($subject->status === RequestStatus::Approved ? $notification->success() : $notification->danger())
            ->getDatabaseMessage();
    }
}
