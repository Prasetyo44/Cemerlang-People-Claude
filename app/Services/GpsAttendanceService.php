<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Absen lewat GPS aplikasi Android.
 * Karyawan lapangan (teknisi, sales) dan karyawan mode "Mesin + GPS" absen masuk dan pulang dari HP. Karyawan kantor yang sudah absen masuk di mesin
 * boleh absen pulang dari HP, misalnya teknisi yang berangkat ke customer dan tidak sempat kembali ke kantor.
 */
class GpsAttendanceService
{
    public function __construct(private AttendanceProcessor $processor) {}

    public function clock(Employee $employee, string $direction, float $latitude, float $longitude, ?int $accuracyMeters, bool $isMockLocation, string $deviceId): Attendance
    {
        if (! $employee->attendance_mode->allowsGpsClockIn() && $direction === AttendanceProcessor::GPS_IN) {
            throw new BusinessRuleException('Absen masuk Anda lewat mesin di kantor. Dari HP hanya bisa absen pulang saat bertugas di luar kantor.');
        }

        if ($isMockLocation) {
            throw new BusinessRuleException('Terdeteksi aplikasi lokasi palsu (fake GPS). Matikan aplikasi tersebut lalu coba lagi.');
        }

        $maxAccuracy = self::maxAccuracyMeters();

        if ($accuracyMeters !== null && $accuracyMeters > $maxAccuracy) {
            throw new BusinessRuleException('Sinyal GPS belum akurat (lebih dari '.$maxAccuracy.' meter). Tunggu sebentar di tempat terbuka lalu coba lagi.');
        }

        $now = CarbonImmutable::now();
        $workDate = $this->processor->workDateFor($employee, $now);
        $attendance = Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $workDate)->first();

        if ($direction === AttendanceProcessor::GPS_IN && $attendance?->check_in_at !== null) {
            throw new BusinessRuleException('Anda sudah absen masuk hari ini pukul '.$attendance->check_in_at->format('H:i').'.');
        }

        if ($direction === AttendanceProcessor::GPS_OUT && $attendance?->check_in_at === null) {
            throw new BusinessRuleException($employee->attendance_mode->allowsGpsClockIn()
                ? 'Belum ada absen masuk hari ini. Absen masuk dulu, atau ajukan koreksi absensi.'
                : 'Belum ada absen masuk dari mesin hari ini. Bila lupa absen di mesin, ajukan koreksi absensi.');
        }

        if ($attendance?->employee_request_id !== null || $attendance?->is_locked) {
            throw new BusinessRuleException('Absensi tanggal ini sudah ditetapkan HRD atau lewat pengajuan.');
        }

        AttendanceLog::create([
            'employee_id' => $employee->id,
            'source' => AttendanceSource::Gps,
            'scanned_at' => $now,
            'punch_code' => $direction,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy_m' => $accuracyMeters,
            'device_id' => $deviceId,
        ]);

        return $this->processor->process($employee, $workDate);
    }

    /**
     * Batas akurasi GPS absen lapangan, diatur HRD di menu Pengaturan Umum.
     */
    public static function maxAccuracyMeters(): int
    {
        return (int) Setting::get('attendance.gps_max_accuracy_m');
    }
}
