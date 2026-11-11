import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/format.dart';
import '../core/location.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Absen lewat GPS dan riwayat absensi per bulan.
///
/// Karyawan lapangan absen masuk dan pulang dari HP. Karyawan kantor absen masuk di mesin; bila sedang bertugas di luar
/// (misalnya teknisi di customer) mereka bisa absen pulang dari HP setelah absen masuk di mesin.
class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key});

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  final _list = GlobalKey<RemoteListState>();
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);

  /// Absensi hari ini: null = belum dimuat, kosong = belum ada data.
  Map<String, dynamic>? _today;
  String? _busyDirection;
  double? _accuracy;

  Future<List<dynamic>> _load() async {
    final rows = dataOf(await SessionScope.of(context).api.get('attendances', query: {'month': DateFormat('yyyy-MM').format(_month)}));
    final now = DateTime.now();
    if (_month.year == now.year && _month.month == now.month && mounted) {
      final todayKey = apiDate(now);
      setState(() => _today = rows.cast<Map<String, dynamic>>().where((row) => row['work_date'] == todayKey).firstOrNull ?? const {});
    }
    return rows;
  }

  Future<void> _clock(String direction, {required bool confirm}) async {
    if (confirm) {
      final ok = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Absen pulang dari luar kantor?'),
          content: const Text('Jam pulang dan lokasi Anda sekarang akan dicatat. HRD dapat melihat lokasinya.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Absen pulang')),
          ],
        ),
      );
      if (ok != true) {
        return;
      }
    }
    if (!mounted) {
      return;
    }

    setState(() {
      _busyDirection = direction;
      _accuracy = null;
    });
    final session = SessionScope.of(context);
    try {
      final position = await LocationService.current(onProgress: (accuracy) {
        if (mounted) {
          setState(() => _accuracy = accuracy);
        }
      });
      final result = await session.api.post('attendances/clock', {
        'direction': direction,
        'latitude': position.latitude,
        'longitude': position.longitude,
        'accuracy': position.accuracy.ceil(),
        'is_mock': position.isMocked,
      }) as Map<String, dynamic>;
      final data = result['data'] as Map<String, dynamic>;
      if (mounted) {
        setState(() => _today = data);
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
        load: _load,
        emptyMessage: 'Belum ada data absensi di bulan ini.',
        header: Column(children: [
          _ClockPanel(
            today: _today,
            isFieldEmployee: session.isFieldEmployee,
            usesMachineAndGps: session.usesMachineAndGps,
            busyDirection: _busyDirection,
            accuracy: _accuracy,
            onClock: _clock,
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
              IconButton(onPressed: () => _changeMonth(-1), icon: const Icon(Icons.chevron_left)),
              Text(DateFormat('MMMM yyyy', 'id_ID').format(_month), style: Theme.of(context).textTheme.titleMedium),
              IconButton(onPressed: isCurrentMonth ? null : () => _changeMonth(1), icon: const Icon(Icons.chevron_right)),
            ]),
          ),
        ]),
        itemBuilder: (context, item) => ListTile(
          title: Text(dayDateLabel(item['work_date'] as String)),
          subtitle: Text('Masuk ${timeLabel(item['check_in_at'] as String?)}${_sourceLabel(item['check_in_source'])}'
              ' · Pulang ${timeLabel(item['check_out_at'] as String?)}${_sourceLabel(item['check_out_source'])}'
              '${(item['late_minutes'] as int? ?? 0) > 0 ? ' · terlambat ${item['late_minutes']} menit' : ''}'),
          trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
        ),
      ),
    );
  }

  static String _sourceLabel(Object? source) => switch (source) {
        'gps' => ' (HP)',
        'mesin' => ' (mesin)',
        _ => '',
      };
}

/// Kartu atas: jam masuk/pulang hari ini dan tombol absen yang hanya aktif bila memang bisa dipakai.
class _ClockPanel extends StatelessWidget {
  const _ClockPanel({required this.today, required this.isFieldEmployee, this.usesMachineAndGps = false, required this.busyDirection, required this.accuracy, required this.onClock});

