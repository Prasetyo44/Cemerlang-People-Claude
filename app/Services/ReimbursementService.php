<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Contracts\ApprovalHandler;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Reimbursement: karyawan mengajukan beberapa nota dengan foto bukti, disetujui Atasan lalu GM/Direksi,
 * lalu Finance mencatat pencairan. Finance bukan penyetuju.
 */
class ReimbursementService implements ApprovalHandler
{
    public const MAX_ITEMS = 30;

    public const MAX_ITEM_AMOUNT = 100_000_000;

    public function __construct(
        private ApprovalWorkflow $workflow,
        private AttachmentStorage $attachments,
    ) {}

    /**
     * @param  list<array{expense_date: string, description: string, amount: int|string, receipts: list<UploadedFile>}>  $items
     */
    public function submit(Employee $employee, User $actor, string $purpose, array $items): Reimbursement
    {
        if (mb_strlen(trim($purpose)) < 3) {
            throw new BusinessRuleException('Isi kebutuhan reimbursement.');
        }

        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw new BusinessRuleException('Isi 1 sampai '.self::MAX_ITEMS.' nota.');
        }

        $rows = collect($items)->values()->map(fn (array $item, int $index): array => $this->validatedItem($item, $index + 1));
        $this->ensureWithinAnnualLimit($employee, (int) $rows->sum('amount'));

