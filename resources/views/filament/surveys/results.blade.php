@php($result = $getState())
<div style="display: grid; gap: 1.25rem">
    <p style="font-size: .9rem; color: rgb(36 34 31 / .7)">
        {{ $result['responses'] }} pengisi{{ $result['targets'] ? ' dari '.$result['targets'].' karyawan yang dituju' : '' }}.
        @unless ($result['shown'])
            Rekap tampil setelah minimal {{ $result['minimum'] }} orang mengisi, supaya jawaban tidak bisa ditebak.
        @endunless
    </p>

    @if ($result['shown'])
        @foreach ($result['questions'] as $index => $question)
            <div style="border: 1px solid rgb(36 34 31 / .08); border-radius: 1rem; padding: 1rem; background: #fff">
                <div style="font-weight: 500; margin-bottom: .5rem">{{ $index + 1 }}. {{ $question['text'] }}</div>
                @if ($question['type'] === 'skala')
                    <div style="font-size: 1.6rem; font-weight: 300">{{ $question['average'] !== null ? number_format($question['average'], 2, ',', '.') : '-' }} <span style="font-size: .85rem; color: rgb(36 34 31 / .6)">dari 5</span></div>
                    @php($max = max(1, max($question['distribution'])))
                    @foreach ($question['distribution'] as $score => $count)
                        <div style="display: flex; align-items: center; gap: .5rem; font-size: .85rem; margin-top: .25rem">
                            <span style="width: 1rem">{{ $score }}</span>
                            <span style="flex: 1; height: .5rem; border-radius: 9999px; background: rgb(36 34 31 / .06); overflow: hidden"><span style="display: block; height: 100%; width: {{ round($count / $max * 100) }}%; background: #f2c230"></span></span>
                            <span style="width: 2rem; text-align: right">{{ $count }}</span>
                        </div>
                    @endforeach
                @elseif ($question['type'] === 'pilihan')
                    @php($max = max(1, max($question['counts'] ?: [0])))
                    @foreach ($question['counts'] as $option => $count)
                        <div style="display: flex; align-items: center; gap: .5rem; font-size: .85rem; margin-top: .25rem">
                            <span style="width: 40%">{{ $option }}</span>
                            <span style="flex: 1; height: .5rem; border-radius: 9999px; background: rgb(36 34 31 / .06); overflow: hidden"><span style="display: block; height: 100%; width: {{ round($count / $max * 100) }}%; background: #24221f"></span></span>
                            <span style="width: 2rem; text-align: right">{{ $count }}</span>
                        </div>
                    @endforeach
                @else
                    @forelse ($question['texts'] as $text)
                        <p style="font-size: .9rem; padding: .35rem 0; border-top: 1px dashed rgb(36 34 31 / .1)">“{{ $text }}”</p>
                    @empty
                        <p style="font-size: .9rem; color: rgb(36 34 31 / .6)">Belum ada isian.</p>
                    @endforelse
                @endif
            </div>
        @endforeach

        @if ($result['departments'] !== [])
            <div>
                <div style="font-weight: 500; margin-bottom: .35rem">Rata-rata nilai per departemen</div>
                <p style="font-size: .8rem; color: rgb(36 34 31 / .6); margin-bottom: .35rem">Hanya departemen dengan minimal {{ $result['minimum'] }} pengisi.</p>
                @foreach ($result['departments'] as $department)
                    <div style="display: flex; justify-content: space-between; font-size: .9rem; padding: .3rem 0; border-top: 1px dashed rgb(36 34 31 / .1)">
                        <span>{{ $department['name'] }} ({{ $department['responses'] }})</span>
                        <strong>{{ $department['average'] !== null ? number_format($department['average'], 2, ',', '.') : '-' }}</strong>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</div>
