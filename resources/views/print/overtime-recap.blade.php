@php
    $rupiah = fn (int $amount): string => 'Rp'.number_format($amount, 0, ',', '.');
    $number = fn (float $value): string => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Lembur {{ $start->translatedFormat('F Y') }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Arial, sans-serif; font-size: 10.5px; color: #111; margin: 20px auto; max-width: 1100px; }
        h1 { font-size: 15px; margin: 0; }
        h2 { font-size: 12.5px; margin: 18px 0 6px; }
        .sub { margin: 2px 0 12px; color: #444; }
        table { border-collapse: collapse; width: 100%; }
        td, th { border: 1px solid #999; padding: 4px 6px; vertical-align: top; }
        th { background: #f0f0f0; text-align: left; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tr.total td { font-weight: bold; background: #fafafa; }
        .cards { display: flex; gap: 10px; margin: 10px 0 4px; }
        .card { border: 1px solid #ccc; border-radius: 6px; padding: 8px 12px; min-width: 150px; }
        .card b { display: block; font-size: 14px; margin-top: 2px; }
        .warn { color: #92400e; }
        .note { margin-top: 10px; padding: 6px 9px; border: 1px solid #d97706; color: #92400e; }
        .footer { margin-top: 14px; color: #555; }
        .toolbar { margin-bottom: 12px; }
        .toolbar button { font-size: 13px; padding: 6px 14px; cursor: pointer; }
        @media print { .no-print { display: none; } body { margin: 0; max-width: none; } h2 { break-after: avoid; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">Cetak / simpan PDF</button>
        <span>Di jendela cetak, pilih "Simpan sebagai PDF" untuk menyimpan file.</span>
    </div>

    <h1>Rekap Lembur &amp; Biaya Lembur · {{ $start->translatedFormat('F Y') }}</h1>
    <p class="sub">{{ $company }} · periode {{ $start->translatedFormat('j F Y') }} – {{ $end->translatedFormat('j F Y') }}{{ $department ? ' · Departemen '.$department : '' }} · hanya SPL yang sudah disetujui</p>

    <div class="cards">
        <div class="card">Peserta lembur<b>{{ $totals['count'] }} kali</b></div>
        <div class="card">Jam dibayar<b>{{ $number($totals['hours']) }} jam</b></div>
        <div class="card">Upah lembur<b>{{ $rupiah($totals['pay']) }}</b></div>
        <div class="card">Uang makan<b>{{ $rupiah($totals['meal']) }}</b></div>
        <div class="card">Total biaya lembur<b>{{ $rupiah($totals['total']) }}</b></div>
    </div>

    @if ($totals['missing_rate'] > 0)
        <p class="note">{{ $totals['missing_rate'] }} baris memakai tarif karyawan tetapi tarif lembur per jam di Data Gaji belum diisi, jadi upahnya tertulis Rp0.</p>
    @endif

    <h2>Ringkasan per karyawan</h2>
    <table>
        <thead>
            <tr><th>NIK</th><th>Nama</th><th>Departemen</th><th class="num">SPL</th><th class="num">Menit</th><th class="num">Jam dibayar</th><th class="num">Upah lembur</th><th class="num">Uang makan</th><th class="num">Total biaya</th></tr>
        </thead>
        <tbody>
            @forelse ($perEmployee as $row)
                <tr>
                    <td>{{ $row['nik'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['department'] ?? '-' }}</td>
                    <td class="num">{{ $row['count'] }}</td><td class="num">{{ $row['minutes'] }}</td><td class="num">{{ $number($row['hours']) }}</td>
                    <td class="num">{{ $rupiah($row['pay']) }}</td><td class="num">{{ $rupiah($row['meal']) }}</td><td class="num">{{ $rupiah($row['total']) }}</td>
                </tr>
            @empty
                <tr><td colspan="9">Belum ada lembur yang disetujui di periode ini.</td></tr>
            @endforelse
            @if ($perEmployee !== [])
                <tr class="total">
                    <td colspan="3">Total</td><td class="num">{{ $totals['count'] }}</td><td class="num">{{ $totals['minutes'] }}</td><td class="num">{{ $number($totals['hours']) }}</td>
                    <td class="num">{{ $rupiah($totals['pay']) }}</td><td class="num">{{ $rupiah($totals['meal']) }}</td><td class="num">{{ $rupiah($totals['total']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    @if ($participants->isNotEmpty())
        <h2>Rincian per SPL</h2>
        <table>
            <thead>
                <tr><th>Tanggal</th><th>No. SPL</th><th>Nama</th><th>Waktu</th><th>Jenis lembur</th><th>Tarif</th><th class="num">Jam</th><th class="num">Pengali</th><th class="num">Hasil</th><th class="num">Upah lembur</th><th class="num">Uang makan</th><th class="num">Total</th></tr>
            </thead>
            <tbody>
                @foreach ($participants as $participant)
                    @php($cost = $report->costFor($participant))
                    <tr>
                        <td>{{ $participant->overtimeRequest->work_date->format('d/m/Y') }}</td>
                        <td>{{ $participant->overtimeRequest->code }}</td>
                        <td>{{ $participant->employee->name }}</td>
                        <td>{{ $participant->overtimeRequest->timing->getLabel() }}</td>
                        <td>{{ $cost['type'] }}</td>
                        <td class="{{ $cost['missing_rate'] ? 'warn' : '' }}">{{ $cost['tariff'] }}</td>
                        <td class="num">{{ $number((float) $participant->paid_hours) }}</td>
                        <td class="num">×{{ $number((float) $participant->multiplier) }}</td>
                        <td class="num">{{ $participant->quantity !== null ? $number((float) $participant->quantity).' '.($participant->overtimeRequest->overtimeType?->unit_label ?? '') : '-' }}</td>
                        <td class="num">{{ $rupiah($cost['pay']) }}</td>
                        <td class="num">{{ $rupiah($cost['meal']) }}</td>
                        <td class="num">{{ $rupiah($cost['total']) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="9">Total</td><td class="num">{{ $rupiah($totals['pay']) }}</td><td class="num">{{ $rupiah($totals['meal']) }}</td><td class="num">{{ $rupiah($totals['total']) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <p class="footer">Dicetak {{ now()->translatedFormat('j F Y H:i') }} oleh {{ $printedBy }}. Upah lembur dihitung dengan rumus yang sama dengan slip gaji.</p>
</body>
</html>
