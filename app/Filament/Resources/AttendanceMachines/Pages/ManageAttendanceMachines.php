<?php

namespace App\Filament\Resources\AttendanceMachines\Pages;

use App\Filament\Resources\AttendanceMachines\AttendanceMachineResource;
use App\Models\AttendanceMachine;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAttendanceMachines extends ManageRecords
{
    protected static string $resource = AttendanceMachineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->after(function (AttendanceMachine $record): void {
                    Notification::make()
                        ->title('Mesin terdaftar')
                        ->body('Kunci program penghubung (salin sekarang, hanya ditampilkan sekali): '.$record->rotateApiKey())
                        ->persistent()
                        ->success()
                        ->send();
                }),
        ];
    }
}
