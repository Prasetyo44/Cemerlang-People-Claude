import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Pelatihan saya: yang akan datang, riwayat, hasil, sertifikat, dan total jam pelatihan tahun ini.
class TrainingScreen extends StatefulWidget {
  const TrainingScreen({super.key});

  @override
  State<TrainingScreen> createState() => _TrainingScreenState();
}

class _TrainingScreenState extends State<TrainingScreen> {
  String _summary = '';

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Pelatihan Saya')),
      body: RemoteList(
        load: () async {
          final response = await api.get('my/trainings') as Map<String, dynamic>;
          final hours = (response['hours_this_year'] as num?) ?? 0;
          final label = hours == hours.roundToDouble() ? hours.toInt().toString() : hours.toString().replaceAll('.', ',');
          if (mounted) {
            setState(() => _summary = 'Total jam pelatihan ${response['year']}: $label jam');
          }
          return (response['data'] as List<dynamic>?) ?? [];
        },
        header: _summary.isEmpty
            ? null
            : Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                child: Text(_summary, style: const TextStyle(fontWeight: FontWeight.w600)),
              ),
        emptyMessage: 'Belum ada pelatihan untuk Anda.',
        itemBuilder: (context, item) {
          final upcoming = item['is_upcoming'] == true;
          final cancelled = item['status'] == 'batal';
          final details = <String>[
            item['date_label'] as String? ?? '',
            if (item['start_time'] != null) 'jam ${item['start_time']}',
            if (item['location'] != null) item['location'] as String,
          ];
          final result = item['result_label'] as String?;
          final expires = item['certificate_expires_on'] as String?;

          return ListTile(
            leading: CircleAvatar(
              backgroundColor: (upcoming ? AppTheme.gold : Colors.grey).withValues(alpha: 0.18),
              child: Icon(upcoming ? Icons.event_available_outlined : Icons.school_outlined, color: upcoming ? AppTheme.goldDeep : Colors.grey, size: 22),
            ),
            title: Text(item['title'] as String? ?? ''),
            subtitle: Text([
              details.join(' · '),
              if (result != null) 'Hasil: $result${item['score'] != null ? ' (nilai ${item['score']})' : ''}',
              if (item['has_certificate'] == true) expires == null ? 'Sertifikat: seumur hidup' : 'Sertifikat berlaku s.d. $expires',
            ].join('\n')),
            isThreeLine: result != null || item['has_certificate'] == true,
            trailing: Text(cancelled ? 'Batal' : (upcoming ? 'Akan datang' : (item['status_label'] as String? ?? ''))),
          );
        },
      ),
    );
  }
}
