<?php

namespace App\Filament\Resources\DepartmentKpis\Pages;

use App\Filament\Pages\DepartmentReport;
use App\Filament\Resources\DepartmentKpis\DepartmentKpiResource;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Services\DepartmentKpiLibrary;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageDepartmentKpis extends ManageRecords
{
    protected static string $resource = DepartmentKpiResource::class;

    public function getSubheading(): string
    {
        return 'Ukuran kinerja tiap departemen. Target bulanan diisi Direksi/IT dan realisasinya diisi Kepala departemen di menu Laporan Departemen. '
            .'KPI "Otomatis" dihitung sendiri dari absensi, lembur, kunjungan, atau laporan teknisi.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('report')->label('Buka Laporan Departemen')->icon(Heroicon::OutlinedPresentationChartBar)->color('gray')
                ->url(DepartmentReport::getUrl()),
            Action::make('applyExamples')->label('Pasang contoh KPI')->icon(Heroicon::OutlinedSparkles)->color('gray')
                ->modalHeading('Pasang contoh KPI')
                ->modalDescription('Contoh dipilih dari nama departemen (Sales, Produksi/Tinta, QC, Teknisi, Finance, HRD, Maintenance, Gudang, dll.) '
                    .'ditambah KPI absensi. KPI yang namanya sudah ada tidak dibuat dua kali. Setelah itu bebas diubah atau dihapus.')
                ->fillForm(fn (): array => [
                    'departments' => Department::query()->where('is_active', true)
                        ->whereNotIn('id', DepartmentKpi::query()->select('department_id'))->pluck('id')->all(),
                ])
                ->schema([
                    CheckboxList::make('departments')->label('Departemen')->required()->columns(2)->bulkToggleable()
                        ->options(fn (): array => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data, DepartmentKpiLibrary $library): void {
                    $created = Department::query()->whereIn('id', $data['departments'])->get()
                        ->sum(fn (Department $department): int => $library->apply($department));

                    Notification::make()->title($created > 0 ? "{$created} contoh KPI dipasang." : 'Semua contoh KPI sudah terpasang.')->success()->send();
                }),
            CreateAction::make()->label('Tambah KPI'),
        ];
    }
}
