<?php

namespace App\Services;

use App\Enums\StationeryRequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\StationeryRequests\StationeryRequestResource;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Katalog dan stok ATK serta bon ATK karyawan, mengikuti aplikasi lama:
 * stok dipesan saat bon diajukan → HRD/GA menyiapkan → diserahkan pada hari layanan (Rabu) dengan nama penerima.
 * Setiap perubahan stok tercatat di kartu stok beserta alasannya.
 */
class StationeryService
{
    public const MAX_LINES = 20;

    /**
     * @param  array{code: string, name: string, specification?: string|null, category?: string|null, unit: string, branch_id: int, minimum_stock?: int, is_active?: bool}  $attributes
     */
    public function createItem(array $attributes, int $initialStock, User $actor): StationeryItem
    {
        $this->ensure($initialStock >= 0 && $initialStock <= 1_000_000, 'Stok awal harus 0 sampai 1.000.000.');

        return DB::transaction(function () use ($attributes, $initialStock, $actor): StationeryItem {
            $item = StationeryItem::query()->create($attributes);
            $this->move($item, $initialStock, 'Stok awal', $actor);

            return $item->refresh();
        });
    }

    public function adjust(StationeryItem $item, int $delta, string $reason, User $actor): void
    {
        $this->ensure($delta !== 0 && abs($delta) <= 1_000_000, 'Isi perubahan stok selain 0, maksimal 1.000.000.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Isi alasan perubahan stok minimal 5 karakter.');

        DB::transaction(fn () => $this->move($item, $delta, trim($reason), $actor));
    }

