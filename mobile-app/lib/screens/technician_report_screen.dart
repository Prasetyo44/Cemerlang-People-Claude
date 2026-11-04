import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/external.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/signature_pad.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Laporan kunjungan teknisi cat (FR-CAT-TS-01) dan tinta (FR-INK-TS-03).
/// Diisi dari mana saja, tidak perlu kembali ke pabrik. Hasilnya bisa dibuka sebagai PDF/cetak dan dikirim ke customer.
class TechnicianReportScreen extends StatefulWidget {
  const TechnicianReportScreen({super.key});

  @override
  State<TechnicianReportScreen> createState() => _TechnicianReportScreenState();
}

class _TechnicianReportScreenState extends State<TechnicianReportScreen> {
  final _list = GlobalKey<RemoteListState>();

  Future<void> _open(Widget screen) async {
    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => screen));
    if (changed == true) {
      await _list.currentState?.reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Laporan Teknisi')),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.edit_document),
        label: const Text('Isi laporan'),
        onPressed: () => _open(const TechnicianReportForm()),
      ),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('technician-reports')),
        emptyMessage: 'Belum ada laporan kunjungan teknisi.',
        itemBuilder: (context, item) => ListTile(
          title: Text(item['customer_name'] as String),
          subtitle: Text(
            [
              '${item['form_label']} · ${dateLabel(item['visit_date'] as String)}',
              if ((item['purposes_label'] as String).isNotEmpty) item['purposes_label'],
              if ((item['topic'] as String?)?.isNotEmpty ?? false) item['topic'],
            ].join('\n'),
          ),
          isThreeLine: true,
          trailing: const Icon(Icons.chevron_right),
          onTap: () => _open(TechnicianReportDetail(id: item['id'] as int)),
        ),
      ),
    );
  }
}

class TechnicianReportDetail extends StatefulWidget {
  const TechnicianReportDetail({super.key, required this.id});

  final int id;

  @override
  State<TechnicianReportDetail> createState() => _TechnicianReportDetailState();
}

class _TechnicianReportDetailState extends State<TechnicianReportDetail> {
  late Future<Map<String, dynamic>> _report = _load();
  bool _changed = false;

  Future<Map<String, dynamic>> _load() async {
    final body = await SessionScope.of(context).api.get('technician-reports/${widget.id}') as Map<String, dynamic>;
    return body['data'] as Map<String, dynamic>;
  }

