<?php

namespace App\Services;

use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Enums\LoanStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\User;
use App\Notifications\InventoryLoanNeedsAction;
use App\Policies\InventoryItemPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Alur peminjaman inventaris, mengikuti aplikasi lama:
 * diajukan petugas departemen pemilik → disetujui pejabat → diserahkan (foto kondisi) → diterima peminjam
 * (konfirmasi akun atau tanda terima fisik) → dikembalikan dan diperiksa petugas, bukan oleh peminjam sendiri.
 */
class InventoryLoanService
{
    public const MAX_PHOTOS = 3;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * @param  array{inventory_item_id: int, quantity: int, borrower_employee_id: int, handover_employee_id: int, approver_employee_id: int, start_date: string, due_date: string, purpose: string, location: string, accessories?: string|null}  $data
     */
    public function create(array $data, User $actor): InventoryLoan
    {
        return DB::transaction(function () use ($data, $actor): InventoryLoan {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($data['inventory_item_id']);

            if (! InventoryItemPolicy::managesDepartment($actor, $item->department_id)) {
                throw new BusinessRuleException('Peminjaman diajukan oleh HRD atau Kepala/Manager departemen pemilik barang.');
            }

            $this->ensureLendable($item, (int) $data['quantity']);

            $borrower = $this->activeEmployee($data['borrower_employee_id'], 'Peminjam');
            $handover = $this->activeEmployee($data['handover_employee_id'], 'Petugas penyerah');
            $approver = $this->activeEmployee($data['approver_employee_id'], 'Pejabat yang mengetahui');

            if ($handover->department_id !== $item->department_id || $handover->user_id === null) {
                throw new BusinessRuleException('Petugas penyerah harus dari departemen pemilik barang dan punya akun aplikasi.');
            }

            if ($handover->is($borrower)) {
                throw new BusinessRuleException('Peminjam dan petugas penyerah harus orang yang berbeda.');
            }

            if ($approver->is($borrower) || $approver->is($handover)) {
                throw new BusinessRuleException('Pejabat yang mengetahui harus berbeda dari peminjam dan petugas penyerah.');
            }

            $level = $approver->positionLevel();

            if ($level->value < PositionLevel::Manager->value) {
                throw new BusinessRuleException('Pejabat yang mengetahui harus Manager, GM, atau Direksi.');
            }

            if ($level === PositionLevel::Manager && $approver->department_id !== $item->department_id) {
                throw new BusinessRuleException('Manager yang mengetahui harus dari departemen pemilik barang. Untuk lintas departemen pilih GM/Direksi.');
            }

            $start = CarbonImmutable::parse($data['start_date']);
            $due = CarbonImmutable::parse($data['due_date']);

            if ($due->lessThan($start)) {
                throw new BusinessRuleException('Rencana tanggal kembali tidak boleh sebelum tanggal mulai.');
            }

            $loan = InventoryLoan::query()->create([
                'code' => $this->nextCode(),
                'inventory_item_id' => $item->id,
                'quantity' => (int) $data['quantity'],
                'borrower_employee_id' => $borrower->id,
                'handover_employee_id' => $handover->id,
                'approver_employee_id' => $approver->id,
                'start_date' => $start,
                'due_date' => $due,
                'purpose' => $data['purpose'],
                'location' => $data['location'],
                'accessories' => $data['accessories'] ?? null,
                'status' => LoanStatus::Pending,
                'created_by_user_id' => $actor->id,
            ]);

            DB::afterCommit(fn () => $approver->user?->notify(new InventoryLoanNeedsAction($loan, 'mohon persetujuan')));

            return $loan;
        });
    }

    public function canDecide(InventoryLoan $loan, User $user): bool
    {
        $employee = $user->employee;

        if ($loan->status !== LoanStatus::Pending || $employee === null || in_array($employee->id, [$loan->borrower_employee_id, $loan->handover_employee_id], true)) {
            return false;
        }

        return $employee->id === $loan->approver_employee_id || $employee->positionLevel()->value >= PositionLevel::GeneralManager->value;
    }

