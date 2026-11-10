@php
    /**
     * Grafik garis sederhana (SVG) tanpa library tambahan.
     *
     * @var list<string> $labels
     * @var list<float|null> $values garis utama (realisasi atau nilai)
     * @var list<float|null> $reference garis target (putus-putus)
     * @var callable $format
     */
    $compact = $compact ?? false;
    $width = 640;
    $height = $compact ? 190 : 240;
    $padLeft = 8;
    $padRight = 8;
    $padTop = $compact ? 40 : 30;
    $padBottom = $compact ? 36 : 30;
    $all = collect([...$values, ...$reference])->filter(fn ($value) => $value !== null);
    $top = max(1, (float) ($all->max() ?? 1));
    $bottom = (float) ($all->min() ?? 0);
    $spread = max($top - $bottom, $top * 0.1);
    $floor = max(0, $bottom - $spread * 0.6);
    $max = $top + $spread * 0.25;
    $count = max(1, count($labels));
    $step = ($width - $padLeft - $padRight) / max(1, $count - 1);
    $x = fn (int $index): float => round($padLeft + ($count === 1 ? ($width - $padLeft - $padRight) / 2 : $index * $step), 1);
    $y = fn (float $value): float => round($padTop + ($height - $padTop - $padBottom) * (1 - ($value - $floor) / max(0.0001, $max - $floor)), 1);
    $path = function (array $series) use ($x, $y): string {
        $segments = [];
        $drawing = false;
        foreach ($series as $index => $value) {
            if ($value === null) {
                $drawing = false;

                continue;
            }
            $segments[] = ($drawing ? 'L' : 'M').$x($index).' '.$y((float) $value);
            $drawing = true;
        }

        return implode(' ', $segments);
    };
    $line = $path($values);
    $target = $path($reference);
@endphp
<svg viewBox="0 0 {{ $width }} {{ $height }}" class="cp-kpi-chart {{ $compact ? 'is-compact' : '' }}" role="img" aria-label="{{ $ariaLabel ?? 'Grafik tren' }}">
    @foreach ([0, 0.5, 1] as $fraction)
        <line x1="{{ $padLeft }}" x2="{{ $width - $padRight }}" y1="{{ $y($floor + ($max - $floor) * $fraction) }}" y2="{{ $y($floor + ($max - $floor) * $fraction) }}" class="cp-kpi-grid" />
    @endforeach
    @if ($target !== '')
        <path d="{{ $target }}" class="cp-kpi-target" />
    @endif
    @if ($line !== '')
        <path d="{{ $line }}" class="cp-kpi-line" />
    @endif
    @foreach ($values as $index => $value)
        @if ($value !== null)
            <circle cx="{{ $x($index) }}" cy="{{ $y((float) $value) }}" r="5" class="cp-kpi-dot"><title>{{ $labels[$index] }}: {{ $format($value) }}</title></circle>
            <text x="{{ $x($index) }}" y="{{ $y((float) $value) - 10 }}" text-anchor="{{ $index === 0 ? 'start' : ($index === $count - 1 ? 'end' : 'middle') }}" class="cp-kpi-value">{{ $format($value) }}</text>
        @endif
    @endforeach
    @foreach ($labels as $index => $label)
        <text x="{{ $x($index) }}" y="{{ $height - 8 }}" text-anchor="{{ $index === 0 ? 'start' : ($index === $count - 1 ? 'end' : 'middle') }}" class="cp-kpi-axis">{{ $label }}</text>
    @endforeach
</svg>
