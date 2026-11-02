<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Enums\RepairMethod;
use App\Enums\RepairTicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\PurchaseRequest;
use App\Models\RepairTicket;
use App\Models\User;
use App\Notifications\PurchaseNeedsAction;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Purchase barang nonbahan baku, mengikuti aplikasi lama:
 * diajukan Kepala ke atas (atau departemen/jabatan yang diizinkan) → disetujui Kepala → disetujui GM/Direksi → HRD/GA memproses, memesan (bandingkan penawaran, biaya tidak
 * boleh melebihi anggaran), mencatat penerimaan, lalu mencocokkan invoice dengan PO.
 */
class PurchaseService
{
    public const MAX_LINES = 30;

    public const MAX_QUOTATIONS = 5;

    public const MAX_PHOTOS = 3;

    public const MAX_AMOUNT = 1_000_000_000_000;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Kepala ke atas, HRD/GA, serta departemen atau jabatan yang dicentang HRD (misalnya IT, Digital Marketing, Admin Produksi).
     */
    public static function canSubmit(User $user): bool
    {
        $employee = $user->employee;

        if ($employee === null || ! $employee->is_active) {
            return false;
        }

        return $user->isHrd()
            || $employee->positionLevel()->value >= PositionLevel::Kepala->value
            || $employee->department?->can_request_purchase === true
            || $employee->position?->can_request_purchase === true;
    }

    public static function isProcessor(User $user): bool
    {
        return $user->isHrd();
    }

    /**
     * @param  array{needed_date: string, is_urgent?: bool, purpose: string, delivery_location: string, vendor_suggestion?: string|null, vendor_url?: string|null, extra_cost?: int|string|null, repair_ticket_id?: int|string|null, lines: list<array{name: string, specification?: string|null, category: PurchaseCategory|string, quantity: int|float|string, unit: string, unit_price: int|string}>}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function submit(array $data, array $photos, User $actor): PurchaseRequest
    {
        $this->ensure(self::canSubmit($actor), 'Purchase diajukan oleh Kepala ke atas, atau departemen/jabatan yang diizinkan HRD.');
        $employee = $actor->employee;
        $supervisor = $this->headApproverFor($employee);
        $this->ensure($supervisor !== null, 'Belum ada Kepala/Manager di atas Anda. Minta HRD mengisi atasan di data karyawan.');
        $finalApprover = $this->finalApproverFor($supervisor);
        $this->ensure($finalApprover !== null, 'Belum ada GM/Direksi aktif di atas Anda untuk menyetujui biaya.');

        $this->ensure(mb_strlen(trim($data['purpose'])) >= 5 && mb_strlen(trim($data['delivery_location'])) >= 3, 'Lengkapi tujuan kebutuhan dan lokasi penerimaan barang.');
        $this->ensure(! CarbonImmutable::parse($data['needed_date'])->isBefore(today()), 'Tanggal kebutuhan tidak boleh tanggal yang sudah lewat.');
        $vendorUrl = trim((string) ($data['vendor_url'] ?? ''));
        $this->ensure($vendorUrl === '' || preg_match('#^https?://#i', $vendorUrl) === 1, 'Tautan produk harus diawali http:// atau https://.');
        $this->ensure($data['lines'] !== [] && count($data['lines']) <= self::MAX_LINES, 'Isi 1 sampai '.self::MAX_LINES.' barang.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto produk.');

        $lines = array_map(function (array $line): array {
            $quantity = (float) $line['quantity'];
            $unitPrice = $this->amount($line['unit_price'], 'Harga satuan');
            $this->ensure(mb_strlen(trim($line['name'])) >= 2 && trim($line['unit']) !== '' && $quantity > 0 && $quantity <= 1_000_000, 'Nama, satuan, dan jumlah setiap barang wajib diisi dengan benar.');

            return [
                'name' => trim($line['name']),
                'specification' => trim((string) ($line['specification'] ?? '')) ?: null,
                'category' => $line['category'] instanceof PurchaseCategory ? $line['category'] : PurchaseCategory::from($line['category']),
                'quantity' => $quantity,
                'unit' => trim($line['unit']),
                'unit_price' => $unitPrice,
                'total' => (int) round($quantity * $unitPrice),
            ];
        }, $data['lines']);

        $extraCost = $this->amount($data['extra_cost'] ?? 0, 'Biaya tambahan');
        $total = array_sum(array_column($lines, 'total')) + $extraCost;
        $this->ensure($total > 0 && $total <= self::MAX_AMOUNT, 'Estimasi biaya harus lebih dari nol.');

        return DB::transaction(function () use ($data, $photos, $actor, $employee, $supervisor, $finalApprover, $lines, $extraCost, $total, $vendorUrl): PurchaseRequest {
            $ticket = $this->linkableTicket($data['repair_ticket_id'] ?? null, $actor);
            $skipSupervisor = $supervisor->is($finalApprover);

            $purchase = PurchaseRequest::query()->create([
                'code' => $this->nextCode(),
                'requester_employee_id' => $employee->id,
                'department_id' => $employee->department_id,
                'repair_ticket_id' => $ticket?->id,
                'needed_date' => $data['needed_date'],
                'is_urgent' => (bool) ($data['is_urgent'] ?? false),
                'purpose' => trim($data['purpose']),
                'delivery_location' => trim($data['delivery_location']),
                'vendor_suggestion' => trim((string) ($data['vendor_suggestion'] ?? '')) ?: null,
                'vendor_url' => $vendorUrl ?: null,
                'extra_cost' => $extraCost,
                'total' => $total,
                'status' => $skipSupervisor ? PurchaseStatus::AwaitingDirector : PurchaseStatus::AwaitingSupervisor,
                'supervisor_employee_id' => $supervisor->id,
                'final_approver_employee_id' => $finalApprover->id,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $purchase->lines()->create($line);
            }

            foreach ($photos as $photo) {
                $this->attachments->store($purchase, $photo, $actor);
            }

            $this->log($purchase, $actor, 'Diajukan', $purchase->purpose.' · '.RepairTicketService::rupiah($total));

            if ($ticket !== null) {
                $ticket->events()->create([
                    'user_id' => $actor->id,
                    'actor_name' => $employee->name,
                    'action' => 'Diteruskan ke Purchase',
                    'note' => $purchase->code.' · '.$purchase->purpose,
                ]);
            }

            $next = $skipSupervisor ? $finalApprover : $supervisor;
            DB::afterCommit(fn () => $next->user?->notify(new PurchaseNeedsAction($purchase, 'mohon persetujuan')));

            return $purchase;
        });
    }

    /**
     * Tiket perbaikan yang sudah diputuskan "pengadaan" dan belum punya purchase aktif.
     */
    public function linkableTicket(int|string|null $ticketId, User $actor): ?RepairTicket
    {
        if ($ticketId === null || $ticketId === '') {
            return null;
        }

        $ticket = RepairTicket::query()->lockForUpdate()->find($ticketId);
        $this->ensure($ticket !== null && $actor->can('view', $ticket), 'Tiket perbaikan tidak ditemukan.');
        $this->ensure($ticket->method === RepairMethod::Procurement && $ticket->status === RepairTicketStatus::AwaitingProcurement, 'Tiket belum diputuskan Maintenance untuk pengadaan.');
        $this->ensure(! $ticket->purchases()->get()->contains(fn (PurchaseRequest $purchase): bool => $purchase->isActive()), 'Tiket ini sudah punya purchase yang masih berjalan.');

        return $ticket;
    }

