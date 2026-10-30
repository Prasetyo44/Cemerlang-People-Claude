<?php

namespace App\Filament\Resources\CollectiveLeaves\Pages;

use App\Filament\Resources\CollectiveLeaves\CollectiveLeaveResource;
use Filament\Resources\Pages\ViewRecord;

class ViewCollectiveLeave extends ViewRecord
{
    protected static string $resource = CollectiveLeaveResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            CollectiveLeaveResource::cancelAction(),
        ];
    }
}