    /**
     * @param  list<array{stationery_item_id: int|string, quantity: int|string}>  $lines
     */
    public function submit(Employee $employee, string $purpose, array $lines, User $actor): StationeryRequest
    {
        $this->ensure($employee->is_active, 'Bon ATK hanya untuk karyawan aktif.');
        $this->ensure(mb_strlen(trim($purpose)) >= 5, 'Isi keperluan ATK minimal 5 karakter.');
        $this->ensure($lines !== [] && count($lines) <= self::MAX_LINES, 'Isi 1 sampai '.self::MAX_LINES.' jenis ATK.');

        $itemIds = array_map(fn (array $line): int => (int) $line['stationery_item_id'], $lines);
        $this->ensure(count($itemIds) === count(array_unique($itemIds)), 'Barang yang sama cukup ditulis satu kali.');

        return DB::transaction(function () use ($employee, $purpose, $lines, $actor): StationeryRequest {
            $request = StationeryRequest::query()->create([
                'code' => $this->nextCode(),
                'employee_id' => $employee->id,
                'branch_id' => $employee->branch_id,
                'purpose' => trim($purpose),
                'service_date' => $this->nextServiceDate(CarbonImmutable::today()),
                'status' => StationeryRequestStatus::Submitted,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $item = StationeryItem::query()->find($line['stationery_item_id']);
                $quantity = (int) $line['quantity'];

                $this->ensure($item !== null && $item->is_active && $item->branch_id === $employee->branch_id, 'Pilih barang dari katalog ATK cabang Anda.');
                $this->ensure($quantity >= 1 && $quantity <= 10_000, 'Jumlah ATK harus 1 sampai 10.000.');

                $request->lines()->create(['stationery_item_id' => $item->id, 'quantity' => $quantity]);
                $this->move($item, -$quantity, 'Dipesan bon '.$request->code, $actor, $request);
            }

            DB::afterCommit(fn () => Notification::send(
                User::role(User::ROLE_HRD)->where('is_active', true)->whereKeyNot($actor->id)->get(),
                $this->notice($request, 'mohon disiapkan', "{$employee->name} · {$request->purpose}", 'info'),
            ));

            return $request;
        });
    }

    public function canCancel(StationeryRequest $request, User $user): bool
    {
        return $request->status === StationeryRequestStatus::Submitted && $user->employee?->id === $request->employee_id;
    }

    public function cancel(StationeryRequest $request, User $actor): void
    {
        $this->ensure($this->canCancel($request, $actor), 'Hanya pemohon yang bisa membatalkan bon yang belum disiapkan.');
        $this->close($request, StationeryRequestStatus::Cancelled, null, $actor);
    }

    public static function isProcessor(User $user): bool
    {
        return $user->isHrd();
    }

    public function prepare(StationeryRequest $request, User $actor): void
    {
        $this->ensure(self::isProcessor($actor) && $request->status === StationeryRequestStatus::Submitted, 'Bon ini sudah diproses.');

        $request->update(['status' => StationeryRequestStatus::Prepared, 'prepared_at' => now(), 'processed_by_user_id' => $actor->id]);
        $request->employee->user?->notify($this->notice($request, 'sudah disiapkan', 'Ambil pada '.$request->service_date->translatedFormat('l, j F Y').'.', 'success'));
    }

    public function reject(StationeryRequest $request, User $actor, string $note): void
    {
        $this->ensure(self::isProcessor($actor) && $request->isOpen(), 'Bon ini sudah ditutup.');
        $this->ensure(mb_strlen(trim($note)) >= 5, 'Isi alasan penolakan minimal 5 karakter.');
        $this->close($request, StationeryRequestStatus::Rejected, trim($note), $actor);
        $request->employee->user?->notify($this->notice($request, 'ditolak', trim($note), 'danger'));
    }

    public function canIssueToday(StationeryRequest $request): bool
    {
        $today = CarbonImmutable::today();

        return $request->status === StationeryRequestStatus::Prepared
            && $today->dayOfWeek === (int) Setting::get('stationery.service_weekday')
            && ! $today->isBefore($request->service_date);
    }

    /**
     * @param  array<int, int|string>  $issuedQuantities  id baris => jumlah diserahkan
     */
    public function issue(StationeryRequest $request, User $actor, string $receiverName, array $issuedQuantities, ?string $note = null): void
    {
        $this->ensure(self::isProcessor($actor), 'Hanya HRD/GA yang melayani bon ATK.');
        $this->ensure($request->status === StationeryRequestStatus::Prepared, 'Siapkan bon sebelum diserahkan.');
        $this->ensure($this->canIssueToday($request), 'Penyerahan ATK hanya dicatat pada hari layanan ('.self::serviceDayName().'), mulai jadwal bon ini.');
        $this->ensure(mb_strlen(trim($receiverName)) >= 2, 'Isi nama penerima ATK.');

        DB::transaction(function () use ($request, $actor, $receiverName, $issuedQuantities, $note): void {
            $shortage = false;
            $anyIssued = false;

            foreach ($request->lines()->with('item')->get() as $line) {
                $issued = (int) ($issuedQuantities[$line->id] ?? $line->quantity);
                $this->ensure($issued >= 0 && $issued <= $line->quantity, 'Jumlah diserahkan harus 0 sampai jumlah yang diminta.');

                $shortage = $shortage || $issued < $line->quantity;
                $anyIssued = $anyIssued || $issued > 0;
                $line->update(['issued_quantity' => $issued]);

                if ($issued < $line->quantity) {
                    $this->move($line->item, $line->quantity - $issued, 'Sisa bon '.$request->code.' dikembalikan', $actor, $request);
                }
            }

            $this->ensure($anyIssued, 'Minimal satu barang diserahkan. Bila tidak ada sama sekali, tolak bonnya.');
            $this->ensure(! $shortage || mb_strlen(trim((string) $note)) >= 5, 'Isi alasan bila jumlah yang diserahkan kurang dari permintaan.');

            $request->update([
                'status' => StationeryRequestStatus::Issued,
                'receiver_name' => trim($receiverName),
                'issued_at' => now(),
                'note' => $note !== null ? trim($note) : null,
                'processed_by_user_id' => $actor->id,
            ]);
        });
    }

    public function nextServiceDate(CarbonImmutable $from): CarbonImmutable
    {
        $weekday = (int) Setting::get('stationery.service_weekday');

        return $from->addDays(($weekday - $from->dayOfWeek + 7) % 7);
    }

    public static function serviceDayName(): string
    {
        return CarbonImmutable::today()->startOfWeek(0)->addDays((int) Setting::get('stationery.service_weekday'))->translatedFormat('l');
    }

    private function close(StationeryRequest $request, StationeryRequestStatus $status, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($request, $status, $note, $actor): void {
            foreach ($request->lines()->with('item')->get() as $line) {
                $this->move($line->item, $line->quantity, "Bon {$request->code} {$status->getLabel()}", $actor, $request);
            }

            $request->update(['status' => $status, 'note' => $note, 'processed_by_user_id' => $actor->id]);
        });
    }

    /**
     * Mengubah stok sambil mengunci baris barang supaya dua bon bersamaan tidak membuat stok minus.
     */
    private function move(StationeryItem $item, int $delta, string $reason, User $actor, ?StationeryRequest $request = null): void
    {
        if ($delta === 0) {
            return;
        }

        $locked = StationeryItem::query()->lockForUpdate()->findOrFail($item->id);
        $this->ensure($locked->stock + $delta >= 0, "Stok {$locked->name} tidak cukup. Sisa {$locked->stock} {$locked->unit}.");

        $locked->forceFill(['stock' => $locked->stock + $delta])->save();
        $locked->movements()->create([
            'delta' => $delta,
            'balance' => $locked->stock,
            'reason' => $reason,
            'stationery_request_id' => $request?->id,
            'user_id' => $actor->id,
        ]);
        $item->stock = $locked->stock;
    }

    /**
     * @param  'success'|'danger'|'info'  $status
     */
    private function notice(StationeryRequest $request, string $message, string $body, string $status): ActivityNotice
    {
        return new ActivityNotice("Bon ATK {$request->code} {$message}", $body, StationeryRequestResource::getUrl('view', ['record' => $request]), 'heroicon-o-pencil-square', $status);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }

    private function nextCode(): string
    {
        $prefix = 'ATK/'.now()->format('Ym').'/';
        $last = StationeryRequest::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
