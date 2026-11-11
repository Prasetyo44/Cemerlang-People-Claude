<?php

namespace App\Filament\Actions;

use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\Reimbursements\ReimbursementResource;
use App\Models\Employee;
use App\Models\Reimbursement;
use App\Models\User;
use App\Services\ReimbursementService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

/**
 * Tombol reimbursement di panel web: ajukan, batalkan, dan catat pencairan oleh Finance.
 */
class ReimbursementActions
{
    /**
     * Tombol yang membuka halaman pengajuan reimbursement (dulu jendela kecil).
     */
    public static function submit(): Action
    {
        return Action::make('submitReimbursement')
            ->label('Ajukan reimbursement')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => auth()->user()->employee !== null || auth()->user()->isHrd())
            ->url(fn (): string => ReimbursementResource::getUrl('create'));
    }

    /**
     * @return array<int, Component>
     */
    public static function submitFields(): array
    {
        return [
            Select::make('employee_id')->label('Karyawan')
                ->visible(fn (): bool => auth()->user()->isHrd())
                ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                    ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all())
                ->default(fn (): ?int => auth()->user()->employee?->id)
                ->searchable()
                ->required(fn (): bool => auth()->user()->employee === null),
            TextInput::make('purpose')->label('Kebutuhan')->placeholder('Contoh: Bensin & tol kunjungan customer Bekasi')->required()->maxLength(255),
            Repeater::make('items')->label('Nota')
                ->addActionLabel('Tambah nota')
                ->reorderable(false)
                ->minItems(1)
                ->maxItems(ReimbursementService::MAX_ITEMS)
                ->defaultItems(1)
                ->columns(3)
                ->live()
                ->schema([
                    DatePicker::make('expense_date')->label('Tanggal nota')->native(false)->displayFormat('d M Y')->maxDate(today())->required(),
                    TextInput::make('description')->label('Keterangan')->required()->maxLength(255),
                    TextInput::make('amount')->label('Nominal')->numeric()->minValue(1)->maxValue(ReimbursementService::MAX_ITEM_AMOUNT)->prefix('Rp')->required()->live(onBlur: true),
                    FileUpload::make('receipts')->label('Foto nota / bukti')->columnSpanFull()
                        ->multiple()->maxFiles(3)->maxSize(2048)->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                        ->storeFiles(false)
                        ->required(),
                ]),
        ];
    }

    /**
     * @param  array<array-key, array<string, mixed>>|null  $items
     */
    public static function itemsTotal(?array $items): int
    {
        return (int) collect($items ?? [])->sum(fn (array $item): int => (int) ($item['amount'] ?? 0));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function submitFromData(array $data, ReimbursementService $service): Reimbursement
    {
        /** @var User $user */
        $user = auth()->user();
        $employee = $user->isHrd() && filled($data['employee_id'] ?? null) ? Employee::findOrFail($data['employee_id']) : ($user->employee ?? abort(403));

        $items = collect($data['items'])->values()->map(fn (array $item): array => [
            'expense_date' => $item['expense_date'],
            'description' => $item['description'],
            'amount' => (int) $item['amount'],
            'receipts' => array_values(array_filter((array) ($item['receipts'] ?? []), fn ($file): bool => $file instanceof UploadedFile)),
        ])->all();

        $reimbursement = $service->submit($employee, $user, $data['purpose'], $items);

        Notification::make()->title("Reimbursement {$reimbursement->code} terkirim")->success()->send();

        return $reimbursement;
    }

    public static function cancel(): Action
    {
        return Action::make('cancelReimbursement')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('gray')
            ->visible(fn (Reimbursement $record, ReimbursementService $service): bool => $service->canCancel($record, auth()->user()))
            ->schema([
                Textarea::make('note')->label('Alasan pembatalan')->required()->maxLength(2000),
            ])
            ->action(function (Reimbursement $record, array $data, ReimbursementService $service): void {
                $service->cancel($record, auth()->user(), $data['note']);

                Notification::make()->title("{$record->code} dibatalkan")->success()->send();
            });
    }

    public static function markPaid(): Action
    {
        return Action::make('markPaid')
            ->label('Catat pembayaran')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (Reimbursement $record): bool => ReimbursementService::isFinance(auth()->user())
                && $record->status === RequestStatus::Approved && $record->payment_status === PaymentStatus::Unpaid)
            ->schema(self::paymentFields())
            ->action(function (Reimbursement $record, array $data, ReimbursementService $service): void {
                $service->markPaid(collect([$record]), auth()->user(), CarbonImmutable::parse($data['paid_on']), $data['payment_method'], $data['payment_reference']);

                Notification::make()->title("{$record->code} dicatat sudah dibayar")->success()->send();
            });
    }

    public static function bulkMarkPaid(): BulkAction
    {
        return BulkAction::make('bulkMarkPaid')
            ->label('Catat pembayaran')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => ReimbursementService::isFinance(auth()->user()))
            ->schema(self::paymentFields())
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data, ReimbursementService $service): void {
                $count = $service->markPaid($records->values()->toBase(), auth()->user(), CarbonImmutable::parse($data['paid_on']), $data['payment_method'], $data['payment_reference']);

                Notification::make()->title("{$count} reimbursement dicatat sudah dibayar")->success()->send();
            });
    }

    /**
     * @return list<Field>
     */
    private static function paymentFields(): array
    {
        return [
            DatePicker::make('paid_on')->label('Tanggal bayar')->maxDate(today())->default(today())->required(),
            Select::make('payment_method')->label('Metode')->options(['transfer' => 'Transfer', 'tunai' => 'Tunai'])->default('transfer')->required(),
            TextInput::make('payment_reference')->label('No. bukti transfer / tanda terima')->required()->maxLength(255),
        ];
    }
}
