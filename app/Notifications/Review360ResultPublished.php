<?php

namespace App\Notifications;

use App\Filament\Pages\MyReview360;
use App\Models\Review360Participant;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu karyawan bahwa hasil penilaian 360-nya sudah terbit.
 */
class Review360ResultPublished extends Notification
{
    use Queueable;

    public function __construct(public Review360Participant $participant) {}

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
        return FilamentNotification::make()
            ->title('Hasil penilaian 360 "'.$this->participant->cycle->name.'" sudah terbit')
            ->body('Lihat rata-rata penilaian dari atasan, rekan, bawahan, dan departemen terkait.')
            ->icon('heroicon-o-users')
            ->success()
            ->actions([Action::make('open')->label('Lihat hasil')->url(MyReview360::getUrl())])
            ->getDatabaseMessage();
    }
}
