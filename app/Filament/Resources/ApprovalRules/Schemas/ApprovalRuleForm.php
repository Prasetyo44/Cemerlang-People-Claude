<?php

namespace App\Filament\Resources\ApprovalRules\Schemas;

use App\Enums\ApproverType;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Models\Employee;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ApprovalRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Berlaku untuk')
                    ->description('Jika beberapa aturan cocok, sistem memakai yang paling spesifik, lalu prioritas tertinggi.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nama aturan')->required()->placeholder('Contoh: Cuti staf produksi'),
                        Select::make('request_kind')->label('Jenis pengajuan')->options(RequestKind::class)->required(),
                        Select::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->preload()
                            ->placeholder('Semua departemen')->helperText('Berlaku juga untuk sub-departemennya.'),
                        TextInput::make('priority')->label('Prioritas')->numeric()->default(0)->required(),
                        Select::make('min_position_level')->label('Jenjang jabatan pemohon dari')->options(PositionLevel::class)->placeholder('Paling rendah'),
                        Select::make('max_position_level')->label('Sampai jenjang')->options(PositionLevel::class)->placeholder('Paling tinggi'),
                        Toggle::make('is_active')->label('Aktif')->default(true),
                    ]),
                Section::make('Tahap persetujuan')
                    ->description('Urutan dari atas ke bawah. Tanpa tahap berarti pengajuan langsung disetujui (contoh: sakit dengan SKD).')
                    ->schema([
                        Repeater::make('steps')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->addActionLabel('Tambah tahap')
                            ->defaultItems(0)
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                            ->columns(2)
                            ->schema([
                                TextInput::make('label')->label('Nama tahap')->required()->placeholder('Contoh: Atasan, HRD, GM/Direksi'),
                                Select::make('approver_type')->label('Penyetuju')->options(ApproverType::class)->required()->live(),
                                Select::make('position_level')->label('Jenjang jabatan')->options(PositionLevel::class)
                                    ->visible(fn (Get $get): bool => in_array(self::approverType($get), [ApproverType::FirstSupervisorAtLevel, ApproverType::SupervisorChainToLevel], true))
                                    ->required(fn (Get $get): bool => in_array(self::approverType($get), [ApproverType::FirstSupervisorAtLevel, ApproverType::SupervisorChainToLevel], true)),
                                Select::make('role_name')->label('Peran')
                                    ->options([User::ROLE_HRD => 'HRD', User::ROLE_DIRECTOR => 'Direksi', User::ROLE_FINANCE => 'Finance'])
                                    ->visible(fn (Get $get): bool => self::approverType($get) === ApproverType::Role)
                                    ->required(fn (Get $get): bool => self::approverType($get) === ApproverType::Role),
                                Select::make('employee_id')->label('Karyawan')
                                    ->relationship('employee', 'name', fn ($query) => $query->where('is_active', true))
                                    ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->name} ({$record->nik})")
                                    ->searchable()
                                    ->visible(fn (Get $get): bool => self::approverType($get) === ApproverType::Employee)
                                    ->required(fn (Get $get): bool => self::approverType($get) === ApproverType::Employee),
                            ]),
                    ]),
            ]);
    }

    private static function approverType(Get $get): ?ApproverType
    {
        $state = $get('approver_type');

        return $state instanceof ApproverType ? $state : ApproverType::tryFrom((string) $state);
    }
}
