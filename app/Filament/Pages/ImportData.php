<?php

namespace App\Filament\Pages;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\DataImport;
use App\Services\XlsxReader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Memasukkan data awal dari Excel: data karyawan & saldo cuti (Tim IT) dan data gaji/rekening (Direksi).
 * File diperiksa dulu dan hasilnya ditampilkan; data baru disimpan bila semua baris benar.
 *
 * @property-read Schema $form
 */
class ImportData extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $slug = 'impor-data';

    protected static ?string $navigationLabel = 'Impor dari Excel';

    protected static ?string $title = 'Impor Data dari Excel';

    protected static ?int $navigationSort = 35;

    protected string $view = 'filament.pages.import-data';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Hasil pemeriksaan terakhir untuk ditampilkan (tanpa data yang akan disimpan).
     *
     * @var array{type: string, errors: list<string>, rows: list<array{line: int, nik: string, name: string, action: string, errors: list<string>}>}|null
     */
    public ?array $result = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return DataImport::typesFor($user) !== [];
    }

    public function getSubheading(): string
    {
        return 'Langkah: pilih jenis data, unduh file contoh, isi di Excel, unggah, lalu klik "Periksa file". '
            .'Data disimpan hanya bila semua baris sudah benar. NIK yang sudah ada akan diperbarui; kolom yang dikosongkan tidak diubah.';
    }

    public function mount(): void
    {
        $this->form->fill(['type' => array_key_first(DataImport::typesFor($this->user()))]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label('Jenis data')
                            ->options(DataImport::typesFor($this->user()))
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->afterStateUpdated(fn (): null => $this->result = null),
                        FileUpload::make('file')
                            ->label('File Excel (.xlsx) atau CSV')
                            ->helperText('Maksimal 5 MB dan 5.000 baris.')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                            ])
                            ->maxSize(5120)
                            ->storeFiles(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (): null => $this->result = null),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('check')
                ->footer([
                    Actions::make([
                        Action::make('check')->label('Periksa file')->icon(Heroicon::OutlinedMagnifyingGlass)->submit('check'),
                    ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')
                ->label('Unduh file contoh')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => $this->downloadTemplate()),
        ];
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $type = $this->selectedType();

        return response()->download(app(DataImport::class)->template($type), "Contoh-Impor-{$type}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Membaca dan memeriksa file tanpa menyimpan apa pun.
     */
    public function check(): void
    {
        $this->form->validate();
        $type = $this->selectedType();
        $checked = $this->runCheck($type);

        if ($checked === null) {
            return;
        }

        $this->result = [
            'type' => $type,
            'errors' => $checked['errors'],
            'rows' => array_map(fn (array $row): array => array_diff_key($row, ['data' => true]), $checked['rows']),
        ];
    }

    /**
     * File dibaca dan diperiksa ulang saat menyimpan, supaya yang tersimpan selalu sama dengan isi file saat ini.
     */
    public function import(): void
    {
        $type = $this->selectedType();
        $checked = $this->runCheck($type);

        if ($checked === null) {
            return;
        }

        if ($checked['errors'] !== [] || $checked['rows'] === []) {
            $this->check();

            return;
        }

        try {
            $counts = app(DataImport::class)->import($type, $checked['rows'], $this->user());
        } catch (BusinessRuleException $exception) {
            $this->check();
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->result = null;
        $this->form->fill(['type' => $type, 'file' => null]);

        Notification::make()
            ->title('Data tersimpan')
            ->body("{$counts['created']} data baru, {$counts['updated']} data diperbarui.")
            ->success()
            ->send();
    }

    public function hasErrors(): bool
    {
        return $this->result !== null
            && ($this->result['errors'] !== [] || collect($this->result['rows'])->contains(fn (array $row): bool => $row['errors'] !== []));
    }

    /**
     * @return array{errors: list<string>, rows: list<array{line: int, nik: string, name: string, action: string, errors: list<string>, data: array<string, mixed>}>}|null
     */
    private function runCheck(string $type): ?array
    {
        $file = collect($this->data['file'] ?? [])->first();

        if (! $file instanceof TemporaryUploadedFile) {
            Notification::make()->title('Unggah file Excel dulu.')->warning()->send();

            return null;
        }

        try {
            $rows = app(XlsxReader::class)->rows($file->getRealPath(), $file->getClientOriginalName());
        } catch (RuntimeException $exception) {
            $this->result = ['type' => $type, 'errors' => [$exception->getMessage()], 'rows' => []];

            return null;
        }

        return app(DataImport::class)->check($type, $rows, $this->user());
    }

    private function selectedType(): string
    {
        $type = (string) ($this->data['type'] ?? '');
        abort_unless(array_key_exists($type, DataImport::typesFor($this->user())), 403);

        return $type;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
