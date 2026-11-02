<?php

namespace App\Filament\Resources\HrLetters;

use App\Enums\HrLetterType;
use App\Filament\Resources\HrLetters\Pages\ManageHrLetters;
use App\Models\Employee;
use App\Models\HrLetter;
use App\Models\Setting;
use App\Models\User;
use App\Services\HrLetterService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Surat HR bernomor otomatis: SP 1-3, surat keterangan kerja, dan paklaring, siap cetak.
 */
class HrLetterResource extends Resource
{
    protected static ?string $model = HrLetter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'surat HR';

    protected static ?string $pluralModelLabel = 'Surat HR';

    protected static ?string $slug = 'surat-hr';

    protected static ?int $navigationSort = 15;

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee', 'createdBy']);

        return $user?->isHrd() ? $query : $query->where('employee_id', $user?->employee?->id ?? 0)->whereNull('voided_at');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada surat')
            ->emptyStateDescription('Terbitkan SP, surat keterangan kerja, atau paklaring dari tombol di atas. Nomor dan isinya dibuat otomatis.')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->weight('medium')
                    ->description(fn (HrLetter $record): string => $record->issued_on->translatedFormat('j M Y')),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (HrLetter $record): string => str($record->subject)->limit(32)),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (HrLetter $record): string => match (true) {
                        $record->voided_at !== null => 'Dibatalkan',
                        $record->type->isWarning() && $record->isActiveWarning() => 'Berlaku s.d. '.$record->valid_until->translatedFormat('j M Y'),
                        $record->type->isWarning() => 'Sudah tidak berlaku',
                        default => 'Terbit',
                    })
                    ->color(fn (HrLetter $record): string => match (true) {
                        $record->voided_at !== null => 'gray',
                        $record->isActiveWarning() => 'danger',
                        default => 'success',
                    })
                    ->description(fn (HrLetter $record): ?string => $record->void_reason),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(HrLetterType::class),
                TernaryFilter::make('active_warning')->label('SP yang masih berlaku')
                    ->queries(
                        true: fn (Builder $query) => $query->activeWarnings(),
                        false: fn (Builder $query) => $query->whereNotIn('id', HrLetter::query()->activeWarnings()->select('id')),
                    ),
            ])
            ->recordActions([
                Action::make('print')->label('Cetak')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (HrLetter $record): string => route('hr-letters.print', $record), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('void')->label('Batalkan surat')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (HrLetter $record): bool => $record->voided_at === null && auth()->user()->isHrd())
                        ->modalDescription('Surat tetap tersimpan dengan tanda DIBATALKAN. Nomornya tidak dipakai ulang.')
                        ->schema([Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(500)])
                        ->action(function (HrLetter $record, array $data, HrLetterService $service): void {
                            $service->void($record, auth()->user(), $data['reason']);
                            Notification::make()->title('Surat dibatalkan')->success()->send();
                        }),
                ]),
            ]);
    }

    public static function issueAction(): Action
    {
        return Action::make('issue')
            ->label('Buat surat')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->modalDescription('Nomor surat dan isi standarnya dibuat otomatis dari data karyawan. Setelah dibuat, klik Cetak untuk mencetak atau menyimpan PDF.')
            ->schema([
                Select::make('type')->label('Jenis surat')->options(HrLetterType::class)->required()->live()
                    ->default(HrLetterType::EmploymentCertificate->value)
                    ->afterStateUpdated(fn (Set $set) => $set('employee_id', null)),
                Select::make('employee_id')->label('Karyawan')->required()->searchable()->live()
                    ->options(fn (Get $get): array => self::employeeOptions(self::typeFrom($get('type'))))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set, HrLetterService $service): void {
                        if ($state !== null && self::typeFrom($get('type'))?->isWarning()) {
                            $set('type', $service->suggestedWarning(Employee::query()->findOrFail($state))->value);
                        }
                    })
                    ->helperText(fn (Get $get): ?string => self::typeFrom($get('type'))?->isWarning()
                        ? 'Tingkat SP otomatis naik bila karyawan masih punya SP yang berlaku.' : null),
                DatePicker::make('issued_on')->label('Tanggal surat')->required()->default(now())->native(false)->displayFormat('j M Y'),
                Textarea::make('subject')->required()->minLength(5)->maxLength(1000)->rows(3)
                    ->label(fn (Get $get): string => match (self::typeFrom($get('type'))) {
                        HrLetterType::EmploymentCertificate => 'Keperluan surat',
                        HrLetterType::ExperienceLetter => 'Penilaian selama bekerja',
                        default => 'Pelanggaran yang dilakukan',
                    })
                    ->placeholder(fn (Get $get): string => match (self::typeFrom($get('type'))) {
                        HrLetterType::EmploymentCertificate => 'Contoh: pengajuan KPR di Bank BCA',
                        HrLetterType::ExperienceLetter => 'Contoh: Selama bekerja yang bersangkutan menunjukkan dedikasi dan perilaku yang baik, dan berhenti atas permintaan sendiri.',
                        default => 'Contoh: tidak masuk kerja tanpa keterangan pada 3, 4, dan 5 November 2026',
                    }),
                TextInput::make('reference')->label('Pasal yang dilanggar (boleh kosong)')->maxLength(255)
                    ->placeholder('Contoh: Peraturan Perusahaan Pasal 25 ayat 2')
                    ->visible(fn (Get $get): bool => (bool) self::typeFrom($get('type'))?->isWarning()),
                Textarea::make('details')->label('Catatan tambahan (boleh kosong)')->maxLength(2000)->rows(2),
                Select::make('signer_employee_id')->label('Ditandatangani oleh')->searchable()
                    ->default(fn (): ?int => auth()->user()->employee?->id)
                    ->options(fn (): array => Employee::query()->where('is_active', true)->whereHas('user', fn (Builder $query) => $query->role([User::ROLE_HRD, User::ROLE_DIRECTOR]))
                        ->orderBy('name')->get()->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name])->all()),
            ])
            ->action(function (array $data, HrLetterService $service): void {
                $letter = $service->issue($data, auth()->user());
                Notification::make()->title("Surat {$letter->number} dibuat")->success()
                    ->actions([Action::make('print')->label('Cetak sekarang')->url(route('hr-letters.print', $letter), shouldOpenInNewTab: true)])
                    ->send();
            });
    }

    public static function letterheadAction(): Action
    {
        return Action::make('letterhead')
            ->label('Kop surat')
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->modalDescription('Nama dan alamat perusahaan yang tampil di bagian atas setiap surat.')
            ->fillForm(fn (): array => [
                'name' => Setting::get('company.name'),
                'address' => Setting::get('company.address'),
                'city' => Setting::get('company.city'),
            ])
            ->schema([
                TextInput::make('name')->label('Nama perusahaan')->required()->maxLength(120),
                Textarea::make('address')->label('Alamat, telepon, email')->maxLength(300)->rows(2),
                TextInput::make('city')->label('Kota tempat surat dibuat')->maxLength(60),
            ])
            ->action(function (array $data): void {
                foreach (['name', 'address', 'city'] as $key) {
                    Setting::put("company.{$key}", trim((string) ($data[$key] ?? '')));
                }

                Notification::make()->title('Kop surat disimpan')->success()->send();
            });
    }

    private static function typeFrom(mixed $state): ?HrLetterType
    {
        return $state instanceof HrLetterType ? $state : HrLetterType::tryFrom((string) $state);
    }

    /**
     * @return array<int, string>
     */
    private static function employeeOptions(?HrLetterType $type): array
    {
        return Employee::query()
            ->when($type === HrLetterType::ExperienceLetter, fn (Builder $query) => $query->withTrashed()->whereNotNull('resign_date'))
            ->when($type !== HrLetterType::ExperienceLetter, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageHrLetters::route('/'),
        ];
    }
}
