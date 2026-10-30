@php($gradientId = 'cp-mark-'.\Illuminate\Support\Str::random(8))
{{-- Tanda logo Cemerlang People: huruf C dengan bintang kecil ("cemerlang" = bersinar). --}}
<svg {{ $attributes->merge(['viewBox' => '0 0 40 40', 'xmlns' => 'http://www.w3.org/2000/svg', 'aria-hidden' => 'true']) }}>
    <defs>
        <linearGradient id="{{ $gradientId }}" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#a51d47"/>
            <stop offset="1" stop-color="#6d0f2b"/>
        </linearGradient>
    </defs>
    <rect width="40" height="40" rx="11" fill="url(#{{ $gradientId }})"/>
    <path d="M27.5 13.2a10 10 0 1 0 0 13.6" fill="none" stroke="#fff" stroke-width="4.2" stroke-linecap="round"/>
    <path d="M29.5 16.2l1.15 2.65 2.65 1.15-2.65 1.15-1.15 2.65-1.15-2.65-2.65-1.15 2.65-1.15z" fill="#f6c453"/>
</svg>
