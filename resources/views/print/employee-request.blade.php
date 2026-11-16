@php
    $titles = [
        'cuti' => 'SURAT IJIN', 'izin' => 'SURAT IJIN', 'sakit' => 'SURAT KETERANGAN SAKIT',
        'dinas_luar' => 'SURAT DINAS LUAR', 'koreksi_absensi' => 'KOREKSI ABSENSI',
    ];
    $kind = $employeeRequest->kind;
    $sameDay = $employeeRequest->start_date->equalTo($employeeRequest->end_date);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $employeeRequest->code }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 24px; max-width: 760px; }
        .box { border: 1.5px solid #111; border-top: none; padding: 10px 12px; }
        .meta td { border: none; padding: 3px 6px 3px 0; vertical-align: top; }
        .meta td:first-child { width: 130px; }
        .signatures { display: flex; justify-content: space-between; gap: 16px; margin-top: 18px; }
        .signatures div { flex: 1; text-align: center; }
        .signatures .approved { color: #166534; font-size: 11px; margin: 16px 0 6px; min-height: 28px; }
        .footer { margin-top: 12px; color: #555; font-size: 11px; }
        .form-header { margin-bottom: 0; }
        @include('print.partials.form-styles')
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Cetak / simpan PDF</button>
    @include('print.partials.form-header', ['document' => $kind->value, 'title' => $titles[$kind->value] ?? mb_strtoupper($kind->getLabel())])

    <div class="box">
        <table class="meta">
            <tr><td>No. Pengajuan</td><td>: {{ $employeeRequest->code }}</td></tr>
            <tr><td>Nama</td><td>: {{ $employeeRequest->employee->name }} ({{ $employeeRequest->employee->nik }})</td></tr>
            <tr><td>Bagian</td><td>: {{ $employeeRequest->employee->department?->name ?? '-' }}</td></tr>
            <tr><td>Jenis</td><td>: {{ $kind->getLabel() }}@if ($employeeRequest->leaveType) · {{ $employeeRequest->leaveType->name }}@endif</td></tr>
            <tr><td>Keperluan</td><td>: {{ $employeeRequest->reason }}</td></tr>
            <tr><td>Tanggal</td><td>: {{ $employeeRequest->start_date->translatedFormat('d F Y') }}@unless ($sameDay) sampai dengan {{ $employeeRequest->end_date->translatedFormat('d F Y') }}@endunless @if ($employeeRequest->days) ({{ rtrim(rtrim(number_format($employeeRequest->days, 1, ',', '.'), '0'), ',') }} hari)@endif</td></tr>
        </table>

        <p>Tangerang, {{ $employeeRequest->created_at->translatedFormat('d F Y') }}</p>

        <div class="signatures">
            <div>
                Pemohon
                <p class="approved">Diajukan lewat aplikasi<br>{{ $employeeRequest->created_at->translatedFormat('d M Y H:i') }}</p>
                ({{ $employeeRequest->employee->name }})
            </div>
            @foreach ($employeeRequest->approvalSteps as $step)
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
    </div>

    <p class="footer">Status: {{ $employeeRequest->status->getLabel() }} · Dicetak oleh {{ $printedBy }} pada {{ now()->translatedFormat('d F Y H:i') }} WIB · {{ config('app.brand_name') }}</p>
</body>
</html>
