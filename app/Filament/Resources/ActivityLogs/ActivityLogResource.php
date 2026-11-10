<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\ApprovalRule;
use App\Models\Attendance;
use App\Models\AttendanceMachine;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\StationeryRequest;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * Riwayat perubahan data (audit log) untuk Tim IT dan Direksi. Hanya bisa dibaca; rincian data gaji hanya terlihat oleh Direksi.
 */
class ActivityLogResource extends Resource
{
    /**
     * Nama data yang tampil di riwayat.
     *
     * @var array<class-string<Model>, string>
     */
    public const SUBJECTS = [
        Employee::class => 'Data karyawan',
        EmployeePayrollProfile::class => 'Data gaji',
        PayrollRun::class => 'Penggajian',
        PayrollLine::class => 'Slip gaji',
        PayrollAdjustment::class => 'Koreksi gaji',
        EmployeeLoan::class => 'Kasbon',
        LeaveBalance::class => 'Saldo cuti',
        Attendance::class => 'Absensi',
        EmployeeRequest::class => 'Pengajuan cuti/izin',
        OvertimeRequest::class => 'SPL lembur',
        Reimbursement::class => 'Reimburse',
        StationeryRequest::class => 'Bon ATK',
        InventoryItem::class => 'Inventaris',
        InventoryLoan::class => 'Pinjam inventaris',
        ApprovalRule::class => 'Alur approval',
        Setting::class => 'Pengaturan',
        User::class => 'Akun pengguna',
        Branch::class => 'Cabang',
        Department::class => 'Departemen',
        Position::class => 'Jabatan',
        Shift::class => 'Shift',
        LeaveType::class => 'Jenis cuti',
        Holiday::class => 'Hari libur',
        OvertimeType::class => 'Jenis lembur',
        AttendanceMachine::class => 'Mesin absensi',
    ];

    /**
     * Data yang nominalnya rahasia: hanya Direksi yang melihat isi perubahannya (sama dengan menu Data Gaji).
     *
     * @var list<class-string<Model>>
     */
    public const PAYROLL_SUBJECTS = [EmployeePayrollProfile::class, PayrollRun::class, PayrollLine::class, PayrollAdjustment::class, EmployeeLoan::class];

    /**
     * @var array<string, string>
     */
    public const EVENTS = ['created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Dihapus', 'restored' => 'Dipulihkan'];

    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $modelLabel = 'riwayat perubahan';

    protected static ?string $pluralModelLabel = 'Riwayat Perubahan';

    protected static ?string $slug = 'riwayat-perubahan';

