<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Exceptions\BusinessRuleException;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Absensi petugas security pihak ketiga. Satu baris = satu giliran jaga (masuk sampai pulang), sehingga shift malam
 * yang melewati tengah malam tetap tercatat utuh. Sumbernya: GPS dari HP petugas, scan mesin, atau dicatat HRD.
 */
class SecurityAttendanceService
{
    /**
     * Giliran jaga yang belum absen pulang lebih dari ini dianggap lupa absen pulang.
     */
    public const OPEN_SHIFT_HOURS = 16;

    /**
     * Scan mesin berulang dalam rentang ini setelah absen masuk dianggap scan ganda.
     */
    public const DUPLICATE_SCAN_MINUTES = 30;

    public const MAX_ACCURACY_METERS = 200;

    public function clockByGps(SecurityGuard $guard, string $direction, float $latitude, float $longitude, ?int $accuracyMeters): SecurityAttendance
    {
        $this->ensure($guard->is_active, 'Data petugas tidak aktif. Hubungi HRD.');
        $this->ensure($accuracyMeters === null || $accuracyMeters <= self::MAX_ACCURACY_METERS, 'Sinyal GPS belum akurat (lebih dari '.self::MAX_ACCURACY_METERS.' meter). Tunggu sebentar di tempat terbuka lalu coba lagi.');

        $branch = $guard->branch;

        if ($branch?->latitude !== null && $branch->longitude !== null) {
            $distance = self::distanceMeters($latitude, $longitude, (float) $branch->latitude, (float) $branch->longitude);
            $this->ensure($distance <= $branch->radius_m + min($accuracyMeters ?? 0, 50), sprintf('Anda berada %s meter dari %s. Absen hanya bisa di lokasi jaga.', number_format($distance, 0, ',', '.'), $branch->name));
        }

        $now = CarbonImmutable::now();
        $open = $this->openShift($guard, $now);

        if ($direction === 'in') {
            $this->ensure($open === null, 'Anda masih tercatat jaga sejak '.$open?->check_in_at->translatedFormat('j M H:i').'. Absen pulang dulu.');

            return $this->open($guard, $now, AttendanceSource::Gps, $latitude, $longitude);
        }

        $this->ensure($open !== null, 'Belum ada absen masuk. Absen masuk dulu, atau minta HRD mencatat jam jaga Anda.');
        $open->update(['check_out_at' => $now, 'check_out_source' => AttendanceSource::Gps, 'check_out_latitude' => $latitude, 'check_out_longitude' => $longitude]);

        return $open;
    }

    /**
     * Scan dari mesin absensi: scan pertama membuka giliran jaga, scan berikutnya (setelah jeda) menutupnya.
     */
    public function recordScan(SecurityGuard $guard, CarbonImmutable $scannedAt): void
    {
        $open = $this->openShift($guard, $scannedAt);

        if ($open === null) {
            $alreadyRecorded = $guard->attendances()->where('check_in_at', '<=', $scannedAt)->where('check_out_at', '>=', $scannedAt)->exists();

            if (! $alreadyRecorded) {
                $this->open($guard, $scannedAt, AttendanceSource::Machine);
            }

            return;
        }

        if ($open->check_in_at->diffInMinutes($scannedAt) >= self::DUPLICATE_SCAN_MINUTES) {
            $open->update(['check_out_at' => $scannedAt, 'check_out_source' => AttendanceSource::Machine]);
        }
    }

