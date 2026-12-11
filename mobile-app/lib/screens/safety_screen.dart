import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// K3: laporkan kecelakaan kerja atau kejadian hampir celaka (dengan foto), pantau tindak lanjutnya, dan lihat APD saya.
class SafetyScreen extends StatefulWidget {
  const SafetyScreen({super.key});

  @override
  State<SafetyScreen> createState() => _SafetyScreenState();
}

class _SafetyScreenState extends State<SafetyScreen> {
  final _reports = GlobalKey<RemoteListState>();

  Future<void> _report() async {
    final sent = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const SafetyReportForm()));
    if (sent == true) {
      await _reports.currentState?.reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('K3'),
          bottom: const TabBar(tabs: [Tab(text: 'Laporan'), Tab(text: 'APD Saya')]),
        ),
        floatingActionButton: FloatingActionButton.extended(
          icon: const Icon(Icons.report_gmailerrorred_outlined),
          label: const Text('Laporkan kejadian'),
          onPressed: _report,
        ),
        body: TabBarView(children: [
          RemoteList(
            key: _reports,
            load: () async => dataOf(await api.get('safety/incidents')),
            emptyMessage: 'Belum ada laporan. Laporkan juga kejadian hampir celaka supaya bisa dicegah.',
            itemBuilder: (context, item) => ListTile(
              title: Text('${item['location']}', maxLines: 1, overflow: TextOverflow.ellipsis),
              subtitle: Text([
                '${item['code']} · ${item['occurred_label']} · ${item['severity_label']}',
                if (item['employee'] != null) 'Korban: ${item['employee']}',
                if (item['corrective_action'] != null) 'Perbaikan: ${item['corrective_action']}',
              ].join('\n')),
              isThreeLine: item['employee'] != null || item['corrective_action'] != null,
              trailing: StatusChip(switch (item['status']) {
                'selesai' => 'disetujui',
                'ditindaklanjuti' => 'menunggu',
                _ => 'ditolak',
              }, item['status_label'] as String?),
            ),
          ),
          RemoteList(
            load: () async => dataOf(await api.get('my/ppe')),
            emptyMessage: 'Belum ada APD yang dicatat untuk Anda.',
            itemBuilder: (context, item) => ListTile(
              leading: Icon(Icons.shield_outlined, color: item['is_due'] == true ? Colors.red : AppTheme.goldDeep),
              title: Text('${item['item']}${item['size'] != null ? ' · ukuran ${item['size']}' : ''}'),
              subtitle: Text('Diterima ${dateLabel(item['issued_on'] as String?)}'
                  '${item['replace_on'] != null ? ' · ganti ${dateLabel(item['replace_on'] as String?)}' : ''}'),
              trailing: item['is_due'] == true ? const Text('Perlu diganti', style: TextStyle(color: Colors.red)) : null,
            ),
          ),
        ]),
      ),
    );
  }
}

/// Formulir laporan K3.
class SafetyReportForm extends StatefulWidget {
  const SafetyReportForm({super.key});

  @override
  State<SafetyReportForm> createState() => _SafetyReportFormState();
}

