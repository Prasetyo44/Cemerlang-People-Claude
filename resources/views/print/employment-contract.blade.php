@php
    $time = fn ($value): string => $value ? $value->timezone('Asia/Jakarta')->translatedFormat('j F Y, H.i').' WIB' : '-';
    $companySignature = $contract->signatureDataUri('company');
    $employeeSignature = $contract->signatureDataUri('employee');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $contract->code }} · {{ $contract->employee->name }}</title>
    <style>
        @page { size: A4; margin: 20mm 22mm 18mm; }
        body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.55; color: #111; margin: 24px auto; max-width: 720px; }
        .kop { text-align: center; border-bottom: 3px double #111; padding-bottom: 8px; margin-bottom: 22px; }
        .kop h1 { font-size: 17pt; margin: 0; letter-spacing: .5px; text-transform: uppercase; }
        .kop p { margin: 2px 0 0; font-size: 10.5pt; }
        h2 { text-align: center; font-size: 13pt; margin: 0; text-decoration: underline; text-transform: uppercase; }
        .number { text-align: center; margin: 2px 0 22px; }
        .body { white-space: pre-line; text-align: justify; }
        .signatures { display: flex; justify-content: space-between; margin-top: 30px; page-break-inside: avoid; }
        .sign { width: 46%; text-align: center; }
        .sign .space { height: 90px; display: flex; align-items: center; justify-content: center; }
        .sign img { max-height: 86px; max-width: 100%; }
        .sign .name { font-weight: bold; text-decoration: underline; }
        .trail { margin-top: 26px; border: 1px solid #999; padding: 8px 12px; font-family: Arial, sans-serif; font-size: 8.5pt; color: #333; page-break-inside: avoid; }
        .trail td { padding: 1px 8px 1px 0; vertical-align: top; }
        .banner { border: 3px solid #b45309; color: #b45309; padding: 6px 10px; text-align: center; font-weight: bold; margin-bottom: 16px; font-family: Arial, sans-serif; }
        .toolbar { font-family: Arial, sans-serif; margin-bottom: 16px; }
        @media print { .toolbar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Cetak / simpan PDF</button></div>

    @if ($contract->status !== \App\Enums\ContractStatus::Signed)
        <div class="banner">{{ mb_strtoupper($contract->status->getLabel()) }}@if ($contract->cancel_reason): {{ $contract->cancel_reason }}@endif</div>
    @endif

    <div class="kop">
        <h1>{{ $company['name'] }}</h1>
        @if ($company['address'])<p>{{ $company['address'] }}</p>@endif
    </div>

    <h2>{{ $contract->type->title() }}</h2>
    <p class="number">Nomor: {{ $contract->code }}</p>

    <div class="body">{{ $body }}</div>

    <div class="signatures">
        <div class="sign">
            <p>PIHAK PERTAMA<br>{{ $company['name'] }}</p>
            <div class="space">@if ($companySignature)<img src="{{ $companySignature }}" alt="Tanda tangan perusahaan">@endif</div>
            <p class="name">{{ $contract->company_signer_name ?? '(Direksi)' }}</p>
            <p>{{ $contract->company_signer_title }}</p>
        </div>
        <div class="sign">
            <p>PIHAK KEDUA<br>&nbsp;</p>
            <div class="space">@if ($employeeSignature)<img src="{{ $employeeSignature }}" alt="Tanda tangan karyawan">@endif</div>
            <p class="name">{{ $contract->employee->name }}</p>
            <p>{{ $contract->position_name }}</p>
        </div>
    </div>

    @if ($contract->company_signed_at)
        <div class="trail">
            <strong>Jejak tanda tangan elektronik ({{ config('app.brand_name') }})</strong>
            <table>
                <tr><td>Perusahaan</td><td>{{ $contract->company_signer_name }} · {{ $time($contract->company_signed_at) }} · IP {{ $contract->company_signed_ip ?? '-' }}</td></tr>
                <tr><td>Karyawan</td><td>{{ $contract->employee_signed_at ? $contract->employee->name.' · '.$time($contract->employee_signed_at).' · IP '.($contract->employee_signed_ip ?? '-').' · '.($contract->employee_signed_device ?? '-') : 'Belum ditandatangani' }}</td></tr>
                <tr><td>Sidik isi</td><td style="word-break: break-all">{{ $contract->body_hash }}</td></tr>
            </table>
        </div>
    @endif
</body>
</html>
