<div class="space-y-2">
    @forelse ($permits as $permit)
        <div class="rounded-lg border border-gray-200 px-3 py-2 dark:border-white/10">
            <div class="font-medium">{{ $permit->employee?->name }} <span class="text-sm text-gray-500">· {{ $permit->employee?->department?->name }}</span></div>
            <div class="text-sm text-gray-600 dark:text-gray-300">{{ $permit->kind->getLabel() }} · {{ $permit->code }} · {{ $permit->start_date->translatedFormat('j M') }}@if (! $permit->end_date->isSameDay($permit->start_date)) – {{ $permit->end_date->translatedFormat('j M') }}@endif</div>
            <div class="text-sm text-gray-500">{{ $permit->reason }}</div>
        </div>
    @empty
        <p class="text-sm text-gray-500">Tidak ada izin keluar atau dinas luar yang disetujui untuk hari ini.</p>
    @endforelse
</div>
