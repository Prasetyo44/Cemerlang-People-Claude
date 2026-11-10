<?php

namespace App\Services;

use App\Enums\PayFrequency;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * File Excel dari satu periode gaji, siap dibaca aplikasi converter KlikBCA Bisnis:
 * - "Multi Payroll": untuk File Converter Multi Transaksi, Transaction Type "Multi Payroll".
 * - "MFTS Auto Transfer": untuk MFTS .Net, Trx Type "Auto Transfer".
 * - "Petunjuk": isian di layar converter dan total untuk dicocokkan.
 * - "Perlu Dicek": slip yang tidak ikut transfer (rekening kosong/salah).
 * - "Rekap": rincian lengkap semua komponen.
 *
 * Sheet transfer hanya berisi judul kolom + baris transaksi (tanpa baris total) agar tidak ikut terbaca sebagai transaksi.
 * Nama judul kolom sama persis dengan nama di layar converter, sehingga pemetaan kolom tinggal dicocokkan.
 */
class PayrollExport
{
    public const MULTI_PAYROLL_HEADERS = [
        'Transaction ID', 'Transfer Type', 'Beneficiary ID', 'Credited Account', 'Receiver Name', 'Amount',
        'Employee ID', 'Remark', 'Email', 'SWIFT', 'Cust Type', 'Cust Residence',
    ];

    public const MFTS_HEADERS = ['Trx Ref', 'Date (dd/MM/yyyy)', 'From Acc #', 'To Acc', 'Amount', 'Remarks 1', 'Remarks 2', 'Transfer Type', 'Name'];

    /**
     * Nomor rekening BCA selalu 10 angka.
     */
    private const BCA_ACCOUNT_PATTERN = '/^\d{10}$/';

    public function __construct(private XlsxWriter $writer) {}

    /**
     * @return string Path file .xlsx sementara
     */
    public function write(PayrollRun $run): string
    {
        $lines = $run->lines()->orderBy('employee_nik')->get();
        $transferable = $lines->filter(fn (PayrollLine $line): bool => $this->problemWith($line) === null)->values();
        $remark = $this->remark($run);
        $transferType = (string) Setting::get('payroll.bca_transfer_type');
        $debitAccount = (string) Setting::get('payroll.bca_debit_account');
        $payDate = $run->pay_date->format('d/m/Y');

        $multiPayroll = [self::MULTI_PAYROLL_HEADERS];
        $mfts = [self::MFTS_HEADERS];

        foreach ($transferable as $index => $line) {
            $number = $index + 1;
            $receiver = $this->receiverName($line);

            $multiPayroll[] = [
                (string) $number, $transferType, '', $this->accountNumber($line), $receiver, (int) $line->net_pay,
                (string) $line->employee_nik, $remark, '', '', '', '',
            ];
            $mfts[] = [
                $this->transactionReference($run, $number), $payDate, $debitAccount, $this->accountNumber($line), (int) $line->net_pay,
                $remark, (string) $line->employee_nik, $transferType, $receiver,
            ];
        }

        return $this->writer->write([
            'Multi Payroll' => $multiPayroll,
            'MFTS Auto Transfer' => $mfts,
            'Petunjuk' => $this->instructions($run, $transferable),
            'Perlu Dicek' => $this->problems($lines),
            'Rekap' => $this->summary($lines),
        ]);
    }

    public function fileName(PayrollRun $run): string
    {
        return ($run->isDraft() ? 'DRAF-' : '').'gaji-'.str_replace('/', '-', $run->code).'.xlsx';
    }

    /**
     * Alasan slip tidak bisa ikut transfer, atau null bila bisa.
     */
    public function problemWith(PayrollLine $line): ?string
    {
        if ($line->net_pay <= 0) {
            return 'Gaji bersih nol atau minus';
        }

        if (blank($line->bank_account_number)) {
            return 'Rekening BCA belum diisi';
        }

        if (preg_match(self::BCA_ACCOUNT_PATTERN, $this->accountNumber($line)) !== 1) {
            return 'Nomor rekening bukan 10 angka';
        }

        return null;
    }

    private function accountNumber(PayrollLine $line): string
    {
        return preg_replace('/[\s.\-]/', '', (string) $line->bank_account_number) ?? '';
    }

