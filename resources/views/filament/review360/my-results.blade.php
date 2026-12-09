{{-- Hasil penilaian 360 milik karyawan yang login, hanya putaran yang sudah diterbitkan HRD. --}}
@if ($results === [])
    <x-filament::section>
        <x-slot name="heading">Hasil penilaian saya</x-slot>
        <p class="cp-muted">Belum ada hasil yang diterbitkan HRD.</p>
    </x-filament::section>
@else
    @foreach ($results as $item)
        <x-filament::section>
            <x-slot name="heading">Hasil saya · {{ $item['cycle'] }}</x-slot>
            <x-slot name="description">Terbit {{ $item['published_at'] }}</x-slot>
            @include('filament.review360.result', ['result' => $item['result']])
        </x-filament::section>
    @endforeach
@endif
