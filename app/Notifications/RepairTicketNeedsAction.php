<?php

namespace App\Notifications;

use App\Filament\Resources\RepairTickets\RepairTicketResource;
use App\Models\RepairTicket;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu pihak berikutnya dalam alur tiket perbaikan (teknisi, PIC, atau pemohon).
 */
class RepairTicketNeedsAction extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public RepairTicket $ticket, public string $message) {}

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
            ->title("Tiket {$this->ticket->code}: {$this->message}")
            ->body($this->ticket->asset_name.' · '.$this->ticket->location.' · prioritas '.$this->ticket->priority->getLabel())
            ->icon('heroicon-o-wrench-screwdriver')
            ->info()
            ->actions([Action::make('open')->label('Buka')->url(RepairTicketResource::getUrl('view', ['record' => $this->ticket]))])
            ->getDatabaseMessage();
    }
}
