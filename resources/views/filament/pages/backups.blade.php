<x-filament-panels::page>
    @php($backups = $this->getBackups())

    <x-filament::section>
        @if ($backups->isEmpty())
            <p class="cp-muted">Belum ada cadangan. Klik "Buat cadangan sekarang", atau tunggu cadangan otomatis malam ini.</p>
        @else
            <div class="cp-backup-list">
                @foreach ($backups as $backup)
                    <div class="cp-backup-row">
                        <div>
                            <div class="cp-strong">{{ $backup['created_at']->translatedFormat('l, j F Y · H:i') }}</div>
                            <div class="cp-muted">{{ $backup['name'] }} · {{ \Illuminate\Support\Number::fileSize($backup['size'], 1) }}</div>
                        </div>
                        <x-filament::button tag="a" :href="route('backups.download', $backup['name'])" icon="heroicon-o-arrow-down-tray" color="gray" size="sm">
                            Unduh
                        </x-filament::button>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