  Future<void> _edit(Map<String, dynamic> report) async {
    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => TechnicianReportForm(existing: report)));
    if (saved == true && mounted) {
      setState(() {
        _changed = true;
        _report = _load();
      });
    }
  }

  Future<void> _delete() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Hapus laporan ini?'),
        content: const Text('Laporan, foto, dan tanda tangan customer akan dihapus permanen.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Hapus')),
        ],
      ),
    );
    if (ok != true || !mounted) {
      return;
    }
    try {
      await SessionScope.of(context).api.delete('technician-reports/${widget.id}');
      if (mounted) {
        showMessage(context, 'Laporan dihapus.');
        Navigator.pop(context, true);
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          Navigator.pop(context, _changed);
        }
      },
      child: Scaffold(
        appBar: AppBar(title: const Text('Laporan Teknisi')),
        body: FutureBuilder<Map<String, dynamic>>(
          future: _report,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              final error = snapshot.error;
              return Center(child: Text(error is ApiException ? error.message : 'Gagal memuat laporan.'));
            }
            if (!snapshot.hasData) {
              return const Center(child: CircularProgressIndicator());
            }
            final report = snapshot.data!;
            final details = (report['details'] as Map?)?.cast<String, dynamic>() ?? const {};
            final isPaint = report['form'] == 'cat';
            final url = report['share_url'] as String;
            String? text(String key) => (report[key] as String?)?.isNotEmpty == true ? report[key] as String : null;

            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(report['title'] as String, style: const TextStyle(fontSize: 13, color: AppTheme.muted, letterSpacing: 0.4)),
                        const SizedBox(height: 4),
                        Text(report['customer_name'] as String, style: Theme.of(context).textTheme.titleLarge),
                        const SizedBox(height: 8),
                        InfoRow('Formulir', report['form_label'] as String),
                        InfoRow('Tanggal', dateLabel(report['visit_date'] as String)),
                        InfoRow('Tujuan', report['purposes_label'] as String),
                        if (text('contact_person') != null) InfoRow('Contact person', text('contact_person')!),
                        if (text('sales_name') != null) InfoRow(isPaint ? 'Sales/TA' : 'Technical/Sales', text('sales_name')!),
                        if (text('topic') != null) InfoRow('Topik', text('topic')!),
                        InfoRow('Tanda tangan customer', report['has_customer_signature'] == true ? 'Sudah' : 'Belum'),
                        InfoRow('Foto', '${(report['photos'] as List?)?.length ?? 0}'),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Report', style: TextStyle(fontWeight: FontWeight.w600)),
                        const SizedBox(height: 6),
                        Text(report['report'] as String),
                        if (isPaint && text('conclusion') != null) ...[
                          const SizedBox(height: 14),
                          const Text('Kesimpulan', style: TextStyle(fontWeight: FontWeight.w600)),
                          const SizedBox(height: 6),
                          Text(text('conclusion')!),
                        ],
                        if (!isPaint && (details['units'] as List?)?.isNotEmpty == true) ...[
                          const SizedBox(height: 14),
                          Text('${(details['units'] as List).length} unit printing tercatat', style: const TextStyle(color: AppTheme.muted)),
                        ],
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: () => ExternalApps.openUrl(context, url),
                  icon: const Icon(Icons.picture_as_pdf_outlined),
                  label: const Text('Buka formulir (PDF / cetak)'),
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: () => ExternalApps.share(
                    context,
                    '${report['title']} - ${report['customer_name']} (${dateLabel(report['visit_date'] as String)})\n$url',
                    subject: report['title'] as String,
                  ),
                  icon: const Icon(Icons.share_outlined),
                  label: const Text('Kirim link ke customer / atasan'),
                ),
                const Padding(
                  padding: EdgeInsets.fromLTRB(4, 8, 4, 0),
                  child: Text(
                    'Di browser, tekan "Cetak / simpan PDF" lalu pilih "Simpan sebagai PDF". Link berlaku 3 hari.',
                    style: TextStyle(color: AppTheme.muted, fontSize: 12.5),
                  ),
                ),
                if (report['can_edit'] == true) ...[
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(onPressed: () => _edit(report), icon: const Icon(Icons.edit_outlined), label: const Text('Ubah')),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextButton.icon(onPressed: _delete, icon: const Icon(Icons.delete_outline), label: const Text('Hapus')),
                      ),
                    ],
                  ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}

/// Isian formulir laporan. Bagian yang tampil mengikuti formulir cat atau tinta, sama seperti kertasnya.
class TechnicianReportForm extends StatefulWidget {
  const TechnicianReportForm({super.key, this.existing});

  /// Laporan yang diubah; kosong = laporan baru.
  final Map<String, dynamic>? existing;

  @override
  State<TechnicianReportForm> createState() => _TechnicianReportFormState();
}

class _TechnicianReportFormState extends State<TechnicianReportForm> {
  final _form = GlobalKey<FormState>();
  final Map<String, TextEditingController> _fields = {};
  final List<Map<String, TextEditingController>> _units = [];
  late final Future<Map<String, dynamic>> _options = SessionScope.of(context).api.get('technician-reports/options').then((body) {
    final options = body as Map<String, dynamic>;
    _fillFrom(options);
    return options;
  });

  String? _formType;
  DateTime _visitDate = DateTime.now();
  final Set<String> _purposes = {};
  final List<XFile> _photos = [];
  final Set<int> _removePhotoIds = {};
  Uint8List? _signature;
  bool _removeSignature = false;
  bool _busy = false;

  bool get _isEditing => widget.existing != null;

  TextEditingController _field(String key) => _fields.putIfAbsent(key, TextEditingController.new);

  Map<String, TextEditingController> _newUnit(List<Map<String, dynamic>> columns, [Map<String, dynamic>? values]) => {
    for (final column in columns) column['key'] as String: TextEditingController(text: values?[column['key']] as String? ?? ''),
  };

