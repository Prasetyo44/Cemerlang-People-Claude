@php
    use App\Enums\HrLetterType;
    $employee = $letter->employee;
    $date = fn ($value): string => $value ? $value->translatedFormat('j F Y') : '-';
    $position = $letter->employee_position ?: 'Karyawan';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $letter->type->title() }} · {{ $employee->name }}</title>
    <style>
        @page { size: A4; margin: 22mm 22mm 20mm; }
        body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.55; color: #111; margin: 24px auto; max-width: 720px; }
        .kop { text-align: center; border-bottom: 3px double #111; padding-bottom: 8px; margin-bottom: 22px; }
        .kop h1 { font-size: 17pt; margin: 0; letter-spacing: .5px; text-transform: uppercase; }
        .kop p { margin: 2px 0 0; font-size: 10.5pt; }
        h2 { text-align: center; font-size: 13pt; margin: 0; text-decoration: underline; text-transform: uppercase; }
        .number { text-align: center; margin: 2px 0 22px; }
        table.data { margin: 8px 0 12px 28px; border-collapse: collapse; }
        table.data td { padding: 1px 8px 1px 0; vertical-align: top; }
        p { margin: 0 0 10px; text-align: justify; }
        .box { border: 1px solid #555; padding: 8px 12px; margin: 6px 0 12px; }
        .signatures { display: flex; justify-content: space-between; margin-top: 34px; }
        .sign { width: 46%; }
        .sign .space { height: 72px; }
        .sign p { margin: 0; }
        .sign .name { font-weight: bold; text-decoration: underline; }
        .void { border: 3px solid #b91c1c; color: #b91c1c; padding: 6px 10px; text-align: center; font-weight: bold; margin-bottom: 16px; font-family: Arial, sans-serif; }
        .toolbar { font-family: Arial, sans-serif; margin-bottom: 16px; }
        @media print { .toolbar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Cetak / simpan PDF</button></div>

    @if ($letter->voided_at)
        <div class="void">DIBATALKAN {{ $date($letter->voided_at) }}: {{ $letter->void_reason }}</div>
    @endif

    <div class="kop">
        <h1>{{ $company['name'] }}</h1>
        @if ($company['address'])<p>{{ $company['address'] }}</p>@endif
    </div>

    <h2>{{ $letter->type->title() }}</h2>
    <p class="number">Nomor: {{ $letter->number }}</p>

    @if ($letter->type->isWarning())
        <p>Surat peringatan ini diberikan kepada:</p>
        <table class="data">
            <tr><td>Nama</td><td>: {{ $employee->name }}</td></tr>
            <tr><td>NIK</td><td>: {{ $employee->nik }}</td></tr>
            <tr><td>Jabatan</td><td>: {{ $position }}</td></tr>
            <tr><td>Departemen</td><td>: {{ $letter->employee_department ?: '-' }}</td></tr>
        </table>
        <p>Berdasarkan catatan perusahaan, yang bersangkutan telah melakukan pelanggaran sebagai berikut:</p>
        <div class="box">{!! nl2br(e($letter->subject)) !!}</div>
        @if ($letter->reference)
            <p>Perbuatan tersebut melanggar {{ $letter->reference }}.</p>
        @endif
        @if ($letter->details)
            <p>{!! nl2br(e($letter->details)) !!}</p>
        @endif
        <p>
            Oleh karena itu perusahaan memberikan <strong>{{ $letter->type->title() }}</strong> yang berlaku selama
            {{ \App\Models\HrLetter::WARNING_VALID_MONTHS }} (enam) bulan, terhitung sejak {{ $date($letter->issued_on) }} sampai dengan {{ $date($letter->valid_until) }}.
            @if ($letter->type === HrLetterType::Warning3)
                Ini adalah peringatan terakhir. Apabila dalam masa berlakunya yang bersangkutan kembali melakukan pelanggaran, perusahaan dapat melakukan pemutusan hubungan kerja sesuai peraturan yang berlaku.
            @else
                Apabila dalam masa berlakunya yang bersangkutan kembali melakukan pelanggaran, perusahaan akan memberikan surat peringatan tingkat berikutnya.
            @endif
        </p>
        <p>Demikian surat peringatan ini dibuat agar menjadi perhatian dan perbaikan bagi yang bersangkutan.</p>
    @elseif ($letter->type === HrLetterType::EmploymentCertificate)
        <p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p>
        <table class="data">
            <tr><td>Nama</td><td>: {{ $employee->name }}</td></tr>
            <tr><td>NIK</td><td>: {{ $employee->nik }}</td></tr>
            <tr><td>Jabatan</td><td>: {{ $position }}</td></tr>
            <tr><td>Departemen</td><td>: {{ $letter->employee_department ?: '-' }}</td></tr>
            <tr><td>Mulai bekerja</td><td>: {{ $date($employee->join_date) }}</td></tr>
            <tr><td>Status</td><td>: {{ $employee->employment_type?->getLabel() ?? '-' }}</td></tr>
        </table>
        <p>adalah benar karyawan {{ $company['name'] }} dan sampai dengan surat ini diterbitkan masih aktif bekerja.</p>
        <p>Surat keterangan ini dibuat untuk keperluan <strong>{{ $letter->subject }}</strong>.@if ($letter->details) {{ $letter->details }}@endif</p>
        <p>Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
    @else
        <p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p>
        <table class="data">
            <tr><td>Nama</td><td>: {{ $employee->name }}</td></tr>
            <tr><td>NIK</td><td>: {{ $employee->nik }}</td></tr>
            <tr><td>Jabatan terakhir</td><td>: {{ $position }}</td></tr>
            <tr><td>Departemen</td><td>: {{ $letter->employee_department ?: '-' }}</td></tr>
        </table>
        <p>
            telah bekerja di {{ $company['name'] }} sejak {{ $date($employee->join_date) }} sampai dengan {{ $date($employee->resign_date) }}.
            {{ $letter->subject }}
        </p>
        @if ($letter->details)
            <p>{!! nl2br(e($letter->details)) !!}</p>
        @endif
        <p>Kami mengucapkan terima kasih atas dedikasi dan kontribusinya selama bekerja, serta mendoakan kesuksesan di tempat yang baru.</p>
        <p>Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
    @endif

    <div class="signatures">
        <div class="sign">
            @if ($letter->type->isWarning())
                <p>&nbsp;<br>Diterima oleh,</p>
                <div class="space"></div>
                <p class="name">{{ $employee->name }}</p>
                <p>Tanggal: ....................</p>
            @endif
        </div>
        <div class="sign">
            <p>{{ $company['city'] ?: '' }}{{ $company['city'] ? ', ' : '' }}{{ $date($letter->issued_on) }}<br>{{ $company['name'] }}</p>
            <div class="space"></div>
            <p class="name">{{ $letter->signer?->name ?? '....................' }}</p>
            <p>{{ $letter->signer?->position?->name ?? 'HRD' }}</p>
        </div>
    </div>
</body>
</html>
