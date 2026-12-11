@php($hasChildren = $node['children'] !== [])
<li class="cp-org-item">
    @if ($hasChildren)
        <details @if ($depth < 2) open @endif>
            <summary>@include('filament.pages.partials.org-card', ['node' => $node])</summary>
            <ul class="cp-org-list">
                @foreach ($node['children'] as $child)
                    @include('filament.pages.partials.org-person', ['node' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        </details>
    @else
        <div class="cp-org-leaf">@include('filament.pages.partials.org-card', ['node' => $node])</div>
    @endif
</li>
