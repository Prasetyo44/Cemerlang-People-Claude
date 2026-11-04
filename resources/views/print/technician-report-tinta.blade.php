@php
    use App\Enums\TechnicianReportForm;
    $form = TechnicianReportForm::Ink;
    $signature = $report->customerSignatureDataUri();
    $trial = fn (string $key): string => TechnicianReportForm::INK_TRIAL_FIELDS[$key].' : '.($report->detail($key) ?? '');
    $lot = fn (string $key): string => TechnicianReportForm::INK_LOT_FIELDS[$key].' : '.($report->detail($key) ?? '');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('print.partials.technician-report-base')
    <style>
        .sheet { font-size: 10pt; }
        .stack { border: 1.8px solid #000; }
        .stack td, .stack th { border-width: 1.3px; }
        .stack > table tr > :first-child { border-left: 0; }
        .stack > table tr > :last-child { border-right: 0; }
        .stack > table:first-child tr:first-child > td { border-top: 0; }
        .head td { height: 6.1mm; font-weight: bold; font-size: 11pt; }
        .head .logo { width: 9.3%; text-align: center; padding: 1mm; }
        .head .logo img { max-height: 16mm; max-width: 14mm; }
        .head .title { width: 58.5%; text-align: center; font-size: 22pt; letter-spacing: .3px; }
        .head .doc-label { width: 15%; }
        .ident td { height: 6.1mm; font-weight: bold; font-size: 10.5pt; }
        .ident td.label { white-space: nowrap; overflow-wrap: normal; padding-right: 0; }
        .ident td.value { font-weight: normal; border-right: 0; }
        .ident .label { width: 16.8%; }
        .ident .purpose { width: 21.5%; border-left: 0; font-size: 11pt; padding-left: 1mm; white-space: nowrap; }
        .ident .box { display: inline-block; width: 4.2mm; height: 4.2mm; border: 1.3px solid #000; vertical-align: -0.8mm; margin-right: 1.4mm; text-align: center; line-height: 3.8mm; font-size: 10pt; }
        .ident .topic-line { display: block; border-bottom: 1.3px solid #000; height: 6.1mm; line-height: 6.1mm; margin: 0 -1.6mm; padding: 0 1.6mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ident .topic-line + .topic-line { border-bottom: 0; }
        .heading td { text-align: center; font-weight: bold; font-size: 13pt; height: 6.1mm; }
        .trial td { height: 6.1mm; }
        .units th { height: 12.4mm; text-align: center; font-size: 8.6pt; line-height: 1.35; padding: 0 .6mm; overflow-wrap: normal; }
        .units td { height: 6.1mm; text-align: center; }
        .units td.no { width: 2.4%; padding: 0; font-size: 9.5pt; }
        .units td.unit { text-align: left; }
        .lots td { height: 6.1mm; }
        .report { --line: 6.1mm; min-height: calc(6.1mm * 16); }
        .lines-cell { padding: 0 !important; }
        .signs td { border: 0; width: 25%; text-align: center; vertical-align: top; height: 27mm; padding-top: 2mm; font-weight: bold; font-size: 11pt; }
        .signs .space { height: 15mm; display: flex; align-items: center; justify-content: center; }
        .signs .name { font-weight: normal; white-space: nowrap; }
        .signs .name span { display: inline-block; min-width: 34mm; max-width: 36mm; border-bottom: 1.2px dotted #000; padding: 0 1mm; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; }
    </style>
</head>
<body>
    @include('print.partials.technician-report-toolbar')

    <div class="sheet">
        <div class="stack">
            <table class="head">
                <colgroup><col style="width:9.3%"><col style="width:58.5%"><col style="width:15%"><col></colgroup>
                <tr>
                    <td class="logo" rowspan="3"><img src="{{ asset('images/logo-formulir.png') }}" alt=""></td>
                    <td class="title" rowspan="3">{{ $form->title() }}</td>
                    <td>No. Dokumen</td><td>: {{ $document['document_no'] }}</td>
                </tr>
                <tr><td>Revisi</td><td>: {{ $document['revision'] }}</td></tr>
                <tr><td>Tgl. Terbit</td><td>: {{ $document['issued_on'] }}</td></tr>
            </table>

            <table class="ident">
                <colgroup><col style="width:16.8%"><col><col style="width:21.5%"></colgroup>
                @php($purposes = $form->purposes())
                @foreach ([
                    'CUSTOMER' => $report->customer_name,
                    'DATE' => $report->visit_date->translatedFormat('d F Y'),
                    'TECHNICAL/SALES' => $report->sales_name,
                    'CONTACT PERSON' => $report->contact_person,
                ] as $label => $value)
                    <tr>
                        <td class="label">{{ $label }}</td>
                        <td class="value">{{ $value }}</td>
                        <td class="purpose">
                            @if (isset($purposes[$loop->index]))
                                <span class="box">{{ $report->hasPurpose($purposes[$loop->index]) ? '✔' : '' }}</span>{{ $form->purposeLabel($purposes[$loop->index]) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                <tr>
                    <td class="label">TOPIC</td>
                    <td class="value" colspan="2" style="padding-top:0;padding-bottom:0">
                        @php($topicLines = $report->topic ? mb_str_split($report->topic, 95) : [])
                        <span class="topic-line">{{ $topicLines[0] ?? '' }}</span>
                        <span class="topic-line">{{ implode('', array_slice($topicLines, 1)) }}</span>
                    </td>
                </tr>
            </table>

            <table class="heading"><tr><td>TRIAL</td></tr></table>

            <table class="trial">
                <colgroup><col style="width:26.7%"><col style="width:26.3%"><col style="width:24.4%"><col></colgroup>
                <tr><td>{{ $trial('machine') }}</td><td>{{ $trial('speed') }}</td><td>{{ $trial('film') }}</td><td>{{ $trial('ink_type') }}</td></tr>
                <tr><td>{{ $trial('foreman') }}</td><td>{{ $trial('checker') }}</td><td>{{ $trial('time') }}</td><td>{{ $trial('running_meter') }}</td></tr>
            </table>

            <table class="units">
                <colgroup>
                    <col style="width:2.4%"><col style="width:20.9%"><col style="width:7.1%"><col style="width:7.4%"><col style="width:7.8%"><col style="width:7.4%">
                    <col style="width:7.6%"><col style="width:7.7%"><col style="width:9.2%"><col>
                </colgroup>
                <tr>
                    <th colspan="2">Unit Printing</th>
                    <th>Temp.</th><th>Ink<br>Viscosity</th><th>Solvent<br>Reducer</th><th>Hardener</th><th>Pressure<br>Furnish<br>Roll</th>
                    <th>Pressure<br>D. Blade</th><th>Pressure<br>Imp. Roll</th><th>Batch Number</th>
                </tr>
                @foreach ($report->inkUnitRows() as $row)
                    <tr>
                        <td class="no">{{ $loop->iteration }}</td>
                        @foreach (array_keys(TechnicianReportForm::INK_UNIT_COLUMNS) as $key)
                            <td @class(['unit' => $key === 'unit'])>{{ $row[$key] }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>

            <table class="lots">
                <colgroup><col style="width:34%"><col style="width:34%"><col></colgroup>
                <tr><td>{{ $lot('lot_medium') }}</td><td>{{ $lot('lot_hardener') }}</td><td>{{ $lot('solvent') }}</td></tr>
            </table>

            <table class="heading"><tr><td>REPORT</td></tr></table>
            <table><tr><td class="lines-cell"><div class="ruled report">{{ $report->report }}</div></td></tr></table>

            <table class="signs">
                <tr>
                    <td>TECHNICAL<div class="space"></div><span class="name">(<span>{{ $report->employee->name }}</span>)</span></td>
                    <td>HEAD OF TECHNICAL<div class="space"></div><span class="name">(<span>&nbsp;</span>)</span></td>
                    <td>MARKETING<div class="space"></div><span class="name">(<span>&nbsp;</span>)</span></td>
                    <td>CUSTOMER
                        <div class="space">@if ($signature)<img class="sign-img" src="{{ $signature }}" alt="Tanda tangan customer">@endif</div>
                        <span class="name">(<span>{{ $report->customer_signer_name ?? $report->contact_person }}</span>)</span>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    @include('print.partials.technician-report-photos')
</body>
</html>
