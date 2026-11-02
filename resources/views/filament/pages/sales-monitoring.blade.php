<x-filament-panels::page>
    @if (filled(config('services.google_maps.key')))
        @assets
            <script src="https://maps.googleapis.com/maps/api/js?key={{ urlencode(config('services.google_maps.key')) }}&loading=async" async></script>
        @endassets
    @else
        @assets
            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
        @endassets
    @endif

    @php
        $teams = $this->getTeams();
        $summary = $this->getSummary();
        $date = $this->selectedDate();
        $isToday = $date->isToday();
        $googleMapsKey = config('services.google_maps.key');
    @endphp

    @if ($teams->isEmpty())
        <x-filament::section>
            <p class="cp-muted">Belum ada tim sales. Buka menu Departemen, edit departemen Sales Industri / Sales Retail, lalu nyalakan "Tim sales".</p>
        </x-filament::section>
    @else
        <div class="cp-sales-toolbar">
            <x-filament::tabs>
                @foreach ($teams as $team)
                    <x-filament::tabs.item :active="$summary && $summary['team']->id === $team->id" wire:click="selectTeam({{ $team->id }})">
                        {{ $team->name }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>

            <div class="cp-sales-date">
                <x-filament::icon-button icon="heroicon-o-chevron-left" wire:click="shiftDay(-1)" label="Hari sebelumnya" color="gray" />
                <input type="date" wire:model.live="date" max="{{ today()->toDateString() }}" class="cp-sales-date-input">
                <x-filament::icon-button icon="heroicon-o-chevron-right" wire:click="shiftDay(1)" label="Hari berikutnya" color="gray" :disabled="$isToday" />
            </div>
        </div>

        @if ($summary)
            @php($stats = $summary['stats'])
            <p class="cp-muted">
                {{ $date->translatedFormat('l, j F Y') }}
                @if ($summary['leaders'] !== []) · Atasan tim: {{ implode(', ', $summary['leaders']) }} @endif
            </p>

            <div class="cp-tax-stats">
                <div class="cp-tax-stat"><span class="cp-muted">Sudah kunjungan</span><strong>{{ $stats['visited'] }} / {{ $stats['members'] }} sales</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Kunjungan {{ $isToday ? 'hari ini' : 'hari itu' }}</span><strong>{{ $stats['visits'] }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Dapat order</span><strong>{{ $stats['orders'] }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Kunjungan 7 hari</span><strong>{{ $stats['week_visits'] }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Tindak lanjut terlambat</span><strong @class(['cp-danger' => $stats['overdue'] > 0])>{{ $stats['overdue'] }}</strong></div>
            </div>

            <x-filament::section heading="Per sales">
                <div class="cp-tax-table-wrap">
                    <table class="cp-tax-table">
                        <thead>
                            <tr>
                                <th>Sales</th>
                                <th class="num">Kunjungan</th>
                                <th class="num">Order</th>
                                <th>Jam pertama – terakhir</th>
                                <th>Kunjungan terakhir</th>
                                <th class="num">7 hari</th>
                                <th class="num">Terlambat</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($summary['rows'] as $row)
                                <tr>
                                    <td class="cp-tax-name">
                                        <div class="cp-strong">{{ $row['employee']->name }}</div>
                                        <div class="cp-muted">{{ $row['employee']->position?->name }}@if ($row['employee']->supervisor) · atasan {{ $row['employee']->supervisor->name }}@endif</div>
                                    </td>
                                    <td class="num">
                                        @if ($row['visits'] === 0)
                                            <x-filament::badge color="danger">Belum ada</x-filament::badge>
                                        @else
                                            {{ $row['visits'] }}
                                        @endif
                                    </td>
                                    <td class="num">{{ $row['orders'] }}</td>
                                    <td>{{ $row['first_at'] ? $row['first_at']->format('H:i').' – '.$row['last_at']->format('H:i') : '-' }}</td>
                                    <td>
                                        @if ($row['last_customer'])
                                            <div>{{ $row['last_customer'] }}</div>
                                            <div class="cp-muted">{{ $row['last_outcome'] }} · <a class="underline" target="_blank" href="{{ $row['map_url'] }}">lokasi</a></div>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="num">{{ $row['week_visits'] }}</td>
                                    <td class="num">
                                        @if ($row['overdue'] > 0)
                                            <span class="cp-danger">{{ $row['overdue'] }}</span>
                                        @else
                                            0
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="cp-muted">Belum ada anggota aktif di tim ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <x-filament::section heading="Peta kunjungan" :description="count($summary['points']) === 0 ? 'Belum ada kunjungan dengan lokasi GPS pada tanggal ini.' : count($summary['points']).' titik kunjungan'">
                @if (count($summary['points']) > 0)
                    <div
                        wire:key="map-{{ $summary['team']->id }}-{{ $date->toDateString() }}"
                        wire:ignore
                        class="cp-sales-map"
                        x-data="{ points: @js($summary['points']), useGoogle: @js(filled($googleMapsKey)) }"
                        x-init="
                            let tries = 0;
                            const label = point => {
                                const box = document.createElement('div');
                                const name = document.createElement('b');
                                name.textContent = point.name;
                                box.append(name, document.createElement('br'), point.customer, document.createElement('br'), point.time + ' · ' + point.outcome);
                                return box;
                            };
                            const drawGoogle = () => {
                                const map = new google.maps.Map($el, { mapTypeControl: false, streetViewControl: false });
                                const bounds = new google.maps.LatLngBounds();
                                const info = new google.maps.InfoWindow();
                                points.forEach(point => {
                                    const position = { lat: Number(point.lat), lng: Number(point.lng) };
                                    const marker = new google.maps.Marker({ position, map, title: point.name });
                                    marker.addListener('click', () => { info.setContent(label(point)); info.open({ anchor: marker, map }); });
                                    bounds.extend(position);
                                });
                                map.fitBounds(bounds, 30);
                                google.maps.event.addListenerOnce(map, 'idle', () => { if (map.getZoom() > 15) map.setZoom(15); });
                            };
                            const drawLeaflet = () => {
                                const map = L.map($el);
                                L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', { subdomains: 'abcd', maxZoom: 19, attribution: '&copy; OpenStreetMap &copy; CARTO' }).addTo(map);
                                const bounds = [];
                                points.forEach(point => {
                                    L.marker([point.lat, point.lng]).addTo(map).bindPopup(label(point));
                                    bounds.push([point.lat, point.lng]);
                                });
                                map.fitBounds(bounds, { padding: [30, 30], maxZoom: 15 });
                            };
                            const draw = () => {
                                const ready = useGoogle ? (window.google && window.google.maps && window.google.maps.Map) : window.L;
                                if (! ready) {
                                    if (++tries > 80) { $el.innerHTML = '<p class=&quot;cp-muted&quot; style=&quot;padding:1rem&quot;>Peta tidak bisa dimuat. Gunakan tautan lokasi di bawah.</p>'; return; }
                                    return setTimeout(draw, 150);
                                }
                                useGoogle ? drawGoogle() : drawLeaflet();
                            };
                            draw();
                        "
                    ></div>
                    <div class="cp-sales-points">
                        @foreach ($summary['points'] as $point)
                            <a class="cp-muted underline" target="_blank" href="{{ $point['map_url'] }}">{{ $point['time'] }} · {{ $point['name'] }} · {{ $point['customer'] }}</a>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section heading="Tindak lanjut terlambat" description="Kunjungan yang dijanjikan ditindaklanjuti tetapi tanggalnya sudah lewat dan customer belum dikunjungi lagi.">
                @if ($summary['overdue']->isEmpty())
                    <p class="cp-muted">Tidak ada. Semua tindak lanjut sudah dikerjakan.</p>
                @else
                    <div class="cp-tax-table-wrap">
                        <table class="cp-tax-table">
                            <thead>
                                <tr><th>Customer</th><th>Sales</th><th>Rencana</th><th>Janji tanggal</th><th class="num">Terlambat</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($summary['overdue'] as $visit)
                                    <tr>
                                        <td><div class="cp-strong">{{ $visit->customer_name }}</div><div class="cp-muted">{{ $visit->outcome?->getLabel() }}</div></td>
                                        <td>{{ $visit->employee?->name }}</td>
                                        <td>{{ $visit->next_action ?? '-' }}</td>
                                        <td>{{ $visit->follow_up_on->translatedFormat('j M Y') }}</td>
                                        <td class="num cp-danger">{{ (int) $visit->follow_up_on->diffInDays($date) }} hari</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
