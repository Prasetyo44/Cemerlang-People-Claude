<?php

namespace App\Filament\Resources\PeriodLocks\Pages;

use App\Filament\Resources\PeriodLocks\PeriodLockResource;
use App\Services\PeriodLockService;
use Filament\Resources\Pages\ManageRecords;

class ManagePeriodLocks extends ManageRecords
{
    protected static string $resource = PeriodLockResource::class;

    protected ?string $subheading = 'Tutup bulan setelah rekap absensi dicek. Bulan yang ditutup tidak bisa diubah sampai dibuka kembali dengan alasan.';

    /**
     * Baris bulan dibuat otomatis untuk bulan berjalan dan 11 bulan sebelumnya.
     */
    public function mount(): void
    {
        parent::mount();

        $service = app(PeriodLockService::class);

        foreach (range(0, 11) as $monthsAgo) {
            $service->forMonth(today()->toImmutable()->startOfMonth()->subMonths($monthsAgo));
        }
    }
}
