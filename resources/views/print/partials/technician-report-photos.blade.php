@if ($photos->isNotEmpty())
    <div class="sheet padded photos">
        <h3>Lampiran foto · {{ $report->customer_name }} · {{ $report->visit_date->format('d-m-Y') }}</h3>
        <div class="grid">
            @foreach ($photos as $photo)
                <img src="{{ $photo }}" alt="Foto {{ $loop->iteration }}">
            @endforeach
        </div>
    </div>
@endif
