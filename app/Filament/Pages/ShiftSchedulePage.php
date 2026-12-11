<?php

namespace App\Filament\Pages;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\ShiftRoster;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Jadwal shift bergilir untuk karyawan (misalnya produksi Pagi/Siang/Malam). HRD, Kepala ke atas (untuk bawahannya), dan
 * jabatan yang boleh membuat SPL (misalnya Admin Produksi) mengisi shift per hari. Tanggal tanpa jadwal ikut shift tetap karyawan.
 */
class ShiftSchedulePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $slug = 'jadwal-shift';

    protected static ?string $navigationLabel = 'Jadwal Shift';

    protected static ?string $title = 'Jadwal Shift';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.shift-schedule';

    #[Url(as: 'minggu')]
    public string $weekStart = '';

    #[Url(as: 'departemen')]
    public ?string $departmentId = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && MenuAccess::allows($user, 'shift_schedules') && (ShiftRoster::canManage($user) || $user->employee !== null);
    }

    public function mount(): void
    {
        $this->weekStart = $this->parsedWeek()->toDateString();
    }

    public function getSubheading(): ?string
    {
        $weekend = collect((array) Setting::get('attendance.overtime_only_weekdays'))
            ->map(fn ($day): string => CarbonImmutable::now()->startOfWeek()->addDays(((int) $day + 6) % 7)->translatedFormat('l'))
            ->implode(' & ');

        return $this->canEdit()
            ? "Pilih shift tiap karyawan per hari. \"Shift tetap\" = ikut shift di Data Karyawan. {$weekend} tetap dihitung lembur (aturan Pengaturan Umum)."
            : 'Jadwal shift Anda. Perubahan jadwal oleh atasan atau HRD.';
    }

    public function canEdit(): bool
    {
        return ShiftRoster::canManage(auth()->user());
    }

    /**
     * @return list<CarbonImmutable>
     */
    #[Computed]
    public function days(): array
    {
        $start = $this->parsedWeek();

        return array_map(fn (int $offset): CarbonImmutable => $start->addDays($offset), range(0, 6));
    }

    /**
     * @return Collection<int, Employee>
     */
    #[Computed]
    public function employees(): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        if (! $this->canEdit()) {
            return collect([$user->employee->loadMissing(['shift', 'department'])]);
        }

        return app(ShiftRoster::class)->manageableEmployees($user, filled($this->departmentId) ? (int) $this->departmentId : null);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function departments(): array
    {
        if (! $this->canEdit()) {
            return [];
        }

        $ids = app(ShiftRoster::class)->manageableEmployees(auth()->user())->pluck('department_id')->filter()->unique();

        return Department::query()->whereKey($ids)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return Shift::query()->where('is_active', true)->where('is_security', false)->orderBy('start_time')->get();
    }

    /**
     * Jadwal minggu ini: "employeeId|tanggal" => id shift atau "libur".
     *
     * @return array<string, string>
     */
    #[Computed]
    public function grid(): array
    {
        $days = $this->days;

        return ShiftSchedule::query()
            ->whereIn('employee_id', $this->employees->pluck('id'))
            ->whereDate('work_date', '>=', $days[0]->toDateString())
            ->whereDate('work_date', '<=', $days[6]->toDateString())
            ->get()
            ->mapWithKeys(fn (ShiftSchedule $schedule): array => [$schedule->employee_id.'|'.$schedule->work_date->toDateString() => $schedule->is_day_off ? 'libur' : (string) $schedule->shift_id])
            ->all();
    }

    public function setShift(int $employeeId, string $date, string $choice): void
    {
        $employee = Employee::query()->findOrFail($employeeId);
        app(ShiftRoster::class)->set($employee, CarbonImmutable::parse($date), $choice, auth()->user());
        unset($this->grid);

        $label = match ($choice) {
            '' => 'shift tetap',
            'libur' => 'libur',
            default => $this->shifts->firstWhere('id', (int) $choice)?->name ?? 'shift',
        };

        Notification::make()->title("{$employee->name}: {$label} · ".CarbonImmutable::parse($date)->translatedFormat('D j M'))->success()->send();
    }

    public function updatedDepartmentId(): void
    {
        unset($this->employees, $this->grid);
    }

    public function previousWeek(): void
    {
        $this->weekStart = $this->parsedWeek()->subWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    public function nextWeek(): void
    {
        $this->weekStart = $this->parsedWeek()->addWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    public function thisWeek(): void
    {
        $this->weekStart = today()->startOfWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    protected function getHeaderActions(): array
    {
        $shiftOptions = fn (): array => $this->shifts->mapWithKeys(fn (Shift $shift): array => [$shift->id => "{$shift->name} (".substr($shift->start_time, 0, 5).'–'.substr($shift->end_time, 0, 5).')'])->all();

        return [
            Action::make('rotate')
                ->label('Buat jadwal bergilir')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => $this->canEdit())
                ->modalDescription('Contoh: minggu ke-1 Pagi, minggu ke-2 Siang, minggu ke-3 Malam, lalu berulang. Hari kerja mengikuti hari kerja shift; hari lainnya libur. Jadwal yang sudah ada pada minggu-minggu itu ditimpa.')
                ->schema([
                    Select::make('employee_ids')->label('Karyawan')->multiple()->searchable()->required()
                        ->options(fn (): array => $this->employees->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all())
                        ->default(fn (): array => $this->employees->pluck('id')->all()),
                    Grid::make(2)->schema([
                        DatePicker::make('start')->label('Mulai minggu')->default(fn (): string => $this->parsedWeek()->toDateString())->required()
                            ->helperText('Dihitung dari hari Senin minggu itu.'),
                        TextInput::make('weeks')->label('Berapa minggu')->numeric()->minValue(1)->maxValue(26)->default(4)->required(),
                    ]),
                    Grid::make(4)->schema([
                        Select::make('order.0')->label('Minggu ke-1')->options($shiftOptions)->required(),
                        Select::make('order.1')->label('Minggu ke-2')->options($shiftOptions),
                        Select::make('order.2')->label('Minggu ke-3')->options($shiftOptions),
                        Select::make('order.3')->label('Minggu ke-4')->options($shiftOptions),
                    ]),
                ])
                ->action(function (array $data, ShiftRoster $roster): void {
                    $order = array_values(array_filter(array_map('intval', (array) ($data['order'] ?? []))));
                    $count = $roster->rotate(array_map('intval', $data['employee_ids']), CarbonImmutable::parse($data['start']), (int) $data['weeks'], $order, auth()->user());
                    unset($this->grid);

                    Notification::make()->title("Jadwal bergilir dibuat ({$count} hari-karyawan)")->success()->send();
                }),
            Action::make('copy')
                ->label('Salin dari minggu lalu')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => $this->canEdit())
                ->requiresConfirmation()
                ->modalDescription('Jadwal minggu sebelumnya disalin ke minggu yang sedang dibuka untuk karyawan di daftar ini. Jadwal yang sudah diisi tidak ditimpa.')
                ->action(function (ShiftRoster $roster): void {
                    $copied = $roster->copyPreviousWeek($this->employees->pluck('id')->all(), $this->parsedWeek(), auth()->user());
                    unset($this->grid);

                    Notification::make()->title($copied > 0 ? "{$copied} jadwal disalin" : 'Tidak ada jadwal yang disalin')->success()->send();
                }),
        ];
    }

    private function parsedWeek(): CarbonImmutable
    {
        try {
            $date = $this->weekStart === '' ? today()->toImmutable() : CarbonImmutable::parse($this->weekStart);
        } catch (\Throwable) {
            $date = today()->toImmutable();
        }

        return $date->startOfWeek();
    }
}
