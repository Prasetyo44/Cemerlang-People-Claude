<x-filament-panels::page>
    @php
        $guard = $this->securityGuard;
        $open = $this->openShift;
        $direction = $open ? 'out' : 'in';
    @endphp

    <x-filament::section>
        <x-slot name="heading">{{ $guard->name }}</x-slot>
        <x-slot name="description">{{ $guard->guard_code }} · {{ $guard->vendor_name }}</x-slot>

        <dl class="cp-guard-info">
            <div>
                <dt class="cp-muted">Lokasi jaga</dt>
                <dd class="cp-strong">{{ $guard->branch?->name ?? 'Belum ditetapkan HRD' }}</dd>
            </div>
            <div>
                <dt class="cp-muted">Shift</dt>
                <dd class="cp-strong">
                    {{ $guard->shift ? $guard->shift->name.' ('.substr($guard->shift->start_time, 0, 5).'–'.substr($guard->shift->end_time, 0, 5).')' : '-' }}
                </dd>
            </div>
            <div class="cp-span-2">
                <dt class="cp-muted">Status sekarang</dt>
                <dd class="cp-strong">
                    @if ($open)
                        <x-filament::badge color="success">Jaga sejak {{ $open->check_in_at->translatedFormat('j M H:i') }}</x-filament::badge>
                    @else
                        <x-filament::badge color="gray">Tidak sedang jaga</x-filament::badge>
                    @endif
                </dd>
            </div>
        </dl>

        <div
            class="cp-guard-actions"
            x-data="{
                busy: false,
                error: null,
                send(direction) {
                    this.error = null;

                    if (! navigator.geolocation) {
                        this.error = 'Browser ini tidak bisa membaca lokasi. Gunakan Chrome di HP.';

                        return;
                    }

                    this.busy = true;
                    navigator.geolocation.getCurrentPosition(
                        (position) => $wire.clock(direction, position.coords.latitude, position.coords.longitude, Math.round(position.coords.accuracy)).finally(() => this.busy = false),
                        () => {
                            this.busy = false;
                            this.error = 'Lokasi tidak bisa dibaca. Izinkan akses lokasi untuk situs ini, nyalakan GPS, lalu coba lagi.';
                        },
                        { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
                    );
                },
            }"
        >
            <x-filament::button
                size="xl"
                class="cp-full"
                :color="$direction === 'in' ? 'primary' : 'success'"
                :icon="$direction === 'in' ? 'heroicon-o-arrow-right-end-on-rectangle' : 'heroicon-o-arrow-left-start-on-rectangle'"
                x-on:click="send('{{ $direction }}')"
                x-bind:disabled="busy"
            >
                <span x-show="! busy">{{ $direction === 'in' ? 'Absen masuk' : 'Absen pulang' }}</span>
                <span x-show="busy" x-cloak>Membaca lokasi…</span>
            </x-filament::button>

            <p x-show="error" x-text="error" x-cloak class="cp-error"></p>
            <p class="cp-hint">Lokasi HP diperiksa terhadap lokasi jaga. Lupa absen? Minta HRD mencatatnya.</p>
        </div>
    </x-filament::section>

    <x-filament::section heading="Riwayat jaga">
        @forelse ($this->recent as $attendance)
            <div class="cp-guard-row">
                <div>
                    <div class="cp-strong">{{ $attendance->work_date->translatedFormat('D, j M Y') }}</div>
                    <div class="cp-muted">
                        {{ $attendance->check_in_at->format('H:i') }} – {{ $attendance->check_out_at?->format('H:i') ?? '…' }}
                        @if ($attendance->late_minutes > 0)
                            · <span class="cp-danger">terlambat {{ $attendance->late_minutes }} menit</span>
                        @endif
                    </div>
                </div>
                <div class="cp-muted">{{ $attendance->durationLabel() ?? 'Masih jaga' }}</div>
            </div>
        @empty
            <p class="cp-muted">Belum ada riwayat jaga.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
