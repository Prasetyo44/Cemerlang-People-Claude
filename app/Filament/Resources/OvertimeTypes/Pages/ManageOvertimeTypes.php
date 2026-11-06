<?php

namespace App\Filament\Resources\OvertimeTypes\Pages;

use App\Filament\Resources\OvertimeTypes\OvertimeTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageOvertimeTypes extends ManageRecords
{
    protected static string $resource = OvertimeTypeResource::class;

    public function getSubheading(): string
    {
        return 'Tiap jenis lembur punya cara hitung sendiri. Kepala bagian memilih jenisnya saat membuat SPL. Diatur HRD dan Tim IT.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
