<?php

namespace App\Filament\Resources\HrLetters\Pages;

use App\Filament\Resources\HrLetters\HrLetterResource;
use Filament\Resources\Pages\ManageRecords;

class ManageHrLetters extends ManageRecords
{
    protected static string $resource = HrLetterResource::class;

    protected ?string $subheading = 'SP 1-3, surat keterangan kerja, dan paklaring. Nomor dan isi standar dibuat otomatis, tinggal cetak dan tanda tangan.';

    protected function getHeaderActions(): array
    {
        return [HrLetterResource::letterheadAction(), HrLetterResource::issueAction()];
    }
}
