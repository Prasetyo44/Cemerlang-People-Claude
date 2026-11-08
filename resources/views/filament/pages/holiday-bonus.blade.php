<x-filament-panels::page>
    @php
        $runs = $this->runs();
        $run = $this->run();
        $rows = $this->rows();
        $rupiah = fn (int $amount): string => number_format($amount, 0, ',', '.');
        $finalTotal = collect($this->amounts)->sum(fn ($value): int => (int) preg_replace('/[^0-9]/', '', (string) $value));
    @endphp

    @if ($run === null)
        <x-filament::section>
            <p class="cp-muted">
                Belum ada penggajian draft yang membayar THR. Buka menu Penggajian, pilih periode yang masih draft, lalu tekan tombol "Tambah THR" dan pilih hari rayanya.
            </p>
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="cp-thr-toolbar">
                <label class="cp-thr-field">
                    <span class="cp-muted">Penggajian</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="runId">
                            @foreach ($runs as $option)
                                <option value="{{ $option->id }}">{{ $option->code }} · {{ $option->periodLabel() }} · THR {{ $option->holiday_name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>

                <label class="cp-thr-field cp-thr-small">
                    <span class="cp-muted">Pengali untuk semua</span>
                    <x-filament::input.wrapper suffix="× hitungan sistem">
                        <x-filament::input type="text" inputmode="decimal" wire:model="multiplier" />
                    </x-filament::input.wrapper>
                </label>

                <div class="cp-thr-buttons">
                    <x-filament::button color="gray" wire:click="applyMultiplier" icon="heroicon-o-calculator">Terapkan pengali</x-filament::button>
                    <x-filament::button color="gray" wire:click="resetToSystem" icon="heroicon-o-arrow-uturn-left">Kembalikan ke hitungan sistem</x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <div class="cp-tax-stats">
            <div class="cp-tax-stat"><span class="cp-muted">Hari raya</span><strong>{{ $run->holiday_name }}</strong><span class="cp-muted">{{ $run->holiday_date->translatedFormat('j F Y') }}</span></div>
            <div class="cp-tax-stat"><span class="cp-muted">Karyawan</span><strong>{{ $rows->count() }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Total hitungan sistem</span><strong>Rp{{ $rupiah((int) $rows->sum('system')) }}</strong></div>
            <div class="cp-tax-stat"><span class="cp-muted">Total THR final</span><strong>Rp{{ $rupiah($finalTotal) }}</strong></div>
        </div>

        <x-filament::section>
            <x-slot name="heading">THR per karyawan</x-slot>
            <x-slot name="description">Ubah angka di kolom "THR final". Isi 0 bila tidak menerima THR. Angka yang sama dengan hitungan sistem tetap dianggap otomatis.</x-slot>
            <x-slot name="headerEnd">
                <x-filament::button wire:click="save" wire:loading.attr="disabled" icon="heroicon-o-check">Simpan THR</x-filament::button>
            </x-slot>

            <div class="cp-tax-table-wrap">
                <table class="cp-tax-table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th class="num">Masa kerja</th>
                            <th class="num">Upah sebulan</th>
                            <th class="num">Hitungan sistem</th>
                            <th class="num">THR final</th>
                            <th class="num">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $line = $row['line'];
                                $final = (int) preg_replace('/[^0-9]/', '', (string) ($this->amounts[$line->id] ?? 0));
                                $difference = $final - $row['system'];
                                $years = intdiv($row['months'], 12);
                                $months = $row['months'] % 12;
                            @endphp
                            <tr wire:key="thr-{{ $line->id }}">
                                <td class="cp-tax-name">
                                    <div class="cp-strong">{{ $line->employee_name }}</div>
                                    <div class="cp-muted">{{ $line->employee_nik }} · {{ $line->department_name }}</div>
                                </td>
                                <td class="num">{{ $years > 0 ? "{$years} th " : '' }}{{ $months }} bln</td>
                                <td class="num">{{ $rupiah($line->base_pay + $line->fixed_allowance) }}</td>
                                <td class="num">
                                    {{ $rupiah($row['system']) }}
                                    @if ($row['note'])
                                        <div class="cp-muted" style="white-space: normal; max-width: 16rem; margin-left: auto; font-size: .75rem">{{ $row['note'] }}</div>
                                    @endif
                                </td>
                                <td class="num">
                                    @if ($row['own'])
                                        <span title="THR Anda sendiri diatur Direksi lain">{{ $rupiah($line->holiday_bonus) }} 🔒</span>
                                    @else
                                        <x-filament::input.wrapper prefix="Rp" class="cp-thr-input">
                                            <x-filament::input type="number" min="0" step="1000" wire:model.live.debounce.500ms="amounts.{{ $line->id }}" />
                                        </x-filament::input.wrapper>
                                    @endif
                                </td>
                                <td class="num" style="color: {{ $difference > 0 ? 'var(--cp-success, #067647)' : ($difference < 0 ? 'var(--cp-danger, #b42318)' : 'inherit') }}">
                                    {{ $difference === 0 ? '–' : ($difference > 0 ? '+' : '−').$rupiah(abs($difference)) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <p class="cp-muted">THR ikut dihitung di slip, PPh 21, file transfer BCA, dan bukti potong 1721-A1. Setelah selesai, konfirmasi gaji di <a href="{{ $this->payrollUrl() }}" class="cp-strong">halaman penggajian</a>.</p>
    @endif
</x-filament-panels::page>
