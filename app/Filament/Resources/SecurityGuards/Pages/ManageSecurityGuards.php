<?php

namespace App\Filament\Resources\SecurityGuards\Pages;

use App\Filament\Resources\SecurityGuards\SecurityGuardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSecurityGuards extends ManageRecords
{
    protected static string $resource = SecurityGuardResource::class;

    protected ?string $subheading = 'Petugas dari vendor, terpisah dari data karyawan, cuti, dan payroll.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah petugas'),
        ];
    }
}
