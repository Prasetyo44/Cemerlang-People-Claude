<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\Position;
use App\Models\User;
use App\Services\FeatureSwitch;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Tim IT memilih menu yang tampil untuk setiap peran login dan setiap jabatan (diambil langsung dari menu Jabatan).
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
            'positions' => self::positions()->mapWithKeys(fn (Position $position): array => [$position->id => MenuAccess::enabledForPosition($position)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $checkboxes = fn (string $name, string $label): CheckboxList => CheckboxList::make($name)->label($label)
            ->options(self::featureOptions())->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->bulkToggleable()->gridDirection('row');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Berdasarkan peran login')
                    ->description('Centang menu yang boleh tampil. Bila seseorang punya beberapa peran (misalnya Karyawan dan HRD), menu tampil selama salah satu perannya mengizinkan.')
                    ->collapsible()
                    ->schema(collect(MenuAccess::ROLES)->map(fn (string $role): CheckboxList => $checkboxes("roles.{$role}", UserForm::ROLE_LABELS[$role]))->all()),
                Section::make('Berdasarkan jabatan')
                    ->description('Daftar ini selalu sama dengan menu Jabatan: jabatan baru, ganti nama, atau ganti level langsung muncul di sini. Aturan jabatan berlaku bersamaan dengan aturan peran: menu yang dimatikan untuk suatu jabatan tidak tampil bagi karyawan dengan jabatan itu.')
                    ->collapsible()
                    ->schema(self::positions()->map(fn (Position $position): Section => Section::make($position->name)
                        ->description(fn (Get $get): string => ($position->level?->getLabel() ?? 'Staff').' · '.$position->employees_count.' karyawan · '.count((array) $get("positions.{$position->id}")).' dari '.count(MenuAccess::FEATURES).' menu aktif')
                        ->collapsible()
                        ->collapsed()
                        ->compact()
                        ->schema([$checkboxes("positions.{$position->id}", 'Menu')->hiddenLabel()->live()]))
                        ->all()),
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
        return 'Menu yang tidak dicentang hilang dari samping dan halamannya tidak bisa dibuka. Hak akses bawaan tetap berlaku, misalnya Rekrutmen tetap khusus HRD. Tim IT selalu melihat semua menu. Fitur yang dimatikan di halaman Fitur Aktif hilang untuk semua peran, apa pun centangnya di sini.';
    }

    /**
     * Fitur yang dimatikan di halaman Fitur Aktif tetap terlihat di sini dengan keterangan; centangnya disimpan dan berlaku lagi saat fitur diaktifkan kembali.
     *
     * @return array<string, string>
     */
    private static function featureOptions(): array
    {
        return collect(MenuAccess::featureOptions())
            ->map(fn (string $label, string $feature): string => FeatureSwitch::isEnabled($feature) ? $label : $label.' (dimatikan di Fitur Aktif)')
            ->all();
    }

    /**
     * Jabatan dibaca langsung dari menu Jabatan setiap kali halaman dibuka.
     *
     * @return Collection<int, Position>
     */
    private static function positions(): Collection
    {
        return Position::query()->withCount('employees')->orderByDesc('level')->orderBy('name')->get();
    }

    public function save(): void
    {
        $data = $this->form->getState();
        // Aturan level lama sudah dipindahkan ke tiap jabatan saat halaman dibuka, jadi cukup aturan per jabatan yang disimpan.
        MenuAccess::save($data['roles'] ?? [], [], self::positions()->mapWithKeys(fn (Position $position): array => [$position->id => array_values($data['positions'][$position->id] ?? [])])->all());

        Notification::make()->title('Pengaturan menu disimpan.')->success()->send();
    }
}