    public function canDecide(PurchaseRequest $purchase, User $user): bool
    {
        $employee = $user->employee;

        if ($employee === null || ! $employee->is_active || $employee->id === $purchase->requester_employee_id) {
            return false;
        }

        return match ($purchase->status) {
            PurchaseStatus::AwaitingSupervisor => $employee->id === $purchase->supervisor_employee_id,
            PurchaseStatus::AwaitingDirector => $employee->id === $purchase->final_approver_employee_id
                || $employee->positionLevel() === PositionLevel::PresidentDirector,
            default => false,
        };
    }

    public function approve(PurchaseRequest $purchase, User $actor, ?string $note = null): void
    {
        $this->ensure($this->canDecide($purchase, $actor), 'Pengajuan ini tidak sedang menunggu persetujuan Anda.');

        DB::transaction(function () use ($purchase, $actor, $note): void {
            if ($purchase->status === PurchaseStatus::AwaitingSupervisor) {
                $purchase->update(['status' => PurchaseStatus::AwaitingDirector, 'supervisor_decided_at' => now()]);
                $this->log($purchase, $actor, 'Disetujui Kepala', $note);
                DB::afterCommit(fn () => $purchase->finalApprover->user?->notify(new PurchaseNeedsAction($purchase, 'mohon persetujuan GM/Direksi')));

                return;
            }

            $purchase->update(['status' => PurchaseStatus::Approved, 'approved_at' => now(), 'approved_by_user_id' => $actor->id, 'decision_note' => $note]);
            $this->log($purchase, $actor, 'Disetujui GM/Direksi', $note);
            DB::afterCommit(function () use ($purchase): void {
                $purchase->requester->user?->notify(new PurchaseNeedsAction($purchase, 'disetujui, diteruskan ke HRD/GA'));
                Notification::send(User::role(User::ROLE_HRD)->where('is_active', true)->get(), new PurchaseNeedsAction($purchase, 'disetujui, silakan diproses'));
            });
        });
    }

