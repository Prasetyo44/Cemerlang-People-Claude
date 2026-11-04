<?php

namespace App\Filament\Resources\TechnicianReports\Pages;

use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use App\Models\TechnicianReport;
use App\Services\TechnicianReportService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewTechnicianReport extends ViewRecord
{
    protected static string $resource = TechnicianReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TechnicianReportResource::printAction(),
            EditAction::make()->label('Ubah'),
            Action::make('delete')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->visible(fn (TechnicianReport $record): bool => auth()->user()->can('delete', $record))
                ->requiresConfirmation()
                ->modalHeading('Hapus laporan ini?')
                ->modalDescription('Laporan, foto, dan tanda tangan customer akan dihapus permanen.')
                ->action(function (TechnicianReport $record, TechnicianReportService $service): void {
                    $service->delete($record);
                    Notification::make()->title('Laporan dihapus')->success()->send();
                    $this->redirect(TechnicianReportResource::getUrl('index'));
                }),
        ];
    }
}
