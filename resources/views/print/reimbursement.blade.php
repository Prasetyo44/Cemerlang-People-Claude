<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $reimbursement->code }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 24px; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #999; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; }
        .right { text-align: right; }
        .meta td { border: none; padding: 2px 6px 2px 0; }
        .photos { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .photos figure { margin: 0; width: 230px; }
        .photos img { width: 230px; border: 1px solid #ccc; }
        .footer { margin-top: 16px; color: #555; }
        @include('print.partials.form-styles')
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Cetak</button>
    @include('print.partials.form-header', ['document' => 'reimburse', 'title' => 'REIMBURSEMENT'])
    <h1>No. {{ $reimbursement->code }}</h1>
    <table class="meta">
        <tr><td>Pemohon</td><td>: {{ $reimbursement->employee->name }} ({{ $reimbursement->employee->nik }}) · {{ $reimbursement->employee->department?->name }}</td></tr>
        <tr><td>Tanggal pengajuan</td><td>: {{ $reimbursement->created_at->translatedFormat('d F Y') }}</td></tr>
        <tr><td>Kebutuhan</td><td>: {{ $reimbursement->purpose }}</td></tr>
        <tr><td>Status</td><td>: {{ $reimbursement->status->getLabel() }}@if ($reimbursement->payment_status) · {{ $reimbursement->payment_status->getLabel() }}@endif</td></tr>
        @if ($reimbursement->paid_on)
            <tr><td>Pembayaran</td><td>: {{ $reimbursement->paid_on->translatedFormat('d F Y') }} · {{ ucfirst($reimbursement->payment_method) }} · {{ $reimbursement->payment_reference }} · {{ $reimbursement->paidBy?->name }}</td></tr>
        @endif
    </table>

    <table>
        <thead><tr><th>No</th><th>Tanggal nota</th><th>Keterangan</th><th class="right">Nominal</th></tr></thead>
        <tbody>
            @foreach ($reimbursement->items as $item)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $item->expense_date->translatedFormat('d M Y') }}</td><td>{{ $item->description }}</td><td class="right">Rp{{ number_format($item->amount, 0, ',', '.') }}</td></tr>
            @endforeach
            <tr><th colspan="3" class="right">Total</th><th class="right">Rp{{ number_format($reimbursement->total_amount, 0, ',', '.') }}</th></tr>
        </tbody>
    </table>

    <table>
        <thead><tr><th>Tahap</th><th>Penyetuju</th><th>Status</th><th>Tanggal</th></tr></thead>
        <tbody>
            @foreach ($reimbursement->approvalSteps as $step)
                <tr><td>{{ $step->label }}</td><td>{{ $step->actedBy?->name ?? $step->describeApprover() }}</td><td>{{ $step->status->getLabel() }}</td><td>{{ $step->acted_at?->translatedFormat('d M Y H:i') ?? '-' }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="photos">
        @foreach ($reimbursement->items as $item)
            @foreach ($item->attachments as $attachment)
                <figure>
                    @if (str_starts_with($attachment->mime_type, 'image/'))
                        <img src="{{ route('attachments.show', $attachment) }}" alt="{{ $attachment->original_name }}">
                    @else
                        <a href="{{ route('attachments.show', $attachment) }}">{{ $attachment->original_name }}</a>
                    @endif
                    <figcaption>Nota {{ $loop->parent->iteration }}: {{ $item->description }}</figcaption>
                </figure>
            @endforeach
        @endforeach
    </div>

    <p class="footer">Dicetak oleh {{ $printedBy }} pada {{ now()->translatedFormat('d F Y H:i') }} WIB · {{ config('app.brand_name') }}</p>
</body>
</html>
