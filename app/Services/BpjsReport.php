<?php

namespace App\Services;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Laporan iuran BPJS bulanan dari satu penggajian bulanan: rincian per karyawan untuk BPJS Kesehatan dan BPJS Ketenagakerjaan,
 * dipakai untuk mencocokkan tagihan di EDABU (Kesehatan) dan SIPP (Ketenagakerjaan) sebelum dibayar.
 */
class BpjsReport
{
    public function __construct(private XlsxWriter $writer) {}

    /**
     * @return string Path file .xlsx sementara
     */
    public function write(PayrollRun $run): string
    {
        return $this->writer->write($this->sheets($run));
    }

    public function fileName(PayrollRun $run): string
    {
        return 'Laporan-BPJS-'.$run->period_end->format('Y-m').'.xlsx';
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    public function sheets(PayrollRun $run): array
    {
        $lines = $run->lines()->with('employee.biodata')->orderBy('employee_nik')->get();
        $health = $lines->filter(fn (PayrollLine $line): bool => $line->bpjs_health_company + $line->bpjs_health_employee > 0)->values();
        $employment = $lines->filter(fn (PayrollLine $line): bool => $line->bpjs_jht_company + $line->bpjs_jkk_company + $line->bpjs_jkm_company + $line->bpjs_jp_company > 0)->values();
        $totals = $this->totals($lines);

        return [
            'Ringkasan' => $this->summary($run, $health, $employment, $totals),
            'BPJS Kesehatan' => $this->healthSheet($health),
            'BPJS Ketenagakerjaan' => $this->employmentSheet($employment),
            'Perlu Dicek' => $this->problems($lines),
        ];
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return array<string, int>
     */
    public function totals(Collection $lines): array
    {
        $sum = fn (string $column): int => (int) $lines->sum($column);

        return [
            'health_company' => $sum('bpjs_health_company'),
            'health_employee' => $sum('bpjs_health_employee'),
            'jht_company' => $sum('bpjs_jht_company'),
            'jht_employee' => $sum('bpjs_jht_employee'),
            'jkk' => $sum('bpjs_jkk_company'),
            'jkm' => $sum('bpjs_jkm_company'),
            'jp_company' => $sum('bpjs_jp_company'),
            'jp_employee' => $sum('bpjs_jp_employee'),
        ];
    }

    /**
     * @param  Collection<int, PayrollLine>  $health
     * @param  Collection<int, PayrollLine>  $employment
     * @param  array<string, int>  $totals
     * @return list<list<string|int|null>>
     */
    private function summary(PayrollRun $run, Collection $health, Collection $employment, array $totals): array
    {
        $healthTotal = $totals['health_company'] + $totals['health_employee'];
        $employmentTotal = $totals['jht_company'] + $totals['jht_employee'] + $totals['jkk'] + $totals['jkm'] + $totals['jp_company'] + $totals['jp_employee'];
        $nextMonth = $run->period_end->addMonthNoOverflow();

        return [
            ['Laporan iuran BPJS '.Setting::get('company.name')],
            ['Periode gaji', $run->periodLabel(), 'Nomor penggajian', $run->code, 'Status', $run->status->getLabel()],
            [],
            ['Program', 'Peserta', 'Ditanggung perusahaan', 'Dipotong dari gaji', 'Total disetor', 'Batas bayar'],
            ['BPJS Kesehatan', $health->count(), $totals['health_company'], $totals['health_employee'], $healthTotal, '10 '.$nextMonth->translatedFormat('F Y')],
            ['JHT (Jaminan Hari Tua)', $employment->filter(fn (PayrollLine $line): bool => $line->bpjs_jht_company > 0)->count(), $totals['jht_company'], $totals['jht_employee'], $totals['jht_company'] + $totals['jht_employee'], '15 '.$nextMonth->translatedFormat('F Y')],
            ['JKK (Jaminan Kecelakaan Kerja)', $employment->filter(fn (PayrollLine $line): bool => $line->bpjs_jkk_company > 0)->count(), $totals['jkk'], 0, $totals['jkk'], '15 '.$nextMonth->translatedFormat('F Y')],
            ['JKM (Jaminan Kematian)', $employment->filter(fn (PayrollLine $line): bool => $line->bpjs_jkm_company > 0)->count(), $totals['jkm'], 0, $totals['jkm'], '15 '.$nextMonth->translatedFormat('F Y')],
            ['JP (Jaminan Pensiun)', $employment->filter(fn (PayrollLine $line): bool => $line->bpjs_jp_company > 0)->count(), $totals['jp_company'], $totals['jp_employee'], $totals['jp_company'] + $totals['jp_employee'], '15 '.$nextMonth->translatedFormat('F Y')],
            ['TOTAL BPJS Ketenagakerjaan', $employment->count(), $totals['jht_company'] + $totals['jkk'] + $totals['jkm'] + $totals['jp_company'], $totals['jht_employee'] + $totals['jp_employee'], $employmentTotal, ''],
            ['TOTAL SEMUA', null, $totals['health_company'] + $totals['jht_company'] + $totals['jkk'] + $totals['jkm'] + $totals['jp_company'], $totals['health_employee'] + $totals['jht_employee'] + $totals['jp_employee'], $healthTotal + $employmentTotal, ''],
            [],
            ['Cocokkan total dengan tagihan di EDABU (BPJS Kesehatan) dan SIPP Online (BPJS Ketenagakerjaan). Persentase dan batas upah diatur Direksi di Payroll → Aturan BPJS & BCA.'],
            ['Upah = gaji pokok + tunjangan tetap. BPJS Kesehatan dibatasi Rp'.number_format((int) Setting::get('payroll.bpjs_health_wage_cap'), 0, ',', '.')
                .', Jaminan Pensiun dibatasi Rp'.number_format((int) Setting::get('payroll.bpjs_jp_wage_cap'), 0, ',', '.').'.'],
        ];
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<string|int|null>>
     */
    private function healthSheet(Collection $lines): array
    {
        $rows = [['No', 'NIK karyawan', 'Nama', 'NIK KTP', 'No kartu BPJS Kesehatan', 'Departemen', 'Upah', 'Iuran perusahaan', 'Iuran karyawan', 'Total iuran']];

        foreach ($lines as $index => $line) {
            $biodata = $line->employee?->biodata;
            $rows[] = [
                $index + 1, (string) $line->employee_nik, $line->employee_name, (string) ($biodata?->ktp_number ?? ''), (string) ($biodata?->bpjs_health_number ?? ''),
                $line->department_name, $this->wage($line), $line->bpjs_health_company, $line->bpjs_health_employee, $line->bpjs_health_company + $line->bpjs_health_employee,
            ];
        }

        $rows[] = ['', '', 'TOTAL', '', '', '', (int) $lines->sum(fn (PayrollLine $line): int => $this->wage($line)), (int) $lines->sum('bpjs_health_company'), (int) $lines->sum('bpjs_health_employee'),
            (int) $lines->sum(fn (PayrollLine $line): int => $line->bpjs_health_company + $line->bpjs_health_employee)];

        return $rows;
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<string|int|null>>
     */
    private function employmentSheet(Collection $lines): array
    {
        $rows = [[
            'No', 'NIK karyawan', 'Nama', 'NIK KTP', 'No KPJ BPJS Ketenagakerjaan', 'Tanggal lahir', 'Departemen', 'Upah',
            'JHT perusahaan', 'JHT karyawan', 'JKK', 'JKM', 'JP perusahaan', 'JP karyawan', 'Total iuran',
        ]];
        $columns = ['bpjs_jht_company', 'bpjs_jht_employee', 'bpjs_jkk_company', 'bpjs_jkm_company', 'bpjs_jp_company', 'bpjs_jp_employee'];

        foreach ($lines as $index => $line) {
            $employee = $line->employee;
            $amounts = array_map(fn (string $column): int => (int) $line->{$column}, $columns);
            $rows[] = [
                $index + 1, (string) $line->employee_nik, $line->employee_name, (string) ($employee?->biodata?->ktp_number ?? ''), (string) ($employee?->biodata?->bpjs_employment_number ?? ''),
                $employee?->birth_date?->format('d/m/Y') ?? '', $line->department_name, $this->wage($line), ...$amounts, array_sum($amounts),
            ];
        }

        $totals = array_map(fn (string $column): int => (int) $lines->sum($column), $columns);
        $rows[] = ['', '', 'TOTAL', '', '', '', '', (int) $lines->sum(fn (PayrollLine $line): int => $this->wage($line)), ...$totals, array_sum($totals)];

        return $rows;
    }

    /**
     * Peserta yang nomor kartunya belum diisi di Biodata, supaya HRD melengkapinya sebelum lapor.
     *
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<string>>
     */
    private function problems(Collection $lines): array
    {
        $rows = [['NIK karyawan', 'Nama', 'Yang perlu dilengkapi']];

        foreach ($lines as $line) {
            $biodata = $line->employee?->biodata;
            $missing = [];

            if ($line->bpjs_health_company + $line->bpjs_health_employee > 0 && blank($biodata?->bpjs_health_number)) {
                $missing[] = 'No kartu BPJS Kesehatan';
            }

            if ($line->bpjs_jht_company + $line->bpjs_jkk_company + $line->bpjs_jkm_company + $line->bpjs_jp_company > 0 && blank($biodata?->bpjs_employment_number)) {
                $missing[] = 'No KPJ BPJS Ketenagakerjaan';
            }

            if ($missing !== [] && blank($biodata?->ktp_number)) {
                $missing[] = 'NIK KTP';
            }

            if ($missing !== []) {
                $rows[] = [(string) $line->employee_nik, $line->employee_name, implode(', ', $missing).' (isi di Biodata Karyawan)'];
            }
        }

        if (count($rows) === 1) {
            $rows[] = ['', 'Semua data peserta sudah lengkap.', ''];
        }

        return $rows;
    }

    private function wage(PayrollLine $line): int
    {
        return $line->base_pay + $line->fixed_allowance;
    }
}
