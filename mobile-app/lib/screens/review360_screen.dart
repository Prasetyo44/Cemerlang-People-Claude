import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Penilaian 360: rekan kerja yang perlu dinilai, dan hasil penilaian diri sendiri yang sudah diterbitkan HRD.
/// Nama dan nilai penilai tidak pernah dikirim server, jadi hasil hanya berisi rata-rata per kelompok.
class Review360Screen extends StatefulWidget {
  const Review360Screen({super.key});

  @override
  State<Review360Screen> createState() => _Review360ScreenState();
}

class _Review360ScreenState extends State<Review360Screen> {
  final _tasks = GlobalKey<RemoteListState>();

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Penilaian 360'),
          bottom: const TabBar(tabs: [Tab(text: 'Perlu saya nilai'), Tab(text: 'Hasil saya')]),
        ),
        body: TabBarView(children: [
          RemoteList(
            key: _tasks,
            load: () async => dataOf(await api.get('review360/tasks')),
            emptyMessage: 'Tidak ada rekan kerja yang perlu Anda nilai saat ini.',
            header: const Padding(
              padding: EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: Text('Nama dan nilai Anda tidak pernah ditampilkan kepada yang dinilai, juga kepada HRD.', style: TextStyle(color: AppTheme.muted)),
            ),
            itemBuilder: (context, task) {
              final done = task['submitted_at'] != null;
              return ListTile(
                title: Text('${task['employee']}'),
                subtitle: Text('Anda sebagai ${(task['relation_label'] as String).toLowerCase()} · batas ${dateLabel(task['deadline'] as String?)}'),
                trailing: StatusChip(done ? 'selesai' : 'menunggu', done ? 'Sudah diisi' : 'Belum diisi'),
                onTap: () async {
                  final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => Review360Form(task: task)));
                  if (changed == true) {
                    await _tasks.currentState?.reload();
                  }
                },
              );
            },
          ),
          RemoteList(
            load: () async => dataOf(await api.get('review360/results')),
            emptyMessage: 'Belum ada hasil penilaian 360 yang diterbitkan HRD.',
            itemBuilder: (context, result) => _ResultCard(result: result),
          ),
        ]),
      ),
    );
  }
}

/// Formulir menilai satu orang: nilai 1–5 untuk setiap pertanyaan, ditambah catatan opsional.
class Review360Form extends StatefulWidget {
  const Review360Form({super.key, required this.task});

  final Map<String, dynamic> task;

  @override
  State<Review360Form> createState() => _Review360FormState();
}

class _Review360FormState extends State<Review360Form> {
  static const _scale = {1: 'Sangat kurang', 2: 'Kurang', 3: 'Cukup', 4: 'Baik', 5: 'Sangat baik'};

  late final List<String> _questions = (widget.task['questions'] as List<dynamic>).cast<String>();
  late final List<int?> _answers = List<int?>.generate(
    _questions.length,
    (index) {
      final saved = widget.task['answers'] as List<dynamic>? ?? const [];
      return index < saved.length ? (saved[index] as num).toInt() : null;
    },
  );
  late final _strengths = TextEditingController(text: widget.task['strengths'] as String?);
  late final _improvements = TextEditingController(text: widget.task['improvements'] as String?);
  bool _busy = false;

  @override
  void dispose() {
    _strengths.dispose();
    _improvements.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_answers.contains(null)) {
      showMessage(context, 'Beri nilai untuk semua pertanyaan.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('review360/tasks/${widget.task['id']}', {
        'answers': _answers,
        'strengths': _strengths.text.trim(),
        'improvements': _improvements.text.trim(),
      });
      if (!mounted) {
        return;
      }
      showMessage(context, 'Penilaian tersimpan. Terima kasih!');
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
    final task = widget.task;
    final editable = task['can_edit'] == true;

