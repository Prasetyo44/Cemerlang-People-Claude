@php
    $signers = $overtime->approvalSteps;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $overtime->code }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #555; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; text-align: center; }
        .center { text-align: center; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 24px; margin: 8px 0; }
        .meta div span { display: inline-block; width: 140px; }
        .signatures { display: flex; justify-content: space-between; gap: 16px; margin-top: 20px; }
        .signatures div { flex: 1; text-align: center; }
        .signatures .approved { color: #166534; font-size: 11px; margin: 18px 0 6px; min-height: 28px; }
        .footer { margin-top: 16px; color: #555; font-size: 11px; }
        @include('print.partials.form-styles')
        @media print { .no-print { display: none; } @page { size: A4 landscape; margin: 12mm; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Cetak / simpan PDF</button>
    @include('print.partials.form-header', ['document' => 'lembur', 'title' => 'SURAT PERINTAH LEMBUR'])

    <div class="meta">
        <div><span>No. SPL</span>: {{ $overtime->code }}</div>
        <div><span>Tanggal Lembur</span>: {{ $overtime->work_date->translatedFormat('d F Y') }}</div>
        <div><span>Tanggal SPL</span>: {{ $overtime->created_at->translatedFormat('d F Y') }}</div>
        <div><span>Lokasi Lembur</span>: {{ $overtime->location }}</div>
        <div><span>Divisi/Departemen</span>: {{ $overtime->department?->name ?? '-' }}</div>
        <div><span>Lembur pada</span>: {{ $overtime->timing === \App\Enums\OvertimeTiming::DayOff ? 'Hari libur' : 'Hari kerja' }} ({{ $overtime->timing->getLabel() }})</div>
    </div>

    <p>Melalui surat ini memerintahkan karyawan melakukan pekerjaan lembur kepada:</p>

    <table>
        <thead>
            <tr><th rowspan="2">No</th><th rowspan="2">Nama Karyawan</th><th rowspan="2">NIK</th><th colspan="2">Jam Lembur</th><th rowspan="2">Uraian Pekerjaan</th><th rowspan="2">Disetujui Karyawan</th></tr>
            <tr><th>Mulai</th><th>Selesai</th></tr>
        </thead>
        <tbody>
            @foreach ($overtime->participants as $participant)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td>{{ $participant->employee->name }}</td>
                    <td>{{ $participant->employee->nik }}</td>
                    <td class="center">{{ $overtime->start_at->format('H:i') }}</td>
                    <td class="center">{{ $overtime->end_at->format('H:i') }}</td>
                    <td>{{ $overtime->work_description }}</td>
                    <td></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div>
            Dibuat oleh
            <p class="approved">Diajukan lewat aplikasi<br>{{ $overtime->created_at->translatedFormat('d M Y H:i') }}</p>
            ({{ $overtime->requester->name }})
        </div>
        @foreach ($signers as $step)
            <div>
                {{ $loop->last ? 'Menyetujui' : 'Mengetahui' }}
                <p class="approved">
                    @if ($step->acted_at)
                        {{ $step->status->getLabel() }} lewat aplikasi<br>{{ $step->acted_at->translatedFormat('d M Y H:i') }}
                    @else
                        {{ $step->status->getLabel() }}
                    @endif
                </p>
                ({{ $step->actedBy?->name ?? $step->describeApprover() }})<br><small>{{ $step->label }}</small>
            </div>
        @endforeach
    </div>

    <p class="footer">Status: {{ $overtime->status->getLabel() }} · Dicetak oleh {{ $printedBy }} pada {{ now()->translatedFormat('d F Y H:i') }} WIB · {{ config('app.brand_name') }}</p>
</body>
</html>
