import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Ringkasan tim hari ini untuk atasan, HRD, dan Direksi: kehadiran, siapa yang terlambat/belum absen,
/// dan hal yang menunggu keputusan.
class TeamOverviewScreen extends StatefulWidget {
  const TeamOverviewScreen({super.key});

  @override
  State<TeamOverviewScreen> createState() => _TeamOverviewScreenState();
}

class _TeamOverviewScreenState extends State<TeamOverviewScreen> {
  late Future<Map<String, dynamic>> _data = _load();

  Future<Map<String, dynamic>> _load() async => await SessionScope.of(context).api.get('overview/team') as Map<String, dynamic>;

  Future<void> _reload() async {
    final future = _load();
    setState(() {
      _data = future;
    });
    await future;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Ringkasan Tim')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _data,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            return Center(child: TextButton(onPressed: _reload, child: Text(error is ApiException ? '${error.message}\nCoba lagi' : 'Gagal memuat. Coba lagi', textAlign: TextAlign.center)));
          }
          final data = snapshot.data!;
          final attendance = data['attendance'] as Map<String, dynamic>;
          final waiting = data['waiting'] as Map<String, dynamic>;
          final company = data['company'] as Map<String, dynamic>?;
          final late = (data['late_people'] as List<dynamic>).cast<Map<String, dynamic>>();
          final notYet = (data['not_yet_people'] as List<dynamic>).cast<Map<String, dynamic>>();

          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Text('${data['scope']} · ${dateLabel(DateTime.now().toIso8601String())}', style: const TextStyle(color: AppTheme.muted)),
              const SizedBox(height: 8),
              _StatGrid(stats: [
                ('Hadir', '${attendance['present']} / ${attendance['total']}'),
                ('Terlambat', '${attendance['late']}'),
                ('Cuti / izin / sakit', '${attendance['away']}'),
                ('Belum absen', '${attendance['not_yet']}'),
              ]),
              const SectionTitle('Menunggu keputusan Anda'),
              _StatGrid(stats: [
                ('Cuti / izin / lembur', '${waiting['approvals']}'),
                ('Purchase', '${waiting['purchases']}'),
                if ((waiting['loans'] as int? ?? 0) > 0 || company != null) ('Kasbon', '${waiting['loans']}'),
              ]),
              if (company != null) ...[
                const SectionTitle('Perusahaan hari ini'),
                _StatGrid(stats: [
                  ('Tiket perbaikan berjalan', '${company['open_repairs']}'),
                  ('Sedang di luar (pos security)', '${company['outside_now']}'),
                  ('Purchase diproses', '${company['purchases_in_process']}'),
                  ('Kunjungan sales', '${company['visits_today']}'),
                ]),
              ],
              if (late.isNotEmpty) ...[
                const SectionTitle('Terlambat'),
                for (final person in late)
                  ListTile(dense: true, title: Text('${person['name']}'), subtitle: Text('${person['department'] ?? '-'}'), trailing: Text('${person['time'] ?? ''}')),
              ],
              if (notYet.isNotEmpty) ...[
                const SectionTitle('Belum absen'),
                for (final person in notYet) ListTile(dense: true, title: Text('${person['name']}'), subtitle: Text('${person['department'] ?? '-'}')),
              ],
              const SizedBox(height: 32),
            ]),
          );
        },
      ),
    );
  }
}

class _StatGrid extends StatelessWidget {
  const _StatGrid({required this.stats});

  final List<(String, String)> stats;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = (constraints.maxWidth - 8) / 2;
        return Wrap(spacing: 8, runSpacing: 8, children: [
          for (final (label, value) in stats)
            SizedBox(
              width: width,
              child: Card(
                margin: EdgeInsets.zero,
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(value, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w600)),
                    Text(label, style: const TextStyle(color: AppTheme.muted, fontSize: 12)),
                  ]),
                ),
              ),
            ),
        ]);
      },
    );
  }
}

/// Pantauan kunjungan tim sales per hari: siapa yang sudah/belum berkunjung, order, dan tindak lanjut yang lewat.
class SalesMonitorScreen extends StatefulWidget {
  const SalesMonitorScreen({super.key});

  @override
  State<SalesMonitorScreen> createState() => _SalesMonitorScreenState();
}

