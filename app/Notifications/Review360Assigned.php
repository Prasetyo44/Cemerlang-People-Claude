<?php

namespace App\Notifications;

use App\Filament\Pages\MyReview360;
use App\Models\Review360Cycle;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu karyawan bahwa ia diminta menilai rekan kerja dalam penilaian 360.
 */
class Review360Assigned extends Notification
{
    use Queueable;

    public function __construct(public Review360Cycle $cycle, public int $count) {}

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
            ->title('Anda diminta mengisi penilaian 360')
            ->body($this->count.' orang perlu Anda nilai untuk "'.$this->cycle->name.'", paling lambat '.$this->cycle->deadline->translatedFormat('j F Y').'. Nama Anda tidak ditampilkan kepada yang dinilai.')
            ->icon('heroicon-o-users')
            ->warning()
            ->actions([Action::make('open')->label('Isi penilaian')->url(MyReview360::getUrl())])
            ->getDatabaseMessage();
    }
}
