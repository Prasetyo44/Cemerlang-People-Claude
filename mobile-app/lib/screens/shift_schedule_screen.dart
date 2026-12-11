import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Jadwal shift saya 14 hari ke depan: shift bergilir yang diatur atasan/HRD, atau shift tetap bila tidak ada jadwal.
class ShiftScheduleScreen extends StatelessWidget {
  const ShiftScheduleScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Jadwal Shift')),
      body: RemoteList(
        load: () async => dataOf(await api.get('my/schedule')),
        emptyMessage: 'Belum ada jadwal.',
        itemBuilder: (context, day) {
          final off = day['is_day_off'] == true;
          return ListTile(
            leading: CircleAvatar(
              backgroundColor: (off ? Colors.grey : AppTheme.gold).withValues(alpha: 0.18),
              child: Icon(off ? Icons.weekend_outlined : Icons.schedule, color: off ? Colors.grey : AppTheme.goldDeep, size: 22),
            ),
            title: Text(day['day_label'] as String? ?? ''),
            subtitle: Text(off ? 'Libur' : '${day['shift']} · ${day['start_time']}–${day['end_time']}'),
            trailing: day['is_scheduled'] == true ? const Text('Jadwal') : const Text('Tetap'),
          );
        },
      ),
    );
  }
}
