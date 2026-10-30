<?php

namespace App\Notifications;

use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use App\Models\PurchaseRequest;
use App\Services\RepairTicketService;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu pihak berikutnya dalam alur purchase (atasan, GM/Direksi, HRD/GA, pemohon, atau PIC tiket).
 */
class PurchaseNeedsAction extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PurchaseRequest $purchase, public string $message) {}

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
            ->title("Purchase {$this->purchase->code}: {$this->message}")
            ->body($this->purchase->purpose.' · '.RepairTicketService::rupiah($this->purchase->total))
            ->icon('heroicon-o-shopping-cart')
            ->info()
            ->actions([Action::make('open')->label('Buka')->url(PurchaseRequestResource::getUrl('view', ['record' => $this->purchase]))])
            ->getDatabaseMessage();
    }
}
