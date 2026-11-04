<?php

namespace App\Filament\Resources\SupplierVehicleChecks\Pages;

use App\Filament\Resources\SupplierVehicleChecks\SupplierVehicleCheckResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplierVehicleChecks extends ManageRecords
{
    protected static string $resource = SupplierVehicleCheckResource::class;

    protected ?string $subheading = 'Kendaraan supplier yang datang mengirim barang: jam masuk, plat nomor, sopir, PT supplier, barang, dan jam keluar. Bisa juga dicatat dari aplikasi HP security.';

    protected function getHeaderActions(): array
    {
        return [SupplierVehicleCheckResource::arriveAction()];
    }
}
