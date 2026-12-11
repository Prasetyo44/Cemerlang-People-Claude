<?php

namespace App\Filament\Resources\EmployeeMovements;

use App\Enums\MovementStatus;
use App\Enums\MovementType;
use App\Filament\Resources\EmployeeMovements\Pages\ListEmployeeMovements;
use App\Filament\Resources\EmployeeMovements\Pages\ViewEmployeeMovement;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use App\Models\Position;
use App\Services\EmployeeMovementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Mutasi, promosi, demosi, dan rotasi karyawan dengan persetujuan Direksi dan SK yang bisa dicetak.
 */
class EmployeeMovementResource extends Resource
{
    protected static ?string $model = EmployeeMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'mutasi / promosi';

    protected static ?string $pluralModelLabel = 'Mutasi & Promosi';

    protected static ?string $navigationLabel = 'Mutasi & Promosi';

    protected static ?string $slug = 'mutasi-promosi';

    protected static ?int $navigationSort = 44;

    /**
     * @return Builder<EmployeeMovement>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee', 'fromPosition', 'toPosition', 'fromDepartment', 'toDepartment', 'fromBranch', 'toBranch', 'fromSupervisor', 'toSupervisor']);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! EmployeeMovementService::canDecide(auth()->user())) {
            return null;
        }

        $pending = EmployeeMovement::query()->where('status', MovementStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('type')->label('Jenis')->badge(),
                TextEntry::make('effective_date')->label('Berlaku mulai')->date('j F Y'),
                TextEntry::make('number')->label('Nomor SK')->placeholder('Terbit setelah disetujui Direksi'),
                TextEntry::make('employee.name')->label('Karyawan')->helperText(fn (EmployeeMovement $record): string => $record->employee->nik),
                TextEntry::make('changes')->label('Perubahan')->state(fn (EmployeeMovement $record): array => $record->changes())->listWithLineBreaks()->columnSpan(3),
                TextEntry::make('reason')->label('Alasan / dasar keputusan')->columnSpanFull(),
                TextEntry::make('requester.name')->label('Diusulkan oleh')->placeholder('-'),
                TextEntry::make('decider.name')->label('Diputuskan oleh')->placeholder('-')
                    ->helperText(fn (EmployeeMovement $record): ?string => $record->decided_at?->translatedFormat('j M Y, H:i')),
                TextEntry::make('decision_note')->label('Catatan keputusan')->placeholder('-')->columnSpan(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada mutasi atau promosi')
            ->emptyStateDescription('HRD mengusulkan, Direksi menyetujui, lalu data karyawan berubah otomatis pada tanggal berlaku dan SK bisa dicetak.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (EmployeeMovement $record): string => $record->number ?? 'Belum ada nomor SK'),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('changes')->label('Perubahan')->state(fn (EmployeeMovement $record): array => $record->changes())->listWithLineBreaks()->wrap(),
                TextColumn::make('effective_date')->label('Berlaku')->date('j M Y')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(MovementStatus::class),
                SelectFilter::make('type')->label('Jenis')->options(MovementType::class),
            ])
            ->recordUrl(fn (EmployeeMovement $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function proposeAction(): Action
    {
        $current = fn (Get $get): ?Employee => filled($get('employee_id')) ? Employee::query()->with(['position', 'department', 'branch', 'supervisor'])->find($get('employee_id')) : null;

        return Action::make('propose')
            ->label('Usulkan mutasi / promosi')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->visible(fn (): bool => EmployeeMovementService::canPropose(auth()->user()))
            ->modalDescription('Isi hanya yang berubah. Direksi mendapat pemberitahuan untuk memutuskan. Gaji tidak berubah di sini; penyesuaian gaji dilakukan Direksi di Data Gaji.')
            ->modalWidth('3xl')
            ->schema([
                Select::make('employee_id')->label('Karyawan')->searchable()->required()->live()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.')'])->all()),
                Placeholder::make('current')->label('Saat ini')
                    ->content(fn (Get $get): string => ($employee = $current($get)) === null ? '-' : collect([
                        $employee->position?->name, $employee->department?->name, $employee->branch?->name, $employee->supervisor ? 'atasan '.$employee->supervisor->name : null,
                    ])->filter()->implode(' · ')),
                Select::make('type')->label('Jenis')->options(MovementType::class)->required(),
                DatePicker::make('effective_date')->label('Berlaku mulai')->native(false)->required()->default(today()->addDays(7)),
                Select::make('to_position_id')->label('Jabatan baru')->searchable()
                    ->options(fn (): array => Position::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('to_department_id')->label('Departemen baru')->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('to_branch_id')->label('Cabang baru')->searchable()
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('to_supervisor_id')->label('Atasan langsung baru')->searchable()
                    ->options(fn (Get $get): array => Employee::query()->where('is_active', true)->whereKeyNot((int) $get('employee_id'))->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.')'])->all()),
                Textarea::make('reason')->label('Alasan / dasar keputusan')->placeholder('Contoh: hasil penilaian kinerja 2026 sangat baik dan posisi Kepala QC kosong')->required()->minLength(10)->maxLength(2000)->rows(3)->columnSpanFull(),
            ])
            ->action(function (array $data, EmployeeMovementService $service, Action $action): void {
                $movement = $service->propose($data, auth()->user());
                Notification::make()->title('Usulan dikirim ke Direksi')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $movement]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $decides = fn (): bool => EmployeeMovementService::canDecide(auth()->user());

        return [
            Action::make('approve')->label('Setujui & terbitkan SK')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (EmployeeMovement $record): bool => $decides() && $record->status === MovementStatus::Pending)
                ->modalDescription(fn (EmployeeMovement $record): string => $record->effective_date->isAfter(today())
                    ? 'SK terbit sekarang. Data karyawan berubah otomatis pada '.$record->effective_date->translatedFormat('j F Y').'.'
                    : 'SK terbit dan data karyawan langsung berubah.')
                ->schema([Textarea::make('note')->label('Catatan (opsional)')->maxLength(1000)])
                ->action(function (EmployeeMovement $record, array $data, EmployeeMovementService $service): void {
                    $service->approve($record, auth()->user(), $data['note'] ?? null);
                    Notification::make()->title('Disetujui. SK sudah terbit.')->success()->send();
                }),
            Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (EmployeeMovement $record): bool => $decides() && $record->status === MovementStatus::Pending)
                ->schema([Textarea::make('note')->label('Alasan')->required()->minLength(3)->maxLength(1000)])
                ->action(function (EmployeeMovement $record, array $data, EmployeeMovementService $service): void {
                    $service->reject($record, auth()->user(), $data['note']);
                    Notification::make()->title('Usulan ditolak')->success()->send();
                }),
            Action::make('print')->label('Cetak SK')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->visible(fn (EmployeeMovement $record): bool => $record->number !== null && $record->status !== MovementStatus::Cancelled)
                ->url(fn (EmployeeMovement $record): string => route('movements.print', $record), shouldOpenInNewTab: true),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (EmployeeMovement $record): bool => (EmployeeMovementService::canPropose(auth()->user()) || $decides()) && in_array($record->status, [MovementStatus::Pending, MovementStatus::Approved], true))
                ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(3)->maxLength(1000)])
                ->action(function (EmployeeMovement $record, array $data, EmployeeMovementService $service): void {
                    $service->cancel($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Usulan dibatalkan')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeMovements::route('/'),
            'view' => ViewEmployeeMovement::route('/{record}'),
        ];
    }
}
