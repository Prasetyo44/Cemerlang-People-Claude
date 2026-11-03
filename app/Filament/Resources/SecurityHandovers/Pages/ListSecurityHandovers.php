<?php

namespace App\Filament\Resources\SecurityHandovers\Pages;

use App\Filament\Pages\SecuritySchedulePage;
use App\Filament\Resources\SecurityHandovers\SecurityHandoverResource;
use App\Models\SecurityHandover;
use App\Services\SecurityHandoverService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSecurityHandovers extends ListRecords
{
    protected static string $resource = SecurityHandoverResource::class;

    protected ?string $subheading = 'Buku mutasi pos jaga: petugas, kondisi barang inventaris, uraian kegiatan per jam, dan tanda terima antar shift.';

    protected function getHeaderActions(): array
    {
        $active = app(SecurityHandoverService::class)->activeFor(auth()->user()->securityGuard?->branch_id);

        return [
            Action::make('schedule')->label('Jadwal jaga')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                ->url(SecuritySchedulePage::getUrl())
                ->visible(SecuritySchedulePage::canAccess()),
            Action::make('openActive')->label($active?->isOpen() ? 'Buka buku jaga saat ini' : 'Terima tugas')
                ->icon(Heroicon::OutlinedBookOpen)
                ->visible(auth()->user()->can('create', SecurityHandover::class) && $active !== null)
                ->url($active === null ? null : SecurityHandoverResource::getUrl('view', ['record' => $active])),
            SecurityHandoverResource::startAction(),
        ];
    }
}
