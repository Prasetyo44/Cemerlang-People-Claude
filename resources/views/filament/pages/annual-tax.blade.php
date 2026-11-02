<x-filament-panels::page>
    @php
        $rows = $this->getRows();
        $rupiah = fn (int $amount): string => number_format($amount, 0, ',', '.');
    @endphp

    @if ($rows->isEmpty())
        <x-filament::section>
            <p class="cp-muted">Belum ada slip gaji bulanan yang dikonfirmasi di tahun {{ $this->year }}. Pilih tahun lain dari tombol di atas.</p>
        </x-filament::section>
    @else
        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Karyawan</span><strong>{{ $rows->count() }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Total bruto</span><strong>Rp{{ $rupiah($rows->sum('line_8_gross')) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">PPh 21 terutang</span><strong>Rp{{ $rupiah($rows->sum('line_17_tax')) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Perlu dicek</span><strong>{{ $rows->filter(fn ($row) => $this->noteFor($row) !== '')->count() }}</strong></div>
        </div>

        <x-filament::section>
            <div class="cp-tax-table-wrap">
                <table class="cp-tax-table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th>Masa</th>
                            <th class="num">Bruto</th>
                            <th class="num">PPh terutang</th>
                            <th class="num">Sudah dipotong</th>
                            <th>Catatan</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($note = $this->noteFor($row))
                            <tr>
                                <td class="cp-tax-name">
                                    <div class="cp-strong">{{ $row['name'] }}</div>
                                    <div class="cp-muted">{{ $row['nik'] }} · {{ $row['ptkp_status'] }}</div>
                                </td>
                                <td>{{ str_pad($row['month_from'], 2, '0', STR_PAD_LEFT) }}–{{ str_pad($row['month_to'], 2, '0', STR_PAD_LEFT) }}</td>
                                <td class="num">{{ $rupiah($row['line_8_gross']) }}</td>
                                <td class="num">{{ $rupiah($row['line_17_tax']) }}</td>
                                <td class="num">{{ $rupiah($row['line_20_withheld']) }}</td>
                                <td>
                                    @if ($note !== '')
                                        <span class="cp-tax-note">{{ $note }}</span>
                                    @else
                                        <x-filament::badge color="success">Sesuai</x-filament::badge>
                                    @endif
                                </td>
                                <td>
                                    <x-filament::button tag="a" target="_blank" :href="route('annual-tax.print', ['year' => $this->year, 'employee' => $row['employee_id']])" icon="heroicon-o-printer" color="gray" size="sm">
                                        Cetak
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
