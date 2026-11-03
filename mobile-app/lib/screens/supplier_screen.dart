import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Pengecekan kendaraan supplier: siapa yang masih di dalam, catat kedatangan, dan catat keluar.
class SupplierScreen extends StatefulWidget {
  const SupplierScreen({super.key});

  @override
  State<SupplierScreen> createState() => _SupplierScreenState();
}

class _SupplierScreenState extends State<SupplierScreen> {
  final _inside = GlobalKey<RemoteListState>();
  final _today = GlobalKey<RemoteListState>();

  Future<void> _reloadAll() async {
    await Future.wait([
      for (final list in [_inside, _today])
        if (list.currentState != null) list.currentState!.reload(),
    ]);
  }

  Future<void> _arrive() async {
    final api = SessionScope.of(context).api;
    final Map<String, dynamic> options;
    try {
      options = await api.get('gate/suppliers/options') as Map<String, dynamic>;
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
      return;
    }
    if (!mounted) {
      return;
    }
    final known = (options['suppliers'] as List<dynamic>? ?? const []).cast<String>();
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => ActionForm(
          title: 'Kedatangan supplier',
          path: 'gate/suppliers',
          submitLabel: 'Catat masuk',
          doneMessage: 'Kendaraan supplier dicatat masuk.',
          photoLabel: 'Foto surat jalan / barang (boleh kosong)',
          maxPhotos: options['max_photos'] as int? ?? 3,
          initial: const {'vehicle_type': 'mobil'},
          fields: [
            const FieldSpec('vehicle_plate', 'Plat nomor kendaraan', hint: 'B 1234 XYZ', minLength: 3),
            FieldSpec('vehicle_type', 'Jenis kendaraan', choices: options['vehicle_types'] as List<dynamic>),
            const FieldSpec('driver_name', 'Pengendara / sopir', minLength: 3),
            FieldSpec('supplier_name', 'Nama PT supplier', minLength: 3, hint: known.isEmpty ? null : 'Contoh: ${known.take(2).join(', ')}'),
            const FieldSpec('goods', 'Nama barang yang dikirim', lines: 2, minLength: 3),
            const FieldSpec('delivery_note_number', 'No. surat jalan', optional: true),
            const FieldSpec('note', 'Catatan', optional: true),
          ],
        ),
      ),
    );
    if (saved == true) {
      await _reloadAll();
    }
  }

  Future<void> _depart(Map<String, dynamic> check) async {
    final note = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Catat keluar ${check['vehicle_plate']}?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${check['supplier_name']} · masuk ${timeLabel(check['arrived_at'] as String?)}', style: const TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 12),
          TextField(controller: note, decoration: const InputDecoration(labelText: 'Catatan (boleh kosong)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Catat keluar')),
        ],
      ),
    );
    if (confirmed != true || !mounted) {
      return;
    }
    try {
      final result = await SessionScope.of(context).api.post('gate/suppliers/${check['id']}/out', {'note': note.text.trim().isEmpty ? null : note.text.trim()}) as Map<String, dynamic>;
      if (mounted) {
        showMessage(context, '${result['message']}');
        await _reloadAll();
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  Widget _tile(Map<String, dynamic> check, {bool showDepart = true}) {
    final inside = check['is_inside'] == true;

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 12, 12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text('${check['vehicle_plate']} · ${check['vehicle_label']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
            StatusChip(inside ? 'menunggu' : 'selesai', inside ? 'Di dalam' : 'Keluar ${timeLabel(check['left_at'] as String?)}'),
          ]),
          const SizedBox(height: 4),
          Text('${check['supplier_name']} · sopir ${check['driver_name']}', style: const TextStyle(color: AppTheme.muted)),
          Text('Barang: ${check['goods']}', style: const TextStyle(color: AppTheme.muted)),
          Text('Masuk ${timeLabel(check['arrived_at'] as String?)}${check['duration'] != null ? ' · ${check['duration']}' : ''}', style: const TextStyle(color: AppTheme.muted)),
          if (inside && showDepart)
            Align(
              alignment: Alignment.centerRight,
              child: FilledButton.tonalIcon(icon: const Icon(Icons.logout), label: const Text('Catat keluar'), onPressed: () => _depart(check)),
            ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Kendaraan Supplier'),
          bottom: const TabBar(tabs: [Tab(text: 'Di dalam'), Tab(text: 'Hari ini')]),
        ),
        floatingActionButton: FloatingActionButton.extended(icon: const Icon(Icons.local_shipping_outlined), label: const Text('Catat kedatangan'), onPressed: _arrive),
        body: TabBarView(children: [
          RemoteList(
            key: _inside,
            load: () async => dataOf(await api.get('gate/suppliers')),
            emptyMessage: 'Tidak ada kendaraan supplier di dalam.',
            itemBuilder: (context, check) => _tile(check),
          ),
          RemoteList(
            key: _today,
            load: () async => dataOf(await api.get('gate/suppliers', query: {'filter': 'hari_ini'})),
            emptyMessage: 'Belum ada kendaraan supplier hari ini.',
            itemBuilder: (context, check) => _tile(check, showDepart: false),
          ),
        ]),
      ),
    );
  }
}
