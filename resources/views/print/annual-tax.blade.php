@php
    $rupiah = fn (int $amount): string => number_format($amount, 0, ',', '.');
    $month = fn (int $value): string => str_pad((string) $value, 2, '0', STR_PAD_LEFT);
    $lines = [
        ['1', 'Gaji / pensiun atau THT/JHT', $row['line_1_salary']],
        ['2', 'Tunjangan PPh', 0],
        ['3', 'Tunjangan lainnya, uang lembur, dan sebagainya', $row['line_3_allowances']],
        ['4', 'Honorarium dan imbalan lain sejenisnya', 0],
        ['5', 'Premi asuransi yang dibayar pemberi kerja', $row['line_5_insurance']],
        ['6', 'Penerimaan dalam bentuk natura dan kenikmatan lainnya', 0],
        ['7', 'Tantiem, bonus, gratifikasi, jasa produksi, dan THR', $row['line_7_bonus']],
        ['8', 'Jumlah penghasilan bruto (1 s.d. 7)', $row['line_8_gross'], true],
        ['9', 'Biaya jabatan / biaya pensiun', $row['line_9_position_cost']],
        ['10', 'Iuran pensiun atau iuran THT/JHT', $row['line_10_pension']],
        ['11', 'Jumlah pengurangan (9 s.d. 10)', $row['line_11_deductions'], true],
        ['12', 'Jumlah penghasilan neto (8 - 11)', $row['line_12_net'], true],
        ['13', 'Penghasilan neto masa sebelumnya', 0],
        ['14', 'Jumlah penghasilan neto untuk perhitungan PPh 21', $row['line_12_net']],
        ['15', 'Penghasilan tidak kena pajak (PTKP)', $row['line_15_ptkp']],
        ['16', 'Penghasilan kena pajak setahun', $row['line_16_taxable']],
        ['17', 'PPh 21 atas penghasilan kena pajak setahun', $row['line_17_tax']],
        ['18', 'PPh 21 yang telah dipotong masa sebelumnya', 0],
        ['19', 'PPh 21 terutang', $row['line_17_tax'], true],
        ['20', 'PPh 21 yang telah dipotong dan dilunasi', $row['line_20_withheld'], true],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>1721-A1 {{ $year }} · {{ $row['name'] }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        body { font-family: Arial, sans-serif; font-size: 11.5px; color: #111; margin: 24px auto; max-width: 760px; }
        h1 { font-size: 15px; margin: 0; }
        .sub { margin: 2px 0 14px; color: #444; }
        table { border-collapse: collapse; }
        .lines { width: 100%; }
        .meta td { padding: 2px 6px 2px 0; }
        .lines { margin-top: 12px; }
        .lines td, .lines th { border: 1px solid #999; padding: 5px 7px; }
        .lines th { background: #f0f0f0; text-align: left; }
        .lines .no { width: 28px; text-align: center; }
        .lines .num { text-align: right; width: 150px; font-variant-numeric: tabular-nums; }
        .lines tr.total td { font-weight: bold; background: #fafafa; }
        .note { margin-top: 12px; padding: 8px 10px; border: 1px solid #d97706; color: #92400e; }
        .footer { margin-top: 16px; color: #555; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Cetak / simpan PDF</button>
    <h1>Rincian Bukti Pemotongan PPh 21 Tahunan (1721-A1) · {{ $year }}</h1>
    <p class="sub">{{ $company }} · bahan isian e-Bupot/Coretax, bukan bukti potong resmi.</p>

    <table class="meta">
        <tr><td>Nama</td><td>: {{ $row['name'] }} ({{ $row['nik'] }})</td></tr>
        <tr><td>NPWP / NIK KTP</td><td>: {{ $row['npwp'] ?: 'belum diisi' }}</td></tr>
        <tr><td>Jabatan</td><td>: {{ $row['position'] ?: '-' }}</td></tr>
        <tr><td>Status PTKP</td><td>: {{ $row['ptkp_status'] }}</td></tr>
        <tr><td>Masa perolehan</td><td>: {{ $month($row['month_from']) }} s.d. {{ $month($row['month_to']) }} ({{ $row['months'] }} bulan)</td></tr>
    </table>

    <table class="lines">
        <thead><tr><th class="no">No</th><th>Uraian</th><th class="num">Rupiah</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr @class(['total' => $line[3] ?? false])>
                    <td class="no">{{ $line[0] }}</td>
                    <td>{{ $line[1] }}</td>
                    <td class="num">{{ $rupiah($line[2]) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($note !== '')
        <p class="note">Perlu dicek: {{ $note }}. Selisih (20 - 19): Rp{{ $rupiah($row['difference']) }}.</p>
    @endif

    <p class="footer">Dicetak {{ now()->translatedFormat('d F Y H:i') }} oleh {{ $printedBy }} dari {{ config('app.brand_name') }}. Rahasia.</p>
</body>
</html>
