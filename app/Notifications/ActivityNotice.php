<?php

namespace App\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan umum satu baris: Bon ATK, reimbursement dibayar, SPL disetujui, slip gaji, dan sejenisnya.
 */
class ActivityNotice extends Notification
{
    use Queueable;

    /**
     * @param  'success'|'danger'|'info'|'warning'  $status
     */
    public function __construct(
        public string $title,
        public ?string $body,
        public ?string $url,
        public string $icon = 'heroicon-o-bell',
        public string $status = 'info',
    ) {}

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
        $notification = FilamentNotification::make()
            ->title($this->title)
            ->body($this->body)
            ->icon($this->icon)
            ->status($this->status);

        if ($this->url !== null) {
            $notification->actions([Action::make('open')->label('Buka')->url($this->url)]);
        }

        return $notification->getDatabaseMessage();
    }
}
