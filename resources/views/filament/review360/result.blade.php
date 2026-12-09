{{-- Hasil penilaian 360 satu karyawan: hanya rata-rata kelompok, tanpa nama atau nilai per penilai. --}}
@php
    $number = fn (?float $value): string => $value === null ? '-' : str_replace('.', ',', number_format($value, 2, '.', ''));
    $percent = fn (?float $value): string => $value === null ? '0%' : max(0, min(100, round(($value - 1) / 4 * 100))).'%';
@endphp
<div class="cp-360">
    <div class="cp-360-score">
        <div>
            <span class="cp-muted">Nilai akhir (skala 1–5)</span>
            <strong>{{ $number($result['score']) }}</strong>
            <span class="cp-360-label">{{ $result['label'] ?? 'Belum cukup penilai' }}</span>
        </div>
        <span class="cp-muted">{{ $result['submitted'] }} dari {{ $result['total'] }} penilai sudah mengisi</span>
    </div>

    <h4 class="cp-360-heading">Rata-rata per kelompok penilai</h4>
    <div class="cp-360-groups">
        @foreach ($result['groups'] as $group)
            <div class="cp-360-group {{ $group['shown'] ? '' : 'is-hidden' }}">
                <div class="cp-360-row">
                    <span><strong>{{ $group['label'] }}</strong> <span class="cp-muted">· bobot {{ rtrim(rtrim(number_format($group['weight'], 2, ',', ''), '0'), ',') }}%</span></span>
                    <strong>{{ $group['shown'] ? $number($group['average']) : '-' }}</strong>
                </div>
                <div class="cp-360-bar"><span style="width: {{ $group['shown'] ? $percent($group['average']) : '0%' }}"></span></div>
                <span class="cp-muted">
                    @if ($group['total'] === 0)
                        Tidak ada penilai di kelompok ini.
                    @elseif ($group['shown'])
                        {{ $group['submitted'] }} penilai
                    @else
                        Belum ditampilkan: baru {{ $group['submitted'] }} dari minimal {{ $group['relation'] === 'atasan' ? 1 : $result['min_raters'] }} penilai, supaya penilai tidak bisa ditebak. Tidak ikut dihitung.
                    @endif
                </span>
            </div>
        @endforeach
    </div>

    <h4 class="cp-360-heading">Rata-rata per pertanyaan</h4>
    <div class="cp-360-groups">
        @foreach ($result['questions'] as $question)
            <div class="cp-360-group">
                <div class="cp-360-row"><span>{{ $question['question'] }}</span><strong>{{ $number($question['average']) }}</strong></div>
                <div class="cp-360-bar"><span style="width: {{ $percent($question['average']) }}"></span></div>
            </div>
        @endforeach
    </div>

    <div class="cp-360-comments">
        <div>
            <h4 class="cp-360-heading">Yang sudah baik</h4>
            @forelse ($result['strengths'] as $text)
                <p class="cp-360-comment">“{{ $text }}”</p>
            @empty
                <p class="cp-muted">Belum ada catatan.</p>
            @endforelse
        </div>
        <div>
            <h4 class="cp-360-heading">Saran perbaikan</h4>
            @forelse ($result['improvements'] as $text)
                <p class="cp-360-comment">“{{ $text }}”</p>
            @empty
                <p class="cp-muted">Belum ada catatan.</p>
            @endforelse
        </div>
    </div>
    <p class="cp-muted">Nama dan nilai tiap penilai tidak pernah ditampilkan, juga kepada HRD. Hasil ini tidak mengubah gaji secara otomatis.</p>
</div>
