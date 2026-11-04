import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Penilaian kinerja: hasil diri sendiri yang sudah terbit, dan (untuk atasan/HRD) penilaian yang perlu diisi.
class ReviewScreen extends StatefulWidget {
  const ReviewScreen({super.key});

  @override
  State<ReviewScreen> createState() => _ReviewScreenState();
}

class _ReviewScreenState extends State<ReviewScreen> {
  final _todo = GlobalKey<RemoteListState>();

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    Widget tile(Map<String, dynamic> review, {required bool mine}) => ListTile(
          title: Text(mine ? '${review['period']}' : '${review['employee']} · ${review['period']}'),
          subtitle: Text(review['score'] == null ? 'Capaian belum lengkap' : 'Skor ${review['score']} · ${review['grade_label']}'),
          trailing: review['grade'] != null ? CircleAvatar(backgroundColor: AppTheme.gold, child: Text('${review['grade']}', style: const TextStyle(color: AppTheme.ink))) : null,
          onTap: () async {
            final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => ReviewDetail(review: review)));
            if (changed == true) {
              await _todo.currentState?.reload();
            }
          },
        );

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Penilaian Kinerja'),
          bottom: const TabBar(tabs: [Tab(text: 'Hasil saya'), Tab(text: 'Perlu saya nilai')]),
        ),
        body: TabBarView(children: [
          RemoteList(
            load: () async => dataOf(await api.get('reviews')),
            emptyMessage: 'Belum ada hasil penilaian yang terbit.',
            itemBuilder: (context, review) => tile(review, mine: true),
          ),
          RemoteList(
            key: _todo,
            load: () async => dataOf(await api.get('reviews', query: {'filter': 'menilai'})),
            emptyMessage: 'Tidak ada penilaian yang perlu Anda isi. Penilaian baru dibuat atasan/HRD dari website.',
            itemBuilder: (context, review) => tile(review, mine: false),
          ),
        ]),
      ),
    );
  }
}

/// Detail penilaian. Bila boleh diubah, capaian setiap indikator dan catatan bisa diisi lalu diterbitkan.
class ReviewDetail extends StatefulWidget {
  const ReviewDetail({super.key, required this.review});

  final Map<String, dynamic> review;

  @override
  State<ReviewDetail> createState() => _ReviewDetailState();
}

class _ReviewDetailState extends State<ReviewDetail> {
  late Map<String, dynamic> _review = widget.review;
  final Map<int, TextEditingController> _actual = {};
  final Map<int, TextEditingController> _note = {};
  late final _strengths = TextEditingController(text: widget.review['strengths'] as String?);
  late final _improvements = TextEditingController(text: widget.review['improvements'] as String?);
  bool _busy = false;

  List<Map<String, dynamic>> get _lines => (_review['lines'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  @override
  void initState() {
    super.initState();
    for (final line in _lines) {
      final id = line['id'] as int;
      final actual = line['actual'] as num?;
      _actual[id] = TextEditingController(text: actual == null ? '' : _plain(actual));
      _note[id] = TextEditingController(text: line['evidence_note'] as String?);
    }
  }

  @override
  void dispose() {
    for (final controller in [..._actual.values, ..._note.values, _strengths, _improvements]) {
      controller.dispose();
    }
    super.dispose();
  }

  static String _plain(num value) => value == value.roundToDouble() ? '${value.round()}' : '$value';

  Future<void> _save({required bool publish}) async {
    setState(() => _busy = true);
    try {
      final body = await SessionScope.of(context).api.post('reviews/${_review['id']}', {
        'actuals': {
          for (final line in _lines)
            '${line['id']}': {
              'actual': _actual[line['id']]!.text.trim().replaceAll(',', '.'),
              'evidence_note': _note[line['id']]!.text.trim(),
            },
        },
        'strengths': _strengths.text.trim(),
        'improvements': _improvements.text.trim(),
        'publish': publish,
      }) as Map<String, dynamic>;
      if (!mounted) {
        return;
      }
      setState(() => _review = body['data'] as Map<String, dynamic>);
      showMessage(context, publish ? 'Penilaian terbit. Karyawan sudah diberi tahu.' : 'Capaian tersimpan.');
      if (publish) {
        Navigator.pop(context, true);
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final review = _review;
    final editable = review['can_edit'] == true;

    return Scaffold(
      appBar: AppBar(title: Text('${review['period']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        InfoRow('Karyawan', '${review['employee']} (${review['department'] ?? '-'})'),
        InfoRow('Skor', review['score'] == null ? 'Belum lengkap' : '${review['score']}', bold: true),
        if (review['grade_label'] != null) InfoRow('Nilai', '${review['grade_label']}'),
        if (review['published_at'] != null) InfoRow('Terbit', dateLabel(review['published_at'] as String?)),
        const SectionTitle('Indikator'),
        for (final line in _lines)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${line['name']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                Text('Bobot ${_plain(line['weight'] as num)}% · target ${_plain(line['target'] as num)} ${line['unit'] ?? ''} · ${line['direction_label']}',
                    style: const TextStyle(color: AppTheme.muted)),
                if (line['evidence_source'] != null) Text('Bukti: ${line['evidence_source']}', style: const TextStyle(color: AppTheme.muted)),
                if (editable) ...[
                  TextField(
                    controller: _actual[line['id']],
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: 'Capaian', suffixText: '${line['unit'] ?? ''}'),
                  ),
                  TextField(controller: _note[line['id']], decoration: const InputDecoration(labelText: 'Catatan bukti (opsional)')),
                ] else ...[
                  const SizedBox(height: 4),
                  Text('Capaian ${line['actual'] == null ? '-' : _plain(line['actual'] as num)} · skor ${line['score'] == null ? '-' : _plain(line['score'] as num)}'),
                  if (line['evidence_note'] != null) Text('${line['evidence_note']}', style: const TextStyle(color: AppTheme.muted)),
                ],
              ]),
            ),
          ),
        const SectionTitle('Catatan atasan'),
        if (editable) ...[
          TextField(controller: _strengths, minLines: 2, maxLines: 5, decoration: const InputDecoration(labelText: 'Kekuatan')),
          TextField(controller: _improvements, minLines: 2, maxLines: 5, decoration: const InputDecoration(labelText: 'Yang perlu ditingkatkan')),
          const SizedBox(height: 16),
          OutlinedButton(onPressed: _busy ? null : () => _save(publish: false), child: const Text('Simpan capaian')),
          const SizedBox(height: 8),
          SubmitButton(label: 'Simpan & terbitkan', busy: _busy, onPressed: () => _save(publish: true)),
        ] else ...[
          InfoRow('Kekuatan', '${review['strengths'] ?? '-'}'),
          InfoRow('Yang perlu ditingkatkan', '${review['improvements'] ?? '-'}'),
        ],
        const SizedBox(height: 32),
      ]),
    );
  }
}
