<?php

namespace App\Services;

use App\Enums\EmployeeLoanStatus;
use App\Enums\PayrollStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeLoans\EmployeeLoanResource;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Kasbon karyawan: diajukan karyawan (atau HRD atas namanya), disetujui Direksi,
 * lalu cicilannya otomatis masuk kolom "Kasbon" di setiap slip gaji draft sampai lunas.
 * Cicilan dianggap terbayar saat slipnya dikonfirmasi Direksi.
 */
class EmployeeLoanService
{
    public const MIN_AMOUNT = 100_000;

    public const MAX_AMOUNT = 100_000_000;

    public const MAX_INSTALLMENTS = 24;

    public function __construct(private PayrollCalculator $calculator) {}

    public function submit(Employee $employee, int $amount, int $installments, string $reason, User $actor): EmployeeLoan
    {
        $this->ensure($actor->isHrd() || $employee->id === $actor->employee?->id, 'Kasbon diajukan oleh karyawan sendiri atau oleh HRD.');
        $this->ensure($amount >= self::MIN_AMOUNT && $amount <= self::MAX_AMOUNT, 'Nominal kasbon antara Rp100.000 dan Rp100.000.000.');
        $this->ensure($installments >= 1 && $installments <= self::MAX_INSTALLMENTS, 'Cicilan antara 1 sampai '.self::MAX_INSTALLMENTS.' kali gajian.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan keperluan kasbon, minimal 5 huruf.');
        $this->ensure(
            ! $employee->loans()->whereIn('status', [EmployeeLoanStatus::Pending, EmployeeLoanStatus::Active])->exists(),
            'Masih ada kasbon yang menunggu persetujuan atau belum lunas. Selesaikan dulu sebelum mengajukan yang baru.',
        );

        $loan = DB::transaction(fn (): EmployeeLoan => EmployeeLoan::query()->create([
            'code' => $this->nextCode(),
            'employee_id' => $employee->id,
            'amount' => $amount,
            'installments' => $installments,
            'installment_amount' => self::installmentFor($amount, $installments),
            'reason' => trim($reason),
            'status' => EmployeeLoanStatus::Pending,
            'requested_by_user_id' => $actor->id,
        ]));

        Notification::send(
            User::role(User::ROLE_DIRECTOR)->where('is_active', true)->whereDoesntHave('employee', fn ($query) => $query->whereKey($employee->id))->get(),
            new ActivityNotice(
                "Kasbon {$employee->name} menunggu persetujuan",
                self::rupiah($amount)." dicicil {$installments}x. Keperluan: {$loan->reason}",
                $this->url(),
                'heroicon-o-banknotes',
                'warning',
            ),
        );

        return $loan;
    }

    /**
     * Cicilan per gajian dibulatkan ke atas ke ribuan agar mudah dibaca; cicilan terakhir menyesuaikan sisa.
     */
    public static function installmentFor(int $amount, int $installments): int
    {
        return (int) (ceil($amount / max(1, $installments) / 1000) * 1000);
    }

    public function approve(EmployeeLoan $loan, User $actor, ?string $note = null): EmployeeLoan
    {
        $this->ensureDirectorFor($loan, $actor);
        $this->ensure($loan->status === EmployeeLoanStatus::Pending, 'Kasbon ini sudah diputuskan.');

        DB::transaction(function () use ($loan, $actor, $note): void {
            $loan->update([
                'status' => EmployeeLoanStatus::Active,
                'decided_by_user_id' => $actor->id,
                'decided_at' => now(),
                'decision_note' => filled($note) ? trim($note) : null,
            ]);

            $this->draftLinesOf($loan->employee_id)->each(fn (PayrollLine $line) => $this->applyToLine($line));
        });

        $this->notifyEmployee($loan, 'Kasbon '.self::rupiah($loan->amount).' disetujui', "Dipotong {$loan->installments}x dari gaji, ".self::rupiah($loan->installment_amount).' per gajian.', 'success');

        return $loan;
    }

    public function reject(EmployeeLoan $loan, User $actor, string $reason): EmployeeLoan
    {
        $this->ensureDirectorFor($loan, $actor);
        $this->ensure($loan->status === EmployeeLoanStatus::Pending, 'Kasbon ini sudah diputuskan.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan alasan penolakan.');

        $loan->update([
            'status' => EmployeeLoanStatus::Rejected,
            'decided_by_user_id' => $actor->id,
            'decided_at' => now(),
            'decision_note' => trim($reason),
        ]);

        $this->notifyEmployee($loan, 'Kasbon '.self::rupiah($loan->amount).' ditolak', $loan->decision_note, 'danger');

        return $loan;
    }

    public function canDecide(EmployeeLoan $loan, User $user): bool
    {
        return $loan->status === EmployeeLoanStatus::Pending && $user->hasRole(User::ROLE_DIRECTOR) && $loan->employee_id !== $user->employee?->id;
    }

    public function canCancel(EmployeeLoan $loan, User $user): bool
    {
        return match ($loan->status) {
            EmployeeLoanStatus::Pending => $loan->employee_id === $user->employee?->id || $loan->requested_by_user_id === $user->id || $user->hasRole(User::ROLE_DIRECTOR),
            EmployeeLoanStatus::Active => $user->hasRole(User::ROLE_DIRECTOR) && $loan->paidAmount() === 0,
            default => false,
        };
    }

