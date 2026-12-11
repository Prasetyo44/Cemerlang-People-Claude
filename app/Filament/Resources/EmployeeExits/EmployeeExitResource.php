<?php

namespace App\Filament\Resources\EmployeeExits;

use App\Enums\ExitStatus;
use App\Enums\ExitType;
use App\Filament\Resources\EmployeeExits\Pages\ListEmployeeExits;
use App\Filament\Resources\EmployeeExits\Pages\ViewEmployeeExit;
use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\InventoryLoan;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmployeeExitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Karyawan keluar: pengajuan resign dari karyawan, kontrak habis/PHK/pensiun yang dicatat HRD, pengecekan barang dan kasbon,
 * sampai akun dinonaktifkan dan paklaring dibuat.
 */
class EmployeeExitResource extends Resource
{
    protected static ?string $model = EmployeeExit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowRightStartOnRectangle;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'karyawan keluar';

    protected static ?string $pluralModelLabel = 'Karyawan Keluar';

    protected static ?string $slug = 'karyawan-keluar';

    protected static ?int $navigationSort = 17;

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with('employee');

        return $user?->isHrd() || $user?->hasRole(User::ROLE_DIRECTOR) ? $query : $query->where('employee_id', $user?->employee?->id ?? 0);
    }

    public static function getNavigationLabel(): string
    {
        return auth()->user()?->isHrd() || auth()->user()?->hasRole(User::ROLE_DIRECTOR) ? 'Karyawan Keluar' : 'Pengunduran Diri';
    }

    public static function getNavigationBadge(): ?string
    {
        if (! EmployeeExitService::canManage(auth()->user())) {
            return null;
        }

        $count = EmployeeExit::query()->whereIn('status', [ExitStatus::Submitted, ExitStatus::Processing])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        $clearance = fn (EmployeeExit $record): array => app(EmployeeExitService::class)->clearance($record);

        return $schema->components([
            Section::make('Pengajuan')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('employee.name')->label('Karyawan')
                    ->helperText(fn (EmployeeExit $record): string => $record->employee->nik.' · bergabung '.($record->employee->join_date?->translatedFormat('j M Y') ?? '-')),
                TextEntry::make('type')->label('Jenis'),
                TextEntry::make('status')->label('Status')->badge()->helperText(fn (EmployeeExit $record): ?string => $record->decision_note),
                TextEntry::make('submitted_on')->label('Diajukan')->date('j M Y'),
                TextEntry::make('last_working_day')->label('Hari kerja terakhir')->date('l, j M Y'),
                TextEntry::make('experienceLetter.number')->label('Paklaring')->placeholder('Belum dibuat')
                    ->url(fn (EmployeeExit $record): ?string => $record->experience_letter_id ? route('hr-letters.print', $record->experience_letter_id) : null, true),
                TextEntry::make('reason')->label('Alasan / keterangan')->columnSpanFull(),
            ]),
            Section::make('Pengecekan otomatis')->columns(3)->columnSpanFull()
                ->visible(fn (EmployeeExit $record): bool => EmployeeExitService::canManage(auth()->user()) || auth()->user()->hasRole(User::ROLE_DIRECTOR))
                ->schema([
                    TextEntry::make('inventory')->label('Barang inventaris dipinjam')
                        ->state(fn (EmployeeExit $record): string => $clearance($record)['inventory']->isEmpty()
                            ? 'Tidak ada'
                            : $clearance($record)['inventory']->map(fn (InventoryLoan $loan): string => ($loan->item?->name ?? $loan->code).' ('.$loan->code.')')->implode(', '))
                        ->color(fn (string $state): string => $state === 'Tidak ada' ? 'success' : 'danger')
                        ->url(fn (EmployeeExit $record): ?string => $clearance($record)['inventory']->isEmpty() || ! InventoryLoanResource::canViewAny() ? null : InventoryLoanResource::getUrl('index')),
                    TextEntry::make('loan')->label('Sisa kasbon')
                        ->state(fn (EmployeeExit $record): string => $clearance($record)['loan_remaining'] > 0
                            ? 'Rp'.number_format($clearance($record)['loan_remaining'], 0, ',', '.').' (dipotong dari gaji terakhir)'
                            : 'Lunas / tidak ada'),
                    TextEntry::make('leave')->label('Sisa cuti tahun ini')
                        ->state(fn (EmployeeExit $record): string => $clearance($record)['leave_remaining'].' hari')
                        ->helperText('Uang penggantian hak cuti dihitung Direksi di gaji terakhir.'),
                ]),
            Section::make('Daftar pengembalian & serah terima')->columnSpanFull()
                ->visible(fn (EmployeeExit $record): bool => $record->checklist !== null)
                ->schema([
                    TextEntry::make('checklist')->hiddenLabel()
                        ->state(fn (EmployeeExit $record): array => array_map(fn (array $row): string => ($row['done'] ? '✅ ' : '⬜ ').$row['item'], $record->checklistItems()))
                        ->listWithLineBreaks(),
                    TextEntry::make('hrd_note')->label('Catatan HRD')->placeholder('-'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada karyawan keluar')
            ->emptyStateIcon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->searchable()->weight('medium')
                    ->description(fn (EmployeeExit $record): string => $record->code),
                TextColumn::make('type')->label('Jenis'),
                TextColumn::make('last_working_day')->label('Hari terakhir')->date('j M Y')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (EmployeeExit $record): ?string => $record->status === ExitStatus::Processing && $record->pendingChecklistCount() > 0
                        ? $record->pendingChecklistCount().' hal belum beres' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ExitStatus::class),
                SelectFilter::make('type')->label('Jenis')->options(ExitType::class),
            ])
            ->recordUrl(fn (EmployeeExit $record): string => self::getUrl('view', ['record' => $record]));
    }

    /**
     * @return array<int, Action>
     */
    public static function listActions(): array
    {
        $service = fn (): EmployeeExitService => app(EmployeeExitService::class);

        return [
            Action::make('resign')->label('Ajukan pengunduran diri')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->color('gray')
                ->visible(fn (): bool => auth()->user()->employee?->is_active === true && ! EmployeeExitService::canManage(auth()->user()))
                ->modalDescription(fn (): string => 'Ajukan paling lambat '.Setting::get('offboarding.resign_notice_days').' hari sebelum hari kerja terakhir. HRD dan atasan Anda akan diberi tahu.')
                ->schema([
                    DatePicker::make('last_working_day')->label('Hari kerja terakhir')->required()
                        ->minDate(fn () => today()->addDays((int) Setting::get('offboarding.resign_notice_days'))),
                    Textarea::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(2000),
                ])
                ->action(function (array $data, Action $action) use ($service): void {
                    $exit = $service()->submitResignation(auth()->user(), $data['last_working_day'], $data['reason']);
                    Notification::make()->title('Pengajuan resign terkirim ke HRD')->success()->send();
                    $action->redirect(self::getUrl('view', ['record' => $exit]));
                }),
            Action::make('record')->label('Catat karyawan keluar')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => EmployeeExitService::canManage(auth()->user()))
                ->schema([
                    Select::make('employee_id')->label('Karyawan')->required()->searchable()
                        ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                    Select::make('type')->label('Jenis')->options(ExitType::class)->required()->default(ExitType::ContractEnded->value),
                    DatePicker::make('last_working_day')->label('Hari kerja terakhir')->required(),
                    Textarea::make('reason')->label('Keterangan')->required()->minLength(5)->maxLength(2000),
                ])
                ->action(function (array $data, Action $action) use ($service): void {
                    $exit = $service()->record($data, auth()->user());
                    Notification::make()->title('Karyawan keluar dicatat')->success()->send();
                    $action->redirect(self::getUrl('view', ['record' => $exit]));
                }),
        ];
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): EmployeeExitService => app(EmployeeExitService::class);
        $hrd = fn (): bool => EmployeeExitService::canManage(auth()->user());

        return [
            Action::make('approve')->label('Terima & proses')->icon(Heroicon::OutlinedCheck)->color('primary')
                ->visible(fn (EmployeeExit $record): bool => $hrd() && $record->status === ExitStatus::Submitted)
                ->schema([Textarea::make('note')->label('Catatan untuk karyawan (opsional)')->maxLength(255)])
                ->action(function (EmployeeExit $record, array $data) use ($service): void {
                    $service()->approve($record, auth()->user(), $data['note'] ?? null);
                    Notification::make()->title('Pengajuan diterima. Lanjutkan daftar pengembalian.')->success()->send();
                }),
            Action::make('reject')->label('Kembalikan')->icon(Heroicon::OutlinedXMark)->color('gray')
                ->visible(fn (EmployeeExit $record): bool => $hrd() && $record->status === ExitStatus::Submitted)
                ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                ->action(function (EmployeeExit $record, array $data) use ($service): void {
                    $service()->reject($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Pengajuan dikembalikan')->success()->send();
                }),
            Action::make('checklist')->label('Daftar pengembalian')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                ->visible(fn (EmployeeExit $record): bool => $hrd() && $record->status === ExitStatus::Processing)
                ->fillForm(fn (EmployeeExit $record): array => [
                    ...collect($record->checklistItems())->mapWithKeys(fn (array $row, int $index): array => ["item_{$index}" => $row['done']])->all(),
                    'note' => $record->hrd_note,
                ])
                ->schema(fn (EmployeeExit $record): array => [
                    ...collect($record->checklistItems())->map(fn (array $row, int $index): Checkbox => Checkbox::make("item_{$index}")->label($row['item']))->all(),
                    Textarea::make('note')->label('Catatan HRD')->maxLength(2000),
                ])
                ->action(function (EmployeeExit $record, array $data) use ($service): void {
                    $done = collect($record->checklistItems())->keys()->map(fn (int $index): bool => (bool) ($data["item_{$index}"] ?? false))->all();
                    $service()->saveChecklist($record, auth()->user(), $done, $data['note'] ?? null);
                    Notification::make()->title('Daftar pengembalian disimpan')->success()->send();
                }),
            Action::make('complete')->label('Selesaikan')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (EmployeeExit $record): bool => $hrd() && $record->status === ExitStatus::Processing)
                ->requiresConfirmation()
                ->modalDescription(fn (EmployeeExit $record): string => 'Tanggal keluar diisi di data karyawan. Akun web dan HP '
                    .($record->last_working_day->isAfter(today()) ? 'otomatis dinonaktifkan setelah '.$record->last_working_day->translatedFormat('j F Y').'.' : 'langsung dinonaktifkan.')
                    .' Direksi diberi tahu untuk menghitung gaji terakhir.')
                ->action(function (EmployeeExit $record) use ($service): void {
                    $service()->complete($record, auth()->user());
                    Notification::make()->title('Proses keluar selesai')->success()->send();
                }),
            Action::make('experienceLetter')->label('Buat paklaring')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                ->visible(fn (EmployeeExit $record): bool => $hrd() && $record->status === ExitStatus::Completed && $record->experience_letter_id === null)
                ->requiresConfirmation()
                ->modalDescription('Paklaring (surat keterangan pengalaman kerja) dibuat dengan nomor otomatis dan bisa dicetak dari menu Surat HR.')
                ->action(function (EmployeeExit $record) use ($service): void {
                    $letter = $service()->issueExperienceLetter($record, auth()->user());
                    Notification::make()->title("Paklaring {$letter->number} dibuat")->success()->send();
                }),
            Action::make('cancel')->label('Batalkan pengajuan')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (EmployeeExit $record): bool => ($record->employee->user_id === auth()->id() && $record->status === ExitStatus::Submitted) || ($hrd() && $record->status->isOpen()))
                ->requiresConfirmation()
                ->action(function (EmployeeExit $record) use ($service): void {
                    $service()->cancel($record, auth()->user());
                    Notification::make()->title('Pengajuan dibatalkan')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeExits::route('/'),
            'view' => ViewEmployeeExit::route('/{record}'),
        ];
    }
}
