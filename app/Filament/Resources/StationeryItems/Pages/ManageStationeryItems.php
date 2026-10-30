<?php

namespace App\Filament\Resources\StationeryItems\Pages;

use App\Filament\Resources\StationeryItems\StationeryItemResource;
use App\Models\StationeryItem;
use App\Services\StationeryService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Arr;

class ManageStationeryItems extends ManageRecords
{
    protected static string $resource = StationeryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah barang ATK')
                ->createAnother(false)
                ->using(fn (array $data, StationeryService $service): StationeryItem => $service->createItem(
                    Arr::except($data, 'initial_stock'),
                    (int) ($data['initial_stock'] ?? 0),
                    auth()->user(),
                )),
        ];
    }
}
