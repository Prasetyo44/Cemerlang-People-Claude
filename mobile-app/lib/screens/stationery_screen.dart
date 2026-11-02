import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Bon ATK: pilih barang dari katalog cabang, ajukan, lalu ambil pada hari layanan.
class StationeryScreen extends StatefulWidget {
  const StationeryScreen({super.key});

  @override
  State<StationeryScreen> createState() => _StationeryScreenState();
}

class _StationeryScreenState extends State<StationeryScreen> {
  final _list = GlobalKey<RemoteListState>();

  Future<void> _create() async {
    final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const StationeryForm()));
    if (created == true) {
      await _list.currentState?.reload();
    }
  }

  Future<void> _cancel(Map<String, dynamic> request) async {
    final api = SessionScope.of(context).api;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan bon ATK?'),
        content: Text('Bon ${request['code']} dibatalkan dan stok dikembalikan.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Tidak')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Batalkan')),
        ],
      ),
    );
    if (confirmed != true) {
      return;
    }
    try {
      await api.post('stationery/${request['id']}/cancel', const {});
      if (mounted) {
        showMessage(context, 'Bon ATK dibatalkan.');
        await _list.currentState?.reload();
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Bon ATK')),
      floatingActionButton: FloatingActionButton.extended(icon: const Icon(Icons.add), label: const Text('Minta ATK'), onPressed: _create),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('stationery')),
        emptyMessage: 'Belum ada bon ATK.',
        itemBuilder: (context, request) {
          final status = request['status'] as String?;
          final lines = (request['lines'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          return Card(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 12, 12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Expanded(child: Text('${request['code']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
                  StatusChip(switch (status) { 'diajukan' || 'disiapkan' => 'menunggu', 'diserahkan' => 'selesai', _ => status }, request['status_label'] as String?),
                ]),
                const SizedBox(height: 4),
                Text('${request['purpose']}'),
                for (final line in lines)
                  Text('• ${line['name']}: ${line['issued_quantity'] ?? line['quantity']} ${line['unit']}', style: const TextStyle(color: AppTheme.muted)),
                Text(
                  status == 'diserahkan'
                      ? 'Diterima ${request['receiver_name']} · ${dateTimeLabel(request['issued_at'] as String?)}'
                      : 'Jadwal ambil: ${dateLabel(request['service_date'] as String?)}',
                  style: const TextStyle(color: AppTheme.muted),
                ),
                if (request['note'] != null) Text('Catatan: ${request['note']}', style: const TextStyle(color: AppTheme.muted)),
                if ((request['can'] as Map<String, dynamic>?)?['cancel'] == true)
                  Align(alignment: Alignment.centerRight, child: TextButton(onPressed: () => _cancel(request), child: const Text('Batalkan'))),
              ]),
            ),
          );
        },
      ),
    );
  }
}

/// Formulir bon ATK dengan beberapa baris barang.
class StationeryForm extends StatefulWidget {
  const StationeryForm({super.key});

  @override
  State<StationeryForm> createState() => _StationeryFormState();
}

class _StationeryFormState extends State<StationeryForm> {
  final _form = GlobalKey<FormState>();
  final _purpose = TextEditingController();
  final List<({int? itemId, TextEditingController quantity})> _lines = [];
  late Future<Map<String, dynamic>> _options = _load();
  bool _busy = false;

  Future<Map<String, dynamic>> _load() async => await SessionScope.of(context).api.get('stationery/options') as Map<String, dynamic>;

  @override
  void initState() {
    super.initState();
    _addLine();
  }

  @override
  void dispose() {
    _purpose.dispose();
    for (final line in _lines) {
      line.quantity.dispose();
    }
    super.dispose();
  }

  void _addLine() => _lines.add((itemId: null, quantity: TextEditingController(text: '1')));

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_lines.any((line) => line.itemId == null)) {
      showMessage(context, 'Pilih barang di setiap baris.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('stationery', {
        'purpose': _purpose.text.trim(),
        'lines': [
          for (final line in _lines) {'stationery_item_id': line.itemId, 'quantity': int.parse(line.quantity.text.trim())},
        ],
      });
      if (mounted) {
        showMessage(context, 'Bon ATK terkirim ke HRD/GA.');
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
    return Scaffold(
      appBar: AppBar(title: const Text('Minta ATK')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _options,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                Text('${snapshot.error}', textAlign: TextAlign.center),
                TextButton(onPressed: () => setState(() => _options = _load()), child: const Text('Coba lagi')),
              ]),
            );
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final options = snapshot.data!;
          final items = (options['items'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          final maxLines = options['max_lines'] as int? ?? 20;
          if (items.isEmpty) {
            return const Center(child: Padding(padding: EdgeInsets.all(24), child: Text('Katalog ATK cabang Anda belum diisi HRD/GA.', textAlign: TextAlign.center)));
          }

          return Form(
            key: _form,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Text('ATK diambil setiap hari ${options['service_day']}. Jadwal terdekat: ${dateLabel(options['next_service_date'] as String?)}.',
                  style: const TextStyle(color: AppTheme.muted)),
              const SizedBox(height: 12),
              TextFormField(
                controller: _purpose,
                decoration: const InputDecoration(labelText: 'Keperluan', hintText: 'Contoh: Kebutuhan admin gudang'),
                validator: (value) => (value?.trim().length ?? 0) < 5 ? 'Minimal 5 huruf' : null,
              ),
              const SizedBox(height: 12),
              for (final (index, line) in _lines.indexed)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Expanded(
                      flex: 3,
                      child: DropdownButtonFormField<int>(
                        initialValue: line.itemId,
                        isExpanded: true,
                        decoration: InputDecoration(labelText: 'Barang ${index + 1}'),
                        items: [
                          for (final item in items)
                            DropdownMenuItem(value: item['id'] as int, child: Text('${item['name']} (stok ${item['stock']} ${item['unit']})', overflow: TextOverflow.ellipsis)),
                        ],
                        onChanged: (value) => setState(() => _lines[index] = (itemId: value, quantity: line.quantity)),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: TextFormField(
                        controller: line.quantity,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(labelText: 'Jumlah'),
                        validator: (value) => (int.tryParse(value?.trim() ?? '') ?? 0) < 1 ? 'Min. 1' : null,
                      ),
                    ),
                    if (_lines.length > 1)
                      IconButton(
                        tooltip: 'Hapus baris',
                        icon: const Icon(Icons.close),
                        onPressed: () => setState(() => _lines.removeAt(index).quantity.dispose()),
                      ),
                  ]),
                ),
              if (_lines.length < maxLines)
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(icon: const Icon(Icons.add), label: const Text('Tambah barang'), onPressed: () => setState(_addLine)),
                ),
              const SizedBox(height: 16),
              SubmitButton(label: 'Kirim bon ATK', busy: _busy, onPressed: _submit),
            ]),
          );
        },
      ),
    );
  }
}
