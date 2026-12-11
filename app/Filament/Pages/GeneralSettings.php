<?php

namespace App\Filament\Pages;

use App\Enums\PositionLevel;
use App\Filament\Pages\Concerns\OnlySystemOwnerCanSave;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
 * Batas-batas harian yang dulu tertanam di kode (akurasi GPS, umur foto kunjungan, scan ganda security, hari layanan ATK, upah Harian Lepas).
 * Diubah Tim IT dari panel tanpa programmer; HRD hanya melihat.
 *
 * @property-read Schema $form
 */
class GeneralSettings extends Page
{
    use OnlySystemOwnerCanSave;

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
        'recruitment.pass_score' => ['Nilai lulus tes rekrutmen', 'dari 100', 'Bila HRD hanya mengisi nilai tanpa memilih hasil, nilai sebesar ini atau lebih dianggap lulus.', 0, 100],
        'contracts.max_pkwt_months' => ['Lama satu kontrak PKWT paling lama', 'bulan', 'Bawaan 60 bulan (5 tahun, PP 35/2021). Kontrak digital yang lebih lama dari ini ditolak.', 1, 60],
        'offboarding.resign_notice_days' => ['Pengajuan resign paling lambat', 'hari sebelum hari terakhir', 'Bawaan 30 hari. Isi 0 bila karyawan boleh resign kapan saja.', 0, 90],
        'department_kpi.near_percent' => ['Batas warna kuning laporan departemen', '% pencapaian', 'Bawaan 80%. Pencapaian 100% ke atas hijau, dari angka ini sampai di bawah 100% kuning, di bawahnya merah.', 1, 99],
        'profile.photo_max_mb' => ['Ukuran foto profil paling besar', 'MB', 'Bawaan 5 MB. Foto otomatis dipotong persegi dan dikecilkan saat disimpan, jadi tidak memberatkan server.', 1, 20],
        'security.duplicate_scan_minutes' => ['Jeda scan ganda security', 'menit', 'Scan mesin kedua dalam rentang ini setelah absen masuk diabaikan, bukan dianggap absen pulang.', 1, 240],
        'auth.max_failed_logins_per_ip' => ['Batas login HP gagal dari satu jaringan', 'kali per 15 menit', 'Bawaan 30. Mencegah orang menebak kata sandi banyak akun sekaligus. Login yang berhasil tidak dihitung.', 5, 500],
        'safety.ppe_reminder_days' => ['Ingatkan APD yang perlu diganti', 'hari sebelumnya', 'Bawaan 7 hari. Petugas K3 dan HRD mendapat pemberitahuan tiap pagi.', 0, 60],
        'training.reminder_days' => ['Ingatkan peserta pelatihan', 'hari sebelum mulai', 'Bawaan 1 hari. Isi 0 untuk mengingatkan pada pagi hari pelatihan.', 0, 30],
        'evaluation.lead_days' => ['Buat evaluasi percobaan/kontrak', 'hari sebelum berakhir', 'Bawaan 21 hari. Atasan langsung mendapat tugas mengisi evaluasi, lalu Direksi memutuskan.', 1, 90],
        'suggestion.daily_limit' => ['Batas saran per karyawan', 'saran per hari', 'Bawaan 5. Mencegah iseng/spam, juga untuk saran anonim (dihitung tanpa menyimpan nama).', 1, 50],
        'survey.min_responses' => ['Rekap survei tampil bila pengisi minimal', 'orang', 'Bawaan 5. Berlaku juga untuk rincian per departemen, supaya jawaban tidak bisa ditebak.', 1, 50],
        'auth.mobile_token_days' => ['Lama login di HP berlaku', 'hari', 'Bawaan 180 hari. Setelah itu karyawan diminta login lagi, supaya HP yang hilang tidak memegang akses selamanya.', 7, 730],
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
            ->put('stationery_service_weekday', (int) Setting::get('stationery.service_weekday'))
            ->put('daily_worker_default_wage', (int) Setting::get('daily_worker.default_wage'))
            ->put('daily_worker_period_start_weekday', (int) Setting::get('daily_worker.period_start_weekday'))
            ->put('daily_worker_pay_weekday', (int) Setting::get('daily_worker.pay_weekday'))
            ->put('daily_worker_pay_sick_with_letter', (bool) Setting::get('daily_worker.pay_sick_with_letter'))
            ->put('maps_google_api_key', (string) Setting::get('maps.google_api_key'))
            ->put('security_two_factor_roles', (array) Setting::get('security.two_factor_roles'))
            ->put('safety_officer_department_ids', array_map('intval', (array) Setting::get('safety.officer_department_ids')))
            ->put('safety_ppe_items', collect((array) Setting::get('safety.ppe_items'))->map(fn (mixed $months, string $item): string => $item.' | '.(int) $months)->implode("\n"))
            ->put('reimbursement_annual_limits', collect(PositionLevel::cases())->mapWithKeys(fn (PositionLevel $level): array => ['level_'.$level->value => (int) (((array) Setting::get('reimbursement.annual_limits'))[$level->value] ?? 0)])->all())
            ->put('evaluation_criteria', implode("\n", (array) Setting::get('evaluation.criteria')))
            ->put('offboarding_checklist_items', implode("\n", (array) Setting::get('offboarding.checklist_items')));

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
            ->disabled(fn (): bool => ! static::canSaveSettings())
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
                Section::make('Rekrutmen dan kontrak kerja')
                    ->columns(2)
                    ->schema([$number('recruitment.pass_score'), $number('contracts.max_pkwt_months')]),
                Section::make('Pelatihan')
                    ->columns(2)
                    ->schema([$number('training.reminder_days')]),
                Section::make('Kotak saran & survei anonim')
                    ->columns(2)
                    ->schema([$number('suggestion.daily_limit'), $number('survey.min_responses')]),
                Section::make('Evaluasi masa percobaan & akhir kontrak')
                    ->columns(2)
                    ->schema([
                        $number('evaluation.lead_days'),
                        Textarea::make('evaluation_criteria')
                            ->label('Kriteria penilaian (skala 1-5)')
                            ->helperText('Satu baris satu kriteria, paling banyak 12. Evaluasi yang sudah dibuat tetap memakai kriteria lamanya.')
                            ->rows(6)->required()
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                if (count(array_filter(array_map('trim', explode("\n", (string) $value)))) > 12) {
                                    $fail('Kriteria paling banyak 12 baris.');
                                }
                            }),
                    ]),
                Section::make('Plafon reimbursement per tahun')
                    ->description('Batas total reimbursement satu karyawan dalam setahun menurut level jabatannya. Isi 0 bila tanpa batas. Pengajuan yang melebihi sisa plafon ditolak; yang ditolak atau dibatalkan tidak dihitung.')
                    ->columns(3)
                    ->schema(collect(PositionLevel::cases())->map(fn (PositionLevel $level): TextInput => TextInput::make('reimbursement_annual_limits.level_'.$level->value)
                        ->label($level->getLabel())
                        ->numeric()->integer()->minValue(0)->maxValue(1_000_000_000)->prefix('Rp')->required())
                        ->all()),
                Section::make('K3 (keselamatan kerja)')
                    ->description('Laporan kecelakaan kerja ditindaklanjuti HRD dan petugas dari departemen di bawah ini (misalnya HSE).')
                    ->columns(2)
                    ->schema([
                        Select::make('safety_officer_department_ids')
                            ->label('Departemen petugas K3')
                            ->multiple()
                            ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                        $number('safety.ppe_reminder_days'),
                        Textarea::make('safety_ppe_items')
                            ->label('Daftar APD dan masa ganti')
                            ->helperText('Satu baris satu APD: nama | berapa bulan sekali diganti. Contoh: Sepatu safety | 12. Isi 0 bila tidak dijadwalkan.')
                            ->rows(8)->required()->columnSpanFull()
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                foreach (array_filter(array_map('trim', explode("\n", (string) $value))) as $line) {
                                    if (preg_match('/^[^|]{2,80}\|\s*\d{1,3}$/', $line) !== 1) {
                                        $fail('Baris "'.$line.'" belum sesuai. Tulis: nama APD | angka bulan.');

                                        return;
                                    }
                                }
                            }),
                    ]),
                Section::make('Laporan departemen')
                    ->columns(2)
                    ->schema([$number('department_kpi.near_percent')]),
                Section::make('Foto profil')
                    ->description('Karyawan bisa memasang foto sendiri dari Profil di web atau menu Akun di HP. HRD juga bisa memasangnya di data karyawan.')
                    ->columns(2)
                    ->schema([$number('profile.photo_max_mb')]),
                Section::make('Karyawan keluar')
                    ->columns(2)
                    ->schema([
                        $number('offboarding.resign_notice_days'),
                        Textarea::make('offboarding_checklist_items')
                            ->label('Daftar pengembalian & serah terima')
                            ->helperText('Satu baris satu hal. Dicentang HRD sebelum proses keluar diselesaikan.')
                            ->rows(6)->required(),
                    ]),
                Section::make('Upah Harian Lepas (HL)')
                    ->description('HL dibayar per hari masuk. Hari kerja HL mengikuti shift-nya (menu Shift). Cuti/izin seperti duka atau menikah diputuskan HRD per kasus.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('daily_worker_default_wage')
                            ->label('Upah per hari (bawaan)')
                            ->helperText('Dipakai untuk HL yang upah hariannya belum diisi di Data Gaji.')
                            ->numeric()->integer()->minValue(0)->maxValue(10_000_000)->prefix('Rp')->required(),
                        Select::make('daily_worker_period_start_weekday')
                            ->label('Hari lapor ke Finance (awal periode)')
                            ->helperText('Bawaan Kamis: pagi ini HRD melaporkan Kamis–Rabu minggu lalu. Jangan diubah di tengah minggu yang sudah dibuat penggajiannya.')
                            ->options(self::WEEKDAYS)->required(),
                        Select::make('daily_worker_pay_weekday')
                            ->label('Hari transfer Finance')
                            ->helperText('Bawaan Sabtu pagi.')
                            ->options(self::WEEKDAYS)->required(),
                        Toggle::make('daily_worker_pay_sick_with_letter')
                            ->label('Sakit dengan surat dokter dihitung masuk dan dibayar'),
                    ]),
                Section::make('Keamanan login')
                    ->description('Verifikasi 2 langkah: selain kata sandi, login di web meminta kode 6 angka dari aplikasi Google/Microsoft Authenticator di HP (Android maupun iPhone). '
                        .'Setiap orang bisa mengaktifkannya sendiri di Profil. Peran yang dicentang di sini diwajibkan; kosongkan bila belum diwajibkan.')
                    ->schema([
                        CheckboxList::make('security_two_factor_roles')
                            ->label('Wajib verifikasi 2 langkah untuk peran')
                            ->options(UserForm::ROLE_LABELS)
                            ->columns(3),
                        $number('auth.max_failed_logins_per_ip'),
                        $number('auth.mobile_token_days'),
                    ]),
                Section::make('Peta Google Maps')
                    ->description('Dipakai peta di Pantauan Sales. Bila kosong, peta memakai OpenStreetMap. '
                        .'Batasi kunci ini di Google Cloud Console: hanya alamat website aplikasi dan hanya "Maps JavaScript API".')
                    ->schema([
                        TextInput::make('maps_google_api_key')
                            ->label('API Key Google Maps')
                            ->password()
                            ->revealable(fn (): bool => static::canSaveSettings())
                            ->maxLength(200)
                            ->regex('/^\s*[A-Za-z0-9_\-]*\s*$/')
                            ->validationMessages(['regex' => 'API Key hanya berisi huruf, angka, garis bawah, dan tanda minus.'])
                            ->helperText('Contoh bentuknya: AIzaSy... (39 karakter). Kosongkan untuk kembali ke OpenStreetMap.'),
                    ]),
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
                    Actions::make([Action::make('save')->label('Simpan')->submit('save')->visible(fn (): bool => static::canSaveSettings())]),
                ]),
        ]);
    }

    public function save(): void
    {
        $this->ensureCanSaveSettings();

        $data = $this->form->getState();

        foreach (array_keys(self::NUMBER_FIELDS) as $key) {
            Setting::put($key, (int) $data[self::fieldName($key)]);
        }

        Setting::put('stationery.service_weekday', (int) $data['stationery_service_weekday']);
        Setting::put('daily_worker.default_wage', (int) $data['daily_worker_default_wage']);
        Setting::put('daily_worker.period_start_weekday', (int) $data['daily_worker_period_start_weekday']);
        Setting::put('daily_worker.pay_weekday', (int) $data['daily_worker_pay_weekday']);
        Setting::put('daily_worker.pay_sick_with_letter', (bool) $data['daily_worker_pay_sick_with_letter']);
        Setting::put('maps.google_api_key', trim((string) ($data['maps_google_api_key'] ?? '')));
        Setting::put('security.two_factor_roles', array_values($data['security_two_factor_roles'] ?? []));
        Setting::put('reimbursement.annual_limits', collect(PositionLevel::cases())->mapWithKeys(fn (PositionLevel $level): array => [$level->value => max(0, (int) ($data['reimbursement_annual_limits']['level_'.$level->value] ?? 0))])->all());
        Setting::put('safety.officer_department_ids', array_map('intval', array_values($data['safety_officer_department_ids'] ?? [])));
        Setting::put('safety.ppe_items', self::parsePpeItems((string) $data['safety_ppe_items']));
        Setting::put('evaluation.criteria', array_values(array_filter(array_map(fn (string $line): string => mb_substr(trim($line), 0, 100), explode("\n", (string) $data['evaluation_criteria'])))));
        Setting::put('offboarding.checklist_items', array_values(array_filter(array_map('trim', explode("\n", (string) $data['offboarding_checklist_items'])))));

        Notification::make()->title('Pengaturan disimpan dan langsung berlaku.')->success()->send();
    }

    /**
     * "Sepatu safety | 12" per baris menjadi ['Sepatu safety' => 12].
     *
     * @return array<string, int>
     */
    public static function parsePpeItems(string $text): array
    {
        $items = [];

        foreach (array_filter(array_map('trim', explode("\n", $text))) as $line) {
            [$name, $months] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '0');

            if ($name !== '') {
                $items[$name] = max(0, (int) $months);
            }
        }

        return $items;
    }

    /**
     * Nama isian formulir tidak boleh memakai titik, jadi "visit.max_accuracy_m" menjadi "visit_max_accuracy_m".
     */
    private static function fieldName(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
