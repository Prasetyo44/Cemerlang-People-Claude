<?php

namespace App\Filament\Resources\PurchaseRequests\Pages;

use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPurchaseRequest extends ViewRecord
{
    protected static string $resource = PurchaseRequestResource::class;

    public function getTitle(): string
    {
        return 'Purchase '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return PurchaseRequestResource::workflowActions();
    }
}
