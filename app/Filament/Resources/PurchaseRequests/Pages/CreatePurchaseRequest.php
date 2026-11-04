<?php

namespace App\Filament\Resources\PurchaseRequests\Pages;

use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use App\Models\PurchaseRequest;
use App\Services\PurchaseService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

/**
 * Halaman pengajuan purchase (dulu berupa jendela kecil). Isian dikelompokkan dan total perkiraan dihitung langsung.
 *
 * @property-read Schema $form
 */
class CreatePurchaseRequest extends Page
{
    protected static string $resource = PurchaseRequestResource::class;

    protected static ?string $title = 'Ajukan purchase';

    protected static ?string $breadcrumb = 'Ajukan';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', PurchaseRequest::class) ?? false;
    }

    public function getSubheading(): string
    {
        return 'Pembelian nonbahan baku. Perlu persetujuan Kepala Anda, lalu GM/Direksi, sebelum diproses HRD/GA.';
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Section::make('Kebutuhan')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('purpose')->label('Tujuan kebutuhan')->placeholder('Misalnya: kursi operator lantai produksi patah')
                            ->required()->minLength(5)->maxLength(255)->columnSpanFull(),
                        DatePicker::make('needed_date')->label('Dibutuhkan tanggal')->native(false)->displayFormat('d M Y')
                            ->minDate(today())->default(today()->addWeek())->required(),
                        TextInput::make('delivery_location')->label('Lokasi penerimaan')->placeholder('Gudang, lantai produksi, kantor...')
                            ->required()->minLength(3)->maxLength(255),
                        Select::make('repair_ticket_id')->label('Untuk tiket perbaikan (opsional)')
                            ->options(fn (): array => PurchaseRequestResource::linkableTicketOptions())
                            ->helperText('Hanya tiket yang diputuskan Maintenance untuk pengadaan.'),
                        Toggle::make('is_urgent')->label('Mendesak')->helperText('Tandai bila pekerjaan terhenti tanpa barang ini.')->inline(false),
                    ]),
                Section::make('Ringkasan')
                    ->icon(Heroicon::OutlinedCalculator)
                    ->columnSpan(1)
                    ->schema([
                        Text::make('Total barang')->color('gray'),
                        Text::make(fn (Get $get): string => $this->rupiah($this->linesTotal($get('lines'))))->weight(FontWeight::Medium)->size('lg'),
                        TextInput::make('extra_cost')->label('Ongkir / pemasangan / biaya lain')->prefix('Rp')->integer()->minValue(0)->default(0)->live(onBlur: true),
                        Text::make(fn (Get $get): string => 'Perkiraan total: '.$this->rupiah($this->linesTotal($get('lines')) + (int) $get('extra_cost')))
                            ->weight(FontWeight::Bold)->size('lg'),
                    ]),
                Section::make('Barang yang dibeli')
                    ->icon(Heroicon::OutlinedShoppingCart)
                    ->description('Satu baris untuk tiap barang. Harga boleh perkiraan.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')->hiddenLabel()->required()->minItems(1)->maxItems(PurchaseService::MAX_LINES)
                            ->defaultItems(1)->addActionLabel('Tambah barang')->reorderable(false)->live()
                            ->table([
                                TableColumn::make('Nama barang')->markAsRequired(),
                                TableColumn::make('Spesifikasi'),
                                TableColumn::make('Kategori')->markAsRequired()->width('13rem'),
                                TableColumn::make('Jumlah')->markAsRequired()->width('6rem'),
                                TableColumn::make('Satuan')->markAsRequired()->width('7rem'),
                                TableColumn::make('Harga satuan')->markAsRequired(),
                            ])
                            ->schema([
                                TextInput::make('name')->required()->minLength(2)->maxLength(255),
                                TextInput::make('specification')->maxLength(255)->placeholder('Merek, ukuran, warna'),
                                Select::make('category')->options(PurchaseCategory::class)->required(),
                                TextInput::make('quantity')->numeric()->minValue(0.01)->default(1)->required()->live(onBlur: true),
                                TextInput::make('unit')->required()->maxLength(30)->default('unit'),
                                TextInput::make('unit_price')->prefix('Rp')->integer()->minValue(0)->required()->live(onBlur: true),
                            ]),
                    ]),
                Section::make('Vendor & lampiran')
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Grid::make(1)->schema([
                            TextInput::make('vendor_suggestion')->label('Saran vendor (opsional)')->maxLength(255),
                            TextInput::make('vendor_url')->label('Tautan produk (opsional)')->url()->maxLength(255)->placeholder('https://...'),
                        ]),
                        FileUpload::make('photos')->label('Foto / penawaran produk (opsional)')
                            ->multiple()->maxFiles(PurchaseService::MAX_PHOTOS)->maxSize(2048)->image()->storeFiles(false)
                            ->helperText('Maksimal '.PurchaseService::MAX_PHOTOS.' foto, masing-masing 2 MB.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('submit')
                ->footer([
                    Actions::make([
                        Action::make('submit')->label('Kirim pengajuan')->icon(Heroicon::OutlinedPaperAirplane)->submit('submit'),
                        Action::make('cancel')->label('Batal')->color('gray')->url(PurchaseRequestResource::getUrl('index')),
                    ]),
                ]),
        ]);
    }

    public function submit(PurchaseService $service): void
    {
        $data = $this->form->getState();
        $photos = array_values(array_filter(is_array($data['photos'] ?? null) ? $data['photos'] : [], fn (mixed $file): bool => $file instanceof UploadedFile));

        try {
            $purchase = $service->submit([...$data, 'lines' => array_values($data['lines'])], $photos, auth()->user());
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title("Purchase {$purchase->code} diajukan")
            ->body('Menunggu '.($purchase->status === PurchaseStatus::AwaitingSupervisor ? $purchase->supervisor->name : $purchase->finalApprover->name).'.')
            ->success()->send();
        $this->redirect(PurchaseRequestResource::getUrl('view', ['record' => $purchase]));
    }

    /**
     * @param  array<array-key, array<string, mixed>>|null  $lines
     */
    private function linesTotal(?array $lines): int
    {
        return (int) round(collect($lines ?? [])->sum(fn (array $line): float => (float) ($line['quantity'] ?? 0) * (float) ($line['unit_price'] ?? 0)));
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
