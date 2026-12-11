<?php

namespace App\Filament\Resources\Reimbursements\Pages;

use App\Filament\Actions\ReimbursementActions;
use App\Filament\Pages\Concerns\HasFullPageSubmitForm;
use App\Filament\Resources\Reimbursements\ReimbursementResource;
use App\Services\ReimbursementService;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;

/**
 * Halaman pengajuan reimbursement (dulu jendela kecil), dengan total nota yang dihitung langsung di samping.
 *
 * @property-read Schema $form
 */
class CreateReimbursement extends Page
{
    use HasFullPageSubmitForm;

    protected static string $resource = ReimbursementResource::class;

    protected static ?string $title = 'Ajukan reimbursement';

    protected static ?string $breadcrumb = 'Ajukan';

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->employee !== null || $user->isHrd());
    }

    public function getSubheading(): string
    {
        return 'Penggantian biaya kerja. Lampirkan foto nota untuk setiap pengeluaran; dana dicairkan Finance setelah disetujui.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Section::make('Nota pengeluaran')
                    ->icon(Heroicon::OutlinedReceiptPercent)
                    ->columnSpan(['default' => 3, 'lg' => 2])
                    ->schema(ReimbursementActions::submitFields()),
                Section::make('Ringkasan')
                    ->icon(Heroicon::OutlinedCalculator)
                    ->columnSpan(['default' => 3, 'lg' => 1])
                    ->schema([
                        Text::make(fn (Get $get): string => count((array) ($get('items') ?? [])).' nota')->color('gray'),
                        Text::make(fn (Get $get): string => 'Rp '.number_format(ReimbursementActions::itemsTotal($get('items')), 0, ',', '.'))
                            ->weight(FontWeight::Bold)->size('lg'),
                        Text::make(fn (Get $get): string => self::limitText(ReimbursementActions::itemsTotal($get('items'))) ?? '')
                            ->visible(fn (): bool => self::limitText(0) !== null)
                            ->color(fn (Get $get): string => self::exceedsLimit(ReimbursementActions::itemsTotal($get('items'))) ? 'danger' : 'gray'),
                        Text::make('Tiap nota wajib ada fotonya (JPG, PNG, atau PDF, maksimal 2 MB).')->color('gray'),
                    ]),
            ]);
    }

    private static function limitText(int $total): ?string
    {
        $employee = auth()->user()?->employee;
        $summary = $employee === null ? null : ReimbursementService::limitSummary($employee);

        if ($summary === null || $summary['limit'] === null) {
            return null;
        }

        $rupiah = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');

        return 'Sisa plafon '.$summary['year'].': '.$rupiah($summary['remaining']).' dari '.$rupiah($summary['limit'])
            .($total > $summary['remaining'] ? '. Pengajuan ini melebihi sisa plafon.' : '.');
    }

    private static function exceedsLimit(int $total): bool
    {
        $employee = auth()->user()?->employee;
        $remaining = $employee === null ? null : ReimbursementService::limitSummary($employee)['remaining'];

        return $remaining !== null && $total > $remaining;
    }

    protected function cancelUrl(): string
    {
        return ReimbursementResource::getUrl('index');
    }

    public function submit(ReimbursementService $service): void
    {
        $reimbursement = ReimbursementActions::submitFromData($this->form->getState(), $service);

        $this->redirect(ReimbursementResource::getUrl('view', ['record' => $reimbursement]));
    }
}
