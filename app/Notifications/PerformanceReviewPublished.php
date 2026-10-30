<?php

namespace App\Notifications;

use App\Filament\Resources\PerformanceReviews\PerformanceReviewResource;
use App\Models\PerformanceReview;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu karyawan bahwa penilaian kinerjanya sudah terbit.
 */
class PerformanceReviewPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PerformanceReview $review) {}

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
            ->title('Penilaian kinerja '.$this->review->periodLabel().' sudah terbit')
            ->body('Indeks '.$this->review->gradeLabel())
            ->icon('heroicon-o-chart-bar')
            ->success()
            ->actions([Action::make('open')->label('Buka')->url(PerformanceReviewResource::getUrl('view', ['record' => $this->review]))])
            ->getDatabaseMessage();
    }
}
