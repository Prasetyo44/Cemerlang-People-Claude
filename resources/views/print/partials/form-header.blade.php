{{-- Kotak judul seperti form kertas ISO: logo, judul di tengah, Kode Dok/Revisi/Tgl Terbit di kanan. --}}
@php
    $header = \App\Services\DocumentNumbering::formHeader($document);
@endphp
<table class="form-header">
    <tr>
        <td class="form-header-logo"><img src="{{ asset('images/logo-formulir.png') }}" alt=""></td>
        <td class="form-header-title">{{ $title }}</td>
        <td class="form-header-meta">
            <div>Kode Dok. : {{ $header['form_code'] ?? '-' }}</div>
            <div>Revisi : {{ $header['revision'] ?? '-' }}</div>
            <div>Tgl. Terbit : {{ $header['issued_on'] ? \Carbon\CarbonImmutable::parse($header['issued_on'])->format('d-m-Y') : '-' }}</div>
        </td>
    </tr>
</table>
