<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\OnlySystemOwnerCanSave;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Services\MenuAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Aturan hitung lembur yang bisa diubah Tim IT tanpa mengubah kode; HRD hanya melihat.
 *
 * @property-read Schema $form
 */
class OvertimeSettings extends Page
{
    use OnlySystemOwnerCanSave;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $slug = 'aturan-lembur';

    protected static ?string $navigationLabel = 'Aturan Lembur';

    protected static ?string $title = 'Aturan Lembur';

    protected static ?int $navigationSort = 20;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return ($user?->isHrd() ?? false) && MenuAccess::allows($user, 'overtime');
    }

    public function mount(): void
    {
        $this->form->fill([
            'meal_allowance' => Setting::get('overtime.meal_allowance'),
            'meal_min_minutes' => Setting::get('overtime.meal_min_minutes'),
            'meal_excluded_department_ids' => self::excludedDepartmentIds(),
            'saturday_multiplier' => Setting::get('overtime.saturday_multiplier'),
            'sunday_multiplier' => Setting::get('overtime.sunday_multiplier'),
            'overtime_only_weekdays' => array_map('intval', (array) Setting::get('attendance.overtime_only_weekdays')),
            'holiday_multiplier' => Setting::get('overtime.holiday_multiplier'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(fn (): bool => ! static::canSaveSettings())
            ->components([
                Section::make('Uang makan lembur')
                    ->columns(2)
                    ->schema([
                        TextInput::make('meal_allowance')->label('Nominal per kejadian')->numeric()->minValue(0)->prefix('Rp')->required(),
                        TextInput::make('meal_min_minutes')->label('Minimal menit lembur')->numeric()->minValue(0)->suffix('menit')->required(),
                        Select::make('meal_excluded_department_ids')->label('Departemen tanpa uang makan')->columnSpanFull()
                            ->multiple()->searchable()->preload()
                            ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->helperText('Diambil langsung dari menu Departemen, jadi ganti nama departemen tidak memutus aturan ini.'),
                    ]),
                Section::make('Hari yang selalu dihitung lembur')
                    ->description('Karyawan yang masuk di hari ini tidak dihitung masuk kerja (Harian Lepas tidak dapat upah harian), tetapi dihitung lembur lewat SPL "Hari libur".')
                    ->schema([
                        CheckboxList::make('overtime_only_weekdays')->label('Hari')->options(GeneralSettings::WEEKDAYS)->columns(7),
                    ]),
                Section::make('Pengali tarif lembur')
                    ->description('Dipakai jenis lembur yang memakai pengali (menu Jenis Lembur).')
                    ->columns(3)
                    ->schema([
                        TextInput::make('saturday_multiplier')->label('Hari Sabtu')->numeric()->minValue(1)->step(0.5)->prefix('×')->required(),
                        TextInput::make('sunday_multiplier')->label('Hari Minggu')->numeric()->minValue(1)->step(0.5)->prefix('×')->required(),
                        TextInput::make('holiday_multiplier')->label('Libur nasional')->numeric()->minValue(1)->step(0.5)->prefix('×')->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Simpan')->submit('save')->visible(fn (): bool => static::canSaveSettings())]),
                ]),
        ]);
    }

    /**
     * Departemen tanpa uang makan: daftar yang tersimpan, ditambah departemen yang cocok dengan kata nama dari cara lama.
     *
     * @return list<int>
     */
    private static function excludedDepartmentIds(): array
    {
        $words = array_filter(array_map(fn ($word): string => mb_strtolower(trim((string) $word)), (array) Setting::get('overtime.meal_excluded_departments')));
        $fromWords = Department::query()->get(['id', 'name'])
            ->filter(fn (Department $department): bool => collect($words)->contains(fn (string $word): bool => str_contains(mb_strtolower($department->name), $word)))
            ->pluck('id')->all();

        return array_values(array_unique([...array_map('intval', (array) Setting::get('overtime.meal_excluded_department_ids')), ...$fromWords]));
    }

    public function save(): void
    {
        $this->ensureCanSaveSettings();

        $data = $this->form->getState();

        foreach (['meal_allowance', 'meal_min_minutes', 'saturday_multiplier', 'sunday_multiplier', 'holiday_multiplier'] as $key) {
            Setting::put("overtime.{$key}", str_ends_with($key, '_multiplier') ? (float) $data[$key] : (int) $data[$key]);
        }

        Setting::put('attendance.overtime_only_weekdays', array_values(array_map('intval', $data['overtime_only_weekdays'] ?? [])));

        Setting::put('overtime.meal_excluded_department_ids', array_values(array_map('intval', $data['meal_excluded_department_ids'] ?? [])));
        // Aturan kata nama departemen (cara lama) sudah dipindah ke daftar departemen di atas.
        Setting::put('overtime.meal_excluded_departments', []);

        Notification::make()->title('Aturan lembur disimpan. Berlaku untuk hitungan berikutnya.')->success()->send();
    }
}
