<?php

namespace App\Filament\Resources\SafetyIncidents\Pages;

use App\Filament\Resources\SafetyIncidents\SafetyIncidentResource;
use App\Services\SafetyService;
use Filament\Resources\Pages\ListRecords;

class ListSafetyIncidents extends ListRecords
{
    protected static string $resource = SafetyIncidentResource::class;

    public function getSubheading(): ?string
    {
        if (! SafetyService::seesAll(auth()->user())) {
            return null;
        }

        $stats = SafetyService::stats();
        $days = $stats['days_without_lost_time'] === null
            ? 'Belum pernah ada kecelakaan yang menghentikan kerja'
            : $stats['days_without_lost_time'].' hari tanpa kecelakaan yang menghentikan kerja';

        return $days.' · Tahun ini: '.$stats['this_year'].' kecelakaan, '.$stats['near_miss'].' hampir celaka, '.$stats['lost_days'].' hari kerja hilang · '.$stats['open'].' laporan belum selesai';
    }

    protected function getHeaderActions(): array
    {
        return [
            SafetyIncidentResource::reportAction(),
        ];
    }
}