  final Map<String, dynamic>? today;
  final bool isFieldEmployee;
  final bool usesMachineAndGps;
  final String? busyDirection;
  final double? accuracy;
  final Future<void> Function(String direction, {required bool confirm}) onClock;

  @override
  Widget build(BuildContext context) {
    final row = today ?? const {};
    final checkIn = row['check_in_at'] as String?;
    final checkOut = row['check_out_at'] as String?;
    final loaded = today != null;
    final busy = busyDirection != null;
    final soft = Colors.white.withValues(alpha: 0.6);

    Widget clockValue(String label, String? time) => Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: TextStyle(color: soft, fontSize: 13)),
            Text(loaded ? timeLabel(time) : '…', style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w300, letterSpacing: -1)),
          ]),
        );

    final goldButton = FilledButton.styleFrom(
      backgroundColor: AppTheme.gold,
      foregroundColor: AppTheme.ink,
      disabledBackgroundColor: Colors.white.withValues(alpha: 0.08),
      disabledForegroundColor: Colors.white.withValues(alpha: 0.45),
    );

    Widget button({required String direction, required String label, required String doneLabel, required bool enabled, bool confirm = false}) {
      final isBusy = busyDirection == direction;
      return FilledButton(
        style: goldButton,
        onPressed: enabled && !busy ? () => onClock(direction, confirm: confirm) : null,
        child: isBusy
            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: AppTheme.ink))
            : Text(enabled || !loaded ? label : doneLabel, textAlign: TextAlign.center),
      );
    }

    final List<Widget> actions;
    if (isFieldEmployee) {
      actions = [
        Row(children: [
          Expanded(
            child: button(direction: 'in', label: 'Absen masuk', doneLabel: 'Sudah masuk', enabled: loaded && checkIn == null),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: button(direction: 'out', label: checkOut == null ? 'Absen pulang' : 'Perbarui pulang', doneLabel: 'Absen pulang', enabled: loaded && checkIn != null),
          ),
        ]),
        if (usesMachineAndGps) ...[
          const SizedBox(height: 10),
          Text(
            'Absen utama tetap di mesin. Pakai tombol ini bila mesin absensi bermasalah atau Anda sedang di luar kantor.',
            style: TextStyle(color: soft, fontSize: 13, height: 1.35),
          ),
        ],
      ];
    } else {
      actions = [
        Text(
          checkIn == null
              ? 'Absensi Anda memakai mesin di kantor. Bila hari ini bertugas di luar kantor, setelah absen masuk di mesin Anda bisa absen pulang dari sini.'
              : 'Absensi Anda memakai mesin di kantor. Sedang di luar kantor dan tidak sempat kembali? Absen pulang dari sini.',
          style: TextStyle(color: soft, fontSize: 13, height: 1.35),
        ),
        if (checkIn != null) ...[
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: button(direction: 'out', label: 'Absen pulang dari luar kantor', doneLabel: '', enabled: true, confirm: true),
          ),
        ],
      ];
    }

    return Container(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(gradient: AppTheme.brandGradient, borderRadius: BorderRadius.circular(28)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text(DateFormat('EEEE, d MMMM', 'id_ID').format(DateTime.now()), style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w500)),
          ),
          if (row['status'] != null) StatusChip(row['status'] as String?, row['status_label'] as String?, onDark: true),
        ]),
        const SizedBox(height: 14),
        Row(children: [clockValue('Masuk', checkIn), clockValue('Pulang', checkOut)]),
        const SizedBox(height: 16),
        ...actions,
        if (busy) ...[
          const SizedBox(height: 10),
          Row(children: [
            const Icon(Icons.gps_fixed, size: 16, color: AppTheme.gold),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                accuracy == null ? 'Mencari lokasi GPS yang tepat…' : 'Mengunci lokasi… akurasi ${accuracy!.round()} m',
                style: TextStyle(color: soft, fontSize: 12.5),
              ),
            ),
          ]),
        ],
      ]),
    );
  }
}
