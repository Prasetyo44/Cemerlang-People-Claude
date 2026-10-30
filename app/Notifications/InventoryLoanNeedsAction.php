<?php

namespace App\Notifications;

use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Models\InventoryLoan;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu pihak berikutnya dalam alur peminjaman inventaris (pejabat, penyerah, peminjam, atau pembuat).
 */
class InventoryLoanNeedsAction extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public InventoryLoan $loan, public string $message) {}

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
            ->title("Peminjaman {$this->loan->code}: {$this->message}")
            ->body($this->loan->quantity.' '.$this->loan->item->unit.' '.$this->loan->item->name)
            ->icon('heroicon-o-archive-box')
            ->info()
            ->actions([Action::make('open')->label('Buka')->url(InventoryLoanResource::getUrl('view', ['record' => $this->loan]))])
            ->getDatabaseMessage();
    }
}
