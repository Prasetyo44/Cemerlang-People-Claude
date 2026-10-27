<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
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
 * Persentase dan batas upah BPJS yang dipakai hitung gaji. Diubah Direksi bila pemerintah mengubah aturan, tanpa mengubah kode.
 *
 * @property-read Schema $form
 */
class PayrollSettings extends Page
{
    /**
     * Nama isian => [label, satuan]. Kunci setting = "payroll.{nama}".
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const FIELDS = [
        'bpjs_health_company_rate' => ['Kesehatan, ditanggung perusahaan', '%'],
        'bpjs_health_employee_rate' => ['Kesehatan, dipotong dari gaji', '%'],
        'bpjs_health_wage_cap' => ['Batas upah BPJS Kesehatan', 'Rp'],
        'bpjs_jht_company_rate' => ['JHT, ditanggung perusahaan', '%'],
        'bpjs_jht_employee_rate' => ['JHT, dipotong dari gaji', '%'],
        'bpjs_jp_company_rate' => ['Jaminan Pensiun, ditanggung perusahaan', '%'],
        'bpjs_jp_employee_rate' => ['Jaminan Pensiun, dipotong dari gaji', '%'],
        'bpjs_jp_wage_cap' => ['Batas upah Jaminan Pensiun (berubah tiap tahun)', 'Rp'],
        'bpjs_jkk_rate' => ['JKK, ditanggung perusahaan', '%'],
        'bpjs_jkm_rate' => ['JKM, ditanggung perusahaan', '%'],
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $slug = 'aturan-payroll';

    protected static ?string $navigationLabel = 'Aturan BPJS';

    protected static ?string $title = 'Aturan BPJS';

    protected static ?int $navigationSort = 30;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->hasRole(User::ROLE_DIRECTOR) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(collect(self::FIELDS)->mapWithKeys(fn (array $field, string $key): array => [$key => Setting::get("payroll.{$key}")])->all());
    }

    public function form(Schema $schema): Schema
    {
        $input = function (string $key): TextInput {
            $field = TextInput::make($key)->label(self::FIELDS[$key][0])->numeric()->minValue(0)->required();

            return self::FIELDS[$key][1] === '%'
                ? $field->step(0.01)->maxValue(100)->suffix('%')
                : $field->step(1)->maxValue(1_000_000_000)->prefix('Rp');
        };

        return $schema
            ->statePath('data')
            ->components([
                Section::make('BPJS Kesehatan')->columns(3)->schema([
                    $input('bpjs_health_company_rate'), $input('bpjs_health_employee_rate'), $input('bpjs_health_wage_cap'),
                ]),
                Section::make('BPJS Ketenagakerjaan')->columns(3)->schema([
                    $input('bpjs_jht_company_rate'), $input('bpjs_jht_employee_rate'), $input('bpjs_jkk_rate'),
                    $input('bpjs_jp_company_rate'), $input('bpjs_jp_employee_rate'), $input('bpjs_jp_wage_cap'),
                    $input('bpjs_jkm_rate'),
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

        foreach (self::FIELDS as $key => [, $unit]) {
            Setting::put("payroll.{$key}", $unit === '%' ? (float) $data[$key] : (int) $data[$key]);
        }

        Notification::make()->title('Aturan BPJS disimpan. Berlaku saat penggajian dihitung ulang.')->success()->send();
    }
}