    protected static ?int $navigationSort = 45;

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && ($user->isSystemOwner() || $user->hasRole(User::ROLE_DIRECTOR));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['causer', 'subject']))
            ->defaultSort('id', 'desc')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i')->sortable()
                    ->description(fn (Activity $record): string => $record->created_at?->diffForHumans() ?? ''),
                TextColumn::make('causer.name')->label('Oleh')->placeholder('Sistem otomatis')->searchable(),
                TextColumn::make('event')->label('Tindakan')->badge()
                    ->formatStateUsing(fn (?string $state): string => self::EVENTS[$state] ?? ($state ?? '-'))
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success', 'deleted' => 'danger', default => 'info',
                    }),
                TextColumn::make('subject_label')->label('Data')
                    ->state(fn (Activity $record): string => self::subjectLabel($record))
                    ->description(fn (Activity $record): string => self::subjectName($record)),
                TextColumn::make('changes_summary')->label('Perubahan')->wrap()
                    ->state(fn (Activity $record): string => self::summary($record)),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('Data')
                    ->options(self::SUBJECTS)
                    ->query(fn (Builder $query, array $data): Builder => match (true) {
                        blank($data['value'] ?? null) => $query,
                        $data['value'] === Setting::class => $query->where('log_name', Setting::LOG_NAME),
                        default => $query->whereIn('subject_type', array_filter([$data['value'], array_search($data['value'], Relation::morphMap(), true) ?: null])),
                    }),
                SelectFilter::make('causer_id')->label('Oleh')
                    ->options(fn (): array => User::query()->whereIn('id', Activity::query()->where('causer_type', (new User)->getMorphClass())->select('causer_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('event')->label('Tindakan')->options(self::EVENTS),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->label('Rincian')->modalHeading(fn (Activity $record): string => self::subjectLabel($record).': '.self::subjectName($record)),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                TextEntry::make('causer.name')->label('Oleh')->placeholder('Sistem otomatis'),
                TextEntry::make('event')->label('Tindakan')->formatStateUsing(fn (?string $state): string => self::EVENTS[$state] ?? ($state ?? '-')),
                TextEntry::make('subject_label')->label('Data')->state(fn (Activity $record): string => self::subjectLabel($record).' · '.self::subjectName($record)),
                ViewEntry::make('changes')->label('Rincian perubahan')->columnSpanFull()
                    ->view('filament.activity-changes')
                    ->state(fn (Activity $record): array => self::changes($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
        ];
    }

    /**
     * @return class-string<Model>|null
     */
    public static function subjectClass(Activity $activity): ?string
    {
        if ($activity->subject_type === null) {
            return null;
        }

        return Relation::getMorphedModel($activity->subject_type) ?? $activity->subject_type;
    }

    public static function subjectLabel(Activity $activity): string
    {
        if ($activity->log_name === Setting::LOG_NAME) {
            return self::SUBJECTS[Setting::class];
        }

        $class = self::subjectClass($activity);

        return self::SUBJECTS[$class] ?? class_basename((string) $class);
    }

    public static function subjectName(Activity $activity): string
    {
        if ($activity->log_name === Setting::LOG_NAME) {
            return $activity->description;
        }

        $subject = $activity->subject;

        if ($subject === null) {
            return '#'.$activity->subject_id.' (sudah dihapus)';
        }

        foreach (['employee_name', 'name', 'code', 'key', 'nik'] as $attribute) {
            $value = $subject->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $employee = $subject->getAttribute('employee_id') !== null && method_exists($subject, 'employee') ? $subject->employee : null;

        return $employee?->name ?? '#'.$activity->subject_id;
    }

    /**
     * Daftar perubahan per kolom. Isi data gaji disembunyikan untuk selain Direksi.
     *
     * @return list<array{field: string, old: string, new: string}>
     */
    public static function changes(Activity $activity): array
    {
        if (self::isHiddenFor($activity, auth()->user())) {
            return [['field' => 'Data gaji', 'old' => 'Disembunyikan', 'new' => 'Hanya Direksi yang dapat melihat nominal gaji']];
        }

        $new = (array) ($activity->properties['attributes'] ?? []);
        $old = (array) ($activity->properties['old'] ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $rows[] = ['field' => self::fieldLabel($field), 'old' => self::display($old[$field] ?? null), 'new' => self::display($new[$field] ?? null)];
        }

        return $rows;
    }

    public static function summary(Activity $activity): string
    {
        $changes = self::changes($activity);

        if ($changes === []) {
            return $activity->description;
        }

        $text = collect($changes)->take(3)
            ->map(fn (array $change): string => $activity->event === 'updated' ? "{$change['field']}: {$change['old']} → {$change['new']}" : "{$change['field']}: {$change['new']}")
            ->implode('; ');

        return count($changes) > 3 ? $text.' (+'.(count($changes) - 3).' lagi)' : $text;
    }

    public static function isHiddenFor(Activity $activity, mixed $user): bool
    {
        return in_array(self::subjectClass($activity), self::PAYROLL_SUBJECTS, true)
            && ! ($user instanceof User && $user->hasRole(User::ROLE_DIRECTOR));
    }

    private static function fieldLabel(string $field): string
    {
        return [
            'name' => 'Nama', 'nik' => 'NIK', 'email' => 'Email', 'phone' => 'No HP', 'is_active' => 'Aktif', 'status' => 'Status',
            'branch_id' => 'Cabang', 'department_id' => 'Departemen', 'position_id' => 'Jabatan', 'supervisor_id' => 'Atasan', 'shift_id' => 'Shift',
            'join_date' => 'Tanggal masuk', 'resign_date' => 'Tanggal keluar', 'employment_type' => 'Status kerja', 'attendance_mode' => 'Cara absen',
            'base_salary' => 'Gaji pokok', 'daily_wage' => 'Upah harian', 'fixed_allowance' => 'Tunjangan tetap', 'overtime_hourly_rate' => 'Tarif lembur',
            'bank_account_number' => 'No rekening', 'bank_account_name' => 'Nama rekening', 'ptkp_status' => 'Status PTKP', 'tax_method' => 'Metode pajak',
            'entitled_days' => 'Jatah cuti', 'carried_over_days' => 'Sisa tahun lalu', 'used_days' => 'Cuti terpakai', 'year' => 'Tahun',
            'value' => 'Nilai', 'key' => 'Pengaturan', 'check_in_at' => 'Jam masuk', 'check_out_at' => 'Jam pulang', 'work_date' => 'Tanggal',
            'amount' => 'Nominal', 'rate' => 'Tarif', 'net_pay' => 'Gaji bersih', 'pay_date' => 'Tanggal bayar', 'holiday_bonus' => 'THR',
            'holiday_bonus_override' => 'THR manual', 'bpjs_health' => 'BPJS Kesehatan', 'bpjs_employment' => 'BPJS Ketenagakerjaan', 'bpjs_pension' => 'BPJS Pensiun',
            'is_included' => 'Ikut penggajian', 'npwp' => 'NPWP', 'machine_pin' => 'PIN mesin', 'contract_end_date' => 'Akhir kontrak',
            'payment_status' => 'Status bayar', 'paid_on' => 'Tanggal bayar', 'paid_at' => 'Dibayar', 'payment_reference' => 'No referensi',
            'is_collective_leave' => 'Cuti bersama', 'roles' => 'Peran', 'verifikasi_2_langkah' => 'Verifikasi 2 langkah', 'total_amount' => 'Total', 'description' => 'Keterangan', 'notes' => 'Catatan', 'level' => 'Level', 'code' => 'Kode', 'date' => 'Tanggal', 'reason' => 'Alasan',
        ][$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * Tanggal dari riwayat tersimpan dalam UTC; ditampilkan dalam zona waktu aplikasi (WIB).
     */
    private static function dateTime(string $value): string
    {
        $date = CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));

        return $date->format('H:i') === '00:00' ? $date->format('d/m/Y') : $date->format('d/m/Y H:i');
    }

    private static function display(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => '–',
            $value === true => 'Ya',
            $value === false => 'Tidak',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $value) === 1 => self::dateTime($value),
            default => mb_strimwidth((string) $value, 0, 200, '…'),
        };
    }
}
