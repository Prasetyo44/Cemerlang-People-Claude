<?php

namespace App\Filament\Resources\Review360Cycles\Pages;

use App\Filament\Resources\Review360Cycles\Review360CycleResource;
use Filament\Resources\Pages\ViewRecord;

class ViewReview360Cycle extends ViewRecord
{
    protected static string $resource = Review360CycleResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return Review360CycleResource::workflowActions();
    }
}
