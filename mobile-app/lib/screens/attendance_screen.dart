import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/format.dart';
import '../core/location.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Absen masuk/pulang dengan GPS (karyawan lapangan) dan riwayat absensi per bulan (semua karyawan).
class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key});

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  final _list = GlobalKey<RemoteListState>();
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);
  String? _busyDirection;

  Future<void> _clock(String direction) async {
    setState(() => _busyDirection = direction);
    final session = SessionScope.of(context);
    try {
      final position = await LocationService.current();
      final result = await session.api.post('attendances/clock', {
        'direction': direction,
        'latitude': position.latitude,
        'longitude': position.longitude,
        'accuracy': position.accuracy.round(),
        'is_mock': position.isMocked,
      }) as Map<String, dynamic>;
      final data = result['data'] as Map<String, dynamic>;
      if (mounted) {
        showMessage(context, direction == 'in'
            ? 'Absen masuk ${timeLabel(data['check_in_at'] as String?)} tercatat (${data['status_label']}).'
            : 'Absen pulang ${timeLabel(data['check_out_at'] as String?)} tercatat.');
        await _list.currentState?.reload();
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    } finally {
      if (mounted) {
        setState(() => _busyDirection = null);
      }
    }
  }

  void _changeMonth(int delta) {
    setState(() => _month = DateTime(_month.year, _month.month + delta));
    _list.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final isCurrentMonth = _month.year == DateTime.now().year && _month.month == DateTime.now().month;

    return Scaffold(
      appBar: AppBar(title: Text(session.isFieldEmployee ? 'Absen GPS' : 'Absensi Saya')),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await session.api.get('attendances', query: {'month': DateFormat('yyyy-MM').format(_month)})),
        emptyMessage: 'Belum ada data absensi di bulan ini.',
        header: Column(children: [
          if (session.isFieldEmployee)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Row(children: [
                Expanded(
                  child: SubmitButton(label: 'Absen masuk', busy: _busyDirection == 'in', onPressed: () => _clock('in')),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: SubmitButton(label: 'Absen pulang', busy: _busyDirection == 'out', onPressed: () => _clock('out')),
                ),
              ]),
            )
          else
            const Padding(
              padding: EdgeInsets.all(16),
              child: Text('Absensi Anda memakai mesin di kantor. Data di bawah otomatis masuk dari mesin.'),
            ),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            IconButton(onPressed: () => _changeMonth(-1), icon: const Icon(Icons.chevron_left)),
            Text(DateFormat('MMMM yyyy', 'id_ID').format(_month), style: Theme.of(context).textTheme.titleMedium),
            IconButton(onPressed: isCurrentMonth ? null : () => _changeMonth(1), icon: const Icon(Icons.chevron_right)),
          ]),
        ]),
        itemBuilder: (context, item) => ListTile(
          title: Text(dateLabel(item['work_date'] as String)),
          subtitle: Text('Masuk ${timeLabel(item['check_in_at'] as String?)} · Pulang ${timeLabel(item['check_out_at'] as String?)}'
              '${(item['late_minutes'] as int? ?? 0) > 0 ? ' · terlambat ${item['late_minutes']} menit' : ''}'),
          trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
        ),
      ),
    );
  }
}
