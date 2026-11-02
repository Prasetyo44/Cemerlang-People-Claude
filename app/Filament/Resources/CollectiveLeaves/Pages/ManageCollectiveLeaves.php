<?php

namespace App\Filament\Resources\CollectiveLeaves\Pages;

use App\Filament\Resources\CollectiveLeaves\CollectiveLeaveResource;
use App\Models\CollectiveLeave;
use App\Services\CollectiveLeaveService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCollectiveLeaves extends ManageRecords
{
    protected static string $resource = CollectiveLeaveResource::class;

    public function getSubheading(): string
    {
        return 'Libur bersama perusahaan yang memotong saldo cuti tahunan. Saldo dikembalikan bila dibatalkan sebelum tanggalnya.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat cuti bersama')
                ->modalWidth('xl')
                ->createAnother(false)
                ->successNotificationTitle('Cuti bersama disimpan, saldo cuti karyawan sudah dipotong')
                ->using(fn (array $data, CollectiveLeaveService $service): CollectiveLeave => $service->create(
                    $data['name'],
                    array_values($data['dates'] ?? []),
                    auth()->user(),
                    (bool) ($data['announce'] ?? true),
                )),
        ];
    }
}