    /**
     * Dicatat HRD bila petugas lupa absen, HP mati, dan sejenisnya. Bisa melengkapi jam pulang giliran yang masih terbuka.
     *
     * @param  array{check_in_at: string, check_out_at?: string|null, note: string}  $data
     */
    public function recordManually(SecurityGuard $guard, array $data, User $actor, ?SecurityAttendance $existing = null): SecurityAttendance
    {
        $this->ensure($actor->isHrd(), 'Hanya HRD yang dapat mencatat absensi petugas.');
        $this->ensure(mb_strlen(trim($data['note'] ?? '')) >= 3, 'Isi alasan pencatatan manual.');

        $checkIn = CarbonImmutable::parse($data['check_in_at']);
        $checkOut = filled($data['check_out_at'] ?? null) ? CarbonImmutable::parse($data['check_out_at']) : null;
        $this->ensure(! $checkIn->isFuture() && ! $checkOut?->isFuture(), 'Jam jaga tidak boleh di masa depan.');
        $this->ensure($checkOut === null || ($checkOut->isAfter($checkIn) && $checkIn->diffInHours($checkOut) <= 24), 'Jam pulang harus setelah jam masuk dan paling lama 24 jam.');

        $overlaps = $guard->attendances()
            ->when($existing !== null, fn ($query) => $query->whereKeyNot($existing->id))
            ->where('check_in_at', '<', $checkOut ?? $checkIn->addMinute())
            ->where(fn ($query) => $query->whereNull('check_out_at')->where('check_in_at', '>=', $checkIn->subHours(self::OPEN_SHIFT_HOURS))->orWhere('check_out_at', '>', $checkIn))
            ->exists();
        $this->ensure(! $overlaps, 'Jam ini bertabrakan dengan absensi petugas yang sudah ada.');

        return DB::transaction(function () use ($guard, $actor, $existing, $checkIn, $checkOut, $data): SecurityAttendance {
            $attributes = [
                'work_date' => $checkIn->toDateString(),
                'check_in_at' => $checkIn,
                'check_out_at' => $checkOut,
                'check_in_source' => $existing?->check_in_at->equalTo($checkIn) ? $existing->check_in_source : AttendanceSource::Manual,
                'check_out_source' => $checkOut === null ? null : ($existing?->check_out_at?->equalTo($checkOut) ? $existing->check_out_source : AttendanceSource::Manual),
                'late_minutes' => $this->lateMinutes($guard, $checkIn),
                'note' => trim($data['note']),
                'recorded_by_user_id' => $actor->id,
            ];

            if ($existing !== null) {
                $existing->update($attributes);

                return $existing;
            }

            return $guard->attendances()->create($attributes);
        });
    }

    /**
     * Akun login untuk absen GPS lewat browser HP. HRD menyampaikan kata sandi awal langsung ke petugas.
     */
    public function createLogin(SecurityGuard $guard, string $email, string $password, User $actor): User
    {
        $this->ensure($actor->isHrd(), 'Hanya HRD yang dapat membuat akun petugas.');
        $this->ensure($guard->user_id === null, 'Petugas ini sudah punya akun login.');
        $this->ensure(! User::query()->where('email', $email)->exists(), 'Email sudah dipakai akun lain.');

        return DB::transaction(function () use ($guard, $email, $password): User {
            $user = User::query()->create(['name' => $guard->name, 'email' => $email, 'password' => Hash::make($password), 'is_active' => $guard->is_active]);
            $user->assignRole(User::ROLE_SECURITY);
            $guard->update(['user_id' => $user->id]);

            return $user;
        });
    }

    public function openShift(SecurityGuard $guard, CarbonImmutable $at): ?SecurityAttendance
    {
        return $guard->attendances()
            ->whereNull('check_out_at')
            ->where('check_in_at', '<=', $at)
            ->where('check_in_at', '>=', $at->subHours(self::OPEN_SHIFT_HOURS))
            ->latest('check_in_at')
            ->first();
    }

    /**
     * Terlambat dihitung dari jam mulai shift petugas bila absen masuk terjadi di sekitar jam mulai itu.
     */
    public function lateMinutes(SecurityGuard $guard, CarbonImmutable $checkIn): int
    {
        $shift = $guard->shiftOn($checkIn);

        if ($shift === null) {
            return 0;
        }

        $start = $shift->startsAt($checkIn->startOfDay());

        if ($checkIn->lessThanOrEqualTo($start->addMinutes((int) $shift->late_tolerance_minutes)) || $checkIn->isAfter($start->addHours(8))) {
            return 0;
        }

        return (int) $start->diffInMinutes($checkIn);
    }

    public static function distanceMeters(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $earthRadius = 6_371_000;
        $latitudeDelta = deg2rad($toLatitude - $fromLatitude);
        $longitudeDelta = deg2rad($toLongitude - $fromLongitude);
        $a = sin($latitudeDelta / 2) ** 2 + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($longitudeDelta / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function open(SecurityGuard $guard, CarbonImmutable $at, AttendanceSource $source, ?float $latitude = null, ?float $longitude = null): SecurityAttendance
    {
        return $guard->attendances()->create([
            'work_date' => $at->toDateString(),
            'check_in_at' => $at,
            'check_in_source' => $source,
            'check_in_latitude' => $latitude,
            'check_in_longitude' => $longitude,
            'late_minutes' => $this->lateMinutes($guard, $at),
        ]);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
