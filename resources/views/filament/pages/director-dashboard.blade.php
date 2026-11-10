<x-filament-panels::page>
    @php
        $data = $this->summary();
        $rupiah = fn (int|float $amount): string => 'Rp'.number_format((float) $amount, 0, ',', '.');
        $number = fn (int|float $value): string => number_format((float) $value, 0, ',', '.');
        $headcount = $data['headcount'];
        $today = $data['today'];
        $attendance = $data['attendance'];
        $overtime = $data['overtime'];
        $payroll = $data['payroll'];
        $trend = $data['payroll_trend'];
        $contracts = $data['contracts'];
        $pipeline = $data['pipeline'];
        $trendMax = max(1, (int) collect($trend)->max('gross'));
    @endphp

    <x-filament::section>
        <div class="cp-thr-toolbar">
            <label class="cp-thr-field">
                <span class="cp-muted">Bulan</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="month">
                        @foreach ($this->monthOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Karyawan</x-slot>
        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Karyawan aktif</span><strong>{{ $number($headcount['active']) }}</strong>
                <span class="cp-muted">@foreach ($headcount['by_type'] as $type => $total){{ $type }} {{ $total }}@if (! $loop->last) · @endif @endforeach</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Masuk bulan ini</span><strong>{{ $number($headcount['joined']) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Keluar bulan ini</span><strong>{{ $number($headcount['left']) }}</strong>
                <span class="cp-muted">{{ $pipeline['exits_open'] }} proses keluar masih berjalan</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Hari ini</span><strong>{{ $number($today['present']) }} hadir</strong>
                <span class="cp-muted">{{ $today['late'] }} terlambat · {{ $today['away'] }} cuti/izin/sakit · {{ $today['absent'] }} alpa · {{ $today['not_yet'] }} belum absen</span></div>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Kehadiran sebulan</x-slot>
        <x-slot name="description">Departemen dengan tepat waktu paling rendah ada di atas.</x-slot>
        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Hari hadir</span><strong>{{ $number($attendance['present']) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Terlambat</span><strong>{{ $number($attendance['late']) }}×</strong><span class="cp-muted">total {{ $number($attendance['late_minutes']) }} menit</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Alpa</span><strong>{{ $number($attendance['absent']) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Tepat waktu</span><strong>{{ $attendance['on_time_rate'] === null ? '-' : str_replace('.', ',', (string) $attendance['on_time_rate']).'%' }}</strong></div>
        </div>
        @if ($attendance['departments'] !== [])
            <div class="cp-tax-table-wrap" style="margin-top: 1rem">
                <table class="cp-tax-table">
                    <thead><tr><th>Departemen</th><th class="num">Hadir</th><th class="num">Terlambat</th><th class="num">Menit terlambat</th><th class="num">Alpa</th><th class="num">Tepat waktu</th></tr></thead>
                    <tbody>
                        @foreach ($attendance['departments'] as $row)
                            <tr>
                                <td class="cp-tax-name">{{ $row['name'] }}</td>
                                <td class="num">{{ $number($row['present']) }}</td>
                                <td class="num">{{ $number($row['late']) }}</td>
                                <td class="num">{{ $number($row['late_minutes']) }}</td>
                                <td class="num">{{ $number($row['absent']) }}</td>
                                <td class="num">{{ $row['on_time_rate'] === null ? '-' : str_replace('.', ',', (string) $row['on_time_rate']).'%' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Biaya gaji dan lembur</x-slot>
        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Gaji kotor bulanan</span><strong>{{ $rupiah($payroll['monthly_gross']) }}</strong><span class="cp-muted">diterima bersih {{ $rupiah($payroll['monthly_net']) }}</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Upah Harian Lepas</span><strong>{{ $rupiah($payroll['weekly_gross']) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">BPJS bagian perusahaan</span><strong>{{ $rupiah($payroll['company_bpjs']) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Total biaya tenaga kerja</span><strong>{{ $rupiah($payroll['total_cost']) }}</strong><span class="cp-muted">{{ $payroll['employees'] }} orang digaji</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Biaya lembur (SPL)</span><strong>{{ $rupiah($overtime['total']) }}</strong><span class="cp-muted">{{ str_replace('.', ',', (string) $overtime['hours']) }} jam · {{ $overtime['count'] }} lembur</span></div>
        </div>

        <div class="cp-dash-grid" style="margin-top: 1rem">
            <div>
                <p class="cp-muted" style="margin-bottom: .5rem">Gaji kotor 6 bulan terakhir</p>
                <div class="cp-dash-bars">
                    @foreach ($trend as $point)
                        <div class="cp-dash-bar" title="{{ $point['month'] }}: {{ $rupiah($point['gross']) }}">
                            <span class="cp-dash-bar-value">{{ $point['gross'] > 0 ? number_format($point['gross'] / 1_000_000, 1, ',', '.').' jt' : '-' }}</span>
                            <span class="cp-dash-bar-fill" style="height: {{ max(2, round($point['gross'] / $trendMax * 100)) }}%"></span>
                            <span class="cp-muted">{{ $point['month'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="cp-muted" style="margin-bottom: .5rem">Lembur terbesar bulan ini</p>
                @if ($overtime['top'] === [])
                    <p class="cp-muted">Belum ada lembur.</p>
                @else
                    <div class="cp-tax-table-wrap">
                        <table class="cp-tax-table">
                            <thead><tr><th>Karyawan</th><th class="num">Jam</th><th class="num">Biaya</th></tr></thead>
                            <tbody>
                                @foreach ($overtime['top'] as $row)
                                    <tr><td class="cp-tax-name">{{ $row['name'] }}<span class="cp-muted" style="display:block">{{ $row['department'] ?? '-' }}</span></td>
                                        <td class="num">{{ str_replace('.', ',', (string) round($row['hours'], 1)) }}</td><td class="num">{{ $rupiah($row['total']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        @if ($payroll['runs'] !== [])
            <div class="cp-tax-table-wrap" style="margin-top: 1rem">
                <table class="cp-tax-table">
                    <thead><tr><th>Penggajian</th><th>Periode</th><th>Status</th><th class="num">Gaji kotor</th></tr></thead>
                    <tbody>
                        @foreach ($payroll['runs'] as $run)
                            <tr><td class="cp-tax-name">{{ $run['code'] }}</td><td>{{ $run['label'] }}</td><td>{{ $run['status'] }}</td><td class="num">{{ $rupiah($run['gross']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Kontrak, rekrutmen, dan karyawan keluar</x-slot>
        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Kontrak menunggu tanda tangan Direksi</span><strong>{{ $contracts['awaiting_signature'] }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Kontrak menunggu tanda tangan karyawan</span><strong>{{ $contracts['awaiting_employee'] }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Lamaran masuk bulan ini</span><strong>{{ $pipeline['applications'] }}</strong><span class="cp-muted">{{ $pipeline['in_process'] }} pelamar masih diproses</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Pelamar diterima bulan ini</span><strong>{{ $pipeline['hired'] }}</strong></div>
        </div>

        <p class="cp-muted" style="margin: 1rem 0 .5rem">Kontrak yang habis dalam 30 hari</p>
        @if ($contracts['expiring']->isEmpty())
            <p class="cp-muted">Tidak ada.</p>
        @else
            <div class="cp-tax-table-wrap">
                <table class="cp-tax-table">
                    <thead><tr><th>Karyawan</th><th>Departemen</th><th>Jabatan</th><th class="num">Kontrak habis</th></tr></thead>
                    <tbody>
                        @foreach ($contracts['expiring'] as $employee)
                            <tr>
                                <td class="cp-tax-name">{{ $employee->name }}</td>
                                <td>{{ $employee->department?->name ?? '-' }}</td>
                                <td>{{ $employee->position?->name ?? '-' }}</td>
                                <td class="num">{{ $employee->contract_end_date?->translatedFormat('j M Y') }} ({{ (int) today()->diffInDays($employee->contract_end_date) }} hari lagi)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
