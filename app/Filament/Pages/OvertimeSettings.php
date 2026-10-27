<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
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
 * Aturan hitung lembur yang bisa diubah HRD tanpa mengubah kode.
 *
 * @property-read Schema $form
 */
class OvertimeSettings extends Page
{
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

        return $user?->isHrd() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'meal_allowance' => Setting::get('overtime.meal_allowance'),
            'meal_min_minutes' => Setting::get('overtime.meal_min_minutes'),
            'meal_excluded_departments' => Setting::get('overtime.meal_excluded_departments'),
            'sunday_multiplier' => Setting::get('overtime.sunday_multiplier'),
            'holiday_multiplier' => Setting::get('overtime.holiday_multiplier'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Uang makan lembur')
                    ->columns(2)
                    ->schema([
                        TextInput::make('meal_allowance')->label('Nominal per kejadian')->numeric()->minValue(0)->prefix('Rp')->required(),
                        TextInput::make('meal_min_minutes')->label('Minimal menit lembur')->numeric()->minValue(0)->suffix('menit')->required(),
                        TagsInput::make('meal_excluded_departments')->label('Departemen tanpa uang makan')->columnSpanFull()
                            ->helperText('Nama departemen yang mengandung kata ini tidak mendapat uang makan, misalnya Delivery.'),
                    ]),
                Section::make('Pengali tarif lembur')
                    ->columns(2)
                    ->schema([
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
                    Actions::make([Action::make('save')->label('Simpan')->submit('save')]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach (['meal_allowance', 'meal_min_minutes', 'sunday_multiplier', 'holiday_multiplier'] as $key) {
            Setting::put("overtime.{$key}", $key === 'sunday_multiplier' || $key === 'holiday_multiplier' ? (float) $data[$key] : (int) $data[$key]);
        }

        Setting::put('overtime.meal_excluded_departments', array_values($data['meal_excluded_departments'] ?? []));

        Notification::make()->title('Aturan lembur disimpan. Berlaku untuk hitungan berikutnya.')->success()->send();
    }
}
