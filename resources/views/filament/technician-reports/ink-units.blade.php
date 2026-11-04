@php
    use App\Enums\TechnicianReportForm;
    /** @var \App\Models\TechnicianReport $record */
    $record = $getRecord();
    $rows = collect($record->inkUnitRows())->filter(fn (array $row): bool => array_filter($row) !== []);
@endphp
@if ($rows->isEmpty())
    <p style="color: var(--gray-500)">Tabel unit printing tidak diisi.</p>
@else
    <div style="overflow-x: auto">
        <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
            <thead>
                <tr>
                    <th style="text-align: left; padding: .4rem .5rem; border-bottom: 1px solid rgba(0,0,0,.12)">#</th>
                    @foreach (TechnicianReportForm::INK_UNIT_COLUMNS as $label)
                        <th style="text-align: left; padding: .4rem .5rem; border-bottom: 1px solid rgba(0,0,0,.12); font-weight: 600">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $index => $row)
                    <tr>
                        <td style="padding: .4rem .5rem; border-bottom: 1px solid rgba(0,0,0,.06)">{{ $index + 1 }}</td>
                        @foreach (array_keys(TechnicianReportForm::INK_UNIT_COLUMNS) as $key)
                            <td style="padding: .4rem .5rem; border-bottom: 1px solid rgba(0,0,0,.06)">{{ $row[$key] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
