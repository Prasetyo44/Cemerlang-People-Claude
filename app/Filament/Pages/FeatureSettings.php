<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\FeatureSwitch;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Saklar utama fitur: Tim IT (pemegang sistem) mengaktifkan atau menonaktifkan modul untuk seluruh perusahaan.
 * HRD dan Direksi tidak bisa membuka halaman ini.
 *
 * @property-read Schema $form
 */
class FeatureSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPower;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $slug = 'fitur-aktif';

    protected static ?string $navigationLabel = 'Fitur Aktif';

    protected static ?string $title = 'Fitur Aktif';

    protected static ?int $navigationSort = 29;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->isSystemOwner() ?? false;
    }

    public function mount(): void
    {
        $enabled = FeatureSwitch::enabled();

        $this->form->fill([
            'features' => collect(FeatureSwitch::GROUPS)->flatten()->mapWithKeys(fn (string $feature): array => [$feature => in_array($feature, $enabled, true)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $sections = collect(FeatureSwitch::GROUPS)->map(fn (array $features, string $group): Section => Section::make($group)
            ->compact()
            ->columns(['default' => 1, 'md' => 2])
            ->schema(collect($features)->map(fn (string $feature): Toggle => Toggle::make("features.{$feature}")
                ->label(FeatureSwitch::label($feature))
                ->onColor('success'))->all()))
            ->values()
            ->all();

        return $schema
            ->statePath('data')
            ->components([
                ...$sections,
                Section::make('Selalu aktif')
                    ->description('Bagian inti ini dibutuhkan agar aplikasi tetap bisa dipakai dan diatur, jadi tidak bisa dimatikan.')
                    ->compact()
                    ->collapsible()
                    ->collapsed()
                    ->schema([Text::make(implode(' · ', FeatureSwitch::CORE))]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Simpan fitur')->submit('save')]),
                ]),
        ]);
    }

    public function getSubheading(): string
    {
        return 'Fitur yang dimatikan hilang dari menu website dan aplikasi HP untuk semua orang, dan halamannya tidak bisa dibuka. Data lama tetap tersimpan dan muncul lagi saat fitur diaktifkan. Setiap perubahan tercatat di Riwayat Perubahan.';
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = (array) ($this->form->getState()['features'] ?? []);
        FeatureSwitch::save(array_keys(array_filter($state)));

        Notification::make()->title('Fitur aktif disimpan.')->body('Aplikasi HP mengikuti setelah layar Beranda ditarik ke bawah atau dibuka ulang.')->success()->send();
    }
}
