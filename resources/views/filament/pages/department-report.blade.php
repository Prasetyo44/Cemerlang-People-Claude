@use('App\Filament\Pages\DepartmentReport')
@use('App\Services\DepartmentPerformance')
<x-filament-panels::page>
    @php
        $department = $this->department();
        $departments = $this->departments();
        $percent = fn (?float $value): string => $value === null ? '-' : str_replace('.', ',', (string) round($value, 1)).'%';
        $statusClass = fn (string $status): string => 'is-'.$status;
    @endphp

    <x-filament::section>
        <div class="cp-thr-toolbar">
            @if ($department !== null && $departments->count() > 1)
                <x-filament::button color="gray" icon="heroicon-o-arrow-left" wire:click="openDepartment(null)">Semua departemen</x-filament::button>
            @endif
            @if ($departments->count() > 1)
                <label class="cp-thr-field">
                    <span class="cp-muted">Departemen</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="departmentId">
                            <option value="">Semua departemen</option>
                            @foreach ($departments as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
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

    @if ($department === null)
        @php
            $overview = $this->overview();
            $scored = collect($overview)->filter(fn (array $row): bool => $row['score'] !== null);
            $ranking = collect($overview)->sortByDesc(fn (array $row): float => $row['score'] ?? -1)->values();
        @endphp

        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Rata-rata nilai departemen</span><strong>{{ $percent($scored->isEmpty() ? null : round($scored->avg('score'), 1)) }}</strong><span class="cp-muted">{{ $scored->count() }} dari {{ count($overview) }} departemen sudah ada data</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Tercapai</span><strong class="cp-kpi-text is-tercapai">{{ $scored->where('status', DepartmentPerformance::STATUS_ACHIEVED)->count() }}</strong><span class="cp-muted">departemen</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Hampir</span><strong class="cp-kpi-text is-hampir">{{ $scored->where('status', DepartmentPerformance::STATUS_NEAR)->count() }}</strong><span class="cp-muted">departemen</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Kurang</span><strong class="cp-kpi-text is-kurang">{{ $scored->where('status', DepartmentPerformance::STATUS_BELOW)->count() }}</strong><span class="cp-muted">departemen</span></div>
        </div>

        <x-filament::section>
            <x-slot name="heading">Peringkat departemen</x-slot>
            <x-slot name="description">Garis tipis = target 100%.</x-slot>
            <div class="cp-kpi-ranking">
                @foreach ($ranking as $row)
                    <button type="button" class="cp-kpi-rank-row" wire:click="openDepartment({{ $row['department']->id }})">
                        <span class="cp-kpi-rank-name">{{ $row['department']->name }}</span>
                        <span class="cp-kpi-rank-track">
                            <span class="cp-kpi-rank-fill {{ $statusClass($row['status']) }}" style="width: {{ min(100, ($row['score'] ?? 0) / 120 * 100) }}%"></span>
                            <span class="cp-kpi-rank-goal"></span>
                        </span>
                        <span class="cp-kpi-rank-value">{{ $percent($row['score']) }}</span>
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        {{-- Di HP hanya 6 kartu pertama yang tampil supaya halaman tidak terlalu panjang; sisanya lewat tombol "Tampilkan semua". --}}
        <div x-data="{ showAll: false }">
        <div class="cp-kpi-cards" x-bind:class="{ 'is-collapsed': ! showAll }">
            @foreach ($overview as $row)
                @php
                    $trend = $row['trend'];
                    $trendScores = array_column($trend, 'score');
                @endphp
                <button type="button" class="cp-kpi-card" wire:click="openDepartment({{ $row['department']->id }})">
                    <span class="cp-kpi-card-head">
                        <span class="cp-kpi-card-name">{{ $row['department']->name }}</span>
                        <span class="cp-kpi-badge {{ $statusClass($row['status']) }}">{{ DepartmentPerformance::statusLabel($row['status']) }}</span>
                    </span>
                    <strong class="cp-kpi-card-score">{{ $percent($row['score']) }}</strong>
                    <span class="cp-muted">{{ $row['filled'] }}/{{ $row['total'] }} KPI ada angkanya @if ($row['below'] > 0) · <span class="cp-kpi-text is-kurang">{{ $row['below'] }} kurang</span>@endif</span>
                    <span class="cp-kpi-spark">
                        @include('filament.pages.partials.kpi-trend-chart', [
                            'labels' => array_column($trend, 'month'),
                            'values' => $trendScores,
                            'reference' => array_fill(0, count($trend), 100.0),
                            'format' => fn ($value): string => str_replace('.', ',', (string) round($value)).'%',
                            'ariaLabel' => 'Tren nilai '.$row['department']->name,
                            'compact' => true,
                        ])
                    </span>
                </button>
            @endforeach
        </div>
        @if (count($overview) > 6)
            <div class="cp-kpi-more">
                <x-filament::button color="gray" x-on:click="showAll = ! showAll">
                    <span x-show="! showAll">Tampilkan semua {{ count($overview) }} departemen</span>
                    <span x-show="showAll" x-cloak>Tampilkan lebih sedikit</span>
                </x-filament::button>
            </div>
        @endif
        </div>

        @if ($overview === [])
            <x-filament::section><p class="cp-muted">Belum ada departemen.</p></x-filament::section>
        @endif
    @else
        @php
            $report = $this->report();
            $rows = collect($report['rows']);
            $trend = $this->trend();
            $canTargets = $this->canEditTargets();
            $canActuals = $this->canEditActuals();
        @endphp

        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Nilai {{ $department->name }}</span><strong class="cp-kpi-text {{ $statusClass($report['status']) }}">{{ $percent($report['score']) }}</strong><span class="cp-muted">{{ DepartmentPerformance::statusLabel($report['status']) }} · {{ $this->period()->translatedFormat('F Y') }}</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">KPI tercapai</span><strong class="cp-kpi-text is-tercapai">{{ $rows->where('status', DepartmentPerformance::STATUS_ACHIEVED)->count() }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">KPI hampir</span><strong class="cp-kpi-text is-hampir">{{ $rows->where('status', DepartmentPerformance::STATUS_NEAR)->count() }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">KPI kurang</span><strong class="cp-kpi-text is-kurang">{{ $rows->where('status', DepartmentPerformance::STATUS_BELOW)->count() }}</strong><span class="cp-muted">{{ $rows->where('status', DepartmentPerformance::STATUS_EMPTY)->count() }} belum ada angka</span></div>
        </div>

        @if ($rows->isEmpty())
            <x-filament::section>
                <p class="cp-muted">Departemen ini belum punya KPI. Direksi atau Tim IT bisa menambahkannya di menu Pengaturan → KPI Departemen (ada tombol "Pasang contoh KPI").</p>
            </x-filament::section>
        @else
            <div class="cp-dash-grid">
                <x-filament::section>
                    <x-slot name="heading">Tren nilai departemen</x-slot>
                    <x-slot name="description">6 bulan terakhir. Garis putus-putus = target 100%.</x-slot>
                    @include('filament.pages.partials.kpi-trend-chart', [
                        'labels' => array_column($trend, 'month'),
                        'values' => array_column($trend, 'score'),
                        'reference' => array_fill(0, count($trend), 100.0),
                        'format' => fn ($value): string => str_replace('.', ',', (string) round($value, 1)).'%',
                        'ariaLabel' => 'Tren nilai '.$department->name,
                    ])
                </x-filament::section>
                <x-filament::section>
                    <x-slot name="heading">Pencapaian per KPI</x-slot>
                    <x-slot name="description">Realisasi dibanding target bulan ini.</x-slot>
                    <div class="cp-kpi-ranking">
                        @foreach ($rows as $row)
                            <div class="cp-kpi-rank-row is-static">
                                <span class="cp-kpi-rank-name">{{ $row['kpi']->name }}</span>
                                <span class="cp-kpi-rank-track">
                                    <span class="cp-kpi-rank-fill {{ $statusClass($row['status']) }}" style="width: {{ min(100, ($row['achievement'] ?? 0) / 120 * 100) }}%"></span>
                                    <span class="cp-kpi-rank-goal"></span>
                                </span>
                                <span class="cp-kpi-rank-value">{{ $percent($row['achievement']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>

            <x-filament::section>
                <x-slot name="heading">Target dan realisasi {{ $this->period()->translatedFormat('F Y') }}</x-slot>
                <x-slot name="description">
                    @if ($canTargets && $canActuals)
                        Isi target dan realisasi, lalu tekan Simpan. KPI bertanda "otomatis" dihitung sendiri dari data aplikasi.
                    @elseif ($canActuals)
                        Isi realisasi bulan ini lalu tekan Simpan. Target diatur Direksi.
                    @else
                        Hanya bisa dilihat.
                    @endif
                </x-slot>
                @if ($canTargets || $canActuals)
                    <x-slot name="headerEnd">
                        <div class="cp-thr-buttons">
                            @if ($canTargets)
                                <x-filament::button color="gray" icon="heroicon-o-document-duplicate" wire:click="copyPreviousTargets">Salin target bulan lalu</x-filament::button>
                            @endif
                            <x-filament::button icon="heroicon-o-check" wire:click="save" wire:loading.attr="disabled">Simpan</x-filament::button>
                        </div>
                    </x-slot>
                @endif

                <div class="cp-tax-table-wrap">
                    <table class="cp-tax-table cp-kpi-table">
                        <thead>
                            <tr>
                                <th>KPI</th>
                                <th class="num">Target</th>
                                <th class="num">Realisasi</th>
                                <th>Pencapaian</th>
                                <th>6 bulan</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $kpi = $row['kpi'];
                                    $history = $this->kpiTrend($kpi);
                                    $historyMax = max(1, (float) collect($history)->flatMap(fn (array $point): array => [$point['target'], $point['actual']])->filter()->max());
                                @endphp
                                <tr wire:key="kpi-{{ $kpi->id }}">
                                    <td class="cp-kpi-name">
                                        <strong>{{ $kpi->name }}</strong>
                                        <span class="cp-muted">{{ $kpi->unit }} · {{ $kpi->direction->getLabel() }}@if ($kpi->weight > 1) · bobot {{ $kpi->weight }}@endif</span>
                                        @if ($row['automatic'])
                                            <span class="cp-kpi-auto">otomatis</span>
                                        @endif
                                    </td>
                                    <td class="num">
                                        @if ($canTargets)
                                            <x-filament::input.wrapper class="cp-kpi-input" :suffix="$kpi->unit === 'Rp' ? null : $kpi->unit" :prefix="$kpi->unit === 'Rp' ? 'Rp' : null">
                                                <x-filament::input type="text" inputmode="decimal" wire:model="targets.{{ $kpi->id }}" />
                                            </x-filament::input.wrapper>
                                        @else
                                            {{ DepartmentReport::formatValue($row['target'], $kpi->unit) }}
                                        @endif
                                    </td>
                                    <td class="num">
                                        @if ($canActuals && ! $row['automatic'])
                                            <x-filament::input.wrapper class="cp-kpi-input" :suffix="$kpi->unit === 'Rp' ? null : $kpi->unit" :prefix="$kpi->unit === 'Rp' ? 'Rp' : null">
                                                <x-filament::input type="text" inputmode="decimal" wire:model="actuals.{{ $kpi->id }}" />
                                            </x-filament::input.wrapper>
                                        @else
                                            {{ DepartmentReport::formatValue($row['actual'], $kpi->unit) }}
                                        @endif
                                        @if ($row['filled_by'])
                                            <span class="cp-muted cp-kpi-by">oleh {{ $row['filled_by'] }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="cp-kpi-badge {{ $statusClass($row['status']) }}">{{ $percent($row['achievement']) }} · {{ DepartmentPerformance::statusLabel($row['status']) }}</span>
                                    </td>
                                    <td>
                                        <span class="cp-kpi-mini" title="Batang = realisasi, garis = target">
                                            @foreach ($history as $point)
                                                <span class="cp-kpi-mini-col" title="{{ $point['month'] }}: realisasi {{ DepartmentReport::formatValue($point['actual'], $kpi->unit) }}, target {{ DepartmentReport::formatValue($point['target'], $kpi->unit) }}">
                                                    <span class="cp-kpi-mini-bar" style="height: {{ $point['actual'] === null ? 0 : max(4, round($point['actual'] / $historyMax * 100)) }}%"></span>
                                                    @if ($point['target'] !== null)
                                                        <span class="cp-kpi-mini-goal" style="bottom: {{ round($point['target'] / $historyMax * 100) }}%"></span>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </span>
                                    </td>
                                    <td>
                                        @if ($canActuals)
                                            <x-filament::input.wrapper class="cp-kpi-note">
                                                <x-filament::input type="text" maxlength="500" placeholder="Penjelasan bila kurang" wire:model="notes.{{ $kpi->id }}" />
                                            </x-filament::input.wrapper>
                                        @else
                                            <span class="cp-muted">{{ $row['note'] ?? '-' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
