<?php

namespace App\Notifications;

use App\Contracts\Approvable;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu penyetuju bahwa ada pengajuan yang menunggu keputusannya.
 */
class ApprovalNeeded extends Notification implements ShouldQueue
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

        return FilamentNotification::make()
            ->title("{$subject->approvalKind()->getLabel()} menunggu persetujuan Anda")
            ->body("{$subject->approvalRequester()->name} · {$subject->code}")
            ->actions([Action::make('open')->label('Buka')->url($subject->approvalUrl())])
            ->warning()
            ->getDatabaseMessage();
    }
}
