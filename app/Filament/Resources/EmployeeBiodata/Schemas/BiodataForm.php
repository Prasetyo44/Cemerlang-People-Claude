<?php

namespace App\Filament\Resources\EmployeeBiodata\Schemas;

use App\Models\EmployeeBiodata;
use App\Services\EmployeeBiodataService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Isian biodata karyawan di web. Aturan validasinya sama dengan aplikasi HP (EmployeeBiodataService::rules).
 */
class BiodataForm
{
    /**
     * @return list<Section>
     */
    public static function components(bool $needsKtpPhoto): array
    {
        $rules = EmployeeBiodataService::rules($needsKtpPhoto);
        $field = fn (Field $field): Field => $field
            ->rules(array_values(array_filter($rules[$field->getName()], fn (mixed $rule): bool => $rule !== 'required')))
            ->required(in_array('required', $rules[$field->getName()], true));

        return [
            Section::make('Data diri')
                ->description('Isi sesuai KTP.')
                ->columns(2)
                ->schema([
                    $field(TextInput::make('ktp_number')->label('NIK KTP (16 angka)')->maxLength(16)->inputMode('numeric')),
                    $field(Select::make('gender')->label('Jenis kelamin')->options(EmployeeBiodata::GENDERS)),
                    $field(TextInput::make('birth_place')->label('Tempat lahir')->maxLength(100)),
                    $field(DatePicker::make('birth_date')->label('Tanggal lahir')->native(false)->displayFormat('d/m/Y')->maxDate(today())),
                    $field(Select::make('religion')->label('Agama')->options(EmployeeBiodata::RELIGIONS)),
                    $field(Select::make('marital_status')->label('Status perkawinan')->options(EmployeeBiodata::MARITAL_STATUSES)),
                    $field(TextInput::make('children_count')->label('Jumlah anak')->numeric()->minValue(0)->default(0)),
                    $field(Select::make('blood_type')->label('Golongan darah (boleh kosong)')->options(EmployeeBiodata::BLOOD_TYPES)),
                    $field(Select::make('last_education')->label('Pendidikan terakhir')->options(EmployeeBiodata::EDUCATIONS)),
                    $field(TextInput::make('phone')->label('No. HP / WhatsApp')->tel()->maxLength(30)),
                ]),
            Section::make('Alamat')
                ->columns(2)
                ->schema([
                    $field(Textarea::make('ktp_address')->label('Alamat sesuai KTP')->rows(3)),
                    $field(Textarea::make('domicile_address')->label('Alamat tinggal sekarang')->rows(3)),
                ]),
            Section::make('Kontak darurat')
                ->description('Orang yang dihubungi bila terjadi sesuatu.')
                ->columns(3)
                ->schema([
                    $field(TextInput::make('emergency_name')->label('Nama')->maxLength(120)),
                    $field(TextInput::make('emergency_relation')->label('Hubungan')->placeholder('Istri, suami, orang tua...')->maxLength(50)),
                    $field(TextInput::make('emergency_phone')->label('No. HP')->tel()->maxLength(30)),
                ]),
            Section::make('Rekening & pajak')
                ->description('Untuk transfer gaji. Boleh dikosongkan bila belum punya.')
                ->columns(2)
                ->schema([
                    $field(TextInput::make('bank_account_number')->label('No. rekening BCA (10 angka)')->maxLength(10)->inputMode('numeric')),
                    $field(TextInput::make('bank_account_name')->label('Nama pemilik rekening')->maxLength(100)),
                    $field(TextInput::make('npwp')->label('NPWP')->maxLength(30)),
                    $field(TextInput::make('bpjs_health_number')->label('No. BPJS Kesehatan')->maxLength(30)),
                    $field(TextInput::make('bpjs_employment_number')->label('No. BPJS Ketenagakerjaan')->maxLength(30)),
                ]),
            Section::make('Foto KTP')
                ->schema([
                    FileUpload::make('ktp_photo')->hiddenLabel()->image()->maxSize(5120)->storeFiles(false)->required($needsKtpPhoto)
                        ->helperText($needsKtpPhoto ? 'Foto KTP asli, tulisan harus terbaca jelas.' : 'Sudah ada foto KTP. Unggah lagi hanya bila ingin mengganti.'),
                ]),
        ];
    }
}
