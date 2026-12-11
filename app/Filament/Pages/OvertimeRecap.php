<?php

namespace App\Filament\Pages;

use App\Enums\OvertimeTiming;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\OvertimeParticipant;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\OvertimeCostReport;
use App\Services\ReportExport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Rekap lembur per karyawan dari SPL yang disetujui, untuk HRD dan Direksi (bahan payroll).
 */
class OvertimeRecap extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $slug = 'rekap-lembur';

    protected static ?string $navigationLabel = 'Rekap Lembur';

    protected static ?string $title = 'Rekap Lembur';

    protected static ?int $navigationSort = 40;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)) && MenuAccess::allows($user, 'overtime');
    }

    /** @var array<int, array{type: string, tariff: string, hourly_rate: int, pay: int, meal: int, total: int, missing_rate: bool}> */
    private array $costs = [];

    public function getSubheading(): string
    {
        return 'Biaya lembur = upah lembur (sesuai jenis lembur dan tarif di Data Gaji) + uang makan. Hanya SPL yang sudah disetujui.';
    }

    /**
     * @return array{type: string, tariff: string, hourly_rate: int, pay: int, meal: int, total: int, missing_rate: bool}
     */
    public function cost(OvertimeParticipant $participant): array
    {
        return $this->costs[$participant->getKey()] ??= app(OvertimeCostReport::class)->costFor($participant);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadExcel')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (ReportExport $export): BinaryFileResponse {
                    [$start, $end, $departmentId] = $this->period();

                    return response()->download($export->write(ReportExport::OVERTIME, $start, $end, $departmentId), $export->fileName(ReportExport::OVERTIME, $start, $end), [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])->deleteFileAfterSend();
                }),
            Action::make('print')
                ->label('Cetak / PDF')
                ->icon(Heroicon::OutlinedPrinter)
                ->url(function (): string {
                    [$start, , $departmentId] = $this->period();

                    return route('overtime-recap.print', array_filter(['bulan' => $start->format('Y-m'), 'departemen' => $departmentId]));
                }, shouldOpenInNewTab: true),
        ];
    }

    /**
     * Bulan dan departemen yang sedang dipilih di filter tabel.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?int}
     */
    public function period(): array
    {
        $month = $this->tableFilters['month']['value'] ?? null;
        $start = CarbonImmutable::createFromFormat('!Y-m', filled($month) ? (string) $month : now()->format('Y-m'))->startOfMonth();
        $department = $this->tableFilters['department']['value'] ?? null;

        return [$start, $start->endOfMonth()->startOfDay(), filled($department) ? (int) $department : null];
    }

    private function costSummary(): string
    {
        $report = app(OvertimeCostReport::class);
        $totals = $report->totals($this->getFilteredTableQuery()->get());
        $rupiah = fn (int $amount): string => 'Rp'.number_format($amount, 0, ',', '.');

        return "Total {$totals['count']} peserta · upah lembur {$rupiah($totals['pay'])} · uang makan {$rupiah($totals['meal'])} · total biaya lembur {$rupiah($totals['total'])}"
            .($totals['missing_rate'] > 0 ? " · {$totals['missing_rate']} baris tarif lembur belum diisi" : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => OvertimeCostReport::query())
            ->description(fn (): string => $this->costSummary())
            ->defaultSort('overtime_requests.work_date', 'desc')
            ->groups([
                Group::make('employee.name')->label('Karyawan')->collapsible(),
            ])
            ->defaultGroup('employee.name')
            ->columns([
                TextColumn::make('employee.nik')->label('NIK')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('employee.name')->label('Nama')->searchable(),
                TextColumn::make('employee.department.name')->label('Departemen')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('work_date')->label('Tanggal')->date('d M Y'),
                TextColumn::make('timing')->label('Jenis')
                    ->formatStateUsing(fn (string $state): string => OvertimeTiming::from($state)->getLabel()),
                TextColumn::make('overtime_type')->label('Jenis lembur')
                    ->state(fn (OvertimeParticipant $record): string => $this->cost($record)['type'])
                    ->description(fn (OvertimeParticipant $record): string => $this->cost($record)['tariff']),
                TextColumn::make('code')->label('SPL')
                    ->url(fn (OvertimeParticipant $record): ?string => $record->overtimeRequest !== null && OvertimeRequestResource::canView($record->overtimeRequest) ? OvertimeRequestResource::getUrl('view', ['record' => $record->overtime_request_id]) : null),
                TextColumn::make('actual_minutes')->label('Menit')->toggleable(isToggledHiddenByDefault: true)->summarize(Sum::make()->label('')),
                TextColumn::make('paid_hours')->label('Jam')->summarize(Sum::make()->label('')),
                TextColumn::make('multiplier')->label('Kali')->formatStateUsing(fn ($state): string => '×'.rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('quantity')->label('Hasil')->placeholder('-')
                    ->formatStateUsing(fn ($state, OvertimeParticipant $record): string => rtrim(rtrim((string) $state, '0'), '.').' '.($record->overtimeRequest->overtimeType?->unit_label ?? '')),
                TextColumn::make('overtime_pay')->label('Upah lembur')
                    ->state(fn (OvertimeParticipant $record): int => $this->cost($record)['pay'])
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->color(fn (OvertimeParticipant $record): ?string => $this->cost($record)['missing_rate'] ? 'warning' : null)
                    ->tooltip(fn (OvertimeParticipant $record): ?string => $this->cost($record)['missing_rate'] ? 'Tarif lembur per jam di Data Gaji belum diisi.' : null),
                TextColumn::make('meal_allowance')->label('Uang makan')->money('IDR', locale: 'id', decimalPlaces: 0)->summarize(Sum::make()->label('')->money('IDR', locale: 'id', decimalPlaces: 0)),
                TextColumn::make('overtime_total')->label('Total biaya')->weight('bold')
                    ->state(fn (OvertimeParticipant $record): int => $this->cost($record)['total'])
                    ->money('IDR', locale: 'id', decimalPlaces: 0),
                TextColumn::make('calculation_note')->label('Catatan')->placeholder('-')->color('warning'),
            ])
            ->filters([
                SelectFilter::make('month')->label('Bulan')
                    ->options(fn (): array => collect(range(0, 11))->mapWithKeys(fn (int $back): array => [
                        now()->startOfMonth()->subMonths($back)->format('Y-m') => now()->startOfMonth()->subMonths($back)->translatedFormat('F Y'),
                    ])->all())
                    ->default(now()->format('Y-m'))
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $month) => $query
                        ->whereDate('overtime_requests.work_date', '>=', $month.'-01')
                        ->whereDate('overtime_requests.work_date', '<=', date('Y-m-t', strtotime($month.'-01'))))),
                SelectFilter::make('department')->label('Departemen')
                    ->relationship('employee.department', 'name')
                    ->preload(),
            ]);
    }
}