    private function receiverName(PayrollLine $line): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $line->bank_account_name ?: $line->employee_name) ?? ''));
    }

    /**
     * Keterangan transfer dibuat pendek (maks. 18 karakter) supaya muat di kolom berita KlikBCA.
     */
    private function remark(PayrollRun $run): string
    {
        $period = $run->frequency === PayFrequency::Weekly ? $run->period_end->format('d/m/y') : $run->period_start->translatedFormat('M Y');

        return mb_substr('Gaji '.$period, 0, 18);
    }

    private function transactionReference(PayrollRun $run, int $number): string
    {
        return preg_replace('/\W/', '', $run->code).str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, PayrollLine>  $transferable
     * @return list<list<string|int|null>>
     */
    private function instructions(PayrollRun $run, Collection $transferable): array
    {
        $setting = fn (string $key): string => filled(Setting::get("payroll.{$key}")) ? (string) Setting::get("payroll.{$key}") : '(isi di menu Aturan Payroll)';

        return [
            ...($run->isDraft() ? [['DRAF: gaji belum dikonfirmasi Direksi. Jangan diproses di KlikBCA Bisnis.'], []] : []),
            ['Penggajian', $run->code.' · '.$run->periodLabel()],
            ['Jumlah transfer', $transferable->count()],
            ['Total transfer (Rp)', (int) $transferable->sum('net_pay')],
            ['Tanggal bayar (Effective Date)', $run->pay_date->format('d/m/Y')],
            [],
            ['A. File Converter Multi Transaksi'],
            ['1', 'Transaction Type: Multi Payroll. Input File: file ini. Sheet Name: Multi Payroll.'],
            ['2', 'Centang "Has Column Headers", lalu pilih kolom yang namanya sama di setiap isian Columns Mapping.'],
            ['3', 'Transaction Info. Debited Account: '.$setting('bca_debit_account').'. Corporate ID: '.$setting('bca_corporate_id').'. Company Code: '.$setting('bca_company_code').'. Effective Date: '.$run->pay_date->format('d/m/Y').'.'],
            ['4', 'Klik Export, lalu jalankan aplikasi Checksum pada file hasil export dengan Type yang sesuai.'],
            [],
            ['B. MFTS .Net (bila memakai Auto Transfer)'],
            ['1', 'Trx Type: Auto Transfer. Source: file ini. Sheet Name: MFTS Auto Transfer.'],
            ['2', 'Centang "Has Column Headers". Trx Ref, Date, From Acc #, To Acc, Amount, Remarks 1, Remarks 2, Transfer Type, dan Name (bagian Beneficiary) pilih kolom bernama sama.'],
            ['3', 'Trx Info. Corporate ID: '.$setting('bca_corporate_id').'. Effective Date: '.$run->pay_date->format('d/m/Y').'. Filter By Beneficiary Bank: BCA.'],
            [],
            ['Cocokkan jumlah transfer dan total di atas dengan ringkasan di KlikBCA Bisnis sebelum menyetujui transaksi.'],
        ];
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<string|int|null>>
     */
    private function problems(Collection $lines): array
    {
        $rows = [['NIK', 'Nama Karyawan', 'Departemen', 'Rekening', 'Gaji bersih', 'Masalah']];

        foreach ($lines as $line) {
            $problem = $this->problemWith($line);

            if ($problem !== null && $line->net_pay !== 0) {
                $rows[] = [$line->employee_nik, $line->employee_name, $line->department_name, (string) $line->bank_account_number, (int) $line->net_pay, $problem];
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<string|int|float|null>>
     */
    private function summary(Collection $lines): array
    {
        $summary = [[
            'NIK', 'Nama', 'Departemen', 'Jabatan', 'Hari', 'Gaji pokok/upah', 'Tunjangan tetap', 'Tunjangan lain', 'Jam lembur', 'Uang lembur',
            'Uang makan', 'THR', 'Gaji susulan', 'Total pendapatan', 'BPJS Kes (karyawan)', 'JHT (karyawan)', 'JP (karyawan)', 'PPh 21', 'Potongan', 'Koperasi', 'Kelebihan bayar', 'Kasbon',
            'Gaji bersih', 'BPJS Kes (perusahaan)', 'JHT (perusahaan)', 'JP (perusahaan)', 'JKK', 'JKM', 'Bruto pajak', 'PTKP', 'Catatan',
        ]];

        foreach ($lines as $line) {
            $summary[] = [
                $line->employee_nik, $line->employee_name, $line->department_name, $line->position_name, $line->days_worked, $line->base_pay,
                $line->fixed_allowance, $line->extra_allowance, $line->overtime_hours, $line->overtime_pay, $line->meal_allowance, $line->holiday_bonus, $line->adjustment_addition, $line->gross_pay,
                $line->bpjs_health_employee, $line->bpjs_jht_employee, $line->bpjs_jp_employee, $line->pph21, $line->deduction,
                $line->cooperative_deduction, $line->adjustment_deduction, $line->loan_deduction, $line->net_pay, $line->bpjs_health_company, $line->bpjs_jht_company, $line->bpjs_jp_company,
                $line->bpjs_jkk_company, $line->bpjs_jkm_company, $line->taxable_gross, $line->ptkp_status->value, $line->calculation_note,
            ];
        }

        return $summary;
    }
}