        return DB::transaction(function () use ($employee, $actor, $purpose, $rows): Reimbursement {
            $reimbursement = Reimbursement::create([
                'code' => $this->nextCode(),
                'employee_id' => $employee->id,
                'purpose' => trim($purpose),
                'total_amount' => $rows->sum('amount'),
                'status' => RequestStatus::Pending,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($rows as $row) {
                $item = $reimbursement->items()->create([
                    'expense_date' => $row['expense_date'],
                    'description' => $row['description'],
                    'amount' => $row['amount'],
                ]);

                foreach ($row['receipts'] as $receipt) {
                    $this->attachments->store($item, $receipt, $actor);
                }
            }

            $this->workflow->start($reimbursement);

            return $reimbursement->refresh();
        });
    }

    /**
     * Plafon reimbursement setahun untuk karyawan ini menurut level jabatannya. Null = tanpa batas.
     */
    public static function annualLimit(Employee $employee): ?int
    {
        $limit = (int) (((array) Setting::get('reimbursement.annual_limits'))[$employee->positionLevel()->value] ?? 0);

        return $limit > 0 ? $limit : null;
    }

    /**
     * Total reimbursement tahun ini yang masih berjalan atau sudah disetujui (yang ditolak/dibatalkan tidak dihitung).
     */
    public static function usedInYear(Employee $employee, int $year): int
    {
        return (int) Reimbursement::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->whereYear('created_at', $year)
            ->sum('total_amount');
    }

    /**
     * @return array{year: int, limit: ?int, used: int, remaining: ?int}
     */
    public static function limitSummary(Employee $employee): array
    {
        $year = (int) now()->format('Y');
        $limit = self::annualLimit($employee);
        $used = self::usedInYear($employee, $year);

        return ['year' => $year, 'limit' => $limit, 'used' => $used, 'remaining' => $limit === null ? null : max(0, $limit - $used)];
    }

    private function ensureWithinAnnualLimit(Employee $employee, int $amount): void
    {
        $summary = self::limitSummary($employee);

        if ($summary['remaining'] !== null && $amount > $summary['remaining']) {
            $rupiah = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');

            throw new BusinessRuleException('Melebihi plafon reimbursement '.$summary['year'].'. Plafon '.$rupiah($summary['limit']).', sudah terpakai '.$rupiah($summary['used']).', sisa '.$rupiah($summary['remaining']).'.');
        }
    }

    public function cancel(Reimbursement $reimbursement, User $actor, string $note): Reimbursement
    {
        if (! $this->canCancel($reimbursement, $actor)) {
            throw new BusinessRuleException('Reimbursement hanya bisa dibatalkan pemohon atau HRD selama masih menunggu persetujuan.');
        }

        if (trim($note) === '') {
            throw new BusinessRuleException('Alasan pembatalan wajib diisi.');
        }

        DB::transaction(fn () => $this->workflow->cancel($reimbursement, $actor, $note));

        return $reimbursement->refresh();
    }

    public function canCancel(Reimbursement $reimbursement, User $actor): bool
    {
        return $reimbursement->status === RequestStatus::Pending
            && ($actor->employee?->id === $reimbursement->employee_id || $actor->isHrd());
    }

    /**
     * Finance mencatat pencairan satu atau beberapa reimbursement sekaligus.
     *
     * @param  Collection<int, Reimbursement>  $reimbursements
     */
    public function markPaid(Collection $reimbursements, User $actor, CarbonImmutable $paidOn, string $method, string $reference): int
    {
        if (! self::isFinance($actor)) {
            throw new BusinessRuleException('Pencairan hanya dicatat oleh Finance.');
        }

        if ($paidOn->isFuture()) {
            throw new BusinessRuleException('Tanggal pembayaran tidak boleh di masa depan.');
        }

        if (! in_array($method, ['transfer', 'tunai'], true) || mb_strlen(trim($reference)) < 3) {
            throw new BusinessRuleException('Isi metode pembayaran dan nomor bukti transfer / tanda terima.');
        }

        foreach ($reimbursements as $reimbursement) {
            if ($reimbursement->status !== RequestStatus::Approved || $reimbursement->payment_status !== PaymentStatus::Unpaid) {
                throw new BusinessRuleException("{$reimbursement->code} belum disetujui penuh atau sudah dibayar.");
            }

            if ($reimbursement->employee_id === $actor->employee?->id) {
                throw new BusinessRuleException("{$reimbursement->code} adalah reimbursement Anda sendiri. Pencairan dicatat petugas Finance lain.");
            }
        }

        DB::transaction(fn () => $reimbursements->each(fn (Reimbursement $reimbursement) => $reimbursement->update([
            'payment_status' => PaymentStatus::Paid,
            'paid_on' => $paidOn,
            'payment_method' => $method,
            'payment_reference' => trim($reference),
            'paid_by_user_id' => $actor->id,
        ])));

        foreach ($reimbursements as $reimbursement) {
            $reimbursement->employee->user?->notify(new ActivityNotice(
                "Reimbursement {$reimbursement->code} sudah dibayar",
                RepairTicketService::rupiah($reimbursement->total_amount).' · '.($method === 'transfer' ? 'Transfer' : 'Tunai').' '.$paidOn->translatedFormat('j M Y'),
                $reimbursement->approvalUrl(),
                'heroicon-o-banknotes',
                'success',
            ));
        }

        return $reimbursements->count();
    }

    public static function isFinance(User $user): bool
    {
        return $user->hasAnyRole([User::ROLE_FINANCE, User::ROLE_SUPER_ADMIN]);
    }

    public function beforeDecision(Approvable $subject): void {}

    /**
     * @param  Reimbursement  $subject
     */
    public function approved(Approvable $subject): void
    {
        $subject->update(['payment_status' => PaymentStatus::Unpaid]);

        Notification::send(
            User::role(User::ROLE_FINANCE)->where('is_active', true)->get()->reject(fn (User $user): bool => $user->employee?->id === $subject->employee_id),
            new ActivityNotice("Reimbursement {$subject->code} siap dibayar", $subject->employee->name.' · '.RepairTicketService::rupiah($subject->total_amount), $subject->approvalUrl(), 'heroicon-o-banknotes'),
        );
    }

    /**
     * @param  array{expense_date: string, description: string, amount: int|string, receipts: list<UploadedFile>}  $item
     * @return array{expense_date: CarbonImmutable, description: string, amount: int, receipts: list<UploadedFile>}
     */
    private function validatedItem(array $item, int $number): array
    {
        $date = CarbonImmutable::parse($item['expense_date']);
        $amount = (int) $item['amount'];
        $receipts = array_values(array_filter($item['receipts'] ?? [], fn ($file): bool => $file instanceof UploadedFile));

        if ($date->isFuture()) {
            throw new BusinessRuleException("Nota {$number}: tanggal nota tidak boleh di masa depan.");
        }

        if (mb_strlen(trim($item['description'])) < 3) {
            throw new BusinessRuleException("Nota {$number}: isi keterangan.");
        }

        if ($amount <= 0 || $amount > self::MAX_ITEM_AMOUNT) {
            throw new BusinessRuleException("Nota {$number}: nominal tidak valid.");
        }

        if ($receipts === []) {
            throw new BusinessRuleException("Nota {$number}: lampirkan foto nota/bukti.");
        }

        return ['expense_date' => $date, 'description' => trim($item['description']), 'amount' => $amount, 'receipts' => $receipts];
    }

    private function nextCode(): string
    {
        return DocumentNumbering::next('reimburse', Reimbursement::withTrashed());
    }
}
