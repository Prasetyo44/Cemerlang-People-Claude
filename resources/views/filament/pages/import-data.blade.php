<x-filament-panels::page>
    {{ $this->content }}

    @if ($this->result !== null)
        @php
            $rows = collect($this->result['rows']);
            $wrong = $rows->filter(fn (array $row): bool => $row['errors'] !== []);
        @endphp

        @if ($this->result['errors'] !== [])
            <x-filament::section>
                @foreach ($this->result['errors'] as $error)
                    <p class="cp-strong" style="color: var(--cp-danger, #b42318)">{{ $error }}</p>
                @endforeach
            </x-filament::section>
        @else
            <div class="cp-tax-stats">
                <div class="cp-tax-stat"><span class="cp-muted">Baris dibaca</span><strong>{{ $rows->count() }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Data baru</span><strong>{{ $rows->where('action', 'baru')->count() }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Diperbarui</span><strong>{{ $rows->where('action', 'ubah')->count() }}</strong></div>
                <div class="cp-tax-stat"><span class="cp-muted">Baris salah</span><strong>{{ $wrong->count() }}</strong></div>
            </div>

            <x-filament::section>
                <x-slot name="heading">
                    {{ $wrong->isEmpty() ? 'Semua baris benar. Klik "Simpan data" untuk menyimpan.' : 'Perbaiki baris yang salah di Excel, unggah ulang, lalu periksa lagi.' }}
                </x-slot>

                @if ($wrong->isEmpty())
                    <x-slot name="headerEnd">
                        <x-filament::button wire:click="import" wire:loading.attr="disabled" icon="heroicon-o-check">
                            Simpan data
                        </x-filament::button>
                    </x-slot>
                @endif

                <div class="cp-tax-table-wrap">
                    <table class="cp-tax-table">
                        <thead>
                            <tr>
                                <th class="num">Baris</th>
                                <th>NIK</th>
                                <th>Nama</th>
                                <th>Tindakan</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($wrong->isEmpty() ? $rows : $wrong->concat($rows->diffKeys($wrong)) as $row)
                                <tr>
                                    <td class="num">{{ $row['line'] }}</td>
                                    <td class="cp-tax-name">{{ $row['nik'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    <td>
                                        <x-filament::badge :color="$row['action'] === 'baru' ? 'success' : 'info'">
                                            {{ $row['action'] === 'baru' ? 'Baru' : 'Ubah' }}
                                        </x-filament::badge>
                                    </td>
                                    <td>
                                        @if ($row['errors'] === [])
                                            <span class="cp-muted">Benar</span>
                                        @else
                                            @foreach ($row['errors'] as $error)
                                                <div style="color: var(--cp-danger, #b42318)">{{ $error }}</div>
                                            @endforeach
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
