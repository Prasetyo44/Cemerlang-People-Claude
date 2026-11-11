<?php

namespace App\Filament\Actions;

use App\Enums\LeaveCategory;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\EmployeeRequestService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

/**
 * Tombol pengajuan di panel web. HRD bisa mengajukan atas nama karyawan lain (misal karyawan tanpa HP).
 */
class SubmitRequestActions
{
    /**
     * Tombol yang membuka halaman pengajuan cuti / izin / sakit (dulu jendela kecil).
     */
    public static function absence(): Action
    {
        return Action::make('submitAbsence')
            ->label('Ajukan cuti / izin / sakit')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => auth()->user()->employee !== null || auth()->user()->isHrd())
            ->url(fn (): string => EmployeeRequestResource::getUrl('create'));
    }

    /**
     * Isian pengajuan cuti / izin / sakit. Lampiran hanya untuk jenis yang mewajibkannya (Sakit dengan SKD); cuti, izin, dinas luar, dan training cukup alasan.
     *
     * @return array<int, Component>
     */
    public static function absenceFields(): array
    {
        return [
            self::employeeField()->live(),
            Select::make('leave_type_id')->label('Jenis')
                ->options(fn (): array => LeaveType::query()->where('is_active', true)->orderBy('category')->orderBy('name')->get()
                    ->groupBy(fn (LeaveType $type): string => $type->category->getLabel())
                    ->map(fn ($types): array => $types->pluck('name', 'id')->all())
                    ->all())
                ->live()
                ->required(),
            DatePicker::make('start_date')->label('Tanggal mulai')->native(false)->displayFormat('d M Y')->required()->default(now())->live(),
            DatePicker::make('end_date')->label('Tanggal selesai')->native(false)->displayFormat('d M Y')->required()->afterOrEqual('start_date')->default(now())->live(),
            Textarea::make('reason')->label('Alasan')->required()->maxLength(2000)->rows(4)->columnSpanFull()
                ->placeholder('Tuliskan alasan singkat, misalnya: acara keluarga di Solo'),
            FileUpload::make('attachments')->label('Foto Surat Keterangan Dokter (SKD)')
                ->multiple()->maxFiles(3)->maxSize(2048)->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                ->storeFiles(false)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => self::needsAttachment($get('leave_type_id')))
                ->required()
                ->helperText('Wajib dilampirkan untuk sakit. Maksimal 3 foto/PDF, masing-masing 2 MB.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function submitAbsence(array $data, EmployeeRequestService $service): EmployeeRequest
    {
        $request = $service->submitAbsence(
            self::targetEmployee($data),
            LeaveType::findOrFail($data['leave_type_id']),
            CarbonImmutable::parse($data['start_date']),
            CarbonImmutable::parse($data['end_date']),
            $data['reason'],
            auth()->user(),
            self::needsAttachment($data['leave_type_id']) ? self::uploadedFiles($data['attachments'] ?? []) : [],
        );

        Notification::make()->title("Pengajuan {$request->code} terkirim ({$request->status->getLabel()})")->success()->send();

        return $request;
    }

    public static function correction(): Action
    {
        return Action::make('submitCorrection')
            ->label('Ajukan koreksi absensi')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()->employee !== null || auth()->user()->isHrd())
            ->schema([
                self::employeeField(),
                DatePicker::make('work_date')->label('Tanggal')->required()->maxDate(now()),
                TimePicker::make('check_in')->label('Jam masuk yang benar')->seconds(false),
                TimePicker::make('check_out')->label('Jam pulang yang benar')->seconds(false),
                Toggle::make('check_out_next_day')->label('Jam pulang di hari berikutnya (shift malam)'),
                Textarea::make('reason')->label('Alasan')->required()->maxLength(2000),
            ])
            ->action(function (array $data, EmployeeRequestService $service): void {
                $date = CarbonImmutable::parse($data['work_date']);
                $request = $service->submitCorrection(
                    self::targetEmployee($data),
                    $date,
                    filled($data['check_in']) ? $date->setTimeFromTimeString($data['check_in']) : null,
                    filled($data['check_out']) ? $date->addDays($data['check_out_next_day'] ? 1 : 0)->setTimeFromTimeString($data['check_out']) : null,
                    $data['reason'],
                    auth()->user(),
                );

                Notification::make()->title("Koreksi {$request->code} terkirim")->success()->send();
            });
    }

    /**
     * Jenis yang wajib lampiran: yang dicentang "Wajib lampiran" di Jenis Cuti & Izin, atau kategori Sakit.
     */
    public static function needsAttachment(mixed $leaveTypeId): bool
    {
        if (blank($leaveTypeId)) {
            return false;
        }

        $type = LeaveType::query()->find($leaveTypeId);

        return $type !== null && ($type->requires_attachment || $type->category === LeaveCategory::Sick);
    }

    public static function employeeField(): Select
    {
        return Select::make('employee_id')
            ->label('Karyawan')
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all())
            ->default(fn (): ?int => auth()->user()->employee?->id)
            ->searchable()
            ->required(fn (): bool => auth()->user()->employee === null);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function targetEmployee(array $data): Employee
    {
        /** @var User $user */
        $user = auth()->user();

        if ($user->isHrd() && filled($data['employee_id'] ?? null)) {
            return Employee::findOrFail($data['employee_id']);
        }

        return $user->employee ?? abort(403, 'Akun ini belum terhubung ke data karyawan.');
    }

    /**
     * @param  array<int, mixed>  $files
     * @return list<UploadedFile>
     */
    private static function uploadedFiles(array $files): array
    {
        return array_values(array_filter($files, fn ($file): bool => $file instanceof UploadedFile));
    }
}
