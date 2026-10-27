<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Enums\AttendanceSource;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Attendance $record
 */
class EditAttendance extends EditRecord
{
    protected static string $resource = AttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $changedIn = ($data['check_in_at'] ?? null) != $this->record->check_in_at?->format('Y-m-d H:i:s');
        $changedOut = ($data['check_out_at'] ?? null) != $this->record->check_out_at?->format('Y-m-d H:i:s');

        return [
            ...$data,
            'is_locked' => true,
            'check_in_source' => $changedIn ? AttendanceSource::Manual : $this->record->check_in_source,
            'check_out_source' => $changedOut ? AttendanceSource::Manual : $this->record->check_out_source,
        ];
    }
}
