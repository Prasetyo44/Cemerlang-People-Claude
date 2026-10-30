<?php

namespace App\Notifications;

use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Memberi tahu karyawan bahwa ada pengumuman baru untuknya.
 */
class AnnouncementPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Announcement $announcement) {}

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
            ->title('Pengumuman: '.$this->announcement->title)
            ->body(Str::limit($this->announcement->body, 120))
            ->icon('heroicon-o-megaphone')
            ->info()
            ->actions([Action::make('open')->label('Baca')->url(AnnouncementResource::getUrl('view', ['record' => $this->announcement]))])
            ->getDatabaseMessage();
    }
}
