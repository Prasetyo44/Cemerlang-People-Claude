<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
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
 * Batas-batas harian yang dulu tertanam di kode (akurasi GPS, umur foto kunjungan, scan ganda security, hari layanan ATK).
 * Diubah HRD dari panel tanpa programmer.
 *
 * @property-read Schema $form
 */
class GeneralSettings extends Page
{
    /**
     * Kunci setting => [label, satuan, penjelasan, minimal, maksimal].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: int, 4: int}>
     */
    public const NUMBER_FIELDS = [
        'attendance.gps_max_accuracy_m' => ['Akurasi GPS maksimal saat absen lapangan', 'meter', 'Bawaan 100 meter. Bila sinyal GPS HP lebih lemah dari ini, absen ditolak dan karyawan diminta pindah ke tempat terbuka.', 10, 2000],
        'visit.max_accuracy_m' => ['Akurasi GPS maksimal saat foto kunjungan', 'meter', 'Makin kecil makin ketat. Bawaan 100 meter.', 10, 2000],
        'visit.max_photo_age_minutes' => ['Umur foto kunjungan paling lama', 'menit', 'Foto yang diambil lebih lama dari ini dianggap bukan foto di lokasi.', 1, 120],
        'security.max_accuracy_m' => ['Akurasi GPS maksimal saat absen security', 'meter', 'Berlaku untuk petugas security pihak ketiga yang absen lewat HP jaga.', 10, 2000],
        'security.duplicate_scan_minutes' => ['Jeda scan ganda security', 'menit', 'Scan mesin kedua dalam rentang ini setelah absen masuk diabaikan, bukan dianggap absen pulang.', 1, 240],
    ];

    /**
     * Hari dalam seminggu sesuai urutan Carbon (0 = Minggu).
     *
     * @var array<int, string>
     */
    public const WEEKDAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 0 => 'Minggu'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $slug = 'pengaturan-umum';

    protected static ?string $navigationLabel = 'Pengaturan Umum';

    protected static ?string $title = 'Pengaturan Umum';

    protected static ?int $navigationSort = 10;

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
        $values = collect(array_keys(self::NUMBER_FIELDS))
            ->mapWithKeys(fn (string $key): array => [self::fieldName($key) => Setting::get($key)])
            ->put('stationery_service_weekday', (int) Setting::get('stationery.service_weekday'));

        $this->form->fill($values->all());
    }

    public function form(Schema $schema): Schema
    {
        $number = function (string $key): TextInput {
            [$label, $unit, $help, $min, $max] = self::NUMBER_FIELDS[$key];

            return TextInput::make(self::fieldName($key))
                ->label($label)
                ->helperText($help)
                ->numeric()
                ->integer()
                ->minValue($min)
                ->maxValue($max)
                ->suffix($unit)
                ->required();
        };

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Absensi GPS karyawan lapangan')
                    ->columns(2)
                    ->schema([$number('attendance.gps_max_accuracy_m')]),
                Section::make('Kunjungan customer')
                    ->columns(2)
                    ->schema([$number('visit.max_accuracy_m'), $number('visit.max_photo_age_minutes')]),
                Section::make('Security pihak ketiga')
                    ->columns(2)
                    ->schema([$number('security.max_accuracy_m'), $number('security.duplicate_scan_minutes')]),
                Section::make('Bon ATK')
                    ->columns(2)
                    ->schema([
                        Select::make('stationery_service_weekday')
                            ->label('Hari layanan ATK')
                            ->helperText('Hari HRD/GA menyerahkan barang ATK. Bon yang masuk dijadwalkan ke hari ini.')
                            ->options(self::WEEKDAYS)
                            ->required(),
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

        foreach (array_keys(self::NUMBER_FIELDS) as $key) {
            Setting::put($key, (int) $data[self::fieldName($key)]);
        }

        Setting::put('stationery.service_weekday', (int) $data['stationery_service_weekday']);

        Notification::make()->title('Pengaturan disimpan dan langsung berlaku.')->success()->send();
    }

    /**
     * Nama isian formulir tidak boleh memakai titik, jadi "visit.max_accuracy_m" menjadi "visit_max_accuracy_m".
     */
    private static function fieldName(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
