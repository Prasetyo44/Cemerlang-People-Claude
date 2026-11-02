import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Peminjaman inventaris: Kepala/HRD mengajukan, pejabat menyetujui, petugas menyerahkan dengan foto,
/// peminjam mengonfirmasi terima, lalu petugas mencatat pengembalian.
class InventoryLoanScreen extends StatefulWidget {
  const InventoryLoanScreen({super.key});

  @override
  State<InventoryLoanScreen> createState() => _InventoryLoanScreenState();
}

class _InventoryLoanScreenState extends State<InventoryLoanScreen> {
  final _open = GlobalKey<RemoteListState>();
  final _closed = GlobalKey<RemoteListState>();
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
      final options = await SessionScope.of(context).api.get('inventory-loans/options') as Map<String, dynamic>;
      if (mounted) {
        setState(() => _options = options);
      }
    } on Object {
      // Tombol ajukan tetap tersembunyi; daftar menampilkan pesan errornya sendiri.
    }
  }

  Future<void> _reload() async {
    await Future.wait([
      for (final list in [_open, _closed])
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

    Widget list(String filter, GlobalKey<RemoteListState> key, String empty) => RemoteList(
          key: key,
          load: () async => dataOf(await api.get('inventory-loans', query: {'filter': filter})),
          emptyMessage: empty,
          itemBuilder: (context, loan) => ListTile(
            title: Text('${loan['item']} · ${loan['quantity']} ${loan['unit']}'),
            subtitle: Text('${loan['code']} · peminjam ${loan['borrower']}\n'
                'Kembali ${dateLabel(loan['due_date'] as String?)}${loan['is_overdue'] == true ? ' · TERLAMBAT' : ''}'),
            isThreeLine: true,
            trailing: StatusChip(_chip(loan['status'] as String?), loan['status_label'] as String?),
            onTap: options == null ? null : () => _push(InventoryLoanDetail(id: loan['id'] as int, options: options)),
          ),
        );

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Peminjaman Inventaris'),
          bottom: const TabBar(tabs: [Tab(text: 'Berjalan'), Tab(text: 'Selesai')]),
        ),
        floatingActionButton: options?['can_create'] == true
            ? FloatingActionButton.extended(
                icon: const Icon(Icons.add),
                label: const Text('Ajukan pinjam'),
                onPressed: () => _push(ActionForm(
                  title: 'Ajukan Peminjaman',
                  path: 'inventory-loans',
                  submitLabel: 'Kirim untuk disetujui',
                  doneMessage: 'Peminjaman diajukan. Pejabat yang mengetahui sudah diberi tahu.',
                  intro: 'Peminjam, petugas penyerah (dari departemen pemilik barang), dan pejabat yang mengetahui harus tiga orang berbeda.',
                  initial: {'start_date': apiDate(DateTime.now())},
                  fields: [
                    FieldSpec('inventory_item_id', 'Barang', choices: options!['items'] as List<dynamic>),
                    const FieldSpec('quantity', 'Jumlah', number: true, prefix: ''),
                    FieldSpec('borrower_employee_id', 'Peminjam', choices: options['employees'] as List<dynamic>),
                    FieldSpec('handover_employee_id', 'Petugas penyerah', choices: options['handover_staff'] as List<dynamic>),
                    FieldSpec('approver_employee_id', 'Pejabat yang mengetahui', choices: options['approvers'] as List<dynamic>),
                    const FieldSpec('start_date', 'Mulai pinjam', date: true),
                    const FieldSpec('due_date', 'Rencana kembali', date: true),
                    const FieldSpec('purpose', 'Keperluan', lines: 2),
                    const FieldSpec('location', 'Dipakai di mana', hint: 'Contoh: Kantor customer Bekasi'),
                    const FieldSpec('accessories', 'Kelengkapan (opsional)', hint: 'Contoh: charger, tas', optional: true),
                  ],
                )),
              )
            : null,
        body: TabBarView(children: [
          list('berjalan', _open, 'Tidak ada peminjaman yang berjalan.'),
          list('selesai', _closed, 'Belum ada peminjaman yang selesai.'),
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

/// Detail peminjaman dengan tombol sesuai peran pengguna (pejabat, petugas penyerah, peminjam).
class InventoryLoanDetail extends StatefulWidget {
  const InventoryLoanDetail({super.key, required this.id, required this.options});

  final int id;
  final Map<String, dynamic> options;

  @override
  State<InventoryLoanDetail> createState() => _InventoryLoanDetailState();
}

class _InventoryLoanDetailState extends State<InventoryLoanDetail> {
  late Future<Map<String, dynamic>> _loan = _load();
  bool _busy = false;

  Future<Map<String, dynamic>> _load() async {
    final body = await SessionScope.of(context).api.get('inventory-loans/${widget.id}') as Map<String, dynamic>;
    return body['data'] as Map<String, dynamic>;
  }

  void _reload() {
    final future = _load();
    setState(() {
      _loan = future;
    });
  }

  Future<void> _open(Widget form) async {
    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => form));
    if (changed == true && mounted) {
      _reload();
    }
  }

  Future<void> _confirmReceipt() async {
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('inventory-loans/${widget.id}/confirm-receipt', const {});
      if (mounted) {
        showMessage(context, 'Penerimaan barang dikonfirmasi.');
        _reload();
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

  List<Widget> _actions(Map<String, dynamic> loan) {
    final can = loan['can'] as Map<String, dynamic>? ?? const {};
    final path = 'inventory-loans/${loan['id']}';
    final maxPhotos = widget.options['max_photos'] as int? ?? 3;

    return [
      if (can['decide'] == true) ...[
        FilledButton.icon(
          icon: const Icon(Icons.check),
          label: const Text('Setujui'),
          onPressed: () => _open(ActionForm(
            title: 'Setujui Peminjaman',
            path: '$path/approve',
            submitLabel: 'Setujui',
            doneMessage: 'Disetujui. Petugas penyerah sudah diberi tahu.',
            fields: const [FieldSpec('note', 'Catatan (opsional)', lines: 2, optional: true)],
          )),
        ),
        OutlinedButton.icon(
          icon: const Icon(Icons.close),
          label: const Text('Tolak'),
          onPressed: () => _open(ActionForm(
            title: 'Tolak Peminjaman',
            path: '$path/reject',
            submitLabel: 'Tolak',
            doneMessage: 'Peminjaman ditolak.',
            fields: const [FieldSpec('note', 'Alasan', lines: 2, minLength: 5)],
          )),
        ),
      ],
      if (can['hand_over'] == true)
        FilledButton.icon(
          icon: const Icon(Icons.outbox_outlined),
          label: const Text('Serahkan barang + foto'),
          onPressed: () => _open(ActionForm(
            title: 'Serahkan Barang',
            path: '$path/hand-over',
            submitLabel: 'Simpan penyerahan',
            doneMessage: 'Penyerahan tercatat. Peminjam diminta konfirmasi.',
            photoLabel: 'Foto kondisi barang (wajib, maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            fields: const [FieldSpec('note', 'Kondisi & kelengkapan saat diserahkan', lines: 2)],
          )),
        ),
      if (can['confirm_receipt'] == true)
        FilledButton.icon(
          icon: const Icon(Icons.inventory_2_outlined),
          label: const Text('Barang sudah saya terima'),
          onPressed: _busy ? null : _confirmReceipt,
        ),
      if (can['physical_receipt'] == true)
        OutlinedButton.icon(
          icon: const Icon(Icons.receipt_long_outlined),
          label: const Text('Catat tanda terima kertas'),
          onPressed: () => _open(ActionForm(
            title: 'Tanda Terima Fisik',
            path: '$path/physical-receipt',
            submitLabel: 'Simpan',
            doneMessage: 'Tanda terima tercatat.',
            intro: 'Untuk peminjam yang tidak memakai aplikasi: foto tanda terima yang sudah ditandatangani.',
            photoLabel: 'Foto tanda terima (wajib)',
            maxPhotos: maxPhotos,
            fields: const [FieldSpec('note', 'Keterangan', lines: 2)],
          )),
        ),
      if (can['receive_return'] == true)
        FilledButton.tonalIcon(
          icon: const Icon(Icons.assignment_return_outlined),
          label: const Text('Terima pengembalian'),
          onPressed: () => _open(ActionForm(
            title: 'Terima Pengembalian',
            path: '$path/return',
            submitLabel: 'Simpan pengembalian',
            doneMessage: 'Pengembalian tercatat.',
            photoLabel: 'Foto kondisi saat kembali (wajib, maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            fields: [
              FieldSpec('condition', 'Kondisi barang', choices: widget.options['conditions'] as List<dynamic>),
              const FieldSpec('note', 'Catatan pemeriksaan', lines: 2),
            ],
          )),
        ),
      if (can['cancel'] == true)
        TextButton.icon(
          icon: const Icon(Icons.delete_outline),
          label: const Text('Batalkan peminjaman'),
          onPressed: () => _open(ActionForm(
            title: 'Batalkan Peminjaman',
            path: '$path/cancel',
            submitLabel: 'Batalkan',
            doneMessage: 'Peminjaman dibatalkan.',
            fields: const [FieldSpec('note', 'Alasan', lines: 2, minLength: 5)],
          )),
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Detail Peminjaman')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _loan,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(child: TextButton(onPressed: _reload, child: Text('${snapshot.error}\nCoba lagi', textAlign: TextAlign.center)));
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final loan = snapshot.data!;
          final actions = _actions(loan);

          return ListView(padding: const EdgeInsets.all(16), children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text('${loan['item']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 17))),
                    StatusChip(_chip(loan['status'] as String?), loan['status_label'] as String?),
                  ]),
                  Text('${loan['code']} · ${loan['item_code'] ?? ''}', style: const TextStyle(color: AppTheme.muted)),
                  const SizedBox(height: 8),
                  InfoRow('Jumlah', '${loan['quantity']} ${loan['unit']}'),
                  InfoRow('Peminjam', '${loan['borrower']}'),
                  InfoRow('Petugas penyerah', '${loan['handover']}'),
                  InfoRow('Pejabat yang mengetahui', '${loan['approver']}'),
                  InfoRow('Periode', '${dateLabel(loan['start_date'] as String?)} – ${dateLabel(loan['due_date'] as String?)}'),
                  InfoRow('Keperluan', '${loan['purpose']}'),
                  InfoRow('Lokasi pakai', '${loan['location']}'),
                  if (loan['accessories'] != null) InfoRow('Kelengkapan', '${loan['accessories']}'),
                  if (loan['decision_note'] != null) InfoRow('Catatan keputusan', '${loan['decision_note']}'),
                  if (loan['handover_note'] != null) InfoRow('Catatan serah terima', '${loan['handover_note']}'),
                  if (loan['return_condition_label'] != null) InfoRow('Kondisi kembali', '${loan['return_condition_label']}'),
                  if (loan['return_note'] != null) InfoRow('Catatan kembali', '${loan['return_note']}'),
                  InfoRow('Foto', '${loan['photo_count']}'),
                ]),
              ),
            ),
            const SizedBox(height: 12),
            for (final action in actions) Padding(padding: const EdgeInsets.only(bottom: 8), child: action),
          ]);
        },
      ),
    );
  }
}
