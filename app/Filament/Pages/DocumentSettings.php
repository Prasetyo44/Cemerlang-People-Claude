<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\OnlySystemOwnerCanSave;
use App\Models\User;
use App\Services\DocumentNumbering;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Identitas form ISO (Kode Dok, Revisi, Tgl Terbit) dan awalan nomor transaksi tiap jenis dokumen.
 * Diubah Tim IT tanpa programmer (HRD hanya melihat); nomor yang sudah terbit tidak ikut berubah.
 *
 * @property-read Schema $form
 */
class DocumentSettings extends Page
{
    use OnlySystemOwnerCanSave;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $slug = 'penomoran-dokumen';

    protected static ?string $navigationLabel = 'Penomoran Dokumen';

    protected static ?string $title = 'Penomoran Dokumen';

    protected static ?int $navigationSort = 11;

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
        $this->form->fill(collect(array_keys(DocumentNumbering::DOCUMENTS))->mapWithKeys(fn (string $document): array => [$document => [
            ...DocumentNumbering::formHeader($document),
            'prefix' => DocumentNumbering::prefix($document),
        ]])->all());
    }

    public function form(Schema $schema): Schema
    {
        $sections = collect(DocumentNumbering::DOCUMENTS)->map(fn (array $document, string $key): Section => Section::make($document['label'])
            ->columns(4)
            ->compact()
            ->schema([
                TextInput::make("{$key}.form_code")->label('Kode Dok.')->placeholder('mis. FR-GA-07')->maxLength(40),
                TextInput::make("{$key}.revision")->label('Revisi')->placeholder('mis. 01')->maxLength(10),
                DatePicker::make("{$key}.issued_on")->label('Tgl. Terbit')->native(false)->displayFormat('d-m-Y'),
                TextInput::make("{$key}.prefix")->label('Awalan nomor transaksi')
                    ->helperText('Contoh hasil: '.DocumentNumbering::prefix($key).'/'.now()->format('Ym').'/0001')
                    ->required()
                    ->maxLength(15)
                    ->dehydrateStateUsing(fn (?string $state): string => mb_strtoupper(trim((string) $state)))
                    ->regex(DocumentNumbering::PREFIX_PATTERN)
                    ->validationMessages(['regex' => 'Pakai huruf, angka, atau tanda strip saja (tanpa spasi atau garis miring).']),
            ]))->values()->all();

        return $schema
            ->statePath('data')
            ->disabled(fn (): bool => ! static::canSaveSettings())
            ->components([
                Section::make('Cara kerja')
                    ->description('Kode Dok., Revisi, dan Tgl. Terbit dicetak di pojok kanan atas lembar cetak, sama seperti form kertas ISO. Awalan dipakai untuk nomor pengajuan baru; nomor yang sudah ada tidak berubah. Boleh dikosongkan bila form belum punya kode ISO.'),
                ...$sections,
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

        $prefixes = collect($data)->map(fn (array $document): string => (string) $document['prefix']);

        foreach ($prefixes->duplicates() as $document => $prefix) {
            throw ValidationException::withMessages(["data.{$document}.prefix" => "Awalan {$prefix} sudah dipakai dokumen lain. Setiap dokumen harus punya awalan berbeda."]);
        }

        DocumentNumbering::save(collect($data)->map(fn (array $document): array => [
            'prefix' => $document['prefix'],
            'form_code' => filled($document['form_code'] ?? null) ? trim($document['form_code']) : null,
            'revision' => filled($document['revision'] ?? null) ? trim($document['revision']) : null,
            'issued_on' => $document['issued_on'] ?? null,
        ])->all());

        Notification::make()->title('Penomoran dokumen disimpan. Berlaku untuk pengajuan dan cetakan berikutnya.')->success()->send();
    }
}