    public function approve(InventoryLoan $loan, User $actor, ?string $note = null): void
    {
        DB::transaction(function () use ($loan, $actor, $note): void {
            $loan = $this->locked($loan);
            $this->ensure($this->canDecide($loan, $actor), 'Anda tidak berhak menyetujui peminjaman ini, atau statusnya sudah berubah.');
            $this->ensureLendable($loan->item, $loan->quantity);

            $loan->update(['status' => LoanStatus::Approved, 'decision_note' => $note, 'decided_at' => now()]);
            DB::afterCommit(fn () => $loan->handover->user?->notify(new InventoryLoanNeedsAction($loan, 'disetujui, silakan serahkan barangnya')));
        });
    }

    public function reject(InventoryLoan $loan, User $actor, string $note): void
    {
        DB::transaction(function () use ($loan, $actor, $note): void {
            $loan = $this->locked($loan);
            $this->ensure($this->canDecide($loan, $actor), 'Anda tidak berhak menolak peminjaman ini, atau statusnya sudah berubah.');

            $loan->update(['status' => LoanStatus::Rejected, 'decision_note' => $note, 'decided_at' => now()]);
            DB::afterCommit(fn () => $loan->borrower->user?->notify(new InventoryLoanNeedsAction($loan, 'ditolak')));
        });
    }

    public function canCancel(InventoryLoan $loan, User $user): bool
    {
        $employeeId = $user->employee?->id;

        return in_array($loan->status, [LoanStatus::Pending, LoanStatus::Approved], true)
            && ($user->isHrd() || $user->id === $loan->created_by_user_id || in_array($employeeId, [$loan->borrower_employee_id, $loan->handover_employee_id], true));
    }

    public function cancel(InventoryLoan $loan, User $actor, string $note): void
    {
        $this->ensure($this->canCancel($loan, $actor), 'Peminjaman ini tidak bisa dibatalkan. Bila barang sudah diserahkan, catat pengembaliannya.');

        $loan->update(['status' => LoanStatus::Cancelled, 'decision_note' => $note]);
    }

