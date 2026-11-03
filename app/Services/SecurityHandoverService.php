<?php

namespace App\Services;

use App\Enums\SecurityHandoverStatus;
use App\Enums\SecurityItemCondition;
use App\Exceptions\BusinessRuleException;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityHandoverEntry;
use App\Models\SecurityPostItem;
use App\Models\SecuritySchedule;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal jaga dan buku serah terima tugas security pihak ketiga.
 *
 * Jadwal: HRD menentukan jam kerja (shift khusus security), lalu HRD atau Danru (komandan regu) mengatur siapa jaga
 * di shift mana setiap hari. Danru hanya mengatur petugas di lokasi jaganya sendiri.
 *
 * Buku jaga: petugas membuka buku jaga di awal shift, mencatat kondisi barang inventaris pos dan uraian kegiatan per
 * jam, lalu menyerahkan tugas. Petugas shift berikutnya menerima dengan akunnya sendiri (tanda tangan "Menerima"),
 * dan buku jaga mereka langsung terbuka melanjutkan kondisi barang terakhir. Danru atau HRD menandai "Mengetahui".
 */
class SecurityHandoverService
{
    /**
     * Buku jaga boleh dibuka paling cepat sekian jam sebelum shift mulai.
     */
    public const EARLY_START_HOURS = 2;

    public static function isSquadLeader(?User $user): bool
    {
        $guard = $user?->securityGuard;

        return $user !== null && $user->is_active && $user->isSecurityGuard() && $guard?->is_active === true && $guard->is_squad_leader;
    }

    /**
     * HRD/Tim IT dan Danru boleh mengatur jadwal jaga dan daftar barang pos.
     */
    public static function canManageSchedule(?User $user): bool
    {
        return $user !== null && $user->is_active && ($user->isHrd() || self::isSquadLeader($user));
    }

    /**
     * Petugas aktif yang jadwalnya boleh diatur pengguna ini.
     *
     * @return Builder<SecurityGuard>
     */
    public static function manageableGuards(User $user): Builder
    {
        $query = SecurityGuard::query()->where('is_active', true)->orderBy('name');

        if ($user->isHrd()) {
            return $query;
        }

        if (! self::isSquadLeader($user)) {
            return $query->whereRaw('1 = 0');
        }

        $branchId = $user->securityGuard->branch_id;

        return $branchId === null ? $query : $query->where('branch_id', $branchId);
    }

