<?php

namespace App\Filament\Actions;

use App\Enums\ApprovalStepStatus;
use App\Enums\OvertimeAdditionStatus;
use App\Enums\OvertimePayMethod;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\Employee;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\User;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Tombol SPL lembur di panel web: ajukan, isi hasil pekerjaan, dan batalkan.
 */
class OvertimeActions
{
    /**
     * Tombol yang membuka halaman pengajuan SPL (dulu jendela kecil).
     */
    public static function submit(): Action
    {
        return Action::make('submitOvertime')
            ->label('Ajukan SPL')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => self::canSubmit(auth()->user()))
            ->url(fn (): string => OvertimeRequestResource::getUrl('create'));
    }

    /**
     * @return array<int, Component>
     */
    public static function submitFields(): array
    {
        return [
            Select::make('requester_employee_id')->label('Pemohon (kepala bagian atau admin)')
                ->visible(fn (): bool => auth()->user()->isHrd())
                ->options(fn (): array => Employee::query()->where('is_active', true)
                    ->whereHas('position', fn ($query) => $query->where(fn ($inner) => $inner->where('level', '>=', PositionLevel::Kepala->value)->orWhere('can_submit_overtime', true)))
                    ->orderBy('name')->get()
                    ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all())
                ->default(fn (): ?int => auth()->user()->employee?->id)
                ->searchable()
                ->live()
                ->required(),
            Grid::make(3)->schema([
                DatePicker::make('work_date')->label('Tanggal kerja')->native(false)->displayFormat('d M Y')->required()->minDate(today())->default(today()),
                Select::make('overtime_type_id')->label('Jenis lembur')
                    ->options(fn (): array => OvertimeType::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => OvertimeType::default()?->id)
                    ->helperText(fn (Get $get): ?string => OvertimeType::find($get('overtime_type_id'))?->summary())
                    ->live()
                    ->required(fn (): bool => OvertimeType::query()->where('is_active', true)->exists()),
                Select::make('timing')->label('Waktu lembur')->options(OvertimeTiming::class)->default(OvertimeTiming::AfterShift)->required()
                    ->helperText('Sabtu, Minggu, dan libur nasional pilih "Hari libur".'),
                TextInput::make('break_minutes')->label('Istirahat (menit)')->numeric()->minValue(0)->default(0)->required()->live(onBlur: true),
                TimePicker::make('start_time')->label('Jam mulai')->seconds(false)->required()->live(),
                TimePicker::make('end_time')->label('Jam selesai')->seconds(false)->required()->live()
                    ->helperText('Lebih awal dari jam mulai berarti selesai besok.'),
                TextInput::make('location')->label('Lokasi')->placeholder('Misalnya: Gudang bahan baku')->required()->maxLength(255)->columnSpanFull(),
            ]),
            Textarea::make('work_description')->label('Pekerjaan yang dilemburkan')->required()->maxLength(2000)->rows(3),
            Select::make('participant_ids')->label('Karyawan yang lembur')
                ->multiple()
                ->searchable()
                ->options(fn (Get $get, OvertimeService $service): array => ($requester = self::requester($get('requester_employee_id')))
                    ? $service->eligibleParticipants($requester, auth()->user())
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik}) · {$employee->department?->name}"])->all()
                    : [])
                ->helperText('Hanya karyawan aktif yang punya shift, satu departemen dengan pemohon, dan di bawah jenjang Manager.')
                ->live()
                ->required(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function submitFromData(array $data, OvertimeService $service): OvertimeRequest
    {
        $request = $service->submit(
            self::requester($data['requester_employee_id'] ?? null) ?? abort(403, 'Akun ini belum terhubung ke data karyawan.'),
            auth()->user(),
            CarbonImmutable::parse($data['work_date']),
            OvertimeTiming::from($data['timing'] instanceof OvertimeTiming ? $data['timing']->value : $data['timing']),
            $data['start_time'],
            $data['end_time'],
            (int) $data['break_minutes'],
            $data['work_description'],
            $data['location'],
            array_map('intval', $data['participant_ids']),
            filled($data['overtime_type_id'] ?? null) ? OvertimeType::findOrFail($data['overtime_type_id']) : null,
        );

        Notification::make()->title("SPL {$request->code} terkirim untuk {$request->participants()->count()} karyawan")->success()->send();

        return $request;
    }

    public static function recordResult(): Action
    {
        return Action::make('recordResult')
            ->label('Isi hasil pekerjaan')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->visible(fn (OvertimeRequest $record): bool => $record->status === RequestStatus::Approved && self::recordableParticipants($record) !== [])
            ->schema([
                Select::make('participant_id')->label('Karyawan')
                    ->options(fn (OvertimeRequest $record): array => self::recordableParticipants($record))
                    ->required(),
                Select::make('result')->label('Status pekerjaan')->options(OvertimeResult::class)->live()->required(),
                TextInput::make('quantity')->label(fn (OvertimeRequest $record): string => 'Jumlah hasil ('.($record->effectiveType()?->unit_label ?: 'satuan').')')
                    ->numeric()->minValue(0)
                    ->visible(fn (OvertimeRequest $record): bool => $record->effectiveType()?->pay_method === OvertimePayMethod::PerUnit)
                    ->helperText('Lembur borongan dibayar jumlah ini × tarif per satuan.'),
                Textarea::make('note')->label('Hasil pekerjaan')->required()->maxLength(2000),
                Textarea::make('follow_up')->label('Kendala & tindak lanjut')->maxLength(2000)
                    ->required(fn (Get $get): bool => filled($get('result')) && $get('result') !== OvertimeResult::Done && $get('result') !== OvertimeResult::Done->value),
            ])
            ->action(function (OvertimeRequest $record, array $data, OvertimeService $service): void {
                $participant = $record->participants()->findOrFail($data['participant_id']);
                $result = $data['result'] instanceof OvertimeResult ? $data['result'] : OvertimeResult::from($data['result']);
                $service->recordResult($participant, auth()->user(), $result, $data['note'], $data['follow_up'] ?? null, filled($data['quantity'] ?? null) ? (float) $data['quantity'] : null);

                Notification::make()->title("Hasil {$participant->employee->name} tersimpan")->success()->send();
            });
    }

    /**
     * Menambah orang ke SPL yang sudah diajukan (misalnya mendadak butuh tenaga menjelang jam pulang).
     */
    public static function addParticipants(): Action
    {
        return Action::make('addOvertimeParticipants')
            ->label('Tambah peserta')
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('primary')
            ->visible(fn (OvertimeRequest $record, OvertimeService $service): bool => $service->canAddParticipants($record, auth()->user()))
            ->modalDescription(fn (OvertimeRequest $record): string => $record->status === RequestStatus::Pending && ! $record->approvalSteps()->where('status', ApprovalStepStatus::Approved)->exists()
                ? 'SPL belum disetujui siapa pun, jadi peserta tambahan langsung ikut alur persetujuan SPL ini.'
                : 'SPL sudah disetujui. Peserta tambahan cukup disetujui sekali oleh penyetuju SPL atau HRD (satu klik), lalu lemburnya ikut dihitung.')
            ->schema([
                Select::make('employee_ids')->label('Karyawan yang ditambahkan')
                    ->multiple()
                    ->searchable()
                    ->options(function (OvertimeRequest $record, OvertimeService $service): array {
                        $existing = $record->participants()->pluck('employee_id')->all();

                        return $service->eligibleParticipants($record->requester, auth()->user())
                            ->reject(fn (Employee $employee): bool => in_array($employee->id, $existing, true))
                            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik}) · {$employee->department?->name}"])
                            ->all();
                    })
                    ->required(),
                Textarea::make('reason')->label('Alasan penambahan')->placeholder('Misalnya: order mendadak, butuh 3 orang lagi untuk muat barang')->required()->minLength(5)->maxLength(2000),
            ])
            ->action(function (OvertimeRequest $record, array $data, OvertimeService $service): void {
                $added = $service->addParticipants($record, auth()->user(), array_map('intval', $data['employee_ids']), $data['reason']);
                $pending = $added->filter(fn (OvertimeParticipant $participant): bool => $participant->isPendingAddition())->count();

                Notification::make()
                    ->title("{$added->count()} orang ditambahkan ke {$record->code}")
                    ->body($pending > 0 ? 'Menunggu persetujuan cepat dari penyetuju SPL atau HRD.' : null)
                    ->success()->send();
            });
    }

    public static function approveAdditions(): Action
    {
        return Action::make('approveOvertimeAdditions')
            ->label('Setujui peserta tambahan')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (OvertimeRequest $record, OvertimeService $service): bool => self::pendingAdditions($record) !== [] && $service->canDecideAdditions($record, auth()->user()))
            ->schema([
                CheckboxList::make('participant_ids')->label('Peserta tambahan')
                    ->options(fn (OvertimeRequest $record): array => self::pendingAdditions($record))
                    ->default(fn (OvertimeRequest $record): array => array_keys(self::pendingAdditions($record)))
                    ->required(),
            ])
            ->action(function (OvertimeRequest $record, array $data, OvertimeService $service): void {
                $count = $service->decideAdditions($record, auth()->user(), array_map('intval', $data['participant_ids']), true);

                Notification::make()->title("{$count} peserta tambahan disetujui")->success()->send();
            });
    }

    public static function rejectAdditions(): Action
    {
        return Action::make('rejectOvertimeAdditions')
            ->label('Tolak peserta tambahan')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (OvertimeRequest $record, OvertimeService $service): bool => self::pendingAdditions($record) !== [] && $service->canDecideAdditions($record, auth()->user()))
            ->schema([
                CheckboxList::make('participant_ids')->label('Peserta tambahan yang ditolak')
                    ->options(fn (OvertimeRequest $record): array => self::pendingAdditions($record))
                    ->required(),
                Textarea::make('note')->label('Alasan penolakan')->required()->maxLength(2000),
            ])
            ->action(function (OvertimeRequest $record, array $data, OvertimeService $service): void {
                $count = $service->decideAdditions($record, auth()->user(), array_map('intval', $data['participant_ids']), false, $data['note']);

                Notification::make()->title("{$count} peserta tambahan ditolak")->success()->send();
            });
    }

    /**
     * @return array<int, string>
     */
    private static function pendingAdditions(OvertimeRequest $record): array
    {
        return $record->participants()->where('addition_status', OvertimeAdditionStatus::Pending->value)->with('employee')->get()
            ->mapWithKeys(fn (OvertimeParticipant $participant): array => [$participant->id => "{$participant->employee->name} ({$participant->employee->nik}) · {$participant->addition_reason}"])
            ->all();
    }

    public static function cancel(): Action
    {
        return Action::make('cancelOvertime')
            ->label('Batalkan SPL')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('gray')
            ->visible(fn (OvertimeRequest $record, OvertimeService $service): bool => $service->canCancel($record, auth()->user()))
            ->schema([
                Textarea::make('note')->label('Alasan pembatalan')->required()->maxLength(2000),
            ])
            ->action(function (OvertimeRequest $record, array $data, OvertimeService $service): void {
                $service->cancel($record, auth()->user(), $data['note']);

                Notification::make()->title("{$record->code} dibatalkan")->success()->send();
            });
    }

    public static function canSubmit(User $user): bool
    {
        return OvertimeService::userCanSubmit($user);
    }

    /**
     * @return array<int, string>
     */
    private static function recordableParticipants(OvertimeRequest $record): array
    {
        $service = app(OvertimeService::class);

        return $record->participants()->with(['employee', 'overtimeRequest'])->get()
            ->filter(fn (OvertimeParticipant $participant): bool => $participant->isCounted() && $service->canRecordResult($participant, auth()->user()))
            ->mapWithKeys(fn (OvertimeParticipant $participant): array => [$participant->id => $participant->employee->name.($participant->result ? ' (sudah diisi)' : '')])
            ->all();
    }

    private static function requester(mixed $employeeId): ?Employee
    {
        /** @var User $user */
        $user = auth()->user();

        if ($user->isHrd() && filled($employeeId)) {
            return Employee::find($employeeId);
        }

        return $user->employee;
    }
}
