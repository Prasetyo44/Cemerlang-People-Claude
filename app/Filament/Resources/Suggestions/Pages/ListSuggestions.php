<?php

namespace App\Filament\Resources\Suggestions\Pages;

use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Services\SuggestionService;
use Filament\Resources\Pages\ListRecords;

class ListSuggestions extends ListRecords
{
    protected static string $resource = SuggestionResource::class;

    public function getSubheading(): ?string
    {
        return SuggestionService::canHandle(auth()->user())
            ? 'Saran dari karyawan. Saran anonim memang tidak menyimpan nama pengirim, jadi tidak bisa dilacak siapa pun.'
            : 'Sampaikan saran, ide, atau keluhan. Pilih "Kirim tanpa nama" bila tidak ingin diketahui; simpan kode lacaknya untuk melihat tanggapan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            SuggestionResource::checkCodeAction(),
            SuggestionResource::submitAction(),
        ];
    }
}
