import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Kotak saran (boleh tanpa nama) dan survei anonim.
class SuggestionScreen extends StatefulWidget {
  const SuggestionScreen({super.key});

  @override
  State<SuggestionScreen> createState() => _SuggestionScreenState();
}

class _SuggestionScreenState extends State<SuggestionScreen> {
  final _surveys = GlobalKey<RemoteListState>();
  final _mine = GlobalKey<RemoteListState>();
  Map<String, dynamic> _options = const {};

  Future<void> _checkCode() async {
    final controller = TextEditingController();
    final code = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cek kode lacak'),
        content: TextField(controller: controller, textCapitalization: TextCapitalization.characters, decoration: const InputDecoration(hintText: 'SRN-XXXXXX')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: const Text('Cek')),
        ],
      ),
    );
    if (code == null || code.isEmpty || !mounted) {
      return;
    }
    try {
      final response = await SessionScope.of(context).api.get('suggestions/check', query: {'code': code});
      final item = Map<String, dynamic>.from((response as Map)['data'] as Map);
      if (!mounted) {
        return;
      }
      await showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
          title: Text('${item['title']}'),
          content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            StatusChip(item['status'] as String?, item['status_label'] as String?),
            const SizedBox(height: 12),
            Text('${item['response'] ?? 'Belum ada tanggapan.'}'),
          ]),
          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup'))],
        ),
      );
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;
    final session = SessionScope.of(context);

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Saran & Survei'),
          actions: [if (session.hasFeature('suggestions')) IconButton(onPressed: _checkCode, tooltip: 'Cek kode lacak', icon: const Icon(Icons.manage_search))],
          bottom: const TabBar(tabs: [Tab(text: 'Survei'), Tab(text: 'Saran saya')]),
        ),
        floatingActionButton: session.hasFeature('suggestions')
            ? FloatingActionButton.extended(
                onPressed: () async {
                  final sent = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => SuggestionForm(options: _options)));
                  if (sent == true) {
                    await _mine.currentState?.reload();
                  }
                },
                icon: const Icon(Icons.lightbulb_outline),
                label: const Text('Kirim saran'),
              )
            : null,
        body: TabBarView(children: [
          session.hasFeature('surveys')
              ? RemoteList(
                  key: _surveys,
                  load: () async => dataOf(await api.get('surveys')),
                  emptyMessage: 'Tidak ada survei yang perlu diisi saat ini.',
                  header: const Padding(
                    padding: EdgeInsets.fromLTRB(16, 12, 16, 4),
                    child: Text('Jawaban survei anonim: nama Anda tidak disimpan bersama jawaban.', style: TextStyle(color: AppTheme.muted)),
                  ),
                  itemBuilder: (context, survey) => ListTile(
                    title: Text('${survey['title']}'),
                    subtitle: Text('${(survey['questions'] as List<dynamic>).length} pertanyaan${survey['closes_on'] != null ? ' · sampai ${dateLabel(survey['closes_on'] as String?)}' : ''}'),
                    trailing: const StatusChip('menunggu', 'Isi'),
                    onTap: () async {
                      final sent = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => SurveyForm(survey: survey)));
                      if (sent == true) {
                        await _surveys.currentState?.reload();
                      }
                    },
                  ),
                )
              : const Center(child: Text('Survei tidak aktif.')),
          session.hasFeature('suggestions')
              ? RemoteList(
                  key: _mine,
                  load: () async {
                    final response = await api.get('suggestions');
                    if (response is Map<String, dynamic>) {
                      _options = response;
                    }
                    return dataOf(response);
                  },
                  emptyMessage: 'Belum ada saran atas nama Anda. Saran anonim dilacak dengan kodenya (ikon kaca pembesar di atas).',
                  itemBuilder: (context, item) => ListTile(
                    title: Text('${item['title']}'),
                    subtitle: Text('${item['category_label']} · ${dateLabel(item['submitted_on'] as String?)}${item['response'] != null ? '\nTanggapan: ${item['response']}' : ''}'),
                    isThreeLine: item['response'] != null,
                    trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
                  ),
                )
              : const Center(child: Text('Kotak saran tidak aktif.')),
        ]),
      ),
    );
  }
}

/// Formulir saran. Bawaan: tanpa nama.
class SuggestionForm extends StatefulWidget {
  const SuggestionForm({super.key, required this.options});

  final Map<String, dynamic> options;

  @override
  State<SuggestionForm> createState() => _SuggestionFormState();
}

class _SuggestionFormState extends State<SuggestionForm> {
  final _title = TextEditingController();
  final _body = TextEditingController();
  String _category = 'saran';
  int? _departmentId;
  bool _anonymous = true;
  bool _busy = false;

