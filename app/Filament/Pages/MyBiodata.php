<?php

namespace App\Filament\Pages;

use App\Enums\BiodataStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeBiodata\Schemas\BiodataForm;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeBiodataService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

/**
 * Karyawan mengisi biodatanya sendiri. Akun hasil daftar sendiri hanya bisa membuka halaman ini sampai HRD memverifikasi.
 *
 * @property-read Schema $form
 */
class MyBiodata extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $slug = 'biodata-saya';

    protected static ?string $navigationLabel = 'Biodata Saya';

    protected static ?string $title = 'Biodata Saya';

    protected static ?int $navigationSort = 3;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->employee !== null;
    }

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        return in_array($user?->employee?->biodataStatus(), [BiodataStatus::Empty, BiodataStatus::NeedsRevision], true) ? '!' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        $employee = $this->employee();
        $biodata = $employee->biodata;

        $this->form->fill([
            ...($biodata?->only(['ktp_number', 'birth_place', 'religion', 'marital_status', 'children_count', 'blood_type', 'last_education',
                'ktp_address', 'domicile_address', 'emergency_name', 'emergency_relation', 'emergency_phone',
                'bank_account_number', 'bank_account_name', 'npwp', 'bpjs_health_number', 'bpjs_employment_number']) ?? ['children_count' => 0]),
            'gender' => $employee->gender,
            'birth_date' => $employee->birth_date?->toDateString(),
            'phone' => $employee->phone,
        ]);
    }

    public function getSubheading(): string
    {
        return $this->employee()->name.' · NIK '.$this->employee()->nik;
    }

    public function form(Schema $schema): Schema
    {
        $biodata = $this->employee()->biodata;

        return $schema
            ->statePath('data')
            ->disabled(! $this->isEditable())
            ->components(BiodataForm::components($biodata?->ktpPhoto === null));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(fn (): string => 'Status: '.$this->employee()->biodataStatus()->getLabel())
                ->compact()
                ->schema([Text::make(fn (): string => $this->statusMessage())]),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Kirim biodata ke HRD')->submit('save')->visible(fn (): bool => $this->isEditable())]),
                ]),
        ]);
    }

    public function save(EmployeeBiodataService $service): void
    {
        $data = $this->form->getState();
        $value = $data['ktp_photo'] ?? null;
        $photo = $value instanceof UploadedFile ? $value : collect(is_array($value) ? $value : [])->first(fn (mixed $file): bool => $file instanceof UploadedFile);

        try {
            $service->submit($this->employee(), $data, $photo, auth()->user());
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->employee()->unsetRelation('biodata');
        Notification::make()->title('Biodata terkirim. HRD akan memeriksanya.')->success()->send();
        $this->redirect(self::getUrl());
    }

    private function statusMessage(): string
    {
        /** @var User $user */
        $user = auth()->user();
        $biodata = $this->employee()->biodata;

        return match ($this->employee()->biodataStatus()) {
            BiodataStatus::Empty => $user->self_registered_at !== null
                ? 'Selamat datang! Lengkapi biodata di bawah lalu kirim ke HRD. Menu lain terbuka setelah HRD memverifikasi.'
                : 'Lengkapi biodata Anda di bawah lalu kirim ke HRD.',
            BiodataStatus::Submitted => 'Biodata sudah dikirim pada '.$biodata?->submitted_at?->format('d M Y H:i').'. Tunggu verifikasi HRD. Selama belum diverifikasi, Anda masih boleh memperbaikinya.',
            BiodataStatus::NeedsRevision => 'HRD meminta perbaikan: '.$biodata?->review_note,
            BiodataStatus::Verified => 'Biodata sudah diverifikasi HRD pada '.$biodata?->verified_at?->format('d M Y').'. Untuk mengubahnya, hubungi HRD.',
        };
    }

    private function isEditable(): bool
    {
        return $this->employee()->biodataStatus()->isEditableByEmployee();
    }

    private function employee(): Employee
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->employee;
    }
}
