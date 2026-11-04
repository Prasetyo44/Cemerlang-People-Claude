<?php

namespace App\Filament\Resources\EmployeeLoans\Pages;

use App\Filament\Resources\EmployeeLoans\EmployeeLoanResource;
use Filament\Resources\Pages\ManageRecords;

class ManageEmployeeLoans extends ManageRecords
{
    protected static string $resource = EmployeeLoanResource::class;

    protected ?string $subheading = 'Kasbon disetujui Direksi, lalu cicilannya dipotong otomatis dari slip gaji sampai lunas.';

    protected function getHeaderActions(): array
    {
        return [EmployeeLoanResource::submitAction()];
    }
}
