<x-filament-panels::page>
    @php
        $days = $this->days;
        $guards = $this->guards;
        $shifts = $this->shifts;
        $grid = $this->grid;
        $editable = $this->canEdit();
        $palette = ['#f2c230', '#24221f', '#8a6d1f', '#5b7c99', '#6b8f71', '#a05a5a'];
        $shortName = fn ($shift) => trim(preg_replace('/^security\s+/i', '', $shift->name)) ?: $shift->name;
        $colorOf = function ($shiftId) use ($shifts, $palette) {
            $index = $shifts->search(fn ($shift) => $shift->id === $shiftId);

            return $index === false ? '#c9c2b3' : $palette[$index % count($palette)];
        };
    @endphp

    <style>
        .cp-sched-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .cp-sched-nav { display: flex; align-items: center; gap: .5rem; }
        .cp-sched-range { font-size: 1.1rem; font-weight: 500; letter-spacing: -.01em; }
        .cp-sched-legend { display: flex; flex-wrap: wrap; gap: .5rem 1rem; font-size: .85rem; color: rgb(36 34 31 / .7); }
        .cp-sched-dot { display: inline-block; width: .65rem; height: .65rem; border-radius: 9999px; margin-right: .35rem; vertical-align: middle; }
        .cp-sched-wrap { overflow-x: auto; margin: 0 -.25rem; }
        .cp-sched { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 860px; }
        .cp-sched th, .cp-sched td { padding: .55rem .5rem; text-align: left; border-bottom: 1px solid rgb(36 34 31 / .06); }
        .cp-sched thead th { font-size: .8rem; font-weight: 500; color: rgb(36 34 31 / .6); white-space: nowrap; }
        .cp-sched thead th.is-today { color: #24221f; }
        .cp-sched thead th.is-today span { background: #f2c230; border-radius: 9999px; padding: .15rem .55rem; }
        .cp-sched td.cp-sched-name { position: sticky; left: 0; background: #fffdf8; min-width: 12rem; }
        .cp-sched-name strong { display: block; font-weight: 500; }
        .cp-sched-name small { color: rgb(36 34 31 / .55); }
        .cp-sched-cell { display: flex; align-items: center; gap: .4rem; }
        .cp-sched-cell select { width: 100%; min-width: 6.5rem; border-radius: 9999px; border: 1px solid rgb(36 34 31 / .12); background: #fff; padding: .35rem 1.8rem .35rem .7rem; font-size: .85rem; }
        .cp-sched-chip { display: inline-flex; align-items: center; border-radius: 9999px; padding: .2rem .65rem; font-size: .8rem; background: rgb(36 34 31 / .05); white-space: nowrap; }
        .cp-sched-off { color: rgb(36 34 31 / .4); font-size: .85rem; }
        .cp-sched tfoot td { font-size: .8rem; color: rgb(36 34 31 / .6); border-bottom: 0; }
        .dark .cp-sched td.cp-sched-name { background: rgb(24 24 27); }
    </style>

    <x-filament::section>
        <div class="cp-sched-bar">
            <div class="cp-sched-nav">
                <x-filament::icon-button icon="heroicon-o-chevron-left" wire:click="previousWeek" label="Minggu sebelumnya" />
                <span class="cp-sched-range">{{ $days[0]->translatedFormat('j M') }} – {{ $days[6]->translatedFormat('j M Y') }}</span>
                <x-filament::icon-button icon="heroicon-o-chevron-right" wire:click="nextWeek" label="Minggu berikutnya" />
                <x-filament::button size="sm" color="gray" wire:click="thisWeek">Minggu ini</x-filament::button>
            </div>
            <div class="cp-sched-legend">
                @forelse ($shifts as $shift)
                    <span><span class="cp-sched-dot" style="background: {{ $colorOf($shift->id) }}"></span>{{ $shift->name }} {{ substr($shift->start_time, 0, 5) }}–{{ substr($shift->end_time, 0, 5) }}</span>
                @empty
                    <span>Belum ada shift security. HRD membuatnya di menu Shift &amp; Jam Kerja dan mencentang "Shift security".</span>
                @endforelse
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        @if ($guards->isEmpty())
            <p class="cp-sched-off">Belum ada petugas security aktif.</p>
        @else
            <div class="cp-sched-wrap">
                <table class="cp-sched">
                    <thead>
                        <tr>
                            <th>Petugas</th>
                            @foreach ($days as $day)
                                <th @class(['is-today' => $day->isToday()])><span>{{ $day->translatedFormat('D, j M') }}</span></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($guards as $guard)
                            <tr wire:key="guard-{{ $guard->id }}">
                                <td class="cp-sched-name">
                                    <strong>{{ $guard->name }}</strong>
                                    <small>{{ $guard->guard_code }}@if ($guard->is_squad_leader) · Danru @endif @if ($guard->branch) · {{ $guard->branch->name }} @endif</small>
                                </td>
                                @foreach ($days as $day)
                                    @php
                                        $current = $grid[$guard->id.'|'.$day->toDateString()] ?? null;
                                    @endphp
                                    <td wire:key="cell-{{ $guard->id }}-{{ $day->toDateString() }}">
                                        <div class="cp-sched-cell">
                                            <span class="cp-sched-dot" style="background: {{ $current ? $colorOf($current) : 'transparent' }}"></span>
                                            @if ($editable)
                                                <select aria-label="Shift {{ $guard->name }} {{ $day->translatedFormat('j M') }}"
                                                    wire:change="setShift({{ $guard->id }}, '{{ $day->toDateString() }}', $event.target.value)">
                                                    <option value="">Libur</option>
                                                    @foreach ($shifts as $shift)
                                                        <option value="{{ $shift->id }}" @selected($current === $shift->id)>{{ $shortName($shift) }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif ($current)
                                                <span class="cp-sched-chip">{{ $shifts->firstWhere('id', $current) ? $shortName($shifts->firstWhere('id', $current)) : 'Shift' }}</span>
                                            @else
                                                <span class="cp-sched-off">Libur</span>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="cp-sched-name">Jumlah jaga</td>
                            @foreach ($days as $day)
                                <td>
                                    @foreach ($shifts as $shift)
                                        @php
                                            $count = collect($grid)->filter(fn ($id, $key) => $id === $shift->id && str_ends_with($key, '|'.$day->toDateString()))->count();
                                        @endphp
                                        @if ($count > 0)
                                            <div>{{ $shortName($shift) }}: {{ $count }}</div>
                                        @endif
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
