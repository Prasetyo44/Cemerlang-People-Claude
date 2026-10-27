<?php

namespace App\Filament\Resources\CustomerVisits\Pages;

use App\Filament\Resources\CustomerVisits\CustomerVisitResource;
use App\Filament\Resources\CustomerVisits\Tables\CustomerVisitsTable;
use Filament\Resources\Pages\ListRecords;

class ListCustomerVisits extends ListRecords
{
    protected static string $resource = CustomerVisitResource::class;

    protected ?string $subheading = 'Kunjungan dikirim dari aplikasi Android. Pilih periode mingguan, bulanan, atau tahunan lewat tombol filter.';

    protected function getHeaderActions(): array
    {
        return [
            CustomerVisitsTable::downloadAction(),
        ];
    }
}
