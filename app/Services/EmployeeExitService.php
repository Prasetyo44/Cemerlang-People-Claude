<?php

namespace App\Services;

use App\Enums\EmployeeLoanStatus;
use App\Enums\ExitStatus;
use App\Enums\ExitType;
use App\Enums\HrLetterType;
use App\Enums\LoanStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeExits\EmployeeExitResource;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\EmployeeLoan;
use App\Models\HrLetter;
use App\Models\InventoryLoan;
use App\Models\LeaveBalance;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Karyawan keluar: karyawan mengajukan resign (atau HRD mencatat kontrak habis/PHK/pensiun), HRD memeriksa pengembalian
 * barang dan akses, kasbon, dan sisa cuti, lalu menyelesaikan proses. Akun otomatis nonaktif setelah hari kerja terakhir.
 */
class EmployeeExitService
{
    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->isHrd();
    }

    public function submitResignation(User $actor, string $lastWorkingDay, string $reason): EmployeeExit
    {
        $employee = $actor->employee;
        $this->ensure($employee !== null && $employee->is_active, 'Pengajuan resign hanya untuk karyawan aktif.');
        $this->ensure(! $this->hasOpenExit($employee), 'Anda sudah punya pengajuan keluar yang sedang diproses.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan alasan pengunduran diri.');

        $lastDay = CarbonImmutable::parse($lastWorkingDay);
        $notice = (int) Setting::get('offboarding.resign_notice_days');
        $this->ensure(! $lastDay->isBefore(today()->addDays($notice)), "Pengunduran diri diajukan paling lambat {$notice} hari sebelum hari kerja terakhir. Pilih tanggal mulai ".today()->addDays($notice)->translatedFormat('j F Y').'.');

        $exit = DB::transaction(fn (): EmployeeExit => EmployeeExit::query()->create([
            'code' => DocumentNumbering::next('karyawan_keluar', EmployeeExit::query()),
            'employee_id' => $employee->id,
            'type' => ExitType::Resignation,
            'status' => ExitStatus::Submitted,
            'submitted_on' => today(),
            'last_working_day' => $lastDay->toDateString(),
            'reason' => trim($reason),
            'created_by_user_id' => $actor->id,
        ]));

        $this->notify(
            $this->hrdUsers()->push($employee->supervisor?->user)->filter()->unique('id'),
            "Pengajuan resign: {$employee->name}",
            'Hari kerja terakhir '.$lastDay->translatedFormat('j F Y').'.',
            $exit,
            'warning',
        );

        return $exit;
    }

    /**
     * HRD mencatat karyawan keluar (kontrak habis, PHK, pensiun, meninggal, atau resign yang disampaikan langsung).
     *
     * @param  array{employee_id: int|string, type: ExitType|string, last_working_day: string, reason: string}  $data
     */
    public function record(array $data, User $actor): EmployeeExit
    {
        $this->ensure(self::canManage($actor), 'Karyawan keluar dicatat oleh HRD.');
        $employee = Employee::query()->findOrFail($data['employee_id']);
        $this->ensure($employee->is_active, 'Karyawan ini sudah tidak aktif.');
        $this->ensure(! $this->hasOpenExit($employee), "{$employee->name} sudah punya proses keluar yang berjalan.");
        $this->ensure(mb_strlen(trim($data['reason'])) >= 5, 'Tuliskan alasan/keterangan.');

        return DB::transaction(fn (): EmployeeExit => EmployeeExit::query()->create([
            'code' => DocumentNumbering::next('karyawan_keluar', EmployeeExit::query()),
            'employee_id' => $employee->id,
            'type' => $data['type'] instanceof ExitType ? $data['type'] : ExitType::from($data['type']),
            'status' => ExitStatus::Processing,
            'submitted_on' => today(),
            'last_working_day' => CarbonImmutable::parse($data['last_working_day'])->toDateString(),
            'reason' => trim($data['reason']),
            'checklist' => self::defaultChecklist(),
            'decided_by_user_id' => $actor->id,
            'decided_at' => now(),
            'created_by_user_id' => $actor->id,
        ]));
    }

    public function approve(EmployeeExit $exit, User $actor, ?string $note): void
    {
        $this->ensure(self::canManage($actor), 'Pengajuan resign diproses oleh HRD.');
        $this->ensure($exit->status === ExitStatus::Submitted, 'Pengajuan ini sudah diproses.');

        $exit->update([
            'status' => ExitStatus::Processing,
            'checklist' => self::defaultChecklist(),
            'decision_note' => filled($note) ? trim((string) $note) : null,
            'decided_by_user_id' => $actor->id,
            'decided_at' => now(),
        ]);

        $this->notifyEmployee($exit, 'Pengajuan resign Anda diterima HRD', 'Selesaikan pengembalian barang dan serah terima pekerjaan sebelum '.$exit->last_working_day->translatedFormat('j F Y').'.');
    }

    public function reject(EmployeeExit $exit, User $actor, string $reason): void
    {
        $this->ensure(self::canManage($actor), 'Pengajuan resign diproses oleh HRD.');
        $this->ensure($exit->status === ExitStatus::Submitted, 'Pengajuan ini sudah diproses.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan alasan.');

        $exit->update(['status' => ExitStatus::Rejected, 'decision_note' => trim($reason), 'decided_by_user_id' => $actor->id, 'decided_at' => now()]);
        $this->notifyEmployee($exit, 'Pengajuan resign Anda dikembalikan HRD', trim($reason), 'danger');
    }

    public function cancel(EmployeeExit $exit, User $actor): void
    {
        $own = $exit->employee->user_id === $actor->id && $exit->status === ExitStatus::Submitted;
        $this->ensure($own || (self::canManage($actor) && $exit->status->isOpen()), 'Pengajuan ini tidak bisa dibatalkan lagi.');

        $exit->update(['status' => ExitStatus::Cancelled]);
    }

    /**
     * @param  array<int, bool>  $done  Urutan sama dengan daftar pengembalian.
     */
    public function saveChecklist(EmployeeExit $exit, User $actor, array $done, ?string $note): void
    {
        $this->ensure(self::canManage($actor), 'Daftar pengembalian diisi oleh HRD.');
        $this->ensure($exit->status === ExitStatus::Processing, 'Daftar pengembalian hanya untuk proses keluar yang sedang berjalan.');

        $exit->update([
            'checklist' => array_map(fn (array $row, int $index): array => ['item' => $row['item'], 'done' => (bool) ($done[$index] ?? false)], $exit->checklistItems(), array_keys($exit->checklistItems())),
            'hrd_note' => filled($note) ? trim((string) $note) : $exit->hrd_note,
        ]);
    }

    /**
     * Pengecekan otomatis dari data aplikasi: barang pinjaman yang belum kembali, sisa kasbon, dan sisa cuti tahun ini.
     *
     * @return array{inventory: Collection<int, InventoryLoan>, loan_remaining: int, leave_remaining: float}
     */
    public function clearance(EmployeeExit $exit): array
    {
        $employeeId = $exit->employee_id;

        return [
            'inventory' => InventoryLoan::query()->with('item')->where('borrower_employee_id', $employeeId)
                ->whereIn('status', [LoanStatus::OnLoan, LoanStatus::AwaitingReceipt, LoanStatus::Approved])->get(),
            'loan_remaining' => (int) EmployeeLoan::query()->with('payments')->where('employee_id', $employeeId)->where('status', EmployeeLoanStatus::Active)->get()
                ->sum(fn (EmployeeLoan $loan): int => $loan->remainingAmount()),
            'leave_remaining' => (float) (LeaveBalance::query()->where('employee_id', $employeeId)->where('year', $exit->last_working_day->year)->first()?->remainingDays() ?? 0),
        ];
    }

    /**
     * Selesaikan proses: tanggal keluar diisi di data karyawan, akun dinonaktifkan bila hari kerja terakhir sudah lewat
     * (bila belum, otomatis keesokan hari setelah hari terakhir). Direksi diberi tahu untuk menghitung gaji terakhir.
     */
    public function complete(EmployeeExit $exit, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Proses keluar diselesaikan oleh HRD.');
        $this->ensure($exit->status === ExitStatus::Processing, 'Terima dulu pengajuannya sebelum diselesaikan.');

        $clearance = $this->clearance($exit);
        $this->ensure($clearance['inventory']->isEmpty(), 'Masih ada barang inventaris yang dipinjam: '.$clearance['inventory']->map(fn (InventoryLoan $loan): string => $loan->item?->name ?? $loan->code)->implode(', ').'. Terima pengembaliannya dulu di menu Peminjaman Inventaris.');
        $this->ensure($exit->pendingChecklistCount() === 0, 'Masih ada '.$exit->pendingChecklistCount().' hal di daftar pengembalian yang belum dicentang.');

        DB::transaction(function () use ($exit, $actor): void {
            $exit->update(['status' => ExitStatus::Completed, 'completed_at' => now(), 'completed_by_user_id' => $actor->id]);
            $exit->employee->update(['resign_date' => $exit->last_working_day]);

            if (! $exit->last_working_day->isAfter(today())) {
                $this->deactivate($exit->employee);
            }
        });

        $loan = $clearance['loan_remaining'] > 0 ? ' Sisa kasbon Rp'.number_format($clearance['loan_remaining'], 0, ',', '.').' dipotong dari gaji terakhir.' : '';
        $this->notify(
            User::role(User::ROLE_DIRECTOR)->where('is_active', true)->get(),
            "Gaji terakhir {$exit->employee->name}",
            'Hari kerja terakhir '.$exit->last_working_day->translatedFormat('j F Y').". Sisa cuti {$clearance['leave_remaining']} hari untuk uang penggantian hak.{$loan}",
            $exit,
        );
    }

    /**
     * Karyawan yang hari kerja terakhirnya sudah lewat dinonaktifkan (dipanggil tiap malam oleh jadwal otomatis).
     */
    public function deactivateDue(): int
    {
        $exits = EmployeeExit::query()->with('employee.user')->where('status', ExitStatus::Completed)
            ->whereDate('last_working_day', '<', today())
            ->whereHas('employee', fn ($query) => $query->where('is_active', true))
            ->get();

        foreach ($exits as $exit) {
            $this->deactivate($exit->employee);
        }

        return $exits->count();
    }

    /**
     * Paklaring (surat keterangan pengalaman kerja) setelah proses selesai.
     */
    public function issueExperienceLetter(EmployeeExit $exit, User $actor): HrLetter
    {
        $this->ensure($exit->status === ExitStatus::Completed, 'Paklaring dibuat setelah proses keluar selesai.');
        $this->ensure($exit->experience_letter_id === null, 'Paklaring untuk proses ini sudah dibuat.');

        $letter = app(HrLetterService::class)->issue([
            'type' => HrLetterType::ExperienceLetter,
            'employee_id' => $exit->employee_id,
            'issued_on' => today()->toDateString(),
            'subject' => 'Selama bekerja yang bersangkutan menunjukkan dedikasi dan perilaku yang baik, dan berhenti '.match ($exit->type) {
                ExitType::Resignation => 'atas permintaan sendiri.',
                ExitType::ContractEnded => 'karena masa kontrak kerja telah berakhir.',
                ExitType::Retirement => 'karena memasuki usia pensiun.',
                default => 'sesuai ketentuan perusahaan.',
            },
        ], $actor);

        $exit->update(['experience_letter_id' => $letter->id]);

        return $letter;
    }

    /**
     * @return list<array{item: string, done: bool}>
     */
    public static function defaultChecklist(): array
    {
        return array_values(array_map(fn (string $item): array => ['item' => $item, 'done' => false], array_filter(array_map('trim', (array) Setting::get('offboarding.checklist_items')))));
    }

    private function deactivate(Employee $employee): void
    {
        $employee->update(['is_active' => false]);

        if ($employee->user !== null) {
            $employee->user->update(['is_active' => false]);
            $employee->user->tokens()->delete();
        }
    }

    private function hasOpenExit(Employee $employee): bool
    {
        return EmployeeExit::query()->where('employee_id', $employee->id)->whereIn('status', [ExitStatus::Submitted, ExitStatus::Processing])->exists();
    }

    /**
     * @return Collection<int, User>
     */
    private function hrdUsers(): Collection
    {
        return User::role(User::ROLE_HRD)->where('is_active', true)->get();
    }

    private function notifyEmployee(EmployeeExit $exit, string $title, string $body, string $status = 'info'): void
    {
        if ($exit->employee->user !== null) {
            $this->notify(collect([$exit->employee->user]), $title, $body, $exit, $status);
        }
    }

    /**
     * @param  Collection<int, User|null>  $users
     */
    private function notify(Collection $users, string $title, string $body, EmployeeExit $exit, string $status = 'info'): void
    {
        Notification::send($users->filter()->values()->all(), new ActivityNotice($title, $body, EmployeeExitResource::getUrl('view', ['record' => $exit]), 'heroicon-o-arrow-right-start-on-rectangle', $status));
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
