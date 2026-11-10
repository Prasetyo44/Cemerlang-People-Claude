<?php

namespace App\Filament\Resources\ActivityLogs\Pages;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use Filament\Resources\Pages\ListRecords;

class ListActivityLogs extends ListRecords
{
    protected static string $resource = ActivityLogResource::class;

    public function getSubheading(): string
    {
        return 'Semua perubahan data penting: siapa yang mengubah, kapan, dan nilai lama → nilai baru. Riwayat tidak bisa diubah atau dihapus dari aplikasi.';
    }
}
