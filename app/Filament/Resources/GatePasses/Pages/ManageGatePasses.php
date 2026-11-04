<?php

namespace App\Filament\Resources\GatePasses\Pages;

use App\Filament\Resources\GatePasses\GatePassResource;
use Filament\Resources\Pages\ManageRecords;

class ManageGatePasses extends ManageRecords
{
    protected static string $resource = GatePassResource::class;

    protected ?string $subheading = 'Catatan pos security untuk orang dan kendaraan yang keluar perusahaan: dinas luar, izin keluar, pengiriman barang. Bisa juga dicatat dari aplikasi HP security.';

    protected function getHeaderActions(): array
    {
        return [GatePassResource::permitsAction(), GatePassResource::checkOutAction()];
    }
}
