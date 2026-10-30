<?php

namespace App\Filament\Pages;

use App\Enums\PositionLevel;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;
use App\Services\MenuAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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
 * Tim IT memilih menu yang tampil untuk setiap peran login dan level jabatan.
 *
 * @property-read Schema $form
 */
class MenuSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $slug = 'menu-per-peran';

    protected static ?string $navigationLabel = 'Menu per Peran';

    protected static ?string $title = 'Menu per Peran';

    protected static ?int $navigationSort = 30;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->hasRole(User::ROLE_SUPER_ADMIN) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'roles' => collect(MenuAccess::ROLES)->mapWithKeys(fn (string $role): array => [$role => MenuAccess::enabledFor('roles', $role)])->all(),
            'levels' => collect(PositionLevel::cases())->mapWithKeys(fn (PositionLevel $level): array => [$level->value => MenuAccess::enabledFor('levels', $level->value)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $checkboxes = fn (string $name, string $label): CheckboxList => CheckboxList::make($name)->label($label)
            ->options(MenuAccess::featureOptions())->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->bulkToggleable()->gridDirection('row');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Berdasarkan peran login')
                    ->description('Centang menu yang boleh tampil. Bila seseorang punya beberapa peran (misalnya Karyawan dan HRD), menu tampil selama salah satu perannya mengizinkan.')
                    ->collapsible()
                    ->schema(collect(MenuAccess::ROLES)->map(fn (string $role): CheckboxList => $checkboxes("roles.{$role}", UserForm::ROLE_LABELS[$role]))->all()),
                Section::make('Berdasarkan level jabatan')
                    ->description('Aturan level berlaku bersamaan dengan aturan peran: menu yang dimatikan untuk suatu level tidak tampil bagi level itu.')
                    ->collapsible()
                    ->collapsed()
                    ->schema(collect(PositionLevel::cases())->map(fn (PositionLevel $level): CheckboxList => $checkboxes("levels.{$level->value}", $level->getLabel()))->all()),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Simpan menu')->submit('save')]),
                ]),
        ]);
    }

    public function getSubheading(): string
    {
        return 'Menu yang tidak dicentang hilang dari samping dan halamannya tidak bisa dibuka. Hak akses bawaan tetap berlaku, misalnya Rekrutmen tetap khusus HRD. Tim IT selalu melihat semua menu.';
    }

    public function save(): void
    {
        $data = $this->form->getState();
        MenuAccess::save($data['roles'] ?? [], $data['levels'] ?? []);

        Notification::make()->title('Pengaturan menu disimpan.')->success()->send();
    }
}
