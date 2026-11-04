import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/location.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Absen jaga petugas security dengan GPS di lokasi pos, plus riwayat giliran jaga terakhir.
class GuardShiftScreen extends StatefulWidget {
  const GuardShiftScreen({super.key});

  @override
  State<GuardShiftScreen> createState() => _GuardShiftScreenState();
}

class _GuardShiftScreenState extends State<GuardShiftScreen> {
  late Future<Map<String, dynamic>> _shift = _load();
  String? _busyDirection;
  double? _accuracy;

  Future<Map<String, dynamic>> _load() async => await SessionScope.of(context).api.get('gate/shift') as Map<String, dynamic>;

  void _reload() {
    final future = _load();
    setState(() {
      _shift = future;
    });
  }

  Future<void> _clock(String direction) async {
    setState(() {
      _busyDirection = direction;
      _accuracy = null;
    });
    final api = SessionScope.of(context).api;
    try {
      final position = await LocationService.current(onProgress: (accuracy) {
        if (mounted) {
          setState(() => _accuracy = accuracy);
        }
      });
      final result = await api.post('gate/shift/clock', {
        'direction': direction,
        'latitude': position.latitude,
        'longitude': position.longitude,
        'accuracy': position.accuracy.ceil(),
      }) as Map<String, dynamic>;
      if (mounted) {
        showMessage(context, '${result['message']}');
        _reload();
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Absen Jaga')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _shift,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text('${snapshot.error}', textAlign: TextAlign.center),
                  const SizedBox(height: 12),
                  OutlinedButton(onPressed: _reload, child: const Text('Coba lagi')),
                ]),
              ),
            );
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final data = snapshot.data!;
          final guard = data['guard'] as Map<String, dynamic>? ?? const {};
          final open = data['open_shift'] as Map<String, dynamic>?;
          final history = (data['history'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

          return RefreshIndicator(
            onRefresh: () async => _reload(),
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(open == null ? 'Belum absen masuk' : 'Sedang jaga sejak ${dateTimeLabel(open['check_in_at'] as String?)}',
                        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                    const SizedBox(height: 4),
                    Text([guard['branch'], guard['shift']].where((part) => part != null).join(' · '), style: const TextStyle(color: AppTheme.muted)),
                    if (open != null && (open['late_minutes'] as int? ?? 0) > 0)
                      Text('Terlambat ${open['late_minutes']} menit', style: const TextStyle(color: Color(0xFF9B2C1E))),
                    const SizedBox(height: 16),
                    if (_busyDirection != null)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: Text(_accuracy == null ? 'Mencari lokasi GPS…' : 'Akurasi GPS ${_accuracy!.round()} m…', style: const TextStyle(color: AppTheme.muted)),
                      ),
                    SubmitButton(
                      label: open == null ? 'Absen masuk jaga' : 'Absen pulang jaga',
                      busy: _busyDirection != null,
                      onPressed: () => _clock(open == null ? 'in' : 'out'),
                    ),
                    const SizedBox(height: 8),
                    const Text('Absen hanya bisa dilakukan di lokasi pos jaga. Nyalakan GPS dan berdiri di tempat terbuka.',
                        style: TextStyle(color: AppTheme.muted, fontSize: 13)),
                  ]),
                ),
              ),
              const SectionTitle('Riwayat jaga'),
              if (history.isEmpty) const Padding(padding: EdgeInsets.all(16), child: Text('Belum ada catatan jaga.')),
              for (final row in history)
                Card(
                  child: ListTile(
                    title: Text(dateLabel(row['work_date'] as String?)),
                    subtitle: Text('Masuk ${timeLabel(row['check_in_at'] as String?)} · Pulang ${timeLabel(row['check_out_at'] as String?)}'
                        '${(row['late_minutes'] as int? ?? 0) > 0 ? ' · terlambat ${row['late_minutes']} menit' : ''}'),
                  ),
                ),
            ]),
          );
        },
      ),
    );
  }
}
