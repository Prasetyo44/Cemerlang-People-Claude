import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Pengumuman dari HRD yang sedang tayang untuk karyawan ini. Yang disematkan selalu di atas.
class AnnouncementsScreen extends StatelessWidget {
  const AnnouncementsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Pengumuman')),
      body: RemoteList(
        load: () async => dataOf(await api.get('announcements')),
        emptyMessage: 'Belum ada pengumuman.',
        itemBuilder: (context, item) => AnnouncementTile(item: item),
      ),
    );
  }
}

/// Satu baris pengumuman: judul, cuplikan isi, dan tanggal terbit. Ketuk untuk membaca lengkap.
class AnnouncementTile extends StatelessWidget {
  const AnnouncementTile({super.key, required this.item});

  final Map<String, dynamic> item;

  @override
  Widget build(BuildContext context) {
    final pinned = item['is_pinned'] == true;

    return ListTile(
      leading: CircleAvatar(
        backgroundColor: (pinned ? AppTheme.gold : AppTheme.brand).withValues(alpha: 0.15),
        child: Icon(pinned ? Icons.push_pin : Icons.campaign_outlined, color: pinned ? const Color(0xFFB7791F) : AppTheme.brand, size: 22),
      ),
      title: Text(item['title'] as String, style: const TextStyle(fontWeight: FontWeight.w600)),
      subtitle: Text(
        '${dateLabel(item['published_at'] as String?)} · ${(item['body'] as String).replaceAll('\n', ' ')}',
        maxLines: 2,
        overflow: TextOverflow.ellipsis,
      ),
      onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => AnnouncementDetail(item: item))),
    );
  }
}

class AnnouncementDetail extends StatelessWidget {
  const AnnouncementDetail({super.key, required this.item});

  final Map<String, dynamic> item;

  @override
  Widget build(BuildContext context) {
    final textTheme = Theme.of(context).textTheme;

    return Scaffold(
      appBar: AppBar(title: const Text('Pengumuman')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        Text(item['title'] as String, style: textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        Text(
          '${dateTimeLabel(item['published_at'] as String?)} · ${item['audience']}',
          style: textTheme.bodySmall?.copyWith(color: Colors.black54),
        ),
        if (item['expires_on'] != null)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Text('Berlaku sampai ${dateLabel(item['expires_on'] as String)}', style: textTheme.bodySmall?.copyWith(color: Colors.black54)),
          ),
        const Divider(height: 32),
        SelectableText(item['body'] as String, style: textTheme.bodyLarge?.copyWith(height: 1.55)),
      ]),
    );
  }
}
