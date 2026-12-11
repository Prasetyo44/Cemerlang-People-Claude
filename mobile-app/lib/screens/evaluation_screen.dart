import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Evaluasi akhir masa percobaan / akhir kontrak bawahan. Atasan mengisi nilai dan rekomendasi; Direksi memutuskan di website.
class EvaluationScreen extends StatefulWidget {
  const EvaluationScreen({super.key});

  @override
  State<EvaluationScreen> createState() => _EvaluationScreenState();
}

class _EvaluationScreenState extends State<EvaluationScreen> {
  final _open = GlobalKey<RemoteListState>();
  final _done = GlobalKey<RemoteListState>();

  Future<void> _reload() async {
    await _open.currentState?.reload();
    await _done.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Evaluasi Bawahan'),
          bottom: const TabBar(tabs: [Tab(text: 'Perlu diisi'), Tab(text: 'Sudah diisi')]),
        ),
        body: TabBarView(children: [
          RemoteList(
            key: _open,
            load: () async => dataOf(await api.get('evaluations/tasks')),
            emptyMessage: 'Tidak ada evaluasi yang perlu Anda isi.',
            header: const Padding(
              padding: EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: Text('Isi sebelum masa percobaan atau kontrak berakhir. Hasilnya hanya dilihat HRD dan Direksi.', style: TextStyle(color: AppTheme.muted)),
            ),
            itemBuilder: (context, item) => ListTile(
              title: Text('${item['employee']}'),
              subtitle: Text('${item['kind_label']} · ${dateLabel(item['due_date'] as String?)}\n${item['position'] ?? '-'} · ${item['department'] ?? '-'}'),
              isThreeLine: true,
              trailing: const StatusChip('menunggu', 'Isi'),
              onTap: () async {
                final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => EvaluationForm(item: item)));
                if (changed == true) {
                  await _reload();
                }
              },
            ),
          ),
          RemoteList(
            key: _done,
            load: () async {
              final response = await api.get('evaluations/tasks');
              return response is Map ? (response['done'] as List<dynamic>? ?? const []) : const [];
            },
            emptyMessage: 'Belum ada evaluasi yang Anda isi.',
            itemBuilder: (context, item) => ListTile(
              title: Text('${item['employee']}'),
              subtitle: Text('${item['kind_label']} · ${dateLabel(item['due_date'] as String?)}\nRekomendasi: ${item['recommendation_label'] ?? '-'}'),
              isThreeLine: true,
              trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
            ),
          ),
        ]),
      ),
    );
  }
}

/// Formulir evaluasi: nilai 1–5 untuk tiap kriteria, catatan, dan rekomendasi.
class EvaluationForm extends StatefulWidget {
  const EvaluationForm({super.key, required this.item});

  final Map<String, dynamic> item;

  @override
  State<EvaluationForm> createState() => _EvaluationFormState();
}

class _EvaluationFormState extends State<EvaluationForm> {
  static const _scale = {1: 'Sangat kurang', 2: 'Kurang', 3: 'Cukup', 4: 'Baik', 5: 'Sangat baik'};

  late final List<String> _criteria = (widget.item['criteria'] as List<dynamic>).cast<String>();
  late final List<Map<String, dynamic>> _outcomes = (widget.item['outcomes'] as List<dynamic>).cast<Map<String, dynamic>>();
  late final List<int?> _scores = List<int?>.filled(_criteria.length, null);
  final _strengths = TextEditingController();
  final _improvements = TextEditingController();
  final _months = TextEditingController();
  String? _recommendation;
  bool _busy = false;

  bool get _needsMonths => _outcomes.any((outcome) => outcome['value'] == _recommendation && outcome['needs_months'] == true);

  @override
  void dispose() {
    _strengths.dispose();
    _improvements.dispose();
    _months.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_scores.contains(null)) {
      showMessage(context, 'Beri nilai untuk semua kriteria.', error: true);
      return;
    }
    if (_recommendation == null) {
      showMessage(context, 'Pilih rekomendasi.', error: true);
      return;
    }
    if (_needsMonths && int.tryParse(_months.text.trim()) == null) {
      showMessage(context, 'Isi lama perpanjangan dalam bulan.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('evaluations/${widget.item['id']}', {
        'scores': _scores,
        'recommendation': _recommendation,
        if (_needsMonths) 'months': int.parse(_months.text.trim()),
        'strengths': _strengths.text.trim(),
        'improvements': _improvements.text.trim(),
      });
      if (!mounted) {
        return;
      }
      showMessage(context, 'Evaluasi terkirim ke Direksi. Terima kasih!');
      Navigator.pop(context, true);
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
    final item = widget.item;

    return Scaffold(
      appBar: AppBar(title: Text('Evaluasi ${item['employee']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        InfoRow('Jabatan', '${item['position'] ?? '-'} · ${item['department'] ?? '-'}'),
        InfoRow('Jenis', '${item['kind_label']}'),
        InfoRow('Berakhir', dateLabel(item['due_date'] as String?)),
        if (item['join_date'] != null) InfoRow('Tanggal masuk', dateLabel(item['join_date'] as String?)),
        const SizedBox(height: 8),
        const Text('1 = sangat kurang, 3 = cukup, 5 = sangat baik. Nilai sesuai hasil kerja sehari-hari.', style: TextStyle(color: AppTheme.muted)),
        for (var index = 0; index < _criteria.length; index++)
          Card(
            margin: const EdgeInsets.only(top: 12),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${index + 1}. ${_criteria[index]}', style: const TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(height: 8),
                Wrap(spacing: 6, runSpacing: 6, children: [
                  for (final value in _scale.keys)
                    ChoiceChip(
                      label: Text('$value'),
                      tooltip: _scale[value],
                      selected: _scores[index] == value,
                      selectedColor: AppTheme.gold,
                      onSelected: (_) => setState(() => _scores[index] = value),
                    ),
                ]),
                if (_scores[index] != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: Text('${_scale[_scores[index]]}', style: const TextStyle(color: AppTheme.muted)),
                  ),
              ]),
            ),
          ),
        const SizedBox(height: 12),
        TextField(controller: _strengths, minLines: 2, maxLines: 4, maxLength: 1000, decoration: const InputDecoration(labelText: 'Kelebihan (opsional)')),
        TextField(
          controller: _improvements,
          minLines: 2,
          maxLines: 4,
          maxLength: 1000,
          decoration: const InputDecoration(labelText: 'Catatan perbaikan / alasan', helperText: 'Wajib bila rekomendasi "Tidak dilanjutkan".'),
        ),
        const SizedBox(height: 12),
        const Text('Rekomendasi', style: TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 8),
        Wrap(spacing: 6, runSpacing: 6, children: [
          for (final outcome in _outcomes)
            ChoiceChip(
              label: Text('${outcome['label']}'),
              selected: _recommendation == outcome['value'],
              selectedColor: AppTheme.gold,
              onSelected: (_) => setState(() => _recommendation = outcome['value'] as String),
            ),
        ]),
        if (_needsMonths)
          TextField(
            controller: _months,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: 'Lama perpanjangan (bulan)'),
          ),
        const SizedBox(height: 16),
        SubmitButton(label: 'Kirim evaluasi', busy: _busy, onPressed: _submit),
        const SizedBox(height: 32),
      ]),
    );
  }
}
