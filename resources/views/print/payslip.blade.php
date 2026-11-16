@php
    $rupiah = fn (int $amount): string => 'Rp'.number_format($amount, 0, ',', '.');
    $run = $line->payrollRun;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip gaji {{ $line->employee_name }} · {{ $run->periodLabel() }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 24px; max-width: 760px; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .draft { color: #b45309; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #999; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; }
        .right { text-align: right; }
        .meta td { border: none; padding: 2px 6px 2px 0; }
        .columns { display: flex; gap: 12px; }
        .columns > table { flex: 1; }
        .net { font-size: 15px; font-weight: bold; }
        .footer { margin-top: 16px; color: #555; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Cetak / simpan PDF</button>
    <h1>Slip Gaji · {{ $run->periodLabel() }}</h1>
    @if ($run->isDraft())
        <p class="draft">DRAFT, belum dikonfirmasi Direksi.</p>
    @endif
    <table class="meta">
        <tr><td>Nama</td><td>: {{ $line->employee_name }} ({{ $line->employee_nik }})</td></tr>
        <tr><td>Departemen / jabatan</td><td>: {{ $line->department_name }} · {{ $line->position_name }}</td></tr>
        <tr><td>Nomor penggajian</td><td>: {{ $run->code }} · dibayar {{ $run->pay_date->translatedFormat('d F Y') }}</td></tr>
        <tr><td>Status PTKP</td><td>: {{ $line->ptkp_status->value }}</td></tr>
    </table>

    <div class="columns">
        <table>
            <thead><tr><th colspan="2">Pendapatan</th></tr></thead>
            <tbody>
                <tr><td>{{ $run->frequency === \App\Enums\PayFrequency::Weekly ? "Upah ({$line->days_worked} hari)" : 'Gaji pokok' }}</td><td class="right">{{ $rupiah($line->base_pay) }}</td></tr>
                @if ($line->fixed_allowance)<tr><td>Tunjangan tetap</td><td class="right">{{ $rupiah($line->fixed_allowance) }}</td></tr>@endif
                @if ($line->extra_allowance)<tr><td>Tunjangan lain{{ $line->extra_allowance_note ? ' ('.$line->extra_allowance_note.')' : '' }}</td><td class="right">{{ $rupiah($line->extra_allowance) }}</td></tr>@endif
                @if ($line->overtime_pay)<tr><td>Lembur ({{ rtrim(rtrim(number_format($line->overtime_hours, 2, ',', '.'), '0'), ',') }} jam)</td><td class="right">{{ $rupiah($line->overtime_pay) }}</td></tr>@endif
                @if ($line->meal_allowance)<tr><td>Uang makan lembur</td><td class="right">{{ $rupiah($line->meal_allowance) }}</td></tr>@endif
                @if ($line->holiday_bonus)<tr><td>THR{{ $run->holiday_name ? ' '.$run->holiday_name : '' }}</td><td class="right">{{ $rupiah($line->holiday_bonus) }}</td></tr>@endif
                @if ($line->adjustment_addition)<tr><td>Gaji susulan periode lalu</td><td class="right">{{ $rupiah($line->adjustment_addition) }}</td></tr>@endif
                <tr><th>Total pendapatan</th><th class="right">{{ $rupiah($line->gross_pay) }}</th></tr>
            </tbody>
        </table>
        <table>
            <thead><tr><th colspan="2">Potongan</th></tr></thead>
            <tbody>
                @if ($line->bpjs_health_employee)<tr><td>BPJS Kesehatan</td><td class="right">{{ $rupiah($line->bpjs_health_employee) }}</td></tr>@endif
                @if ($line->bpjs_jht_employee)<tr><td>BPJS JHT</td><td class="right">{{ $rupiah($line->bpjs_jht_employee) }}</td></tr>@endif
                @if ($line->bpjs_jp_employee)<tr><td>BPJS Jaminan Pensiun</td><td class="right">{{ $rupiah($line->bpjs_jp_employee) }}</td></tr>@endif
                @if ($line->pph21)<tr><td>PPh 21</td><td class="right">{{ $rupiah($line->pph21) }}</td></tr>@endif
                @if ($line->deduction)<tr><td>Potongan{{ $line->deduction_note ? ' ('.$line->deduction_note.')' : '' }}</td><td class="right">{{ $rupiah($line->deduction) }}</td></tr>@endif
                @if ($line->cooperative_deduction)<tr><td>Koperasi</td><td class="right">{{ $rupiah($line->cooperative_deduction) }}</td></tr>@endif
                @if ($line->adjustment_deduction)<tr><td>Kelebihan bayar periode lalu</td><td class="right">{{ $rupiah($line->adjustment_deduction) }}</td></tr>@endif
                @if ($line->loan_deduction)<tr><td>Cicilan kasbon</td><td class="right">{{ $rupiah($line->loan_deduction) }}</td></tr>@endif
                <tr><th>Total potongan</th><th class="right">{{ $rupiah($line->totalDeductions()) }}</th></tr>
            </tbody>
        </table>
    </div>

    <table>
        <tr><td class="net">Gaji diterima</td><td class="right net">{{ $rupiah($line->net_pay) }}</td></tr>
        <tr><td>Ditransfer ke</td><td class="right">{{ $line->bank_account_number ? 'BCA '.$line->bank_account_number.' a.n. '.($line->bank_account_name ?: $line->employee_name) : 'Belum ada rekening' }}</td></tr>
    </table>

    @if ($line->bpjs_health_company + $line->bpjs_jht_company + $line->bpjs_jp_company + $line->bpjs_jkk_company + $line->bpjs_jkm_company > 0)
        <p class="footer">Iuran BPJS yang dibayar perusahaan (tidak memotong gaji):
            Kesehatan {{ $rupiah($line->bpjs_health_company) }} · JHT {{ $rupiah($line->bpjs_jht_company) }} · JP {{ $rupiah($line->bpjs_jp_company) }} · JKK {{ $rupiah($line->bpjs_jkk_company) }} · JKM {{ $rupiah($line->bpjs_jkm_company) }}</p>
    @endif

    <p class="footer">Dicetak {{ now()->translatedFormat('d F Y H:i') }} oleh {{ $printedBy }} dari {{ config('app.brand_name') }}. Rahasia, hanya untuk karyawan yang bersangkutan.</p>
</body>
</html>
