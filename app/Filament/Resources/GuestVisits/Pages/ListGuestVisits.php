<?php

namespace App\Filament\Resources\GuestVisits\Pages;

use App\Filament\Resources\GuestVisits\GuestVisitResource;
use Filament\Resources\Pages\ListRecords;

class ListGuestVisits extends ListRecords
{
    protected static string $resource = GuestVisitResource::class;

    protected ?string $subheading = 'Customer yang datang ke perusahaan. Customer bisa mengisi sendiri lewat form website; hanya HRD dan Tim IT yang bisa melihat dan mengubah data ini.';

    protected function getHeaderActions(): array
    {
        return [
            GuestVisitResource::formLinkAction(),
            GuestVisitResource::formSettingsAction(),
            GuestVisitResource::createAction(),
        ];
    }
}
