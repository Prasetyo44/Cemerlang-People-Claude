<?php

namespace App\Services;

use App\Models\PayrollLine;
use App\Models\PayrollRun;

/**
 * File Excel dari satu periode gaji:
 * - "Transfer BCA": satu baris per rekening, untuk disalin ke template converter KlikBCA Bisnis.
 * - "Tanpa Rekening": slip yang harus dibayar di luar transfer.
 * - "Rekap": rincian lengkap semua komponen.
 */
class PayrollExport
{
    public function __construct(private XlsxWriter $writer) {}

    /**
     * @return string Path file .xlsx sementara
     */
    public function write(PayrollRun $run): string
    {
        $lines = $run->lines()->get();
        $transferable = $lines->filter(fn (PayrollLine $line): bool => filled($line->bank_account_number) && $line->net_pay > 0)->values();
        $remark = mb_substr('Gaji '.$run->periodLabel(), 0, 36);

        $transfer = [['No', 'Nomor Rekening', 'Nama Pemilik Rekening', 'Nominal', 'NIK', 'Nama Karyawan', 'Departemen', 'Keterangan']];

        foreach ($transferable as $index => $line) {
            $transfer[] = [
                $index + 1, (string) $line->bank_account_number, $line->bank_account_name ?: $line->employee_name, $line->net_pay,
                $line->employee_nik, $line->employee_name, $line->department_name, $remark,
            ];
        }

        $transfer[] = [];
        $transfer[] = ['', 'Total transfer', '', $transferable->sum('net_pay'), 'Jumlah rekening', $transferable->count()];

        $withoutAccount = [['NIK', 'Nama Karyawan', 'Departemen', 'Gaji bersih']];

        foreach ($lines->filter(fn (PayrollLine $line): bool => blank($line->bank_account_number) && $line->net_pay > 0) as $line) {
            $withoutAccount[] = [$line->employee_nik, $line->employee_name, $line->department_name, $line->net_pay];
        }

        $summary = [[
            'NIK', 'Nama', 'Departemen', 'Jabatan', 'Hari', 'Gaji pokok/upah', 'Tunjangan tetap', 'Tunjangan lain', 'Jam lembur', 'Uang lembur',
            'Uang makan', 'Total pendapatan', 'BPJS Kes (karyawan)', 'JHT (karyawan)', 'JP (karyawan)', 'PPh 21', 'Potongan', 'Koperasi',
            'Gaji bersih', 'BPJS Kes (perusahaan)', 'JHT (perusahaan)', 'JP (perusahaan)', 'JKK', 'JKM', 'Bruto pajak', 'PTKP', 'Catatan',
        ]];

        foreach ($lines as $line) {
            $summary[] = [
                $line->employee_nik, $line->employee_name, $line->department_name, $line->position_name, $line->days_worked, $line->base_pay,
                $line->fixed_allowance, $line->extra_allowance, $line->overtime_hours, $line->overtime_pay, $line->meal_allowance, $line->gross_pay,
                $line->bpjs_health_employee, $line->bpjs_jht_employee, $line->bpjs_jp_employee, $line->pph21, $line->deduction,
                $line->cooperative_deduction, $line->net_pay, $line->bpjs_health_company, $line->bpjs_jht_company, $line->bpjs_jp_company,
                $line->bpjs_jkk_company, $line->bpjs_jkm_company, $line->taxable_gross, $line->ptkp_status->value, $line->calculation_note,
            ];
        }

        return $this->writer->write(['Transfer BCA' => $transfer, 'Tanpa Rekening' => $withoutAccount, 'Rekap' => $summary]);
    }

    public function fileName(PayrollRun $run): string
    {
        return 'gaji-'.str_replace('/', '-', $run->code).'.xlsx';
    }
}
