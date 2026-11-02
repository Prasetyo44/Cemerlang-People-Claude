import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/action_form.dart';
import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Purchase: ajukan pembelian, pantau statusnya, dan (untuk Kepala/GM/Direksi) setujui atau tolak dari HP.
class PurchaseScreen extends StatefulWidget {
  const PurchaseScreen({super.key});

  @override
  State<PurchaseScreen> createState() => _PurchaseScreenState();
}

class _PurchaseScreenState extends State<PurchaseScreen> {
  final _lists = [GlobalKey<RemoteListState>(), GlobalKey<RemoteListState>(), GlobalKey<RemoteListState>()];
  Map<String, dynamic>? _options;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_options == null) {
      _loadOptions();
    }
  }

  Future<void> _loadOptions() async {
    try {
      final options = await SessionScope.of(context).api.get('purchases/options') as Map<String, dynamic>;
      if (mounted) {
        setState(() => _options = options);
      }
    } on Object {
      // Tombol ajukan tetap tersembunyi; daftar menampilkan pesan errornya sendiri.
    }
  }

  Future<void> _reload() async {
    await Future.wait([
      for (final list in _lists)
        if (list.currentState != null) list.currentState!.reload(),
    ]);
  }

  Future<void> _push(Widget screen) async {
    await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => screen));
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;
    final options = _options;

    Widget list(String filter, int index, String empty) => RemoteList(
          key: _lists[index],
          load: () async => dataOf(await api.get('purchases', query: {'filter': filter})),
          emptyMessage: empty,
          itemBuilder: (context, purchase) => ListTile(
            title: Text('${purchase['purpose']}', maxLines: 1, overflow: TextOverflow.ellipsis),
            subtitle: Text('${purchase['code']} · ${purchase['requester']}\n'
                '${rupiah(purchase['total'] as num?)}${purchase['is_urgent'] == true ? ' · MENDESAK' : ''} · perlu ${dateLabel(purchase['needed_date'] as String?)}'),
            isThreeLine: true,
            trailing: StatusChip(_chip(purchase['status'] as String?), purchase['status_label'] as String?),
            onTap: () => _push(PurchaseDetail(id: purchase['id'] as int)),
          ),
        );

    return DefaultTabController(
      length: 3,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Purchase'),
          bottom: const TabBar(tabs: [Tab(text: 'Berjalan'), Tab(text: 'Persetujuan'), Tab(text: 'Selesai')]),
        ),
        floatingActionButton: options?['can_submit'] == true
            ? FloatingActionButton.extended(
                icon: const Icon(Icons.add_shopping_cart),
                label: const Text('Ajukan purchase'),
                onPressed: () => _push(PurchaseForm(options: options!)),
              )
            : null,
        body: TabBarView(children: [
          list('berjalan', 0, 'Belum ada purchase yang berjalan.'),
          list('persetujuan', 1, 'Tidak ada purchase yang menunggu persetujuan Anda.'),
          list('selesai', 2, 'Belum ada purchase yang selesai.'),
        ]),
      ),
    );
  }
}

String? _chip(String? status) => switch (status) {
      'selesai' => 'selesai',
      'ditolak' || 'dibatalkan' => status,
      _ => 'menunggu',
    };

/// Satu baris barang di formulir purchase.
class _Line {
  final name = TextEditingController();
  final specification = TextEditingController();
  final quantity = TextEditingController(text: '1');
  final unit = TextEditingController(text: 'unit');
  final price = TextEditingController();
  String? category;

  void dispose() {
    for (final controller in [name, specification, quantity, unit, price]) {
      controller.dispose();
    }
  }
}

/// Formulir pengajuan purchase dengan beberapa barang dan foto produk/penawaran.
class PurchaseForm extends StatefulWidget {
  const PurchaseForm({super.key, required this.options});

  final Map<String, dynamic> options;

  @override
  State<PurchaseForm> createState() => _PurchaseFormState();
}

