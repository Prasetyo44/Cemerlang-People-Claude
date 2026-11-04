{{-- Gaya bersama formulir cetak laporan teknisi: kertas A4, garis hitam, baris bergaris untuk Report/Kesimpulan. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=840">
<title>{{ $report->form->title() }} · {{ $report->customer_name }} · {{ $report->visit_date->format('d-m-Y') }}</title>
<style>
    @page { size: A4; margin: 8mm 10mm; }
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    html { background: #e9e6df; }
    body { margin: 0; padding: 16px 0 32px; color: #000; font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; }
    .sheet { width: 190mm; min-height: 277mm; margin: 0 auto; background: #fff; padding: 0; box-shadow: 0 2px 14px rgba(0,0,0,.18); }
    .sheet.padded { padding: 6mm 4mm; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    td, th { border: 1.3px solid #000; padding: 0 1.6mm; vertical-align: middle; font-weight: normal; overflow-wrap: anywhere; }
    .stack > table + table tr:first-child > td, .stack > table + table tr:first-child > th { border-top: 0; }
    .ruled { position: relative; padding: 0 1.6mm; white-space: pre-wrap; overflow-wrap: anywhere;
        background-image: repeating-linear-gradient(to bottom, transparent 0, transparent calc(var(--line) - 1.3px), #000 calc(var(--line) - 1.3px), #000 var(--line));
        background-size: 100% var(--line); line-height: var(--line); }
    .check { text-align: center; font-weight: bold; }
    .muted { color: #444; }
    .sign-img { display: block; max-height: 17mm; max-width: 80%; margin: 0 auto; }
    .toolbar { width: 190mm; margin: 0 auto 12px; display: flex; gap: 10px; align-items: center; font-family: Arial, sans-serif; font-size: 13px; color: #333; }
    .toolbar button { font: inherit; font-weight: 600; padding: 9px 16px; border-radius: 999px; border: 0; background: #24221f; color: #fff; cursor: pointer; }
    .photos { page-break-before: always; break-before: page; margin-top: 16px; }
    .photos h3 { font-size: 13pt; margin: 0 0 4mm; }
    .photos .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; }
    .photos img { width: 100%; max-height: 120mm; object-fit: contain; border: 1px solid #999; }
    @media print {
        html { background: #fff; }
        body { padding: 0; }
        .toolbar { display: none; }
        .sheet { box-shadow: none; margin: 0; min-height: 0; }
    }
</style>
