<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Enums\DocumentType;
use App\Models\EmployeeDocument;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Dokumen karyawan di halaman detail karyawan. Hanya HRD yang bisa melihat dan mengelola, karena berisi data pribadi.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Dokumen';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->isHrd() ?? false;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label('Jenis dokumen')->options(DocumentType::class)->required(),
            TextInput::make('number')->label('Nomor dokumen')->maxLength(60)->placeholder('Contoh: nomor KTP / NPWP / kontrak'),
            DatePicker::make('issued_on')->label('Tanggal terbit'),
            DatePicker::make('expires_on')->label('Berlaku sampai')->afterOrEqual('issued_on')
                ->helperText('Isi untuk SIM, sertifikat, kontrak. HRD diingatkan 30 hari sebelum habis.'),
            FileUpload::make('path')->label('File (foto atau PDF)')
                ->disk('local')->directory('dokumen-karyawan')->visibility('private')
                ->storeFileNamesIn('original_name')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                ->maxSize(5120)
                ->required()
                ->columnSpanFull(),
            TextInput::make('notes')->label('Catatan')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('type')
            ->emptyStateHeading('Belum ada dokumen')
            ->emptyStateDescription('Unggah KTP, KK, NPWP, BPJS, kontrak, ijazah, atau sertifikat karyawan ini.')
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->columns([
                TextColumn::make('type')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('number')->label('Nomor')->placeholder('-')->copyable(),
                TextColumn::make('expires_on')->label('Berlaku sampai')->date('d M Y')->placeholder('Seumur hidup')
                    ->color(fn (EmployeeDocument $record): ?string => match (true) {
                        $record->expires_on === null => null,
                        $record->expires_on->isPast() => 'danger',
                        $record->expires_on->isBefore(today()->addDays(30)) => 'warning',
                        default => null,
                    })
                    ->description(fn (EmployeeDocument $record): ?string => $record->expires_on?->isPast() ? 'Sudah habis' : null),
                TextColumn::make('notes')->label('Catatan')->placeholder('-')->limit(40),
                TextColumn::make('created_at')->label('Diunggah')->since(),
            ])
            ->headerActions([
                CreateAction::make()->label('Unggah dokumen')->icon(Heroicon::OutlinedArrowUpTray)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'disk' => 'local', 'uploaded_by_user_id' => auth()->id()]),
            ])
            ->recordActions([
                Action::make('open')->label('Buka')->icon(Heroicon::OutlinedEye)
                    ->url(fn (EmployeeDocument $record): string => route('employee-documents.show', $record), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
