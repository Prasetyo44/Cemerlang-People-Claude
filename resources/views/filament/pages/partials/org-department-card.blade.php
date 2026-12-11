<span class="cp-org-card is-dept">
    <span class="cp-org-avatar">{{ $node['code'] ?: mb_strtoupper(mb_substr($node['name'], 0, 2)) }}</span>
    <span class="cp-org-text">
        <span class="cp-org-name">{{ $node['name'] }}</span>
        <span class="cp-org-meta">
            {{ $node['head'] ? $node['head']['name'].' · '.($node['head']['position'] ?? '-') : 'Belum ada karyawan' }}
        </span>
    </span>
    <span class="cp-org-count" title="Jumlah karyawan aktif (termasuk sub-departemen)">{{ $node['total'] }}</span>
</span>