class _PurchaseFormState extends State<PurchaseForm> {
  final _form = GlobalKey<FormState>();
  final _purpose = TextEditingController();
  final _location = TextEditingController();
  final _vendor = TextEditingController();
  final _vendorUrl = TextEditingController();
  final _extraCost = TextEditingController();
  final List<_Line> _lines = [_Line()];
  final List<XFile> _photos = [];
  String _neededDate = apiDate(DateTime.now().add(const Duration(days: 7)));
  String? _ticketId;
  bool _urgent = false;
  bool _busy = false;

  @override
  void dispose() {
    for (final controller in [_purpose, _location, _vendor, _vendorUrl, _extraCost]) {
      controller.dispose();
    }
    for (final line in _lines) {
      line.dispose();
    }
    super.dispose();
  }

  int get _total {
    var total = int.tryParse(_extraCost.text.trim()) ?? 0;
    for (final line in _lines) {
      total += ((double.tryParse(line.quantity.text.trim().replaceAll(',', '.')) ?? 0) * (int.tryParse(line.price.text.trim()) ?? 0)).round();
    }
    return total;
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_lines.any((line) => line.category == null)) {
      showMessage(context, 'Pilih kategori setiap barang.', error: true);
      return;
    }
    final fields = <String, String>{
      'needed_date': _neededDate,
      'is_urgent': _urgent ? '1' : '0',
      'purpose': _purpose.text.trim(),
      'delivery_location': _location.text.trim(),
      'vendor_suggestion': _vendor.text.trim(),
      'vendor_url': _vendorUrl.text.trim(),
      'extra_cost': _extraCost.text.trim().isEmpty ? '0' : _extraCost.text.trim(),
      'repair_ticket_id': _ticketId ?? '',
      for (final (index, line) in _lines.indexed) ...{
        'lines[$index][name]': line.name.text.trim(),
        'lines[$index][specification]': line.specification.text.trim(),
        'lines[$index][category]': line.category!,
        'lines[$index][quantity]': line.quantity.text.trim().replaceAll(',', '.'),
        'lines[$index][unit]': line.unit.text.trim(),
        'lines[$index][unit_price]': line.price.text.trim(),
      },
    };
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.multipart('purchases', fields, [for (final photo in _photos) UploadFile('photos[]', photo.path)]);
      if (mounted) {
        showMessage(context, 'Purchase diajukan. Atasan sudah diberi tahu.');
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

  String? _required(String? value) => (value?.trim().isEmpty ?? true) ? 'Wajib diisi' : null;

  String? _number(String? value) => double.tryParse(value?.trim().replaceAll(',', '.') ?? '') == null ? 'Isi angka' : null;

  Widget _lineCard(int index, _Line line, List<Map<String, dynamic>> categories) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
        child: Column(children: [
          Row(children: [
            Expanded(child: Text('Barang ${index + 1}', style: const TextStyle(fontWeight: FontWeight.w600))),
            if (_lines.length > 1)
              IconButton(tooltip: 'Hapus barang', icon: const Icon(Icons.close), onPressed: () => setState(() => _lines.removeAt(index).dispose())),
          ]),
          TextFormField(controller: line.name, decoration: const InputDecoration(labelText: 'Nama barang'), validator: _required),
          TextFormField(controller: line.specification, decoration: const InputDecoration(labelText: 'Spesifikasi (opsional)')),
          DropdownButtonFormField<String>(
            initialValue: line.category,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Kategori'),
            items: [for (final category in categories) DropdownMenuItem(value: '${category['value']}', child: Text('${category['label']}'))],
            onChanged: (value) => setState(() => line.category = value),
          ),
          Row(children: [
            Expanded(child: TextFormField(controller: line.quantity, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Jumlah'), validator: _number, onChanged: (_) => setState(() {}))),
            const SizedBox(width: 8),
            Expanded(child: TextFormField(controller: line.unit, decoration: const InputDecoration(labelText: 'Satuan'), validator: _required)),
          ]),
          TextFormField(
            controller: line.price,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: 'Perkiraan harga satuan', prefixText: 'Rp '),
            validator: (value) => int.tryParse(value?.trim() ?? '') == null ? 'Isi angka tanpa titik' : null,
            onChanged: (_) => setState(() {}),
          ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final categories = (widget.options['categories'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final tickets = (widget.options['repair_tickets'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final maxLines = widget.options['max_lines'] as int? ?? 30;
    final maxPhotos = widget.options['max_photos'] as int? ?? 3;

    return Scaffold(
      appBar: AppBar(title: const Text('Ajukan Purchase')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          const Text('Disetujui Kepala lalu GM/Direksi, kemudian diproses HRD/GA.', style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 12),
          TextFormField(
            controller: _purpose,
            decoration: const InputDecoration(labelText: 'Untuk keperluan apa', hintText: 'Contoh: Kursi operator yang patah'),
            minLines: 2,
            maxLines: 4,
            validator: (value) => (value?.trim().length ?? 0) < 5 ? 'Minimal 5 huruf' : null,
          ),
          TextFormField(controller: _location, decoration: const InputDecoration(labelText: 'Barang diterima di', hintText: 'Contoh: Lantai produksi'), validator: _required),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            icon: const Icon(Icons.event),
            label: Text('Dibutuhkan tanggal: ${dateLabel(_neededDate)}'),
            onPressed: () async {
              final now = DateTime.now();
              final date = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 365)), initialDate: DateTime.parse(_neededDate));
              if (date != null) {
                setState(() => _neededDate = apiDate(date));
              }
            },
          ),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: const Text('Mendesak'), value: _urgent, onChanged: (value) => setState(() => _urgent = value)),
          if (tickets.isNotEmpty)
            DropdownButtonFormField<String>(
              initialValue: _ticketId,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Untuk tiket perbaikan (opsional)'),
              items: [
                const DropdownMenuItem(value: '', child: Text('Tidak terkait tiket')),
                for (final ticket in tickets) DropdownMenuItem(value: '${ticket['id']}', child: Text('${ticket['name']}', overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (value) => setState(() => _ticketId = value == '' ? null : value),
            ),
          const SectionTitle('Barang'),
          for (final (index, line) in _lines.indexed) _lineCard(index, line, categories),
          if (_lines.length < maxLines)
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(icon: const Icon(Icons.add), label: const Text('Tambah barang'), onPressed: () => setState(() => _lines.add(_Line()))),
            ),
          TextFormField(
            controller: _extraCost,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: 'Ongkir / biaya lain (opsional)', prefixText: 'Rp '),
            onChanged: (_) => setState(() {}),
          ),
          TextFormField(controller: _vendor, decoration: const InputDecoration(labelText: 'Saran toko/vendor (opsional)')),
          TextFormField(controller: _vendorUrl, keyboardType: TextInputType.url, decoration: const InputDecoration(labelText: 'Tautan produk (opsional)', hintText: 'https://...')),
          const SizedBox(height: 12),
          Text('Perkiraan total: ${rupiah(_total)}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
          const SizedBox(height: 12),
          Text('Foto produk / penawaran (opsional, maks. $maxPhotos)', style: Theme.of(context).textTheme.titleSmall),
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
          SubmitButton(label: 'Kirim pengajuan', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}

/// Detail purchase dengan daftar barang, riwayat, dan tombol setujui/tolak/batal.
class PurchaseDetail extends StatefulWidget {
  const PurchaseDetail({super.key, required this.id});

  final int id;

  @override
  State<PurchaseDetail> createState() => _PurchaseDetailState();
}

class _PurchaseDetailState extends State<PurchaseDetail> {
  late Future<Map<String, dynamic>> _purchase = _load();

  Future<Map<String, dynamic>> _load() async {
    final body = await SessionScope.of(context).api.get('purchases/${widget.id}') as Map<String, dynamic>;
    return body['data'] as Map<String, dynamic>;
  }

  void _reload() {
    final future = _load();
    setState(() {
      _purchase = future;
    });
  }

  Future<void> _open(Widget form) async {
    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => form));
    if (changed == true && mounted) {
      _reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Detail Purchase')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _purchase,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(error is ApiException ? error.message : 'Gagal memuat purchase.')));
          }

          final purchase = snapshot.data!;
          final can = purchase['can'] as Map<String, dynamic>? ?? const {};
          final path = 'purchases/${purchase['id']}';
          final lines = (purchase['lines'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          final events = (purchase['events'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

          return ListView(padding: const EdgeInsets.all(16), children: [
            Row(children: [
              Expanded(child: Text('${purchase['code']}', style: Theme.of(context).textTheme.titleMedium)),
              StatusChip(_chip(purchase['status'] as String?), purchase['status_label'] as String?),
            ]),
            const SizedBox(height: 8),
            InfoRow('Keperluan', '${purchase['purpose']}'),
            InfoRow('Pemohon', '${purchase['requester']} (${purchase['department'] ?? '-'})'),
            InfoRow('Dibutuhkan', '${dateLabel(purchase['needed_date'] as String?)}${purchase['is_urgent'] == true ? ' · mendesak' : ''}'),
            InfoRow('Diterima di', '${purchase['delivery_location']}'),
            if (purchase['repair_ticket'] != null) InfoRow('Tiket perbaikan', '${purchase['repair_ticket']}'),
            InfoRow('Atasan', '${purchase['supervisor'] ?? '-'}'),
            InfoRow('GM/Direksi', '${purchase['final_approver'] ?? '-'}'),
            if (purchase['vendor_suggestion'] != null) InfoRow('Saran vendor', '${purchase['vendor_suggestion']}'),
            if (purchase['decision_note'] != null) InfoRow('Catatan keputusan', '${purchase['decision_note']}'),
            if (purchase['supplier'] != null) InfoRow('Pemasok', '${purchase['supplier']} · ${purchase['order_number'] ?? ''}'),
            InfoRow('Foto', '${purchase['photo_count']}'),
            const SectionTitle('Barang'),
            for (final line in lines)
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text('${line['name']}${line['specification'] != null ? ' · ${line['specification']}' : ''}'),
                subtitle: Text('${line['category_label']} · ${line['quantity']} ${line['unit']} × ${rupiah(line['unit_price'] as num?)}'),
                trailing: Text(rupiah(line['total'] as num?)),
              ),
            if ((purchase['extra_cost'] as num? ?? 0) > 0) InfoRow('Biaya lain', rupiah(purchase['extra_cost'] as num?)),
            InfoRow('Total', rupiah(purchase['total'] as num?), bold: true),
            const SizedBox(height: 16),
            if (can['decide'] == true) ...[
              FilledButton.icon(
                icon: const Icon(Icons.check),
                label: const Text('Setujui'),
                onPressed: () => _open(ActionForm(
                  title: 'Setujui Purchase',
                  path: '$path/approve',
                  submitLabel: 'Setujui',
                  doneMessage: 'Purchase disetujui.',
                  intro: '${purchase['purpose']} · ${rupiah(purchase['total'] as num?)}',
                  fields: const [FieldSpec('note', 'Catatan (opsional)', lines: 2, optional: true)],
                )),
              ),
              const SizedBox(height: 8),
              OutlinedButton.icon(
                icon: const Icon(Icons.close),
                label: const Text('Tolak'),
                onPressed: () => _open(ActionForm(
                  title: 'Tolak Purchase',
                  path: '$path/reject',
                  submitLabel: 'Tolak',
                  doneMessage: 'Purchase ditolak.',
                  fields: const [FieldSpec('note', 'Alasan penolakan', lines: 2, minLength: 3)],
                )),
              ),
            ],
            if (can['cancel'] == true)
              TextButton.icon(
                icon: const Icon(Icons.delete_outline),
                label: const Text('Batalkan pengajuan'),
                onPressed: () => _open(ActionForm(
                  title: 'Batalkan Purchase',
                  path: '$path/cancel',
                  submitLabel: 'Batalkan',
                  doneMessage: 'Pengajuan dibatalkan.',
                  fields: const [FieldSpec('note', 'Alasan', lines: 2, minLength: 3)],
                )),
              ),
            const SectionTitle('Riwayat'),
            for (final event in events)
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.history, color: AppTheme.muted),
                title: Text('${event['action']}'),
                subtitle: Text('${event['note'] != null ? '${event['note']}\n' : ''}${event['actor'] ?? ''} · ${dateTimeLabel(event['at'] as String?)}'),
              ),
            const SizedBox(height: 32),
          ]);
        },
      ),
    );
  }
}
