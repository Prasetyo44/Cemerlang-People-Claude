<?php

namespace App\Filament\Pages;

use App\Enums\Review360Relation;
use App\Filament\Pages\Concerns\OnlySystemOwnerCanSave;
use App\Models\Setting;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\Review360Service;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Aturan penilaian 360: bobot tiap kelompok penilai, minimal penilai agar hasil kelompok tampil, dan daftar pertanyaan.
 * Hanya Tim IT yang bisa mengubah; HRD melihat. Putaran yang sudah dibuat memakai salinan aturan saat dibuat.
 *
 * @property-read Schema $form
 */
class Review360Settings extends Page
{
    use OnlySystemOwnerCanSave;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $slug = 'aturan-penilaian-360';

    protected static ?string $navigationLabel = 'Aturan Penilaian 360';

    protected static ?string $title = 'Aturan Penilaian 360';

    protected static ?int $navigationSort = 22;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return ($user?->isHrd() ?? false) && MenuAccess::allows($user, 'review_360');
    }

    public function mount(): void
    {
        $rules = Review360Service::currentRules();

        $this->form->fill([
            'weights' => $rules['weights'],
            'min_raters' => $rules['min_raters'],
            'max_suggested_per_group' => (int) Setting::get('review360.max_suggested_per_group'),
            'questions' => $rules['questions'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(fn (): bool => ! static::canSaveSettings())
            ->components([
                Section::make('Bobot kelompok penilai')
                    ->description('Total harus 100%. Bila satu kelompok belum cukup penilai, bobotnya dibagi ke kelompok lain.')
                    ->columns(4)
                    ->schema(collect(Review360Relation::cases())->map(fn (Review360Relation $relation) => TextInput::make("weights.{$relation->value}")
                        ->label($relation->getLabel())->numeric()->minValue(0)->maxValue(100)->suffix('%')->required())->all()),
                Section::make('Menjaga kerahasiaan penilai')
                    ->columns(2)
                    ->schema([
                        TextInput::make('min_raters')->label('Minimal penilai per kelompok')->integer()->minValue(1)->maxValue(10)->required()
                            ->helperText('Rata-rata rekan, bawahan, dan departemen terkait baru tampil bila sebanyak ini sudah mengisi. Atasan selalu tampil.'),
                        TextInput::make('max_suggested_per_group')->label('Usulan penilai otomatis per kelompok')->integer()->minValue(1)->maxValue(20)->required()
                            ->helperText('Jumlah maksimal rekan dan bawahan yang diusulkan otomatis. HRD tetap bisa menambah sendiri.'),
                    ]),
                Section::make('Pertanyaan')
                    ->description('Setiap pertanyaan dinilai 1 (sangat kurang) sampai 5 (sangat baik). Berlaku untuk putaran yang dibuat sesudah disimpan.')
                    ->schema([
                        Repeater::make('questions')->hiddenLabel()->simple(TextInput::make('question')->required()->maxLength(200))
                            ->minItems(1)->maxItems(20)->reorderable()->addActionLabel('Tambah pertanyaan'),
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

    public function save(): void
    {
        $this->ensureCanSaveSettings();

        $data = $this->form->getState();
        $weights = collect(Review360Relation::cases())->mapWithKeys(fn (Review360Relation $relation): array => [$relation->value => (float) ($data['weights'][$relation->value] ?? 0)])->all();

        if (($error = Review360Service::validateWeights($weights)) !== null) {
            throw ValidationException::withMessages(['data.weights.atasan' => $error]);
        }

        Setting::put('review360.weights', $weights);
        Setting::put('review360.min_raters', (int) $data['min_raters']);
        Setting::put('review360.max_suggested_per_group', (int) $data['max_suggested_per_group']);
        Setting::put('review360.questions', array_values(array_filter(array_map(fn ($question): string => trim((string) $question), $data['questions'] ?? []))));

        Notification::make()->title('Aturan penilaian 360 disimpan. Berlaku untuk putaran berikutnya.')->success()->send();
    }
}
