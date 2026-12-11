@php($hasChildren = $node['children'] !== [])
<li class="cp-org-item">
    @php($card = view('filament.pages.partials.org-department-card', ['node' => $node])->render())
    @if ($hasChildren)
        <details @if ($depth < 1) open @endif>
            <summary>{!! $card !!}</summary>
            <ul class="cp-org-list">
                @foreach ($node['children'] as $child)
                    @include('filament.pages.partials.org-department', ['node' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        </details>
    @else
        <div class="cp-org-leaf">{!! $card !!}</div>
    @endif
</li>
