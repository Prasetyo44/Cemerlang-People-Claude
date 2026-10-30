<?php

namespace App\Services;

use App\Enums\EmploymentType;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CollectiveLeave;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuti bersama: HRD menetapkan tanggal, lalu setiap karyawan tetap/kontrak yang aktif langsung mendapat cuti yang
 * disetujui dan saldo cutinya terpotong. Tanggal yang sudah tertutup cuti/izin/sakit karyawan itu dilewati supaya
 * tidak terpotong dua kali. Harian lepas tidak punya saldo cuti, jadi tidak ikut.
 */
class CollectiveLeaveService
{
    public const MAX_DATES = 30;

    public function __construct(
        private EmployeeRequestService $requests,
        private WorkCalendar $calendar,
        private AnnouncementService $announcements,
    ) {}

    /**
     * Siapa saja yang ikut, tanggal mana yang dipotong, dan sisa saldonya sesudah dipotong.
     *
     * @param  list<string>  $dates
     * @return Collection<int, array{employee: Employee, dates: list<CarbonImmutable>, available: float, after: float}>
     */
    public function preview(array $dates): Collection
    {
        $dates = $this->normalize($dates);

        if ($dates === []) {
            return collect();
        }

        $year = $dates[0]->year;

        return Employee::query()
            ->with('shift')
            ->where('is_active', true)
            ->whereNot('employment_type', EmploymentType::DailyWorker)
            ->orderBy('name')
            ->get()
            ->map(function (Employee $employee) use ($dates, $year): array {
                $charged = array_values(array_filter($dates, fn (CarbonImmutable $date): bool => $employee->join_date->lessThanOrEqualTo($date)
                    && ($employee->resign_date === null || $employee->resign_date->greaterThan($date))
                    && $this->calendar->isWorkDay($employee, $date)
                    && $this->requests->overlappingAbsence($employee, $date, $date) === null));
                $available = $this->requests->availableLeaveDays($employee, $year);

                return ['employee' => $employee, 'dates' => $charged, 'available' => $available, 'after' => $available - count($charged)];
            })
            ->filter(fn (array $row): bool => $row['dates'] !== [])
            ->values();
    }

    /**
     * @param  list<string>  $dates
     */
    public function create(string $name, array $dates, User $actor, bool $announce = true): CollectiveLeave
    {
        $dates = $this->normalize($dates);
        $this->validateDates($dates);

        $leaveType = LeaveType::query()->where('code', 'CT')->where('is_active', true)->first()
            ?? throw new BusinessRuleException('Jenis cuti "CT - Cuti Tahunan" tidak ditemukan atau tidak aktif.');

        $participants = $this->preview(array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $dates));

        if ($participants->isEmpty()) {
            throw new BusinessRuleException('Tidak ada karyawan yang terkena cuti bersama pada tanggal ini.');
        }

        $short = $participants->filter(fn (array $row): bool => $row['after'] < 0);

        if ($short->isNotEmpty()) {
            $names = $short->take(5)->map(fn (array $row): string => sprintf('%s (sisa %s)', $row['employee']->name, self::days($row['available'])))->implode(', ');
            $more = $short->count() > 5 ? ' dan '.($short->count() - 5).' lainnya' : '';

            throw new BusinessRuleException("Saldo cuti tidak cukup: {$names}{$more}. Tambah saldonya di menu Saldo Cuti dulu.");
        }

        $collectiveLeave = DB::transaction(function () use ($name, $dates, $actor, $leaveType, $participants): CollectiveLeave {
            $collectiveLeave = CollectiveLeave::query()->create([
                'name' => $name,
                'year' => $dates[0]->year,
                'dates' => array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $dates),
                'leave_type_id' => $leaveType->id,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($dates as $date) {
                $collectiveLeave->holidays()->create(['date' => $date, 'name' => "Cuti bersama: {$name}", 'is_collective_leave' => true]);
            }

            foreach ($participants as $row) {
                foreach ($row['dates'] as $date) {
                    $this->requests->recordCollectiveLeave($row['employee'], $collectiveLeave, $date, $actor);
                }
            }

            return $collectiveLeave;
        });

        if ($announce) {
            $this->announcements->create([
                'title' => "Cuti bersama: {$name}",
                'body' => "Cuti bersama pada {$collectiveLeave->datesLabel()}.\nSaldo cuti tahunan Anda sudah otomatis dipotong sesuai hari kerja Anda pada tanggal tersebut.",
                'expires_on' => end($dates)->toDateString(),
            ], $actor, true);
        }

        return $collectiveLeave;
    }

    /**
     * Membatalkan rencana yang belum berjalan: cuti setiap karyawan dibatalkan dan saldonya dikembalikan.
     */
    public function cancel(CollectiveLeave $collectiveLeave, User $actor, string $reason): void
    {
        if (! $collectiveLeave->isCancellable()) {
            throw new BusinessRuleException('Cuti bersama yang sudah dibatalkan atau sudah mulai berjalan tidak bisa dibatalkan.');
        }

        DB::transaction(function () use ($collectiveLeave, $actor, $reason): void {
            $collectiveLeave->requests()->with(['employee', 'leaveType'])->where('status', RequestStatus::Approved)->get()
                ->each(fn ($request) => $this->requests->cancel($request, $actor, "Cuti bersama dibatalkan: {$reason}"));

            $collectiveLeave->holidays()->delete();
            $collectiveLeave->update(['cancelled_at' => now(), 'cancelled_by_user_id' => $actor->id, 'cancel_reason' => $reason]);
        });
    }

    public static function days(float $days): string
    {
        return rtrim(rtrim(number_format($days, 1, ',', ''), '0'), ',').' hari';
    }

    /**
     * @param  list<string|CarbonImmutable>  $dates
     * @return list<CarbonImmutable>
     */
    private function normalize(array $dates): array
    {
        return collect($dates)
            ->filter()
            ->map(fn ($date): CarbonImmutable => CarbonImmutable::parse($date)->startOfDay())
            ->unique(fn (CarbonImmutable $date): string => $date->toDateString())
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<CarbonImmutable>  $dates
     */
    private function validateDates(array $dates): void
    {
        if ($dates === [] || count($dates) > self::MAX_DATES) {
            throw new BusinessRuleException('Pilih 1 sampai '.self::MAX_DATES.' tanggal cuti bersama.');
        }

        if (! $dates[0]->isAfter(today())) {
            throw new BusinessRuleException('Tanggal cuti bersama harus setelah hari ini.');
        }

        if ($dates[0]->year !== end($dates)->year) {
            throw new BusinessRuleException('Satu rencana cuti bersama hanya untuk satu tahun. Buat terpisah untuk tahun berikutnya.');
        }

        $taken = Holiday::query()
            ->where(function ($query) use ($dates): void {
                foreach ($dates as $date) {
                    $query->orWhereDate('date', $date);
                }
            })
            ->orderBy('date')
            ->first();

        if ($taken !== null) {
            throw new BusinessRuleException("Tanggal {$taken->date->translatedFormat('j F Y')} sudah tercatat sebagai hari libur ({$taken->name}).");
        }
    }
}