    public function reject(PurchaseRequest $purchase, User $actor, string $note): void
    {
        $this->ensure($this->canDecide($purchase, $actor), 'Pengajuan ini tidak sedang menunggu persetujuan Anda.');
        $this->ensure(mb_strlen(trim($note)) >= 3, 'Isi alasan penolakan.');

        DB::transaction(function () use ($purchase, $actor, $note): void {
            $purchase->update(['status' => PurchaseStatus::Rejected, 'decision_note' => trim($note)]);
            $this->log($purchase, $actor, 'Ditolak', trim($note));
        });

        $purchase->requester->user?->notify(new PurchaseNeedsAction($purchase, 'ditolak'));
    }

    public function canCancel(PurchaseRequest $purchase, User $user): bool
    {
        return in_array($purchase->status, PurchaseStatus::awaitingApproval(), true) && $user->employee?->id === $purchase->requester_employee_id;
    }

    public function cancel(PurchaseRequest $purchase, User $actor, string $note): void
    {
        $this->ensure($this->canCancel($purchase, $actor), 'Hanya pemohon yang bisa membatalkan pengajuan yang belum disetujui.');
        $this->ensure(mb_strlen(trim($note)) >= 3, 'Isi alasan pembatalan.');

        DB::transaction(function () use ($purchase, $actor, $note): void {
            $purchase->update(['status' => PurchaseStatus::Cancelled]);
            $this->log($purchase, $actor, 'Dibatalkan pemohon', trim($note));
        });
    }

    public function canProcess(PurchaseRequest $purchase, User $user, PurchaseStatus $step): bool
    {
        return self::isProcessor($user) && $purchase->status->nextProcurementStep() === $step;
    }

    public function startProcessing(PurchaseRequest $purchase, User $actor, string $note): void
    {
        $this->ensure($this->canProcess($purchase, $actor, PurchaseStatus::Processing), 'Hanya HRD/GA yang memproses purchase yang sudah disetujui.');
        $this->ensure(mb_strlen(trim($note)) >= 3, 'Isi catatan tindak lanjut.');

        DB::transaction(function () use ($purchase, $actor, $note): void {
            $purchase->update(['status' => PurchaseStatus::Processing]);
            $this->log($purchase, $actor, 'Diproses', trim($note));
        });
    }

    /**
     * Mencatat pemesanan. Pemasok terpilih dan biayanya harus sama dengan salah satu penawaran, dan tidak boleh
     * melebihi anggaran yang disetujui.
     *
     * @param  array{supplier: string, order_number: string, actual_cost: int|string, selection_reason: string, note: string, quotations: list<array{supplier: string, amount: int|string}>}  $data
     */
    public function order(PurchaseRequest $purchase, User $actor, array $data): void
    {
        $this->ensure($this->canProcess($purchase, $actor, PurchaseStatus::Ordered), 'Purchase harus berstatus Diproses sebelum dipesan.');
        $supplier = trim($data['supplier']);
        $orderNumber = trim($data['order_number']);
        $this->ensure($supplier !== '' && $orderNumber !== '', 'Isi pemasok dan nomor pesanan/PO.');
        $this->ensure(mb_strlen(trim($data['selection_reason'])) >= 5, 'Isi alasan pemilihan pemasok minimal 5 karakter.');

        $quotations = array_map(fn (array $quote): array => [
            'supplier' => trim($quote['supplier']),
            'amount' => $this->amount($quote['amount'], 'Nominal penawaran'),
        ], array_values($data['quotations']));
        $this->ensure(count($quotations) >= 1 && count($quotations) <= self::MAX_QUOTATIONS, 'Catat 1 sampai '.self::MAX_QUOTATIONS.' penawaran pemasok.');
        $this->ensure(collect($quotations)->every(fn (array $quote): bool => $quote['supplier'] !== '' && $quote['amount'] > 0), 'Setiap penawaran wajib berisi nama pemasok dan nominal.');

        $actualCost = $this->amount($data['actual_cost'], 'Biaya aktual');
        $this->ensure($actualCost > 0, 'Biaya aktual wajib diisi.');
        $this->ensure(collect($quotations)->contains(fn (array $quote): bool => mb_strtolower($quote['supplier']) === mb_strtolower($supplier) && $quote['amount'] === $actualCost), 'Pemasok dan biaya aktual harus sama dengan salah satu penawaran.');
        $this->ensure($actualCost <= $purchase->total, 'Biaya melebihi anggaran yang disetujui ('.RepairTicketService::rupiah($purchase->total).'). Ajukan purchase revisi.');

        DB::transaction(function () use ($purchase, $actor, $data, $supplier, $orderNumber, $quotations, $actualCost): void {
            $purchase->update([
                'status' => PurchaseStatus::Ordered,
                'supplier' => $supplier,
                'order_number' => $orderNumber,
                'quotations' => $quotations,
                'selection_reason' => trim($data['selection_reason']),
                'actual_cost' => $actualCost,
            ]);
            $this->log($purchase, $actor, 'Dipesan', "{$supplier} · PO {$orderNumber} · ".RepairTicketService::rupiah($actualCost).' · '.trim($data['note']));
        });
    }