    public function canHandOver(InventoryLoan $loan, User $user): bool
    {
        return $loan->status === LoanStatus::Approved && $user->employee?->id === $loan->handover_employee_id;
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function handOver(InventoryLoan $loan, User $actor, string $note, array $photos): void
    {
        DB::transaction(function () use ($loan, $actor, $note, $photos): void {
            $loan = $this->locked($loan);
            $this->ensure($this->canHandOver($loan, $actor), 'Hanya petugas penyerah yang ditunjuk yang bisa menyerahkan barang setelah disetujui.');
            $this->ensure(! $loan->start_date->isAfter(today()), 'Tanggal mulai peminjaman belum tiba.');
            $this->ensure($loan->item->isLendable(), 'Kondisi atau status barang berubah, barang tidak layak diserahkan.');
            $this->storePhotos($loan, $actor, $photos);

            $loan->update(['status' => LoanStatus::AwaitingReceipt, 'handover_note' => $note, 'handed_over_at' => now()]);
            DB::afterCommit(fn () => $loan->borrower->user?->notify(new InventoryLoanNeedsAction($loan, 'konfirmasi bahwa barang sudah Anda terima')));
        });
    }

    public function canConfirmReceipt(InventoryLoan $loan, User $user): bool
    {
        return $loan->status === LoanStatus::AwaitingReceipt && $user->employee?->id === $loan->borrower_employee_id;
    }

    public function confirmReceipt(InventoryLoan $loan, User $actor): void
    {
        $this->ensure($this->canConfirmReceipt($loan, $actor), 'Hanya peminjam yang bisa mengonfirmasi penerimaan.');

        $loan->update(['status' => LoanStatus::OnLoan, 'receipt_method' => InventoryLoan::RECEIPT_BY_BORROWER, 'received_at' => now()]);
    }

    /**
     * Untuk peminjam yang tidak punya akun: petugas penyerah mengunggah foto tanda terima yang ditandatangani.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function recordPhysicalReceipt(InventoryLoan $loan, User $actor, string $note, array $photos): void
    {
        $this->ensure($loan->status === LoanStatus::AwaitingReceipt && $actor->employee?->id === $loan->handover_employee_id, 'Hanya petugas penyerah yang bisa mencatat tanda terima fisik.');
        $this->storePhotos($loan, $actor, $photos);

        $loan->update([
            'status' => LoanStatus::OnLoan,
            'receipt_method' => InventoryLoan::RECEIPT_PHYSICAL,
            'received_at' => now(),
            'handover_note' => trim($loan->handover_note."\nTanda terima: ".$note),
        ]);
    }

    public function canReceiveReturn(InventoryLoan $loan, User $user): bool
    {
        $employee = $user->employee;

        return in_array($loan->status, [LoanStatus::AwaitingReceipt, LoanStatus::OnLoan], true)
            && $employee?->id !== $loan->borrower_employee_id
            && ($user->isHrd() || $employee?->id === $loan->handover_employee_id || ($employee?->department_id === $loan->item->department_id && InventoryItemPolicy::managesDepartment($user, $loan->item->department_id)));
    }

    /**
     * Mencatat pengembalian. Bila kondisi akhir tidak baik, kondisi barang di inventaris ikut diperbarui.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function receiveReturn(InventoryLoan $loan, User $actor, InventoryCondition $condition, string $note, array $photos): void
    {
        DB::transaction(function () use ($loan, $actor, $condition, $note, $photos): void {
            $loan = $this->locked($loan);
            $this->ensure($this->canReceiveReturn($loan, $actor), 'Pengembalian diterima petugas departemen pemilik atau HRD, bukan oleh peminjam sendiri.');
            $this->storePhotos($loan, $actor, $photos);

            $loan->update([
                'status' => LoanStatus::Returned,
                'return_condition' => $condition,
                'return_note' => $note,
                'returned_at' => now(),
                'returned_to_user_id' => $actor->id,
                'received_at' => $loan->received_at ?? now(),
            ]);

            if ($condition !== InventoryCondition::Good) {
                $loan->item->update([
                    'condition' => $condition,
                    'status' => $condition === InventoryCondition::NeedsRepair ? InventoryStatus::InRepair : $loan->item->status,
                    'notes' => trim(($loan->item->notes ?? '')."\n{$loan->code}: {$note}"),
                ]);
            }
        });
    }

    private function ensureLendable(InventoryItem $item, int $quantity): void
    {
        $this->ensure($item->isLendable(), 'Barang tidak bisa dipinjam: kondisinya tidak baik, sedang diperbaiki, atau sudah diarsipkan.');

        $available = $item->availableQuantity();
        $this->ensure($quantity >= 1 && $quantity <= $available, "Jumlah melebihi yang tersedia. Tersedia {$available} {$item->unit}.");
    }

    private function activeEmployee(int|string $id, string $role): Employee
    {
        $employee = Employee::query()->where('is_active', true)->find($id);
        $this->ensure($employee !== null, "{$role} harus karyawan aktif.");

        return $employee;
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    private function storePhotos(InventoryLoan $loan, User $actor, array $photos): void
    {
        $this->ensure($photos !== [] && count($photos) <= self::MAX_PHOTOS, 'Lampirkan 1 sampai '.self::MAX_PHOTOS.' foto bukti.');

        foreach ($photos as $photo) {
            $this->attachments->store($loan, $photo, $actor);
        }
    }

    private function locked(InventoryLoan $loan): InventoryLoan
    {
        return InventoryLoan::query()->with(['item', 'borrower.user', 'handover.user'])->lockForUpdate()->findOrFail($loan->id);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }

    private function nextCode(): string
    {
        $prefix = 'PIN/'.now()->format('Ym').'/';
        $last = InventoryLoan::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
