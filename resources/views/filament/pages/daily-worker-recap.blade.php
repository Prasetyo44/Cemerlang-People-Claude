<x-filament-panels::page>
    @php
        $rows = $this->getRows();
        $pending = $this->getPendingDecisions();
        $run = $this->getRun();
        $rupiah = fn (int $amount): string => number_format($amount, 0, ',', '.');
        $dates = collect(range(0, 6))->map(fn (int $offset) => $this->start()->addDays($offset));
    @endphp

    <div class="cp-tax-stats">
        <div class="cp-tax-stat"><span class="cp-muted">Karyawan HL</span><strong>{{ $rows->count() }}</strong></div>
        <div class="cp-tax-stat"><span class="cp-muted">Hari dibayar</span><strong>{{ $rows->sum(fn ($row) => $row['summary']['paid_days']) }}</strong></div>
        <div class="cp-tax-stat"><span class="cp-muted">Total transfer</span><strong>Rp{{ $rupiah($rows->sum('total')) }}</strong></div>
        <div class="cp-tax-stat">
            <span class="cp-muted">Status</span>
            <strong>
                @if ($run)
                    <x-filament::badge :color="$run->status->getColor()">{{ $run->status->getLabel() }}</x-filament::badge>
                @else
                    <x-filament::badge color="gray">Belum dilaporkan</x-filament::badge>
                @endif
            </strong>
        </div>
    </div>

    @if ($pending->isNotEmpty())
        <x-filament::section heading="Menunggu keputusan HRD" description="Cuti/izin karyawan HL (misalnya keluarga meninggal atau menikah). HRD memutuskan dihitung masuk dan dibayar atau tidak, per kasus.">
            <div class="cp-tax-table-wrap">
                <table class="cp-tax-table">
                    <thead><tr><th>Karyawan</th><th>Pengajuan</th><th>Alasan</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($pending as $request)
                            <tr>
                                <td><div class="cp-strong">{{ $request->employee->name }}</div><div class="cp-muted">{{ $request->employee->nik }}</div></td>
                                <td>{{ $request->leaveType?->name ?? $request->kind->getLabel() }}<div class="cp-muted">{{ $request->code }} · {{ $request->start_date->translatedFormat('j M') }}{{ $request->end_date->notEqualTo($request->start_date) ? ' – '.$request->end_date->translatedFormat('j M') : '' }} · {{ $request->status->getLabel() }}</div></td>
                                <td>{{ $request->reason }}</td>
                                <td class="num">
                                    @if ($this->canDecide())
                                        {{ ($this->decideAction)(['request' => $request->id]) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section>
        @if ($rows->isEmpty())
            <p class="cp-muted">Belum ada karyawan berstatus Harian Lepas di periode ini. Status kerja diatur di menu Karyawan.</p>
        @else
            <div class="cp-tax-table-wrap">
                <table class="cp-tax-table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            @foreach ($dates as $date)
                                <th>{{ $date->translatedFormat('D') }}<div class="cp-muted">{{ $date->format('d/m') }}</div></th>
                            @endforeach
                            <th class="num">Hari</th>
                            <th class="num">Upah</th>
                            <th class="num">Lembur + makan</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($note = $this->noteFor($row))
                            <tr>
                                <td class="cp-hl-name">
                                    <div class="cp-strong">{{ $row['employee']->name }}</div>
                                    <div class="cp-muted">{{ $row['employee']->nik }} · {{ $row['employee']->department?->name }}</div>
                                    @if ($note !== '')
                                        <div class="cp-muted">{{ $note }}</div>
                                    @endif
                                </td>
                                @foreach ($row['summary']['days'] as $day)
                                    <td><span @class(['cp-hl-day', 'is-paid' => $day['paid'], 'is-pending' => $day['pending']])>{{ $day['label'] }}</span></td>
                                @endforeach
                                <td class="num">{{ $row['summary']['paid_days'] }}</td>
                                <td class="num">{{ $rupiah($row['base_pay']) }}<div class="cp-muted">@ {{ $rupiah($row['wage']) }}</div></td>
                                <td class="num">{{ $rupiah($row['overtime_pay'] + $row['meal_allowance']) }}</td>
                                <td class="num cp-strong">{{ $rupiah($row['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="cp-muted" style="margin-top: .75rem">Hijau = dihitung masuk dan dibayar. Kuning = menunggu keputusan HRD. Angka final untuk transfer ada di menu Penggajian setelah HRD menekan "Laporkan ke Finance".</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
