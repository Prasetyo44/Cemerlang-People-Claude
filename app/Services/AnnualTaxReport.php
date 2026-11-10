<?php

namespace App\Services;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PtkpStatus;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollLine;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Bahan bukti potong PPh 21 tahunan (formulir 1721-A1) untuk pegawai tetap bulanan,
 * dijumlahkan dari slip gaji bulanan yang sudah dikonfirmasi Direksi dalam satu tahun pajak.
 *
 * Nomor baris mengikuti formulir 1721-A1. Angka ini bahan isian e-Bupot/Coretax; tetap dicek oleh petugas pajak.
 */
class AnnualTaxReport
{
    public function __construct(private Pph21Calculator $tax, private XlsxWriter $writer) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function forYear(int $year): Collection
    {
        $lines = PayrollLine::query()
            ->with(['payrollRun', 'employee.payrollProfile'])
            ->whereHas('payrollRun', fn ($query) => $query
                ->where('frequency', PayFrequency::Monthly)
                ->whereIn('status', [PayrollStatus::Final, PayrollStatus::Paid])
                ->whereYear('period_end', $year))
            ->get()
            ->sortBy(fn (PayrollLine $line): string => $line->payrollRun->period_end->toDateString());

        return $lines->groupBy('employee_id')
            ->map(fn (Collection $employeeLines): array => $this->row($employeeLines->values()))
            ->sortBy('nik')
            ->values();
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return array<string, mixed>
     */
    private function row(Collection $lines): array
    {
        /** @var PayrollLine $last */
        $last = $lines->last();
        $status = $last->ptkp_status instanceof PtkpStatus ? $last->ptkp_status : PtkpStatus::from((string) $last->ptkp_status);
        $months = $lines->map(fn (PayrollLine $line): int => $line->payrollRun->period_end->month)->unique();
        $sum = fn (string ...$columns): int => (int) $lines->sum(fn (PayrollLine $line): int => array_sum(array_map(fn (string $column): int => (int) $line->{$column}, $columns)));

        $salary = $sum('base_pay');
        $allowances = $sum('fixed_allowance', 'extra_allowance', 'overtime_pay', 'meal_allowance', 'adjustment_addition');
        $insurance = $sum('bpjs_health_company', 'bpjs_jkk_company', 'bpjs_jkm_company');
        $bonus = $sum('holiday_bonus');
        $pension = $sum('bpjs_jht_employee', 'bpjs_jp_employee');
        $gross = $salary + $allowances + $insurance + $bonus;
        $employee = $last->employee;
        $joinedThisYear = $employee?->join_date !== null && $employee->join_date->year === $last->payrollRun->period_end->year;
        $workedMonths = $months->max() - ($joinedThisYear ? $employee->join_date->month : 1) + 1;
        $breakdown = $this->tax->annualBreakdown($status, $gross, $pension, $workedMonths);
        $withheld = $sum('pph21');
        /** @var EmployeePayrollProfile|null $profile */
        $profile = $employee?->payrollProfile;

        return [
            'employee_id' => $last->employee_id,
            'nik' => $last->employee_nik,
            'name' => $last->employee_name,
            'position' => $last->position_name,
            'npwp' => $profile?->npwp,
            'ptkp_status' => $status->value,
            'month_from' => $months->min(),
            'month_to' => $months->max(),
            'months' => $months->count(),
            'resigned' => $employee?->resign_date !== null && $employee->resign_date->year === $last->payrollRun->period_end->year,
            'line_1_salary' => $salary,
            'line_3_allowances' => $allowances,
            'line_5_insurance' => $insurance,
            'line_7_bonus' => $bonus,
            'line_8_gross' => $gross,
            'line_9_position_cost' => $breakdown['position_cost'],
            'line_10_pension' => $pension,
            'line_11_deductions' => $breakdown['position_cost'] + $pension,
            'line_12_net' => $breakdown['net'],
            'line_15_ptkp' => $breakdown['ptkp'],
            'line_16_taxable' => $breakdown['taxable_income'],
            'line_17_tax' => $breakdown['tax'],
            'line_20_withheld' => $withheld,
            'difference' => $withheld - $breakdown['tax'],
        ];
    }

    /**
     * Rekap semua karyawan dalam satu file Excel untuk diserahkan ke petugas pajak/akuntan.
     *
     * @return string Path file .xlsx sementara
     */
    public function excel(int $year): string
    {
        $rows = $this->forYear($year);
        $header = [
            'NIK karyawan', 'Nama', 'NPWP/NIK KTP', 'Jabatan', 'Status PTKP', 'Masa awal', 'Masa akhir',
            '1. Gaji', '3. Tunjangan & lembur', '5. Premi asuransi (BPJS dibayar perusahaan)', '7. Bonus & THR', '8. Penghasilan bruto',
            '9. Biaya jabatan', '10. Iuran JHT + JP', '11. Jumlah pengurangan', '12. Penghasilan neto', '15. PTKP',
            '16. PKP setahun', '17. PPh 21 terutang', '20. PPh 21 sudah dipotong', 'Selisih (+ lebih potong / - kurang potong)', 'Catatan',
        ];

        $sheet = [$header];

        foreach ($rows as $row) {
            $sheet[] = [
                (string) $row['nik'], $row['name'], (string) ($row['npwp'] ?? ''), $row['position'], $row['ptkp_status'],
                str_pad((string) $row['month_from'], 2, '0', STR_PAD_LEFT), str_pad((string) $row['month_to'], 2, '0', STR_PAD_LEFT),
                $row['line_1_salary'], $row['line_3_allowances'], $row['line_5_insurance'], $row['line_7_bonus'], $row['line_8_gross'],
                $row['line_9_position_cost'], $row['line_10_pension'], $row['line_11_deductions'], $row['line_12_net'], $row['line_15_ptkp'],
                $row['line_16_taxable'], $row['line_17_tax'], $row['line_20_withheld'], $row['difference'], $this->note($row),
            ];
        }

        return $this->writer->write([
            "1721-A1 {$year}" => $sheet,
            'Petunjuk' => [
                ['Bahan bukti potong PPh 21 tahunan (1721-A1) '.Setting::get('company.name')." tahun {$year}"],
                ['Sumber: slip gaji bulanan yang sudah dikonfirmasi Direksi. Slip draft dan pegawai harian (mingguan) tidak ikut.'],
                ['Nomor kolom mengikuti nomor baris formulir 1721-A1. Baris 2, 4, 6, 7, 13, 18 bernilai 0 karena tidak dipakai di aplikasi ini.'],
                ['Selisih bukan 0 berarti potongan PPh 21 setahun belum pas, misalnya karyawan keluar sebelum Desember atau gaji Desember belum dikonfirmasi.'],
                ['Isi ke e-Bupot / Coretax oleh petugas pajak, lalu cocokkan dengan SPT Masa PPh 21 Desember.'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function note(array $row): string
    {
        $notes = [];

        if (blank($row['npwp'])) {
            $notes[] = 'NPWP/NIK KTP belum diisi';
        }

        if ($row['month_to'] < 12 && ! $row['resigned']) {
            $notes[] = 'Tahun belum lengkap (gaji Desember belum dikonfirmasi)';
        } elseif ($row['difference'] > 0) {
            $notes[] = 'Lebih potong, perlu dikembalikan ke karyawan';
        } elseif ($row['difference'] < 0) {
            $notes[] = 'Kurang potong'.($row['resigned'] ? ' (karyawan keluar sebelum akhir tahun)' : ', cek slip Desember');
        }

        return implode('; ', $notes);
    }
}