  @override
  void dispose() {
    _title.dispose();
    _body.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _busy = true);
    try {
      final response = await SessionScope.of(context).api.post('suggestions', {
        'category': _category,
        'title': _title.text.trim(),
        'body': _body.text.trim(),
        'anonymous': _anonymous,
        if (_departmentId != null) 'department_id': _departmentId,
      });
      final item = Map<String, dynamic>.from((response as Map)['data'] as Map);
      if (!mounted) {
        return;
      }
      if (item['anonymous'] == true) {
        await showDialog<void>(
          context: context,
          barrierDismissible: false,
          builder: (context) => AlertDialog(
            title: const Text('Saran terkirim tanpa nama'),
            content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Simpan kode lacak ini untuk melihat tanggapan. Kode tidak bisa dicari ulang karena nama Anda tidak disimpan.'),
              const SizedBox(height: 12),
              SelectableText('${item['code']}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w600, letterSpacing: 1)),
            ]),
            actions: [
              TextButton(
                onPressed: () => Clipboard.setData(ClipboardData(text: '${item['code']}')),
                child: const Text('Salin kode'),
              ),
              FilledButton(onPressed: () => Navigator.pop(context), child: const Text('Sudah saya simpan')),
            ],
          ),
        );
      } else {
        showMessage(context, 'Saran terkirim. Terima kasih!');
      }
      if (mounted) {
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
    final categories = (widget.options['categories'] as List<dynamic>? ?? const [
      {'value': 'saran', 'label': 'Saran perbaikan'},
      {'value': 'ide', 'label': 'Ide / usulan baru'},
      {'value': 'keluhan', 'label': 'Keluhan'},
      {'value': 'fasilitas', 'label': 'Fasilitas & lingkungan kerja'},
      {'value': 'lainnya', 'label': 'Lainnya'},
    ])
        .cast<Map<String, dynamic>>();
    final departments = (widget.options['departments'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

    return Scaffold(
      appBar: AppBar(title: const Text('Kirim saran')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        DropdownButtonFormField<String>(
          initialValue: _category,
          decoration: const InputDecoration(labelText: 'Kategori'),
          items: [for (final category in categories) DropdownMenuItem(value: category['value'] as String, child: Text('${category['label']}'))],
          onChanged: (value) => setState(() => _category = value ?? 'saran'),
        ),
        const SizedBox(height: 12),
        TextField(controller: _title, maxLength: 150, decoration: const InputDecoration(labelText: 'Judul singkat', hintText: 'Contoh: Tambah kipas di area packing')),
        TextField(controller: _body, minLines: 4, maxLines: 8, maxLength: 3000, decoration: const InputDecoration(labelText: 'Isi saran')),
        if (departments.isNotEmpty)
          DropdownButtonFormField<int?>(
            initialValue: _departmentId,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Tentang departemen (opsional)'),
            items: [
              const DropdownMenuItem<int?>(value: null, child: Text('-')),
              for (final department in departments) DropdownMenuItem<int?>(value: department['id'] as int, child: Text('${department['name']}')),
            ],
            onChanged: (value) => setState(() => _departmentId = value),
          ),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: const Text('Kirim tanpa nama (anonim)'),
          subtitle: const Text('Nama Anda tidak disimpan sama sekali. Anda mendapat kode lacak.'),
          value: _anonymous,
          onChanged: (value) => setState(() => _anonymous = value),
        ),
        const SizedBox(height: 12),
        SubmitButton(label: 'Kirim saran', busy: _busy, onPressed: _submit),
      ]),
    );
  }
}

/// Mengisi satu survei: nilai 1–5, pilihan, atau isian bebas.
class SurveyForm extends StatefulWidget {
  const SurveyForm({super.key, required this.survey});

  final Map<String, dynamic> survey;

  @override
  State<SurveyForm> createState() => _SurveyFormState();
}

class _SurveyFormState extends State<SurveyForm> {
  late final List<Map<String, dynamic>> _questions = (widget.survey['questions'] as List<dynamic>).cast<Map<String, dynamic>>();
  late final List<Object?> _answers = List<Object?>.filled(_questions.length, null);
  late final List<TextEditingController> _texts = List.generate(_questions.length, (_) => TextEditingController());
  bool _busy = false;

  @override
  void dispose() {
    for (final controller in _texts) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    for (var index = 0; index < _questions.length; index++) {
      if (_questions[index]['type'] == 'teks') {
        _answers[index] = _texts[index].text.trim();
      } else if (_answers[index] == null) {
        showMessage(context, 'Jawab pertanyaan nomor ${index + 1}.', error: true);
        return;
      }
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('surveys/${widget.survey['id']}/answer', {'answers': _answers});
      if (!mounted) {
        return;
      }
      showMessage(context, 'Terima kasih, jawaban Anda tersimpan tanpa nama.');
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
    final survey = widget.survey;

    return Scaffold(
      appBar: AppBar(title: Text('${survey['title']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (survey['description'] != null) Text('${survey['description']}'),
        const Text('Jawaban anonim. 1 = sangat tidak setuju / sangat buruk, 5 = sangat setuju / sangat baik.', style: TextStyle(color: AppTheme.muted)),
        for (var index = 0; index < _questions.length; index++)
          Card(
            margin: const EdgeInsets.only(top: 12),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${index + 1}. ${_questions[index]['text']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(height: 8),
                if (_questions[index]['type'] == 'teks')
                  TextField(controller: _texts[index], minLines: 2, maxLines: 4, maxLength: 1000, decoration: const InputDecoration(hintText: 'Boleh dikosongkan'))
                else
                  Wrap(spacing: 6, runSpacing: 6, children: [
                    for (final option in _questions[index]['type'] == 'skala' ? [1, 2, 3, 4, 5] : (_questions[index]['options'] as List<dynamic>))
                      ChoiceChip(
                        label: Text('$option'),
                        selected: _answers[index] == option,
                        selectedColor: AppTheme.gold,
                        onSelected: (_) => setState(() => _answers[index] = option),
                      ),
                  ]),
              ]),
            ),
          ),
        const SizedBox(height: 16),
        SubmitButton(label: 'Kirim jawaban', busy: _busy, onPressed: _submit),
        const SizedBox(height: 32),
      ]),
    );
  }
}
