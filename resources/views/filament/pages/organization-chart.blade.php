<x-filament-panels::page>
    <style>
        .cp-org-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
        .cp-org-tabs { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: 9999px; background: rgb(36 34 31 / .06); }
        .cp-org-tabs button { padding: .45rem 1rem; border-radius: 9999px; font-size: .9rem; color: rgb(36 34 31 / .7); }
        .cp-org-tabs button.is-active { background: #24221f; color: #fff; }
        .cp-org-tools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .cp-org-tools select { border-radius: 9999px; border: 1px solid rgb(36 34 31 / .12); padding: .45rem 2rem .45rem 1rem; font-size: .9rem; background-color: #fffdf8; }
        .cp-org-tools .cp-org-link { font-size: .85rem; color: rgb(36 34 31 / .65); text-decoration: underline; text-underline-offset: 3px; }
        .cp-org-panel { background: var(--cp-card, #fffdf8); border-radius: 1.5rem; padding: 1.25rem; box-shadow: 0 1px 2px rgb(36 34 31 / .04), 0 12px 32px -18px rgb(36 34 31 / .22); overflow-x: auto; }
        .cp-org-list { list-style: none; margin: 0; padding-left: 1.6rem; border-left: 1px dashed rgb(36 34 31 / .18); margin-left: 1.2rem; }
        .cp-org-root { list-style: none; margin: 0; padding: 0; }
        .cp-org-item { position: relative; padding: .3rem 0; }
        .cp-org-list > .cp-org-item::before { content: ''; position: absolute; left: -1.6rem; top: 1.65rem; width: 1.4rem; border-top: 1px dashed rgb(36 34 31 / .18); }
        .cp-org-item summary { list-style: none; cursor: pointer; display: inline-block; }
        .cp-org-item summary::-webkit-details-marker { display: none; }
        .cp-org-card { display: inline-flex; align-items: center; gap: .7rem; min-width: 16rem; max-width: 28rem; padding: .55rem .9rem .55rem .55rem; border-radius: 1rem; background: #fff; border: 1px solid rgb(36 34 31 / .08); transition: border-color .2s, box-shadow .2s; }
        .cp-org-item summary:hover .cp-org-card { border-color: #f2c230; box-shadow: 0 6px 18px -12px rgb(36 34 31 / .35); }
        .cp-org-card.is-lead { border-left: 3px solid #f2c230; }
        .cp-org-card.is-top { border-left: 3px solid #ae2a24; }
        .cp-org-card.is-dept { border-left: 3px solid #24221f; }
        .cp-org-avatar { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 2.4rem; height: 2.4rem; border-radius: 9999px; background: #fbe7a1; color: #24221f; font-weight: 600; font-size: .8rem; object-fit: cover; }
        .cp-org-text { display: flex; flex-direction: column; min-width: 0; }
        .cp-org-name { font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cp-org-meta { font-size: .8rem; color: rgb(36 34 31 / .6); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cp-org-count { margin-left: auto; flex: none; min-width: 1.8rem; padding: .1rem .5rem; border-radius: 9999px; background: rgb(36 34 31 / .06); font-size: .8rem; text-align: center; }
        details[open] > summary .cp-org-count { background: #24221f; color: #fff; }
        .cp-org-warn { border-radius: 1.25rem; padding: 1rem 1.25rem; background: #fff7e0; border: 1px solid #f2c230; font-size: .9rem; }
        .cp-org-warn ul { margin-top: .35rem; padding-left: 1.1rem; list-style: disc; }
        .cp-org-summary { font-size: .9rem; color: rgb(36 34 31 / .65); }
        @media (max-width: 640px) { .cp-org-card { min-width: 13rem; } .cp-org-list { padding-left: 1rem; margin-left: .8rem; } .cp-org-list > .cp-org-item::before { left: -1rem; width: .8rem; } }
    </style>

    <div class="cp-org-bar">
        <div class="cp-org-tabs" role="tablist">
            <button type="button" wire:click="setMode('orang')" @class(['is-active' => $mode === 'orang'])>Per orang</button>
            <button type="button" wire:click="setMode('departemen')" @class(['is-active' => $mode === 'departemen'])>Per departemen</button>
        </div>
        <div class="cp-org-tools">
            @if ($mode === 'orang')
                <select wire:model.live="departmentId" aria-label="Departemen">
                    <option value="">Semua departemen</option>
                    @foreach ($this->departmentOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            <a href="#" class="cp-org-link" onclick="event.preventDefault(); document.querySelectorAll('.cp-org-panel details').forEach(d => d.open = true)">Buka semua</a>
            <a href="#" class="cp-org-link" onclick="event.preventDefault(); document.querySelectorAll('.cp-org-panel details').forEach(d => d.open = false)">Tutup semua</a>
        </div>
    </div>

    @if ($this->missingSupervisor !== [])
        <div class="cp-org-warn">
            <strong>{{ count($this->missingSupervisor) }} karyawan belum punya atasan langsung</strong>, jadi tampil terpisah di puncak bagan.
            Lengkapi kolom Atasan langsung di Data Karyawan (hanya HRD yang melihat pesan ini).
            <ul>
                @foreach (array_slice($this->missingSupervisor, 0, 8) as $person)
                    <li>{{ $person['name'] }} ({{ $person['nik'] }}) · {{ $person['position'] ?? '-' }} · {{ $person['department'] ?? '-' }}</li>
                @endforeach
                @if (count($this->missingSupervisor) > 8)
                    <li>dan {{ count($this->missingSupervisor) - 8 }} lainnya</li>
                @endif
            </ul>
        </div>
    @endif

    <div class="cp-org-panel" wire:key="org-{{ $mode }}-{{ $departmentId }}">
        @if ($mode === 'orang')
            @php($people = $this->people)
            <p class="cp-org-summary" style="margin-bottom: .75rem">{{ $people['total'] }} karyawan aktif. Klik nama untuk membuka atau menutup bawahannya; angka di kanan = jumlah orang di bawahnya.</p>
            @if ($people['roots'] === [])
                <p>Belum ada karyawan aktif di departemen ini.</p>
            @else
                <ul class="cp-org-root">
                    @foreach ($people['roots'] as $node)
                        @include('filament.pages.partials.org-person', ['node' => $node, 'depth' => 0])
                    @endforeach
                </ul>
            @endif
        @else
            <p class="cp-org-summary" style="margin-bottom: .75rem">Susunan dari Induk departemen di menu Departemen. Di bawah nama: jabatan tertinggi di departemen itu. Angka = karyawan aktif termasuk sub-departemen.</p>
            <ul class="cp-org-root">
                @foreach ($this->departmentTree as $node)
                    @include('filament.pages.partials.org-department', ['node' => $node, 'depth' => 0])
                @endforeach
            </ul>
        @endif
    </div>
</x-filament-panels::page>
