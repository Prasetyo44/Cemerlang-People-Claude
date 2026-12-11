<span class="cp-org-card @if (($node['level'] ?? 0) >= 4) is-top @elseif (($node['level'] ?? 0) >= 1) is-lead @endif">
    @if ($node['photo_url'])
        <img class="cp-org-avatar" src="{{ $node['photo_url'] }}" alt="" loading="lazy">
    @else
        <span class="cp-org-avatar">{{ $node['initials'] }}</span>
    @endif
    <span class="cp-org-text">
        <span class="cp-org-name">{{ $node['name'] }}</span>
        <span class="cp-org-meta">{{ collect([$node['position'], $node['department']])->filter()->implode(' · ') ?: '-' }}</span>
    </span>
    @if (($node['team_size'] ?? 0) > 0)
        <span class="cp-org-count" title="Jumlah orang di bawahnya">{{ $node['team_size'] }}</span>
    @endif
</span>
