<?php

namespace App\Services;

use App\Enums\PayrollAdjustmentKind;
use App\Enums\PayrollStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi gaji setelah slip dikonfirmasi: slip lama tidak diubah, selisihnya dimuat di slip periode berikutnya.
 * Gaji susulan menambah pendapatan (ikut dihitung PPh 21 bulan itu), kelebihan bayar menambah potongan.
 */
class PayrollAdjustmentService
{
    public const MAX_AMOUNT = 1_000_000_000;

    public function __construct(private PayrollCalculator $calculator) {}

    public function create(Employee $employee, ?PayrollLine $source, PayrollAdjustmentKind $kind, int $amount, string $reason, User $actor): PayrollAdjustment
    {
        $this->ensure($actor->hasRole(User::ROLE_DIRECTOR), 'Gaji susulan dan koreksi gaji hanya dibuat oleh Direksi.');
        $this->ensure($employee->id !== $actor->employee?->id, 'Anda tidak dapat mengoreksi gaji Anda sendiri. Minta Direksi lain.');
        $this->ensure($amount > 0 && $amount <= self::MAX_AMOUNT, 'Nominal koreksi tidak valid.');
        $this->ensure(mb_strlen(trim($reason)) >= 10, 'Isi alasan minimal 10 karakter, misalnya lembur yang terlewat atau nomor berita acara.');

        if ($source !== null) {
            $source->load('payrollRun');
            $this->ensure($source->employee_id === $employee->id, 'Slip asal bukan milik karyawan ini.');
            $this->ensure(! $source->payrollRun->isDraft(), 'Slip yang masih draft cukup diubah langsung, tidak perlu koreksi.');
            $this->ensure($kind !== PayrollAdjustmentKind::Overpaid || $amount <= $source->net_pay, 'Kelebihan bayar tidak boleh melebihi gaji diterima di slip asal.');
        }

        return DB::transaction(function () use ($employee, $source, $kind, $amount, $reason, $actor): PayrollAdjustment {
            $adjustment = PayrollAdjustment::query()->create([
                'employee_id' => $employee->id,
                'source_payroll_line_id' => $source?->id,
                'kind' => $kind,
                'amount' => $amount,
                'reason' => trim($reason),
                'created_by_user_id' => $actor->id,
            ]);

            $target = PayrollLine::query()
                ->where('employee_id', $employee->id)
                ->whereHas('payrollRun', fn ($query) => $query->where('status', PayrollStatus::Draft)
                    ->when($source !== null, fn ($query) => $query->whereDate('period_start', '>', $source->payrollRun->period_end)))
                ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
                ->orderBy('payroll_runs.period_start')
                ->select('payroll_lines.*')
                ->first();

            if ($target !== null) {
                $this->apply($target);
            }

            return $adjustment->refresh();
        });
    }

    /**
     * Memuat koreksi yang masih menunggu ke slip draft ini, lalu menghitung ulang slipnya. Dipanggil saat slip dibuat/disegarkan.
     */
    public function apply(PayrollLine $line): void
    {
        $run = $line->payrollRun;

        if (! $run->isDraft()) {
            return;
        }

        PayrollAdjustment::query()
            ->where('employee_id', $line->employee_id)
            ->whereNull('payroll_line_id')
            ->whereNull('cancelled_at')
            ->where(fn ($query) => $query->whereNull('source_payroll_line_id')
                ->orWhereHas('sourceLine.payrollRun', fn ($query) => $query->whereDate('period_end', '<', $run->period_start)))
            ->update(['payroll_line_id' => $line->id]);

        $this->sync($line);
    }

    public function cancel(PayrollAdjustment $adjustment, User $actor): void
    {
        $this->ensure($actor->hasRole(User::ROLE_DIRECTOR), 'Hanya Direksi yang dapat membatalkan koreksi gaji.');
        $this->ensure($adjustment->cancelled_at === null && ! $adjustment->isSettled(), 'Koreksi yang sudah dibayarkan di slip final tidak bisa dibatalkan. Buat koreksi kebalikannya.');

        DB::transaction(function () use ($adjustment): void {
            $line = $adjustment->payrollLine;
            $adjustment->update(['cancelled_at' => now(), 'payroll_line_id' => null]);

            if ($line !== null) {
                $this->sync($line);
            }
        });
    }

    private function sync(PayrollLine $line): void
    {
        $adjustments = $line->adjustments()->whereNull('cancelled_at')->get();
        $line->adjustment_addition = (int) $adjustments->where('kind', PayrollAdjustmentKind::Underpaid)->sum('amount');
        $line->adjustment_deduction = (int) $adjustments->where('kind', PayrollAdjustmentKind::Overpaid)->sum('amount');

        if ($line->isDirty(['adjustment_addition', 'adjustment_deduction'])) {
            $this->calculator->recalculate($line, $line->payrollRun);
            $line->save();
        }
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