    return Scaffold(
      appBar: AppBar(title: Text('Menilai ${task['employee']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        InfoRow('Jabatan', '${task['position'] ?? '-'} · ${task['department'] ?? '-'}'),
        InfoRow('Anda sebagai', '${task['relation_label']}'),
        InfoRow('Batas pengisian', dateLabel(task['deadline'] as String?)),
        const SizedBox(height: 8),
        const Text('1 = sangat kurang, 3 = cukup, 5 = sangat baik. Nilai sesuai yang Anda lihat sehari-hari, bukan suka atau tidak suka.',
            style: TextStyle(color: AppTheme.muted)),
        for (var index = 0; index < _questions.length; index++)
          Card(
            margin: const EdgeInsets.only(top: 12),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${index + 1}. ${_questions[index]}', style: const TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(height: 8),
                Wrap(spacing: 6, runSpacing: 6, children: [
                  for (final value in _scale.keys)
                    ChoiceChip(
                      label: Text('$value'),
                      tooltip: _scale[value],
                      selected: _answers[index] == value,
                      selectedColor: AppTheme.gold,
                      onSelected: editable ? (_) => setState(() => _answers[index] = value) : null,
                    ),
                ]),
                if (_answers[index] != null) Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text('${_scale[_answers[index]]}', style: const TextStyle(color: AppTheme.muted)),
                ),
              ]),
            ),
          ),
        const SizedBox(height: 12),
        TextField(controller: _strengths, enabled: editable, minLines: 2, maxLines: 4, maxLength: 1000, decoration: const InputDecoration(labelText: 'Yang sudah baik (opsional)')),
        TextField(controller: _improvements, enabled: editable, minLines: 2, maxLines: 4, maxLength: 1000, decoration: const InputDecoration(labelText: 'Saran perbaikan (opsional)')),
        const SizedBox(height: 12),
        if (editable) SubmitButton(label: task['submitted_at'] == null ? 'Kirim penilaian' : 'Simpan perubahan', busy: _busy, onPressed: _submit),
        const SizedBox(height: 32),
      ]),
    );
  }
}

class _ResultCard extends StatelessWidget {
  const _ResultCard({required this.result});

  final Map<String, dynamic> result;

  static String _number(num? value) => value == null ? '-' : value.toStringAsFixed(2).replaceAll('.', ',');

  Widget _bar(num? value) => ClipRRect(
        borderRadius: BorderRadius.circular(999),
        child: LinearProgressIndicator(
          value: value == null ? 0 : ((value - 1) / 4).clamp(0, 1).toDouble(),
          minHeight: 6,
          backgroundColor: const Color(0x1424221F),
          color: AppTheme.gold,
        ),
      );

  @override
  Widget build(BuildContext context) {
    final groups = (result['groups'] as List<dynamic>).cast<Map<String, dynamic>>();
    final questions = (result['questions'] as List<dynamic>).cast<Map<String, dynamic>>();
    final strengths = (result['strengths'] as List<dynamic>).cast<String>();
    final improvements = (result['improvements'] as List<dynamic>).cast<String>();

    return Card(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${result['cycle']}', style: const TextStyle(fontWeight: FontWeight.w600)),
          Text('Terbit ${dateLabel(result['published_at'] as String?)}', style: const TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 12),
          Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Text(_number(result['score'] as num?), style: const TextStyle(fontSize: 36, fontWeight: FontWeight.w300)),
            const SizedBox(width: 8),
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: StatusChip('baik', '${result['label'] ?? 'Belum cukup penilai'}', onDark: true),
            ),
          ]),
          const Text('Nilai akhir, skala 1–5', style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 12),
          for (final group in groups) ...[
            Row(children: [
              Expanded(child: Text('${group['label']} · bobot ${(group['weight'] as num).round()}%')),
              Text(group['shown'] == true ? _number(group['average'] as num?) : '-', style: const TextStyle(fontWeight: FontWeight.w600)),
            ]),
            const SizedBox(height: 4),
            _bar(group['shown'] == true ? group['average'] as num? : null),
            if (group['shown'] != true && (group['total'] as num) > 0)
              Text('Belum ditampilkan: penilai belum cukup, supaya tidak bisa ditebak.', style: const TextStyle(color: AppTheme.muted, fontSize: 12)),
            const SizedBox(height: 10),
          ],
          const Divider(),
          for (final question in questions) ...[
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Text('${question['question']}')),
              const SizedBox(width: 8),
              Text(_number(question['average'] as num?), style: const TextStyle(fontWeight: FontWeight.w600)),
            ]),
            const SizedBox(height: 4),
            _bar(question['average'] as num?),
            const SizedBox(height: 10),
          ],
          if (strengths.isNotEmpty) ...[
            const SizedBox(height: 4),
            const Text('Yang sudah baik', style: TextStyle(fontWeight: FontWeight.w600)),
            for (final text in strengths) Padding(padding: const EdgeInsets.only(top: 4), child: Text('“$text”')),
          ],
          if (improvements.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Text('Saran perbaikan', style: TextStyle(fontWeight: FontWeight.w600)),
            for (final text in improvements) Padding(padding: const EdgeInsets.only(top: 4), child: Text('“$text”')),
          ],
        ]),
      ),
    );
  }
}
