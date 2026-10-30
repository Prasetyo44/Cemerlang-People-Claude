<?php

namespace App\Services;

use App\Enums\PayrollStatus;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\EmployeeRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\PeriodLock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Tutup periode absensi per bulan oleh HRD. Setelah ditutup, absensi dan pengajuan di bulan itu tidak bisa diubah lagi,
 * sehingga angka yang dipakai untuk gaji tidak bergeser. Membuka kembali wajib dengan alasan dan tercatat di riwayat.
 */
class PeriodLockService
{
    public function isClosed(CarbonInterface $date): bool
    {
        return PeriodLock::query()->whereDate('month', $date->copy()->startOfMonth())->where('is_closed', true)->exists();
    }

    /**
     * @throws BusinessRuleException bila salah satu bulan dalam rentang sudah ditutup
     */
    public function ensureOpen(CarbonInterface $start, ?CarbonInterface $end = null): void
    {
        $end ??= $start;

        $closed = PeriodLock::query()
            ->where('is_closed', true)
            ->whereDate('month', '>=', $start->copy()->startOfMonth())
            ->whereDate('month', '<=', $end->copy()->startOfMonth())
            ->orderBy('month')
            ->first();

        if ($closed !== null) {
            throw new BusinessRuleException("Periode {$closed->label()} sudah ditutup HRD. Minta HRD membuka periode bila memang perlu diubah.");
        }
    }

    /**
     * Hal yang masih harus diselesaikan sebelum bulan ini bisa ditutup.
     *
     * @return list<string>
     */
    public function blockers(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $blockers = [];

        if (! $end->isPast()) {
            $blockers[] = 'Bulan ini belum selesai.';
        }

        $pendingRequests = EmployeeRequest::query()
            ->where('status', RequestStatus::Pending)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->count();

        if ($pendingRequests > 0) {
            $blockers[] = "{$pendingRequests} pengajuan cuti/izin/koreksi masih menunggu persetujuan.";
        }

        $pendingOvertime = OvertimeRequest::query()
            ->where('status', RequestStatus::Pending)
            ->whereDate('work_date', '>=', $start)
            ->whereDate('work_date', '<=', $end)
            ->count();

        if ($pendingOvertime > 0) {
            $blockers[] = "{$pendingOvertime} SPL lembur masih menunggu persetujuan.";
        }

        return $blockers;
    }

    public function close(CarbonImmutable $month, string $reason, User $actor): PeriodLock
    {
        $this->ensureHrd($actor);
        $lock = $this->forMonth($month);
        $this->ensure(! $lock->is_closed, "Periode {$lock->label()} sudah ditutup.");

        $blockers = $this->blockers($month);
        $this->ensure($blockers === [], 'Belum bisa ditutup: '.implode(' ', $blockers));

        return $this->change($lock, true, $reason, $actor, 'Periode ditutup');
    }

    public function reopen(CarbonImmutable $month, string $reason, User $actor): PeriodLock
    {
        $this->ensureHrd($actor);
        $lock = $this->forMonth($month);
        $this->ensure($lock->is_closed, "Periode {$lock->label()} belum ditutup.");
        $this->ensure(mb_strlen(trim($reason)) >= 10, 'Isi alasan membuka periode minimal 10 karakter, misalnya nomor berita acara.');

        return $this->change($lock, false, $reason, $actor, 'Periode dibuka kembali');
    }

    /**
     * Penggajian yang sudah dikonfirmasi/dibayar di bulan ini, untuk peringatan saat membuka periode.
     *
     * @return list<string>
     */
    public function confirmedPayrollCodes(CarbonImmutable $month): array
    {
        return PayrollRun::query()
            ->where('status', '!=', PayrollStatus::Draft)
            ->whereDate('period_start', '<=', $month->endOfMonth())
            ->whereDate('period_end', '>=', $month->startOfMonth())
            ->orderBy('period_start')
            ->pluck('code')
            ->all();
    }

    public function forMonth(CarbonImmutable $month): PeriodLock
    {
        $month = $month->startOfMonth();

        return PeriodLock::query()->whereDate('month', $month)->first() ?? PeriodLock::query()->create(['month' => $month]);
    }

    private function change(PeriodLock $lock, bool $closed, string $reason, User $actor, string $action): PeriodLock
    {
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Isi alasan atau catatan.');

        return DB::transaction(function () use ($lock, $closed, $reason, $actor, $action): PeriodLock {
            $lock->update(['is_closed' => $closed, 'changed_by_user_id' => $actor->id, 'changed_at' => now(), 'reason' => trim($reason)]);
            $lock->events()->create([
                'user_id' => $actor->id,
                'actor_name' => $actor->employee?->name ?? $actor->name,
                'action' => $action,
                'note' => trim($reason),
            ]);

            return $lock;
        });
    }

    private function ensureHrd(User $actor): void
    {
        $this->ensure($actor->isHrd(), 'Tutup dan buka periode hanya oleh HRD.');
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
