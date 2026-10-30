<?php

namespace App\Filament\Resources\PayrollAdjustments\Pages;

use App\Filament\Resources\PayrollAdjustments\PayrollAdjustmentResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollAdjustments extends ManageRecords
{
    protected static string $resource = PayrollAdjustmentResource::class;

    protected ?string $subheading = 'Slip yang sudah dikonfirmasi tidak diubah. Kekurangan atau kelebihan bayar diselesaikan di slip periode berikutnya.';

    protected function getHeaderActions(): array
    {
        return [PayrollAdjustmentResource::createAction()];
    }
}
