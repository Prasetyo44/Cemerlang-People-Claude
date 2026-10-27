<?php

namespace App\Filament\Actions;

use App\Enums\RequestStatus;
use App\Models\ApprovalStep;
use App\Models\EmployeeRequest;
use App\Services\EmployeeRequestService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Tombol Setujui, Tolak, dan Batalkan yang dipakai di halaman detail pengajuan dan kotak persetujuan.
 */
class DecisionActions
{
    /**
     * @param  Closure(mixed): (ApprovalStep|null)  $resolveStep
     */
    public static function approve(Closure $resolveStep): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn ($record): bool => self::canAct($resolveStep($record)))
            ->schema([
                Textarea::make('note')->label('Catatan (opsional)')->maxLength(2000),
            ])
            ->action(function ($record, array $data, EmployeeRequestService $service) use ($resolveStep): void {
                $request = $service->approve($resolveStep($record), auth()->user(), $data['note'] ?? null);

                Notification::make()->title("{$request->code}: ".($request->status === RequestStatus::Approved ? 'disetujui penuh' : 'diteruskan ke tahap berikutnya'))->success()->send();
            });
    }

    /**
     * @param  Closure(mixed): (ApprovalStep|null)  $resolveStep
     */
    public static function reject(Closure $resolveStep): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn ($record): bool => self::canAct($resolveStep($record)))
            ->schema([
                Textarea::make('note')->label('Alasan penolakan')->required()->maxLength(2000),
            ])
            ->action(function ($record, array $data, EmployeeRequestService $service) use ($resolveStep): void {
                $request = $service->reject($resolveStep($record), auth()->user(), $data['note']);

                Notification::make()->title("{$request->code} ditolak")->warning()->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelRequest')
            ->label('Batalkan pengajuan')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('gray')
            ->visible(fn (EmployeeRequest $record): bool => ($record->status === RequestStatus::Pending && ($record->employee->user_id === auth()->id() || auth()->user()->isHrd()))
                || ($record->status === RequestStatus::Approved && auth()->user()->isHrd()))
            ->schema([
                Textarea::make('note')->label('Alasan pembatalan')->required()->maxLength(2000),
            ])
            ->modalDescription(fn (EmployeeRequest $record): ?string => $record->status === RequestStatus::Approved
                ? 'Pengajuan sudah disetujui. Membatalkan akan mengembalikan saldo cuti dan menghitung ulang absensi tanggal tersebut.'
                : null)
            ->action(function (EmployeeRequest $record, array $data, EmployeeRequestService $service): void {
                $service->cancel($record, auth()->user(), $data['note']);

                Notification::make()->title("{$record->code} dibatalkan")->success()->send();
            });
    }

    private static function canAct(?ApprovalStep $step): bool
    {
        return $step !== null && app(EmployeeRequestService::class)->canAct($step, auth()->user());
    }
}