    /**
     * Petugas security aktif, HRD/GA, dan Direksi boleh melihat buku jaga. Petugas hanya melihat lokasi jaganya.
     *
     * @param  Builder<SecurityHandover>  $query
     * @return Builder<SecurityHandover>
     */
    public static function visibleTo(Builder $query, User $user): Builder
    {
        if ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)) {
            return $query;
        }

        $guard = $user->securityGuard;

        if (! $user->isSecurityGuard() || $guard === null || ! $guard->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return $guard->branch_id === null ? $query : $query->where('branch_id', $guard->branch_id);
    }

    /**
     * @return Collection<int, Shift>
     */
    public function securityShifts(): Collection
    {
        return Shift::query()->where('is_active', true)->where('is_security', true)->orderBy('start_time')->get();
    }

    /**
     * Atur atau hapus (shift null = libur) jadwal satu petugas di satu tanggal.
     */
    public function setSchedule(SecurityGuard $guard, CarbonImmutable $date, ?Shift $shift, User $actor): ?SecuritySchedule
    {
        $this->ensure(self::manageableGuards($actor)->whereKey($guard->id)->exists(), 'Anda tidak bisa mengatur jadwal petugas ini.');
        $this->ensure($shift === null || ($shift->is_active && $shift->is_security), 'Pilih shift security yang aktif.');
        $this->ensure(! $date->isBefore(today()->subDays(7)), 'Jadwal yang sudah lewat lebih dari seminggu tidak bisa diubah.');

        if ($shift === null) {
            $guard->schedules()->whereDate('work_date', $date->toDateString())->delete();

            return null;
        }

        $schedule = $guard->schedules()->whereDate('work_date', $date->toDateString())->first() ?? new SecuritySchedule(['security_guard_id' => $guard->id, 'work_date' => $date->toDateString()]);
        $schedule->fill(['shift_id' => $shift->id, 'set_by_user_id' => $actor->id])->save();

        return $schedule;
    }

    /**
     * Salin jadwal 7 hari dari minggu sebelumnya ke minggu yang dimulai [$weekStart], untuk petugas yang bisa diatur.
     * Jadwal yang sudah ada di minggu tujuan tidak ditimpa.
     *
     * @return int Jumlah jadwal yang disalin
     */
    public function copyPreviousWeek(CarbonImmutable $weekStart, User $actor): int
    {
        $this->ensure(self::canManageSchedule($actor), 'Hanya HRD atau Danru yang mengatur jadwal jaga.');

        $guardIds = self::manageableGuards($actor)->pluck('id');
        $source = SecuritySchedule::query()
            ->whereIn('security_guard_id', $guardIds)
            ->whereDate('work_date', '>=', $weekStart->subWeek()->toDateString())
            ->whereDate('work_date', '<', $weekStart->toDateString())
            ->get();
        $copied = 0;

        DB::transaction(function () use ($source, $actor, &$copied): void {
            foreach ($source as $schedule) {
                $target = $schedule->work_date->addWeek()->toDateString();

                if (SecuritySchedule::query()->where('security_guard_id', $schedule->security_guard_id)->whereDate('work_date', $target)->exists()) {
                    continue;
                }

                SecuritySchedule::query()->create(['security_guard_id' => $schedule->security_guard_id, 'work_date' => $target, 'shift_id' => $schedule->shift_id, 'set_by_user_id' => $actor->id]);
                $copied++;
            }
        });

        return $copied;
    }

    /**
     * Shift yang sedang (atau sebentar lagi) berjalan bagi petugas: dari jadwal hari ini atau shift malam kemarin.
     *
     * @return array{shift: Shift, work_date: CarbonImmutable}|null
     */
    public function currentShiftFor(SecurityGuard $guard, CarbonImmutable $now): ?array
    {
        foreach ([$now->startOfDay(), $now->subDay()->startOfDay()] as $date) {
            $shift = $guard->shiftOn($date);

            if ($shift !== null && $now->betweenIncluded($shift->startsAt($date)->subHours(self::EARLY_START_HOURS), $shift->endsAt($date))) {
                return ['shift' => $shift, 'work_date' => $date];
            }
        }

        $shift = $guard->shiftOn($now) ?? $this->securityShifts()->first();

        return $shift === null ? null : ['shift' => $shift, 'work_date' => $now->startOfDay()];
    }

    /**
     * Petugas di lokasi yang dijadwalkan pada shift dan tanggal yang sama, untuk mengisi otomatis daftar petugas jaga.
     *
     * @return list<int>
     */
    public function scheduledGuardIds(?int $branchId, Shift $shift, CarbonImmutable $workDate): array
    {
        return SecuritySchedule::query()
            ->where('shift_id', $shift->id)
            ->whereDate('work_date', $workDate->toDateString())
            ->whereHas('securityGuard', fn (Builder $query) => $query->where('is_active', true)->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId)))
            ->pluck('security_guard_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Buku jaga yang sedang berjalan atau menunggu diterima di lokasi petugas.
     */
    public function activeFor(?int $branchId): ?SecurityHandover
    {
        return SecurityHandover::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', [SecurityHandoverStatus::Open, SecurityHandoverStatus::HandedOver])
            ->with(['guards', 'entries.recordedBy', 'handedOverBy'])
            ->latest('starts_at')
            ->first();
    }

    /**
     * Kondisi barang untuk buku jaga baru: lanjut dari serah terima terakhir di lokasi itu, atau dari daftar barang pos.
     *
     * @return list<array{name: string, quantity: string, condition: string, note: ?string}>
     */
    public function startingItems(?int $branchId): array
    {
        $last = SecurityHandover::query()->where('branch_id', $branchId)->latest('starts_at')->first();

        if ($last !== null && $last->items !== []) {
            return array_values($last->items);
        }

        return SecurityPostItem::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->map(fn (SecurityPostItem $item): array => ['name' => $item->name, 'quantity' => $item->quantity, 'condition' => SecurityItemCondition::Good->value, 'note' => null])
            ->values()->all();
    }

    /**
     * Petugas membuka buku jaga di awal shift. Dipakai bila belum ada serah terima sebelumnya (misalnya hari pertama).
     *
     * @param  list<int|string>  $guardIds
     */
    public function start(User $actor, Shift $shift, CarbonImmutable $workDate, array $guardIds): SecurityHandover
    {
        $guard = $this->onDutyGuard($actor);
        $this->ensure($this->activeFor($guard->branch_id) === null, 'Masih ada buku jaga yang berjalan atau menunggu diterima di lokasi ini. Terima tugas dari buku jaga itu.');

        return $this->open($guard->branch_id, $shift, $workDate, $guardIds, $guard, $actor, $this->startingItems($guard->branch_id), null);
    }

    public function addEntry(SecurityHandover $handover, User $actor, CarbonImmutable $occurredAt, string $description, ?string $note = null): SecurityHandoverEntry
    {
        $this->ensureCanWrite($handover, $actor);
        $this->ensure(mb_strlen(trim($description)) >= 5, 'Tuliskan uraian kegiatan minimal 5 huruf.');
        $this->ensure(! $occurredAt->isAfter(now()->addMinutes(5)), 'Jam kegiatan tidak boleh di masa depan.');
        $this->ensure($occurredAt->betweenIncluded($handover->starts_at->subHours(self::EARLY_START_HOURS), $handover->ends_at->addHours(4)), 'Jam kegiatan di luar jam shift ini.');

        return $handover->entries()->create([
            'occurred_at' => $occurredAt,
            'description' => trim($description),
            'note' => filled($note) ? trim($note) : null,
            'recorded_by_user_id' => $actor->id,
        ]);
    }

    public function deleteEntry(SecurityHandoverEntry $entry, User $actor): void
    {
        $this->ensureCanWrite($entry->handover, $actor);
        $this->ensure($entry->recorded_by_user_id === $actor->id || $actor->isHrd(), 'Hanya pencatat yang bisa menghapus kegiatan ini.');

        $entry->delete();
    }

    /**
     * @param  array<int, array{name?: string|null, quantity?: string|int|null, condition?: string|null, note?: string|null}>  $items
     */
    public function updateItems(SecurityHandover $handover, array $items, User $actor): SecurityHandover
    {
        $this->ensureCanWrite($handover, $actor);
        $handover->update(['items' => $this->cleanItems($items)]);

        return $handover;
    }

    /**
     * Petugas yang jaga menyerahkan tugas di akhir shift. Setelah ini buku jaga tidak bisa diubah lagi.
     */
    public function handOver(SecurityHandover $handover, User $actor, ?string $summary): SecurityHandover
    {
        $this->ensureCanWrite($handover, $actor);
        $this->ensure($handover->entries()->exists(), 'Isi minimal satu uraian kegiatan sebelum menyerahkan tugas.');
        $this->ensure(mb_strlen(trim((string) $summary)) >= 5, 'Tuliskan situasi saat menyerahkan tugas, misalnya "Situasi area aman kondusif".');

        $handover->update([
            'status' => SecurityHandoverStatus::HandedOver,
            'summary' => trim((string) $summary),
            'handed_over_by_user_id' => $actor->id,
            'handed_over_at' => now(),
        ]);

        return $handover;
    }

    /**
     * Petugas shift berikutnya menerima tugas dengan akunnya sendiri. Buku jaga baru langsung dibuka untuk shift mereka,
     * melanjutkan kondisi barang dari serah terima ini.
     *
     * @param  list<int|string>  $guardIds
     */
    public function receive(SecurityHandover $handover, User $actor, Shift $shift, CarbonImmutable $workDate, array $guardIds, ?string $note): SecurityHandover
    {
        $guard = $this->onDutyGuard($actor);
        $this->ensure($handover->status === SecurityHandoverStatus::HandedOver, 'Buku jaga ini belum diserahkan atau sudah diterima.');
        $this->ensure($guard->branch_id === null || $guard->branch_id === $handover->branch_id, 'Buku jaga ini untuk lokasi jaga lain.');
        $this->ensure(! $handover->guards()->whereKey($guard->id)->exists() || $handover->guards()->count() === 0, 'Tugas harus diterima petugas shift berikutnya, bukan petugas yang menyerahkan.');

        return DB::transaction(function () use ($handover, $actor, $guard, $shift, $workDate, $guardIds, $note): SecurityHandover {
            $handover->update([
                'status' => SecurityHandoverStatus::Received,
                'received_by_user_id' => $actor->id,
                'received_at' => now(),
                'receive_note' => filled($note) ? trim((string) $note) : null,
            ]);

            $from = $handover->guardNames();
            $next = $this->open($handover->branch_id, $shift, $workDate, $guardIds, $guard, $actor, array_values($handover->items), $handover);
            $next->entries()->create([
                'occurred_at' => now(),
                'description' => 'Menerima tugas dan tanggung jawab dari petugas jaga '.mb_strtolower($handover->shift_name).($from !== '' ? " ({$from})" : '').'. '
                    .($handover->summary ?? '').(filled($note) ? ' Catatan: '.trim((string) $note) : ''),
                'recorded_by_user_id' => $actor->id,
            ]);

            return $next;
        });
    }

    /**
     * Danru atau HRD menandai sudah mengetahui serah terima ("Mengetahui" di buku mutasi).
     */
    public function acknowledge(SecurityHandover $handover, User $actor): SecurityHandover
    {
        $this->ensure($actor->isHrd() || self::isSquadLeader($actor), 'Hanya Danru atau HRD yang menandai mengetahui.');
        $this->ensure($handover->status !== SecurityHandoverStatus::Open, 'Buku jaga belum diserahkan.');
        $this->ensure($handover->acknowledged_at === null, 'Sudah ditandai mengetahui.');

        $handover->update(['acknowledged_by_user_id' => $actor->id, 'acknowledged_at' => now()]);

        return $handover;
    }

    /**
     * @param  list<int|string>  $guardIds
     * @param  list<array{name: string, quantity: string, condition: string, note: ?string}>  $items
     */
    private function open(?int $branchId, Shift $shift, CarbonImmutable $workDate, array $guardIds, SecurityGuard $opener, User $actor, array $items, ?SecurityHandover $previous): SecurityHandover
    {
        $this->ensure($shift->is_active && $shift->is_security, 'Pilih shift security yang aktif.');

        $guards = SecurityGuard::query()
            ->whereIn('id', array_unique([...array_map('intval', $guardIds), $opener->id]))
            ->where('is_active', true)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->pluck('id');

        return DB::transaction(function () use ($branchId, $shift, $workDate, $guards, $actor, $items, $previous): SecurityHandover {
            $handover = SecurityHandover::query()->create([
                'code' => $this->nextCode($workDate),
                'branch_id' => $branchId,
                'shift_id' => $shift->id,
                'shift_name' => $shift->name,
                'work_date' => $workDate->toDateString(),
                'starts_at' => $shift->startsAt($workDate),
                'ends_at' => $shift->endsAt($workDate),
                'status' => SecurityHandoverStatus::Open,
                'items' => $this->cleanItems($items),
                'created_by_user_id' => $actor->id,
                'previous_id' => $previous?->id,
            ]);
            $handover->guards()->sync($guards);

            return $handover;
        });
    }

    /**
     * @param  array<int, array{name?: string|null, quantity?: string|int|null, condition?: string|null, note?: string|null}>  $items
     * @return list<array{name: string, quantity: string, condition: string, note: ?string}>
     */
    private function cleanItems(array $items): array
    {
        $clean = [];

        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $condition = SecurityItemCondition::tryFrom((string) ($item['condition'] ?? '')) ?? SecurityItemCondition::Good;
            $note = trim((string) ($item['note'] ?? ''));
            $this->ensure($condition === SecurityItemCondition::Good || $note !== '', "Tuliskan keterangan untuk {$name} yang {$condition->getLabel()}.");

            $clean[] = [
                'name' => mb_substr($name, 0, 120),
                'quantity' => mb_substr(trim((string) ($item['quantity'] ?? '')), 0, 30),
                'condition' => $condition->value,
                'note' => $note === '' ? null : mb_substr($note, 0, 255),
            ];
        }

        $this->ensure(count($clean) <= 40, 'Maksimal 40 barang.');

        return $clean;
    }

    private function onDutyGuard(User $actor): SecurityGuard
    {
        $guard = $actor->securityGuard;
        $this->ensure($actor->is_active && $actor->isSecurityGuard() && $guard !== null && $guard->is_active, 'Buku jaga diisi oleh petugas security dengan akunnya sendiri.');

        return $guard;
    }

    /**
     * Petugas yang tercatat jaga (atau HRD) boleh mengisi buku jaga selama belum diserahkan.
     */
    private function ensureCanWrite(SecurityHandover $handover, User $actor): void
    {
        $this->ensure($handover->isOpen(), 'Buku jaga ini sudah diserahkan dan tidak bisa diubah.');

        if ($actor->isHrd()) {
            return;
        }

        $guard = $actor->securityGuard;
        $this->ensure($actor->isSecurityGuard() && $guard !== null && $guard->is_active && $handover->guards()->whereKey($guard->id)->exists(), 'Hanya petugas yang jaga pada giliran ini yang bisa mengisi buku jaga.');
    }

    private function nextCode(CarbonImmutable $workDate): string
    {
        $prefix = 'SRT/'.$workDate->format('Ymd').'/';
        $last = SecurityHandover::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 2, '0', STR_PAD_LEFT);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
