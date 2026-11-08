@php($changes = $getState() ?? [])

@if ($changes === [])
    <p class="cp-muted">Tidak ada rincian kolom.</p>
@else
    <div class="cp-tax-table-wrap">
        <table class="cp-tax-table">
            <thead>
                <tr>
                    <th>Kolom</th>
                    <th>Sebelum</th>
                    <th>Sesudah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($changes as $change)
                    <tr>
                        <td class="cp-strong">{{ $change['field'] }}</td>
                        <td class="cp-muted">{{ $change['old'] }}</td>
                        <td>{{ $change['new'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
