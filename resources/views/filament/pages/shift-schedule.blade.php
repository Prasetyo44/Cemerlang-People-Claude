<x-filament-panels::page>
    @php
        $days = $this->days;
        $employees = $this->employees;
        $shifts = $this->shifts;
        $grid = $this->grid;
        $editable = $this->canEdit();
        $departments = $this->departments;
        $short = fn ($shift) => $shift ? (trim(preg_replace('/^shift\s+/i', '', $shift->name)) ?: $shift->name) : null;
        $palette = ['#f2c230', '#24221f', '#8a6d1f', '#5b7c99', '#6b8f71', '#a05a5a'];
        $colorOf = function ($shiftId) use ($shifts, $palette) {
            $index = $shifts->search(fn ($shift) => $shift->id === (int) $shiftId);

            return $index === false ? '#c9c2b3' : $palette[$index % count($palette)];
        };
    @endphp

    <style>
        .cp-sched-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .cp-sched-nav { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .cp-sched-range { font-size: 1.1rem; font-weight: 500; letter-spacing: -.01em; }
        .cp-sched-legend { display: flex; flex-wrap: wrap; gap: .5rem 1rem; font-size: .85rem; color: rgb(36 34 31 / .7); }
        .cp-sched-dot { display: inline-block; width: .65rem; height: .65rem; border-radius: 9999px; margin-right: .35rem; vertical-align: middle; flex: none; }
        .cp-sched-wrap { overflow-x: auto; margin: 0 -.25rem; }
        .cp-sched { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 1080px; }
        .cp-sched th, .cp-sched td { padding: .55rem .5rem; text-align: left; border-bottom: 1px solid rgb(36 34 31 / .06); }
        .cp-sched thead th { font-size: .8rem; font-weight: 500; color: rgb(36 34 31 / .6); white-space: nowrap; }
        .cp-sched thead th.is-today span { background: #f2c230; color: #24221f; border-radius: 9999px; padding: .15rem .55rem; }
        .cp-sched td.cp-sched-name { position: sticky; left: 0; background: #fffdf8; min-width: 11rem; max-width: 13rem; z-index: 1; }
        .cp-sched-name strong { display: block; font-weight: 500; }
        .cp-sched-name small { color: rgb(36 34 31 / .55); }
        .cp-sched-cell { display: flex; align-items: center; gap: .4rem; }
        .cp-sched-cell select { width: 100%; min-width: 7.75rem; border-radius: 9999px; border: 1px solid rgb(36 34 31 / .12); background: #fff; padding: .35rem 1.8rem .35rem .7rem; font-size: .85rem; }
        .cp-sched-cell select.is-default { color: rgb(36 34 31 / .5); }
        .cp-sched-chip { display: inline-flex; align-items: center; border-radius: 9999px; padding: .2rem .65rem; font-size: .8rem; background: rgb(36 34 31 / .05); white-space: nowrap; }
        .cp-sched-off { color: rgb(36 34 31 / .45); font-size: .85rem; }
        .cp-sched-filter select { border-radius: 9999px; border: 1px solid rgb(36 34 31 / .12); background: #fff; padding: .35rem 2rem .35rem .8rem; font-size: .9rem; }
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
                @if ($editable && count($departments) > 1)
                    <span class="cp-sched-filter">
                        <select aria-label="Departemen" wire:model.live="departmentId">
                            <option value="">Semua departemen</option>
                            @foreach ($departments as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </span>
                @endif
            </div>
            <div class="cp-sched-legend">
                @forelse ($shifts as $shift)
                    <span><span class="cp-sched-dot" style="background: {{ $colorOf($shift->id) }}"></span>{{ $shift->name }} {{ substr($shift->start_time, 0, 5) }}–{{ substr($shift->end_time, 0, 5) }}</span>
                @empty
                    <span>Belum ada shift. HRD membuatnya di menu Shift &amp; Jam Kerja.</span>
                @endforelse
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        @if ($employees->isEmpty())
            <p class="cp-sched-off">Belum ada karyawan yang jadwalnya bisa Anda atur.</p>
        @else
            <div class="cp-sched-wrap">
                <table class="cp-sched">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            @foreach ($days as $day)
                                <th @class(['is-today' => $day->isToday()])><span>{{ $day->translatedFormat('D, j M') }}</span></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($employees as $employee)
                            <tr wire:key="employee-{{ $employee->id }}">
                                <td class="cp-sched-name">
                                    <strong>{{ $employee->name }}</strong>
                                    <small>{{ $employee->nik }} · {{ $employee->department?->name ?? '-' }} · tetap: {{ $employee->shift?->name ?? 'tanpa shift' }}</small>
                                </td>
                                @foreach ($days as $day)
                                    @php
                                        $current = $grid[$employee->id.'|'.$day->toDateString()] ?? '';
                                        $defaultWorks = $employee->shift === null ? $day->isWeekday() : $employee->shift->isWorkDay($day);
                                        $defaultLabel = $defaultWorks ? 'Tetap ('.($short($employee->shift) ?? 'kerja').')' : 'Tetap (libur)';
                                        $dot = $current === '' ? ($defaultWorks && $employee->shift ? $colorOf($employee->shift->id) : 'transparent') : ($current === 'libur' ? 'transparent' : $colorOf($current));
                                    @endphp
                                    <td wire:key="cell-{{ $employee->id }}-{{ $day->toDateString() }}">
                                        <div class="cp-sched-cell">
                                            <span class="cp-sched-dot" style="background: {{ $dot }}"></span>
                                            @if ($editable)
                                                <select @class(['is-default' => $current === '']) aria-label="Shift {{ $employee->name }} {{ $day->translatedFormat('j M') }}"
                                                    wire:change="setShift({{ $employee->id }}, '{{ $day->toDateString() }}', $event.target.value)">
                                                    <option value="" @selected($current === '')>{{ $defaultLabel }}</option>
                                                    <option value="libur" @selected($current === 'libur')>Libur</option>
                                                    @foreach ($shifts as $shift)
                                                        <option value="{{ $shift->id }}" @selected($current === (string) $shift->id)>{{ $short($shift) }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif ($current === 'libur' || ($current === '' && ! $defaultWorks))
                                                <span class="cp-sched-off">Libur</span>
                                            @else
                                                <span class="cp-sched-chip">{{ $current === '' ? ($short($employee->shift) ?? 'Hari kerja') : ($short($shifts->firstWhere('id', (int) $current)) ?? 'Shift') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($editable)
                        <tfoot>
                            <tr>
                                <td class="cp-sched-name">Jumlah terjadwal</td>
                                @foreach ($days as $day)
                                    <td>
                                        @foreach ($shifts as $shift)
                                            @php
                                                $count = collect($grid)->filter(fn ($id, $key) => $id === (string) $shift->id && str_ends_with($key, '|'.$day->toDateString()))->count();
                                            @endphp
                                            @if ($count > 0)
                                                <div>{{ $shift->name }}: {{ $count }}</div>
                                            @endif
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