class _SafetyReportFormState extends State<SafetyReportForm> {
  final _form = GlobalKey<FormState>();
  final _location = TextEditingController();
  final _description = TextEditingController();
  final _action = TextEditingController();
  final List<XFile> _photos = [];
  Map<String, dynamic>? _options;
  List<Map<String, dynamic>> _employees = [];
  String? _severity;
  String? _employeeId;
  DateTime _occurredAt = DateTime.now();
  bool _busy = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_options == null) {
      _load();
    }
  }

  @override
  void dispose() {
    for (final controller in [_location, _description, _action]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _load([String query = '']) async {
    try {
      final options = await SessionScope.of(context).api.get('safety/options', query: query.isEmpty ? null : {'q': query}) as Map<String, dynamic>;
      if (mounted) {
        setState(() {
          _options = options;
          final found = (options['employees'] as List<dynamic>).cast<Map<String, dynamic>>();
          final selected = _employees.where((employee) => '${employee['id']}' == _employeeId);
          _employees = [...selected, ...found.where((employee) => '${employee['id']}' != _employeeId)];
        });
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  Future<void> _pickTime() async {
    final date = await showDatePicker(context: context, firstDate: DateTime.now().subtract(const Duration(days: 90)), lastDate: DateTime.now(), initialDate: _occurredAt);
    if (date == null || !mounted) {
      return;
    }
    final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(_occurredAt));
    if (time != null) {
      setState(() => _occurredAt = DateTime(date.year, date.month, date.day, time.hour, time.minute));
    }
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    setState(() => _busy = true);
    try {
      final response = await SessionScope.of(context).api.multipart('safety/incidents', {
        'severity': _severity!,
        'occurred_at': DateFormat("yyyy-MM-dd'T'HH:mm:ss").format(_occurredAt),
        'location': _location.text.trim(),
        'employee_id': _employeeId ?? '',
        'description': _description.text.trim(),
        'immediate_action': _action.text.trim(),
      }, [for (final photo in _photos) UploadFile('photos[]', photo.path)]) as Map<String, dynamic>;
      if (mounted) {
        showMessage(context, response['message'] as String? ?? 'Laporan terkirim.');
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
    final options = _options;
    final severities = (options?['severities'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final maxPhotos = options?['max_photos'] as int? ?? 5;
    final nearMiss = _severity == 'hampir_celaka';

    return Scaffold(
      appBar: AppBar(title: const Text('Laporkan Kejadian K3')),
      body: options == null
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _form,
              child: ListView(padding: const EdgeInsets.all(16), children: [
                const Text('Laporan langsung diterima petugas K3 dan HRD. Kejadian hampir celaka juga penting dilaporkan.', style: TextStyle(color: AppTheme.muted)),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _severity,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Tingkat kejadian'),
                  items: [for (final severity in severities) DropdownMenuItem(value: '${severity['value']}', child: Text('${severity['label']}'))],
                  validator: (value) => value == null ? 'Pilih tingkat kejadian' : null,
                  onChanged: (value) => setState(() => _severity = value),
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  icon: const Icon(Icons.schedule),
                  label: Text('Waktu kejadian: ${DateFormat('d MMM yyyy, HH:mm', 'id_ID').format(_occurredAt)}'),
                  onPressed: _pickTime,
                ),
                TextFormField(
                  controller: _location,
                  decoration: const InputDecoration(labelText: 'Lokasi', hintText: 'Contoh: Mesin filling line 2'),
                  validator: (value) => (value?.trim().isEmpty ?? true) ? 'Wajib diisi' : null,
                ),
                DropdownButtonFormField<String>(
                  initialValue: _employeeId,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: nearMiss ? 'Korban (kosongkan bila tidak ada)' : 'Korban'),
                  items: [
                    const DropdownMenuItem(value: '', child: Text('Tidak ada korban')),
                    for (final employee in _employees)
                      DropdownMenuItem(value: '${employee['id']}', child: Text(employee['is_me'] == true ? 'Saya sendiri (${employee['name']})' : '${employee['name']} · ${employee['department'] ?? '-'}', overflow: TextOverflow.ellipsis)),
                  ],
                  validator: (value) => !nearMiss && (value == null || value.isEmpty) ? 'Pilih korban' : null,
                  onChanged: (value) => setState(() => _employeeId = value == '' ? null : value),
                ),
                TextField(
                  decoration: const InputDecoration(labelText: 'Korban dari departemen lain? Cari nama/NIK', prefixIcon: Icon(Icons.search)),
                  onSubmitted: (value) => _load(value.trim()),
                ),
                TextFormField(
                  controller: _description,
                  decoration: const InputDecoration(labelText: 'Kronologi', hintText: 'Apa yang terjadi, bagian tubuh yang terluka'),
                  minLines: 3,
                  maxLines: 6,
                  validator: (value) => (value?.trim().length ?? 0) < 10 ? 'Minimal 10 huruf' : null,
                ),
                TextFormField(
                  controller: _action,
                  decoration: const InputDecoration(labelText: 'Tindakan saat itu (opsional)', hintText: 'Contoh: diberi P3K, mesin dimatikan'),
                  minLines: 1,
                  maxLines: 3,
                ),
                const SizedBox(height: 12),
                Text('Foto lokasi/kejadian (opsional, maks. $maxPhotos)', style: Theme.of(context).textTheme.titleSmall),
                const SizedBox(height: 8),
                PhotoStrip(
                  photos: _photos,
                  max: maxPhotos,
                  onAdd: () async {
                    final photo = await PhotoPicker.cameraOrGallery(context);
                    if (photo != null) {
                      setState(() => _photos.add(photo));
                    }
                  },
                  onRemove: (index) => setState(() => _photos.removeAt(index)),
                ),
                const SizedBox(height: 16),
                SubmitButton(label: 'Kirim laporan', busy: _busy, onPressed: _submit),
              ]),
            ),
    );
  }
}