    /**
     * Pengaju membatalkan selama belum diputuskan. Direksi membatalkan kasbon berjalan selama belum ada cicilan di slip final.
     */
    public function cancel(EmployeeLoan $loan, User $actor): EmployeeLoan
    {
        $isOwner = $loan->employee_id === $actor->employee?->id || $loan->requested_by_user_id === $actor->id;

        if ($loan->status === EmployeeLoanStatus::Pending) {
            $this->ensure($isOwner || $actor->hasRole(User::ROLE_DIRECTOR), 'Hanya pengaju atau Direksi yang dapat membatalkan kasbon ini.');
        } else {
            $this->ensure($loan->status === EmployeeLoanStatus::Active, 'Kasbon ini sudah selesai.');
            $this->ensure($actor->hasRole(User::ROLE_DIRECTOR), 'Kasbon yang sudah disetujui hanya dapat dibatalkan oleh Direksi.');
            $this->ensure($loan->paidAmount() === 0, 'Sudah ada cicilan yang dipotong di slip final, kasbon tidak bisa dibatalkan.');
        }

        DB::transaction(function () use ($loan): void {
            $lines = PayrollLine::query()->whereIn('id', $loan->payments()->select('payroll_line_id'))->get();
            $loan->payments()->delete();
            $loan->update(['status' => EmployeeLoanStatus::Cancelled]);
            $lines->each(fn (PayrollLine $line) => $this->applyToLine($line));
        });

        return $loan;
    }

    /**
     * Mengisi ulang potongan kasbon di slip draft ini. Dipanggil setiap slip dibuat/disegarkan dan saat kasbon disetujui/dibatalkan.
     */
    public function applyToLine(PayrollLine $line): void
    {
        if (! $line->payrollRun->isDraft()) {
            return;
        }

        $line->loanPayments()->delete();

        $loans = EmployeeLoan::query()
            ->where('employee_id', $line->employee_id)
            ->where('status', EmployeeLoanStatus::Active)
            ->orderBy('decided_at')
            ->get();

        $total = 0;

        foreach ($loans as $loan) {
            $remaining = $loan->amount - (int) $loan->payments()->sum('amount');
            $amount = min($loan->installment_amount, $remaining);

            if ($amount > 0) {
                $loan->payments()->create(['payroll_line_id' => $line->id, 'amount' => $amount]);
                $total += $amount;
            }
        }

        $line->loan_deduction = $total;

        if ($line->isDirty('loan_deduction')) {
            $this->calculator->recalculate($line, $line->payrollRun);
            $line->save();
        }
    }

    /**
     * Setelah slip dikonfirmasi: kasbon yang sisa cicilannya nol ditandai lunas dan karyawannya diberi tahu.
     */
    public function settleFromRun(PayrollRun $run): void
    {
        $this->loansIn($run)->where('status', EmployeeLoanStatus::Active)->get()
            ->filter(fn (EmployeeLoan $loan): bool => $loan->remainingAmount() === 0)
            ->each(function (EmployeeLoan $loan): void {
                $loan->update(['status' => EmployeeLoanStatus::Settled, 'settled_at' => now()]);
                $this->notifyEmployee($loan, 'Kasbon '.$loan->code.' lunas', 'Cicilan terakhir sudah dipotong dari gaji. Terima kasih.', 'success');
            });
    }

    /**
     * Penggajian dibuka kembali: kasbon yang lunas karena slip ini kembali berjalan.
     */
    public function reopenFromRun(PayrollRun $run): void
    {
        $this->loansIn($run)->where('status', EmployeeLoanStatus::Settled)
            ->update(['status' => EmployeeLoanStatus::Active, 'settled_at' => null]);
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * @return Builder<EmployeeLoan>
     */
    private function loansIn(PayrollRun $run): Builder
    {
        return EmployeeLoan::query()->whereHas('payments.payrollLine', fn ($query) => $query->where('payroll_run_id', $run->id));
    }

    /**
     * @return Collection<int, PayrollLine>
     */
    private function draftLinesOf(int $employeeId): Collection
    {
        return PayrollLine::query()
            ->with('payrollRun')
            ->where('employee_id', $employeeId)
            ->whereHas('payrollRun', fn ($query) => $query->where('status', PayrollStatus::Draft))
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
            ->orderBy('payroll_runs.period_start')
            ->select('payroll_lines.*')
            ->limit(1)
            ->get();
    }

    private function ensureDirectorFor(EmployeeLoan $loan, User $actor): void
    {
        $this->ensure($actor->hasRole(User::ROLE_DIRECTOR), 'Kasbon disetujui atau ditolak oleh Direksi.');
        $this->ensure($loan->employee_id !== $actor->employee?->id, 'Anda tidak dapat memutuskan kasbon Anda sendiri. Minta Direksi lain.');
    }

    private function notifyEmployee(EmployeeLoan $loan, string $title, ?string $body, string $status): void
    {
        $user = $loan->employee->user;

        if ($user !== null && $user->is_active) {
            $user->notify(new ActivityNotice($title, $body, $this->url(), 'heroicon-o-banknotes', $status));
        }
    }

    private function url(): string
    {
        return EmployeeLoanResource::getUrl('index');
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }

    private function nextCode(): string
    {
        $prefix = 'KSB/'.now()->format('Ym').'/';
        $last = EmployeeLoan::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
