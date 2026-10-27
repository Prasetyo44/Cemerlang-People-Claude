<?php

namespace App\Filament\Resources\CustomerVisits\Tables;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use App\Models\CustomerVisit;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerVisitsTable
{
    public const PERIOD_WEEK = 'minggu';

    public const PERIOD_MONTH = 'bulan';

    public const PERIOD_YEAR = 'tahun';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->groups([
                Group::make('employee.name')->label('Karyawan')->collapsible(),
                Group::make('category')->label('Kelompok')->collapsible(),
            ])
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (CustomerVisit $record): string => $record->employee->department?->name ?? ''),
                TextColumn::make('category')->label('Kelompok')->badge()
                    ->description(fn (CustomerVisit $record): string => $record->activitiesLabel()),
                TextColumn::make('customer_name')->label('Toko / customer')->searchable()->wrap()
                    ->description(fn (CustomerVisit $record): string => (string) $record->store_code),
                TextColumn::make('outcome')->label('Hasil')->badge(),
                TextColumn::make('follow_up_on')->label('Tindak lanjut')->date('d M Y')->placeholder('-')->sortable(),
            ])
            ->filters([
                Filter::make('period')
                    ->schema([
                        Select::make('period')->label('Periode')
                            ->options([self::PERIOD_WEEK => 'Mingguan (Senin–Minggu)', self::PERIOD_MONTH => 'Bulanan', self::PERIOD_YEAR => 'Tahunan'])
                            ->default(self::PERIOD_MONTH)
                            ->selectablePlaceholder(false),
                        DatePicker::make('date')->label('Tanggal dalam periode')->default(now()->toDateString()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        [$start, $end] = self::periodRange($data['period'] ?? null, $data['date'] ?? null);

                        return $start === null ? $query : $query->whereBetween('created_at', [$start, $end]);
                    })
                    ->indicateUsing(function (array $data): ?string {
                        [$start, $end] = self::periodRange($data['period'] ?? null, $data['date'] ?? null);

                        return $start === null ? null : 'Periode '.$start->translatedFormat('d M Y').' – '.$end->translatedFormat('d M Y');
                    }),
                SelectFilter::make('category')->label('Kelompok')->options(VisitCategory::class),
                Filter::make('activity')
                    ->schema([Select::make('activity')->label('Kegiatan Sales Retail')->options(VisitActivity::class)])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['activity'] ?? null, fn (Builder $query, string $activity) => $query->whereJsonContains('activities', $activity))),
                SelectFilter::make('outcome')->label('Hasil')->options(VisitOutcome::class),
                SelectFilter::make('department')->label('Departemen')
                    ->relationship('employee.department', 'name')
                    ->preload(),
                SelectFilter::make('employee_id')->label('Perorangan')
                    ->options(fn (): array => self::visibleEmployeeOptions())
                    ->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /**
     * Mengunduh kunjungan sesuai filter yang sedang dipakai, sebagai CSV yang bisa dibuka di Excel.
     */
    public static function downloadAction(): Action
    {
        return Action::make('download')
            ->label('Unduh Excel (CSV)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(function (HasTable $livewire): StreamedResponse {
                $query = $livewire->getFilteredSortedTableQuery();

                return response()->streamDownload(function () use ($query): void {
                    $output = fopen('php://output', 'w');
                    fwrite($output, "\xEF\xBB\xBF");
                    fputcsv($output, ['Waktu', 'NIK', 'Nama', 'Departemen', 'Kelompok', 'Kegiatan', 'Toko/Customer', 'Kode toko', 'Alamat', 'Kontak', 'No. invoice/order', 'Hasil', 'Catatan', 'Tindak lanjut', 'Tanggal tindak lanjut', 'Latitude', 'Longitude', 'Akurasi (m)'], ';');

                    $query->clone()->with('employee.department')->chunk(500, function ($visits) use ($output): void {
                        foreach ($visits as $visit) {
                            /** @var CustomerVisit $visit */
                            fputcsv($output, [
                                $visit->created_at->format('Y-m-d H:i'), $visit->employee->nik, $visit->employee->name, $visit->employee->department?->name,
                                $visit->category->getLabel(), $visit->activitiesLabel(), $visit->customer_name, $visit->store_code, $visit->address,
                                $visit->contact_person, $visit->reference_no, $visit->outcome->getLabel(), $visit->notes, $visit->next_action,
                                $visit->follow_up_on?->toDateString(), $visit->latitude, $visit->longitude, $visit->accuracy_m,
                            ], ';');
                        }
                    });

                    fclose($output);
                }, 'kunjungan-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
            });
    }

    /**
     * Rentang tanggal laporan: minggu Senin–Minggu, bulan kalender, atau tahun kalender yang memuat tanggal acuan.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    public static function periodRange(?string $period, ?string $date): array
    {
        if ($date === null || $date === '') {
            return [null, null];
        }

        $reference = CarbonImmutable::parse($date);

        return match ($period) {
            self::PERIOD_WEEK => [$reference->startOfWeek(CarbonImmutable::MONDAY), $reference->endOfWeek(CarbonImmutable::SUNDAY)],
            self::PERIOD_YEAR => [$reference->startOfYear(), $reference->endOfYear()],
            default => [$reference->startOfMonth(), $reference->endOfMonth()],
        };
    }

    /**
     * @return array<int, string>
     */
    private static function visibleEmployeeOptions(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        return Employee::query()
            ->when(! ($user?->isHrd() || $user?->hasRole(User::ROLE_DIRECTOR)), fn (Builder $query) => $query->whereIn('id', $user?->visibleEmployeeIds() ?? []))
            ->orderBy('name')
            ->get(['id', 'name', 'nik'])
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} · {$employee->nik}"])
            ->all();
    }
}
