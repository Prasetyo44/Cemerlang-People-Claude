<?php

namespace App\Filament\Resources\PerformanceReviews\Pages;

use App\Filament\Resources\PerformanceReviews\PerformanceReviewResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPerformanceReview extends ViewRecord
{
    protected static string $resource = PerformanceReviewResource::class;

    public function getTitle(): string
    {
        return 'Kinerja '.$this->getRecord()->employee->name;
    }

    protected function getHeaderActions(): array
    {
        return PerformanceReviewResource::workflowActions();
    }
}
