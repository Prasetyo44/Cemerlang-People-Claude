@php
    use App\Enums\MovementStatus;
    $employee = $movement->employee;
    $date = fn ($value): string => $value ? $value->translatedFormat('j F Y') : '-';
    $row = fn (?string $from, ?string $to): array => [$from ?: '-', $to];
    $rows = array_filter([
        'Jabatan' => $movement->toPosition ? $row($movement->fromPosition?->name, $movement->toPosition->name) : null,
        'Departemen' => $movement->toDepartment ? $row($movement->fromDepartment?->name, $movement->toDepartment->name) : null,
        'Cabang' => $movement->toBranch ? $row($movement->fromBranch?->name, $movement->toBranch->name) : null,
        'Atasan langsung' => $movement->toSupervisor ? $row($movement->fromSupervisor?->name, $movement->toSupervisor->name) : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $movement->type->title() }} · {{ $employee->name }}</title>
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
        table.change { width: 100%; border-collapse: collapse; margin: 8px 0 14px; }
        table.change th, table.change td { border: 1px solid #555; padding: 4px 8px; text-align: left; }
        p { margin: 0 0 10px; text-align: justify; }
        ol { margin: 0 0 10px 0; padding-left: 22px; }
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

    @if ($movement->status === MovementStatus::Cancelled)
        <div class="void">DIBATALKAN: {{ $movement->decision_note }}</div>
    @endif

    <div class="kop">
        <h1>{{ $company['name'] }}</h1>
        @if ($company['address'])<p>{{ $company['address'] }}</p>@endif
    </div>

    <h2>{{ $movement->type->title() }}</h2>
    <p class="number">Nomor: {{ $movement->number }}</p>

    <p><strong>Menimbang:</strong> {!! nl2br(e($movement->reason)) !!}</p>
    <p><strong>Memutuskan</strong> untuk menetapkan {{ mb_strtolower($movement->type->getLabel()) }} karyawan berikut:</p>
    <table class="data">
        <tr><td>Nama</td><td>: {{ $employee->name }}</td></tr>
        <tr><td>NIK</td><td>: {{ $employee->nik }}</td></tr>
    </table>

    <table class="change">
        <tr><th></th><th>Semula</th><th>Menjadi</th></tr>
        @foreach ($rows as $label => [$from, $to])
            <tr><td>{{ $label }}</td><td>{{ $from }}</td><td>{{ $to }}</td></tr>
        @endforeach
    </table>

    <ol>
        <li>Keputusan ini berlaku mulai tanggal <strong>{{ $date($movement->effective_date) }}</strong>.</li>
        <li>Hak dan kewajiban yang bersangkutan menyesuaikan dengan jabatan dan penempatan yang baru sesuai peraturan perusahaan.</li>
        <li>Apabila di kemudian hari terdapat kekeliruan dalam keputusan ini, akan diperbaiki sebagaimana mestinya.</li>
    </ol>

    <div class="signatures">
        <div class="sign">
            <p>&nbsp;<br>Diterima oleh,</p>
            <div class="space"></div>
            <p class="name">{{ $employee->name }}</p>
            <p>Tanggal: ....................</p>
        </div>
        <div class="sign">
            <p>{{ $company['city'] ?: '' }}{{ $company['city'] ? ', ' : '' }}{{ $date($movement->decided_at) }}<br>{{ $company['name'] }}</p>
            <div class="space"></div>
            <p class="name">{{ $movement->signer?->name ?? $movement->decider?->name ?? '....................' }}</p>
            <p>{{ $movement->signer?->position?->name ?? 'Direksi' }}</p>
        </div>
    </div>
</body>
</html>