class _SalesMonitorScreenState extends State<SalesMonitorScreen> {
  int? _teamId;
  DateTime _date = DateTime.now();
  late Future<Map<String, dynamic>> _data = _load();

  Future<Map<String, dynamic>> _load() async => await SessionScope.of(context).api.get('overview/sales', query: {
        if (_teamId != null) 'team_id': '$_teamId',
        'date': apiDate(_date),
      }) as Map<String, dynamic>;

  Future<void> _reload() async {
    final future = _load();
    setState(() {
      _data = future;
    });
    await future;
  }

  Future<void> _copy(String url) async {
    await Clipboard.setData(ClipboardData(text: url));
    if (mounted) {
      showMessage(context, 'Link lokasi disalin. Tempel di Google Maps atau WhatsApp.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Pantauan Sales'),
        actions: [
          IconButton(
            tooltip: 'Pilih tanggal',
            icon: const Icon(Icons.event),
            onPressed: () async {
              final now = DateTime.now();
              final date = await showDatePicker(context: context, firstDate: now.subtract(const Duration(days: 90)), lastDate: now, initialDate: _date);
              if (date != null) {
                _date = date;
                await _reload();
              }
            },
          ),
        ],
      ),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _data,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            return Center(child: TextButton(onPressed: _reload, child: Text(error is ApiException ? '${error.message}\nCoba lagi' : 'Gagal memuat. Coba lagi', textAlign: TextAlign.center)));
          }
          final data = snapshot.data!;
          final teams = (data['teams'] as List<dynamic>).cast<Map<String, dynamic>>();
          final stats = data['stats'] as Map<String, dynamic>?;
          final rows = (data['rows'] as List<dynamic>).cast<Map<String, dynamic>>();
          final overdue = (data['overdue'] as List<dynamic>).cast<Map<String, dynamic>>();
          final leaders = (data['leaders'] as List<dynamic>).cast<String>();

          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Wrap(spacing: 8, children: [
                for (final team in teams)
                  ChoiceChip(
                    label: Text('${team['name']}'),
                    selected: team['id'] == data['team_id'],
                    onSelected: (_) {
                      _teamId = team['id'] as int;
                      _reload();
                    },
                  ),
              ]),
              const SizedBox(height: 8),
              Text('${dateLabel(data['date'] as String?)}${leaders.isEmpty ? '' : ' · Atasan: ${leaders.join(', ')}'}', style: const TextStyle(color: AppTheme.muted)),
              if (stats != null) ...[
                const SizedBox(height: 8),
                _StatGrid(stats: [
                  ('Sudah berkunjung', '${stats['visited']} / ${stats['members']}'),
                  ('Kunjungan', '${stats['visits']}'),
                  ('Order', '${stats['orders']}'),
                  ('Tindak lanjut lewat', '${stats['overdue']}'),
                ]),
              ],
              const SectionTitle('Per sales'),
              if (rows.isEmpty) const Text('Belum ada anggota tim sales.'),
              for (final row in rows)
                Card(
                  child: ListTile(
                    title: Text('${row['name']}'),
                    subtitle: Text(row['visits'] == 0
                        ? 'Belum ada kunjungan · 7 hari: ${row['week_visits']}'
                        : '${row['visits']} kunjungan, ${row['orders']} order · ${timeLabel(row['first_at'] as String?)}–${timeLabel(row['last_at'] as String?)}\n'
                            'Terakhir: ${row['last_customer']} (${row['last_outcome'] ?? '-'})'),
                    isThreeLine: row['visits'] != 0,
                    trailing: row['map_url'] == null
                        ? (row['visits'] == 0 ? const StatusChip('ditolak', 'Belum') : null)
                        : IconButton(tooltip: 'Salin link lokasi terakhir', icon: const Icon(Icons.place_outlined), onPressed: () => _copy('${row['map_url']}')),
                  ),
                ),
              if (overdue.isNotEmpty) ...[
                const SectionTitle('Tindak lanjut yang lewat'),
                for (final visit in overdue)
                  ListTile(
                    dense: true,
                    title: Text('${visit['customer']}'),
                    subtitle: Text('${visit['employee']} · ${visit['outcome'] ?? '-'}'),
                    trailing: Text(dateLabel(visit['follow_up_on'] as String?)),
                  ),
              ],
              const SizedBox(height: 32),
            ]),
          );
        },
      ),
    );
  }
}
