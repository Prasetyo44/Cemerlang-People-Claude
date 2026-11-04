<?php

namespace App\Filament\Resources\GuestVisits\Pages;

use App\Enums\GuestVisitStatus;
use App\Filament\Resources\GuestVisits\GuestVisitResource;
use App\Models\GuestVisit;
use Filament\Resources\Pages\ViewRecord;

class ViewGuestVisit extends ViewRecord
{
    protected static string $resource = GuestVisitResource::class;

    public function getTitle(): string
    {
        /** @var GuestVisit $record */
        $record = $this->getRecord();

        return 'Kunjungan '.$record->company_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            GuestVisitResource::statusAction(GuestVisitStatus::Cancelled),
            GuestVisitResource::editAction(),
            GuestVisitResource::statusAction(GuestVisitStatus::Arrived),
            GuestVisitResource::statusAction(GuestVisitStatus::Finished),
        ];
    }
}