    public function receive(PurchaseRequest $purchase, User $actor, string $receiver, string $receivedOn, string $note): void
    {
        $this->ensure($this->canProcess($purchase, $actor, PurchaseStatus::Received), 'Purchase harus berstatus Dipesan sebelum barang diterima.');
        $this->ensure(mb_strlen(trim($receiver)) >= 3, 'Isi nama penerima barang.');
        $this->ensure(! CarbonImmutable::parse($receivedOn)->isAfter(today()), 'Tanggal penerimaan tidak boleh di masa depan.');

        DB::transaction(function () use ($purchase, $actor, $receiver, $receivedOn, $note): void {
            $purchase->update(['status' => PurchaseStatus::Received, 'received_by_name' => trim($receiver), 'received_on' => $receivedOn]);
            $this->log($purchase, $actor, 'Barang diterima lengkap', trim($receiver).' · '.trim($note));
        });

        $pic = $purchase->repairTicket?->pic?->user;
        $pic?->notify(new PurchaseNeedsAction($purchase, 'barang untuk tiket '.$purchase->repairTicket->code.' sudah diterima'));
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function complete(PurchaseRequest $purchase, User $actor, string $invoiceNumber, int|string $invoiceAmount, string $note, array $photos): void
    {
        $this->ensure($this->canProcess($purchase, $actor, PurchaseStatus::Completed), 'Purchase harus berstatus Barang diterima sebelum ditutup.');
        $this->ensure(mb_strlen(trim($invoiceNumber)) >= 3, 'Isi nomor invoice.');
        $amount = $this->amount($invoiceAmount, 'Nominal invoice');
        $this->ensure($amount === $purchase->actual_cost, 'Nominal invoice harus sama dengan PO ('.RepairTicketService::rupiah($purchase->actual_cost).').');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto invoice.');

        DB::transaction(function () use ($purchase, $actor, $invoiceNumber, $amount, $note, $photos): void {
            foreach ($photos as $photo) {
                $this->attachments->store($purchase, $photo, $actor);
            }

            $purchase->update(['status' => PurchaseStatus::Completed, 'invoice_number' => trim($invoiceNumber), 'invoice_amount' => $amount, 'completed_at' => now()]);
            $this->log($purchase, $actor, 'Selesai, invoice cocok dengan PO', 'Invoice '.trim($invoiceNumber).' · '.trim($note));
        });
    }

    /**
     * Persetujuan pertama: Kepala (atau jabatan lebih tinggi) pertama di jalur atasan, melewati atasan yang masih Staff.
     */
    private function headApproverFor(Employee $employee): ?Employee
    {
        $visited = [$employee->id];

        for ($candidate = $employee->activeSupervisor(); $candidate !== null && ! in_array($candidate->id, $visited, true); $candidate = $candidate->activeSupervisor()) {
            if ($candidate->positionLevel()->value >= PositionLevel::Kepala->value) {
                return $candidate;
            }

            $visited[] = $candidate->id;
        }

        return null;
    }

    /**
     * GM/Direksi pertama di jalur atasan, mulai dari Kepala yang menyetujui pertama.
     */
    private function finalApproverFor(Employee $supervisor): ?Employee
    {
        $visited = [];

        for ($candidate = $supervisor; $candidate !== null && ! in_array($candidate->id, $visited, true); $candidate = $candidate->activeSupervisor()) {
            if ($candidate->positionLevel()->value >= PositionLevel::GeneralManager->value) {
                return $candidate;
            }

            $visited[] = $candidate->id;
        }

        return null;
    }

    private function amount(int|string|null $value, string $label): int
    {
        $amount = $value === null || $value === '' ? 0 : $value;
        $this->ensure(is_numeric($amount) && (int) $amount == $amount && (int) $amount >= 0 && (int) $amount <= self::MAX_AMOUNT, "{$label} harus rupiah bulat, minimal 0.");

        return (int) $amount;
    }

    private function log(PurchaseRequest $purchase, User $actor, string $action, ?string $note): void
    {
        $purchase->events()->create([
            'user_id' => $actor->id,
            'actor_name' => $actor->employee?->name ?? $actor->name,
            'action' => $action,
            'note' => $note,
        ]);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }

    private function nextCode(): string
    {
        $prefix = 'PUR/'.now()->format('Ym').'/';
        $last = PurchaseRequest::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