  void _fillFrom(Map<String, dynamic> options) {
    final existing = widget.existing;
    if (existing == null) {
      _formType = options['default_form'] as String;
      _field('sales_name').text = options['employee_name'] as String? ?? '';
      return;
    }
    _formType = existing['form'] as String;
    _visitDate = DateTime.parse(existing['visit_date'] as String);
    _purposes.addAll((existing['purposes'] as List).cast<String>());
    for (final key in ['customer_name', 'contact_person', 'address', 'phone', 'sales_name', 'topic', 'report', 'conclusion', 'customer_signer_name']) {
      _field(key).text = existing[key] as String? ?? '';
    }
    final details = (existing['details'] as Map?)?.cast<String, dynamic>() ?? const {};
    details.forEach((key, value) {
      if (value is String) {
        _field('details.$key').text = value;
      }
    });
    final columns = (options['ink_unit_columns'] as List).cast<Map<String, dynamic>>();
    for (final unit in (details['units'] as List?) ?? const []) {
      _units.add(_newUnit(columns, (unit as Map).cast<String, dynamic>()));
    }
  }

  @override
  void dispose() {
    for (final controller in [..._fields.values, for (final unit in _units) ...unit.values]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _sign() async {
    final bytes = await Navigator.push<Uint8List>(context, MaterialPageRoute(builder: (_) => const SignaturePadScreen(title: 'Tanda tangan customer')));
    if (bytes != null) {
      setState(() {
        _signature = bytes;
        _removeSignature = false;
      });
    }
  }

  Future<void> _submit(Map<String, dynamic> options) async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_purposes.isEmpty) {
      showMessage(context, 'Centang minimal satu tujuan kunjungan.', error: true);
      return;
    }

    final isPaint = _formType == 'cat';
    final fields = <String, String>{
      'form': _formType!,
      'visit_date': apiDate(_visitDate),
      for (final (index, purpose) in _purposes.indexed) 'purposes[$index]': purpose,
      for (final key in ['customer_name', 'contact_person', 'sales_name', 'topic', 'report', 'customer_signer_name']) key: _field(key).text.trim(),
      if (isPaint) ...{
        'address': _field('address').text.trim(),
        'phone': _field('phone').text.trim(),
        'conclusion': _field('conclusion').text.trim(),
        for (final key in ['sj_no', 'sps_no', ..._keys(options['paint_measurements'])]) 'details[$key]': _field('details.$key').text.trim(),
      } else ...{
        for (final key in [..._keys(options['ink_trial_fields']), ..._keys(options['ink_lot_fields'])]) 'details[$key]': _field('details.$key').text.trim(),
        for (final (index, unit) in _units.indexed)
          for (final entry in unit.entries) 'details[units][$index][${entry.key}]': entry.value.text.trim(),
      },
      for (final (index, id) in _removePhotoIds.indexed) 'remove_photo_ids[$index]': '$id',
      if (_removeSignature) 'remove_customer_signature': '1',
    };

    setState(() => _busy = true);
    try {
      final files = <UploadFile>[for (final (index, photo) in _photos.indexed) UploadFile('photos[$index]', photo.path)];
      if (_signature != null) {
        final file = File('${Directory.systemTemp.path}/ttd-customer-${DateTime.now().millisecondsSinceEpoch}.png');
        await file.writeAsBytes(_signature!);
        files.add(UploadFile('customer_signature', file.path));
      }
      if (!mounted) {
        return;
      }
      final api = SessionScope.of(context).api;
      await api.multipart(_isEditing ? 'technician-reports/${widget.existing!['id']}' : 'technician-reports', fields, files);
      if (mounted) {
        showMessage(context, _isEditing ? 'Laporan diperbarui.' : 'Laporan tersimpan. Buka laporan untuk PDF atau kirim ke customer.');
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

  static List<String> _keys(dynamic pairs) => [for (final pair in (pairs as List).cast<Map<String, dynamic>>()) pair['key'] as String];

  Widget _grid(List<Map<String, dynamic>> pairs) => LayoutBuilder(
    builder: (context, constraints) {
      final width = (constraints.maxWidth - 12) / 2;
      return Wrap(
        spacing: 12,
        runSpacing: 12,
        children: [
          for (final pair in pairs)
            SizedBox(
              width: width,
              child: TextFormField(
                controller: _field('details.${pair['key']}'),
                decoration: InputDecoration(labelText: pair['label'] as String),
              ),
            ),
        ],
      );
    },
  );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Ubah Laporan' : 'Isi Laporan Teknisi')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _options,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            final error = snapshot.error;
            return Center(child: Text(error is ApiException ? error.message : 'Gagal memuat formulir.'));
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final options = snapshot.data!;
          List<Map<String, dynamic>> list(String key) => (options[key] as List<dynamic>).cast<Map<String, dynamic>>();
          final forms = list('forms');
          final form = forms.firstWhere((item) => item['value'] == _formType, orElse: () => forms.first);
          final isPaint = form['value'] == 'cat';
          final unitColumns = list('ink_unit_columns');
          final existingPhotos = ((widget.existing?['photos'] as List?) ?? const []).cast<Map<String, dynamic>>();
          final keptPhotos = existingPhotos.where((photo) => !_removePhotoIds.contains(photo['id'])).length;
          final maxPhotos = (options['max_photos'] as int) - keptPhotos;
          final hasStoredSignature = widget.existing?['has_customer_signature'] == true && !_removeSignature;

          return Form(
            key: _form,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                SegmentedButton<String>(
                  segments: [for (final item in forms) ButtonSegment(value: item['value'] as String, label: Text(item['label'] as String))],
                  selected: {form['value'] as String},
                  onSelectionChanged: (selected) => setState(() {
                    _formType = selected.first;
                    _purposes.clear();
                  }),
                ),
                const SizedBox(height: 6),
                Text('${form['title']} · ${form['document_no']}', style: const TextStyle(color: AppTheme.muted, fontSize: 12.5)),
                const SectionTitle('Kunjungan'),
                OutlinedButton.icon(
                  icon: const Icon(Icons.event),
                  label: Text('Hari/tanggal: ${dateLabel(_visitDate.toIso8601String())}'),
                  onPressed: () async {
                    final now = DateTime.now();
                    final date = await showDatePicker(
                      context: context,
                      firstDate: now.subtract(const Duration(days: 365)),
                      lastDate: now,
                      initialDate: _visitDate,
                    );
                    if (date != null) {
                      setState(() => _visitDate = date);
                    }
                  },
                ),
                const SizedBox(height: 12),
                const Text('Tujuan kunjungan'),
                Wrap(
                  spacing: 8,
                  children: [
                    for (final purpose in (form['purposes'] as List).cast<Map<String, dynamic>>())
                      FilterChip(
                        label: Text(purpose['label'] as String),
                        selected: _purposes.contains(purpose['value']),
                        onSelected: (selected) => setState(() => selected ? _purposes.add(purpose['value'] as String) : _purposes.remove(purpose['value'])),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _field('customer_name'),
                  decoration: const InputDecoration(labelText: 'Customer'),
                  validator: requiredText,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _field('contact_person'),
                  decoration: const InputDecoration(labelText: 'Contact person'),
                ),
                if (isPaint) ...[
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _field('address'),
                    decoration: const InputDecoration(labelText: 'Alamat'),
                    maxLines: 2,
                    minLines: 1,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _field('phone'),
                    decoration: const InputDecoration(labelText: 'No. telp.'),
                    keyboardType: TextInputType.phone,
                  ),
                ],
                const SizedBox(height: 12),
                TextFormField(
                  controller: _field('sales_name'),
                  decoration: InputDecoration(labelText: isPaint ? 'Sales/TA' : 'Technical/Sales'),
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _field('topic'),
                  decoration: const InputDecoration(labelText: 'Topik'),
                  maxLines: 2,
                  minLines: 1,
                ),
                if (isPaint) ...[
                  const SectionTitle('Data cat'),
                  _grid([
                    {'key': 'sj_no', 'label': 'No SJ'},
                    {'key': 'sps_no', 'label': 'No SPS'},
                    ...list('paint_measurements'),
                  ]),
                ] else ...[
                  const SectionTitle('Trial'),
                  _grid(list('ink_trial_fields')),
                  const SizedBox(height: 12),
                  for (final (index, unit) in _units.indexed)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(12, 4, 4, 12),
                        child: Column(
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: Text('Unit printing ${index + 1}', style: const TextStyle(fontWeight: FontWeight.w600)),
                                ),
                                IconButton(
                                  tooltip: 'Hapus baris',
                                  icon: const Icon(Icons.close),
                                  onPressed: () {
                                    final removed = _units[index];
                                    setState(() => _units.removeAt(index));
                                    WidgetsBinding.instance.addPostFrameCallback((_) {
                                      for (final controller in removed.values) {
                                        controller.dispose();
                                      }
                                    });
                                  },
                                ),
                              ],
                            ),
                            Padding(
                              padding: const EdgeInsets.only(right: 8),
                              child: LayoutBuilder(
                                builder: (context, constraints) {
                                  final width = (constraints.maxWidth - 12) / 2;
                                  return Wrap(
                                    spacing: 12,
                                    runSpacing: 12,
                                    children: [
                                      for (final column in unitColumns)
                                        SizedBox(
                                          width: column['key'] == 'unit' ? constraints.maxWidth : width,
                                          child: TextFormField(
                                            controller: unit[column['key']],
                                            decoration: InputDecoration(labelText: column['label'] as String),
                                          ),
                                        ),
                                    ],
                                  );
                                },
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  if (_units.length < (options['ink_unit_rows'] as int))
                    OutlinedButton.icon(
                      icon: const Icon(Icons.add),
                      label: Text('Tambah unit printing (${_units.length}/${options['ink_unit_rows']})'),
                      onPressed: () => setState(() => _units.add(_newUnit(unitColumns))),
                    ),
                  const SizedBox(height: 12),
                  _grid(list('ink_lot_fields')),
                ],
                const SectionTitle('Laporan'),
                TextFormField(
                  controller: _field('report'),
                  decoration: const InputDecoration(labelText: 'Report', alignLabelWithHint: true),
                  minLines: 5,
                  maxLines: 12,
                  maxLength: 5000,
                  validator: requiredText,
                ),
                if (isPaint)
                  TextFormField(
                    controller: _field('conclusion'),
                    decoration: const InputDecoration(labelText: 'Kesimpulan', alignLabelWithHint: true),
                    minLines: 3,
                    maxLines: 8,
                    maxLength: 3000,
                  ),
                const SectionTitle('Tanda tangan customer'),
                TextFormField(
                  controller: _field('customer_signer_name'),
                  decoration: const InputDecoration(labelText: 'Nama customer yang tanda tangan'),
                ),
                const SizedBox(height: 12),
                if (_signature != null) ...[
                  SignaturePreview(_signature!),
                  const SizedBox(height: 8),
                ] else if (hasStoredSignature)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 8),
                    child: Text('Tanda tangan customer sudah tersimpan.', style: TextStyle(color: AppTheme.muted)),
                  ),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        icon: const Icon(Icons.draw_outlined),
                        label: Text(_signature != null || hasStoredSignature ? 'Ganti tanda tangan' : 'Minta tanda tangan'),
                        onPressed: _sign,
                      ),
                    ),
                    if (_signature != null || hasStoredSignature) ...[
                      const SizedBox(width: 8),
                      TextButton(
                        onPressed: () => setState(() {
                          _signature = null;
                          _removeSignature = widget.existing?['has_customer_signature'] == true;
                        }),
                        child: const Text('Hapus'),
                      ),
                    ],
                  ],
                ),
                const SectionTitle('Foto pendukung (opsional)'),
                if (existingPhotos.isNotEmpty)
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final photo in existingPhotos)
                        if (!_removePhotoIds.contains(photo['id']))
                          Chip(
                            avatar: const Icon(Icons.image, size: 18),
                            label: Text(photo['name'] as String),
                            onDeleted: () => setState(() => _removePhotoIds.add(photo['id'] as int)),
                          ),
                    ],
                  ),
                const SizedBox(height: 8),
                PhotoStrip(
                  photos: _photos,
                  max: maxPhotos < 0 ? 0 : maxPhotos,
                  onAdd: () async {
                    final photo = await PhotoPicker.cameraOrGallery(context);
                    if (photo != null) {
                      setState(() => _photos.add(photo));
                    }
                  },
                  onRemove: (index) => setState(() => _photos.removeAt(index)),
                ),
                const SizedBox(height: 24),
                SubmitButton(label: _isEditing ? 'Simpan perubahan' : 'Simpan laporan', busy: _busy, onPressed: () => _submit(options)),
              ],
            ),
          );
        },
      ),
    );
  }
}
