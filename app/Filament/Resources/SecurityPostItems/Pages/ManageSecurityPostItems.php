<?php

namespace App\Filament\Resources\SecurityPostItems\Pages;

use App\Filament\Resources\SecurityPostItems\SecurityPostItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSecurityPostItems extends ManageRecords
{
    protected static string $resource = SecurityPostItemResource::class;

    protected ?string $subheading = 'Barang yang diperiksa petugas setiap serah terima jaga. Kondisinya dicatat di buku jaga masing-masing shift.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah barang'),
        ];
    }
}
