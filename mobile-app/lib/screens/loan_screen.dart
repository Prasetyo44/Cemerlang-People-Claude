import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Kasbon: ajukan, pantau sisa cicilan, dan (untuk Direksi) setujui atau tolak kasbon karyawan.
class LoanScreen extends StatefulWidget {
  const LoanScreen({super.key});

  @override
  State<LoanScreen> createState() => _LoanScreenState();
}

class _LoanScreenState extends State<LoanScreen> {
  final _mine = GlobalKey<RemoteListState>();
  final _approvals = GlobalKey<RemoteListState>();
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
      final options = await SessionScope.of(context).api.get('loans/options') as Map<String, dynamic>;
      if (mounted) {
        setState(() => _options = options);
      }
    } on Object {
      // Tombol ajukan tetap tersembunyi; daftar menampilkan pesan errornya sendiri.
    }
  }

  Future<void> _reload() async {
    await Future.wait([
      for (final list in [_mine, _approvals])
        if (list.currentState != null) list.currentState!.reload(),
    ]);
  }

  Future<void> _open(Widget form) async {
    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => form));
    if (changed == true) {
      await _reload();
    }
  }

  Future<void> _cancel(Map<String, dynamic> loan) async {
    final api = SessionScope.of(context).api;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan kasbon?'),
        content: Text('Kasbon ${rupiah(loan['amount'] as num?)} akan dibatalkan.'),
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
      await api.post('loans/${loan['id']}/cancel', const {});
      if (mounted) {
        showMessage(context, 'Kasbon dibatalkan.');
        await _reload();
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  Widget _card(Map<String, dynamic> loan, {required bool showName}) {
    final can = loan['can'] as Map<String, dynamic>? ?? const {};
    final status = loan['status'] as String?;

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 12, 12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(
              child: Text(showName ? '${loan['employee']}' : rupiah(loan['amount'] as num?), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
            ),
            StatusChip(switch (status) { 'berjalan' => 'menunggu', 'lunas' => 'selesai', _ => status }, loan['status_label'] as String?),
          ]),
          const SizedBox(height: 4),
          if (showName) Text('${rupiah(loan['amount'] as num?)} · ${loan['department'] ?? '-'}', style: const TextStyle(color: AppTheme.muted)),
          Text('${loan['code']} · dicicil ${loan['installments']}x ${rupiah(loan['installment_amount'] as num?)}', style: const TextStyle(color: AppTheme.muted)),
          if (status == 'berjalan') Text('Sisa ${rupiah(loan['remaining_amount'] as num?)}', style: const TextStyle(fontWeight: FontWeight.w500)),
          Text('Keperluan: ${loan['reason']}'),
          if (loan['decision_note'] != null) Text('Catatan: ${loan['decision_note']}', style: const TextStyle(color: AppTheme.muted)),
          if (can['decide'] == true || can['cancel'] == true)
            Wrap(alignment: WrapAlignment.end, spacing: 8, children: [
              if (can['cancel'] == true) TextButton(onPressed: () => _cancel(loan), child: const Text('Batalkan')),
              if (can['decide'] == true) ...[
                OutlinedButton(
                  onPressed: () => _open(ActionForm(
                    title: 'Tolak Kasbon',
                    path: 'loans/${loan['id']}/reject',
                    submitLabel: 'Tolak',
                    doneMessage: 'Kasbon ditolak.',
                    fields: const [FieldSpec('note', 'Alasan penolakan', lines: 2, minLength: 5)],
                  )),
                  child: const Text('Tolak'),
                ),
                FilledButton(
                  onPressed: () => _open(ActionForm(
                    title: 'Setujui Kasbon',
                    path: 'loans/${loan['id']}/approve',
                    submitLabel: 'Setujui',
                    doneMessage: 'Kasbon disetujui. Cicilan otomatis dipotong dari gaji.',
                    intro: '${loan['employee']} · ${rupiah(loan['amount'] as num?)} dicicil ${loan['installments']}x',
                    fields: const [FieldSpec('note', 'Catatan (opsional)', lines: 2, optional: true)],
                  )),
                  child: const Text('Setujui'),
                ),
              ],
            ]),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;
    final options = _options;
    final isDirector = options?['is_director'] == true;

    final mine = RemoteList(
      key: _mine,
      load: () async => dataOf(await api.get('loans')),
      emptyMessage: 'Belum ada kasbon.',
      itemBuilder: (context, loan) => _card(loan, showName: false),
    );

    return DefaultTabController(
      length: isDirector ? 2 : 1,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Kasbon'),
          bottom: isDirector ? const TabBar(tabs: [Tab(text: 'Kasbon saya'), Tab(text: 'Perlu persetujuan')]) : null,
        ),
        floatingActionButton: options == null
            ? null
            : FloatingActionButton.extended(
                icon: const Icon(Icons.add),
                label: const Text('Ajukan kasbon'),
                onPressed: () => _open(ActionForm(
                  title: 'Ajukan Kasbon',
                  path: 'loans',
                  submitLabel: 'Kirim ke Direksi',
                  doneMessage: 'Kasbon diajukan. Direksi sudah diberi tahu.',
                  intro: 'Nominal ${rupiah(options['min_amount'] as num?)} sampai ${rupiah(options['max_amount'] as num?)}, '
                      'dicicil 1 sampai ${options['max_installments']} kali gajian. Cicilan dipotong otomatis dari slip gaji.',
                  fields: const [
                    FieldSpec('amount', 'Nominal kasbon', number: true, hint: 'Contoh: 1500000'),
                    FieldSpec('installments', 'Berapa kali cicilan', number: true, prefix: '', hint: 'Contoh: 3'),
                    FieldSpec('reason', 'Keperluan', lines: 2, minLength: 5),
                  ],
                )),
              ),
        body: isDirector
            ? TabBarView(children: [
                mine,
                RemoteList(
                  key: _approvals,
                  load: () async => dataOf(await api.get('loans', query: {'filter': 'persetujuan'})),
                  emptyMessage: 'Tidak ada kasbon yang menunggu persetujuan.',
                  itemBuilder: (context, loan) => _card(loan, showName: true),
                ),
              ])
            : mine,
      ),
    );
  }
}
