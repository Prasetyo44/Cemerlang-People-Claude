@php
    use App\Enums\TechnicianReportForm;
    use App\Enums\TechnicianVisitPurpose;
    $form = TechnicianReportForm::Paint;
    $left = array_slice(TechnicianReportForm::PAINT_MEASUREMENTS, 0, 5, true);
    $right = array_slice(TechnicianReportForm::PAINT_MEASUREMENTS, 5, 5, true);
    $customerRows = [
        'Customer' => $report->customer_name,
        'Contact Person' => $report->contact_person,
        'Alamat' => $report->address,
        'No Telp.' => $report->phone,
        'Topik' => $report->topic,
    ];
    $signature = $report->customerSignatureDataUri();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('print.partials.technician-report-base')
    <style>
        .sheet { padding: 4mm 0 0; font-size: 10pt; }
        .head td { height: 20mm; }
        .head .logo { width: 16.3%; text-align: center; }
        .head .logo img { max-height: 17mm; max-width: 26mm; }
        .head .title { width: 46.7%; text-align: center; font-family: "Times New Roman", Times, serif; font-size: 15pt; font-weight: bold; }
        .head .doc { font-family: "Times New Roman", Times, serif; font-size: 10.5pt; padding: 0; vertical-align: top; }
        .head .doc table td { border: 0; height: 6.6mm; padding: 0 1.6mm; }
        .head .doc table td:first-child { width: 47%; }
        .meta { display: flex; justify-content: space-between; margin-top: 5.6mm; }
        .meta td { height: 5.3mm; }
        .info { width: 38.5%; }
        .info td:first-child { width: 42%; }
        .purposes { width: 22.3%; }
        .purposes td:last-child { width: 17%; }
        .purposes .complain td { height: 10.6mm; line-height: 1.2; }
        .main { margin-top: 10mm; }
        .main td { height: 5.3mm; line-height: 1.15; }
        .main .gap td { height: 5.3mm; }
        .main .label-a { width: 16.3%; }
        .main .val-a { width: 21.9%; }
        .main .label-b { width: 12.3%; }
        .main .val-b { width: 9.2%; }
        .main .narrow { width: 3.1%; }
        .main .label-c { width: 14.8%; }
        .section-label { font-weight: bold; font-style: italic; height: 5.3mm; }
        .lines-cell { padding: 0 !important; }
        .report { --line: 5.3mm; min-height: calc(5.3mm * 17); }
        .conclusion { --line: 5.3mm; min-height: calc(5.3mm * 7); }
        .signs td { width: 33.3%; height: 26mm; text-align: center; vertical-align: top; padding-top: 1.5mm; }
        .signs .label { display: block; height: 20mm; }
        .signs .space { height: 15mm; display: flex; align-items: center; justify-content: center; }
        .signs .name { display: inline-block; min-width: 46mm; }
        .signs .name span { display: inline-block; min-width: 40mm; max-width: 46mm; border-bottom: 1.2px solid #000; padding: 0 2mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; }
    </style>
</head>
<body>
    @include('print.partials.technician-report-toolbar')

    <div class="sheet">
        <table class="head">
            <tr>
                <td class="logo"><img src="{{ asset('images/logo-formulir.png') }}" alt=""></td>
                <td class="title">{{ $form->title() }}</td>
                <td class="doc">
                    <table>
                        <tr><td>No. Dokumen</td><td>: {{ $document['document_no'] }}</td></tr>
                        <tr><td>Revisi</td><td>: {{ $document['revision'] }}</td></tr>
                        <tr><td>Tgl. Terbit</td><td>: {{ $document['issued_on'] }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="meta">
            <table class="info">
                <tr><td>Hari/Tanggal</td><td>{{ $report->visit_date->translatedFormat('l, d-m-Y') }}</td></tr>
                <tr><td>Sales/TA</td><td>{{ $report->sales_name }}</td></tr>
                <tr><td>No SJ</td><td>{{ $report->detail('sj_no') }}</td></tr>
                <tr><td>No SPS</td><td>{{ $report->detail('sps_no') }}</td></tr>
            </table>

            <table class="purposes">
                @foreach (TechnicianVisitPurpose::cases() as $index => $purpose)
                    <tr @class(['complain' => $purpose === TechnicianVisitPurpose::Complaint])>
                        <td>{{ $index + 1 }}. {{ $purpose->getLabel() }}</td>
                        <td class="check">{{ $report->hasPurpose($purpose) ? '✔' : '' }}</td>
                    </tr>
                @endforeach
            </table>
        </div>

        <div class="main stack">
            <table>
                <colgroup>
                    <col class="label-a"><col class="val-a"><col class="label-b"><col class="val-b"><col class="narrow"><col class="label-c"><col><col class="narrow">
                </colgroup>
                @foreach (array_keys($customerRows) as $row => $label)
                    @php($leftKey = array_keys($left)[$row])
                    @php($rightKey = array_keys($right)[$row])
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $customerRows[$label] }}</td>
                        <td>{{ $left[$leftKey] }}</td>
                        <td>{{ $report->detail($leftKey) }}</td>
                        <td></td>
                        <td>{{ $right[$rightKey] }}</td>
                        <td>{{ $report->detail($rightKey) }}</td>
                        <td></td>
                    </tr>
                @endforeach
            </table>
            <table>
                <tr class="gap"><td></td></tr>
                <tr><td class="section-label">Report :</td></tr>
                <tr><td class="lines-cell"><div class="ruled report">{{ $report->report }}</div></td></tr>
                <tr><td class="section-label">Kesimpulan :</td></tr>
                <tr><td class="lines-cell"><div class="ruled conclusion">{{ $report->conclusion }}</div></td></tr>
            </table>
            <table class="signs">
                <tr>
                    <td>
                        Customer
                        <div class="space">@if ($signature)<img class="sign-img" src="{{ $signature }}" alt="Tanda tangan customer">@endif</div>
                        <span class="name">( <span>{{ $report->customer_signer_name ?? $report->contact_person }}</span> )</span>
                    </td>
                    <td>
                        Kabag Teknisi
                        <div class="space"></div>
                        <span class="name">( <span>&nbsp;</span> )</span>
                    </td>
                    <td>
                        Sales/Teknisi
                        <div class="space"></div>
                        <span class="name">( <span>{{ $report->employee->name }}</span> )</span>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    @include('print.partials.technician-report-photos')
</body>
</html>
