import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Pengajuan pengunduran diri dari HP: ajukan, pantau status dan daftar pengembalian barang, atau batalkan.
class ResignationScreen extends StatefulWidget {
  const ResignationScreen({super.key});

  @override
  State<ResignationScreen> createState() => _ResignationScreenState();
}

class _ResignationScreenState extends State<ResignationScreen> {
  Future<dynamic>? _data;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _data ??= SessionScope.of(context).api.get('my/resignation');
  }

  void _reload() => setState(() => _data = SessionScope.of(context).api.get('my/resignation'));

  Future<void> _submit(Map<String, dynamic> info) async {
    final changed = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => ActionForm(
          title: 'Ajukan Pengunduran Diri',
          path: 'my/resignation',
          submitLabel: 'Kirim ke HRD',
          doneMessage: 'Pengajuan resign terkirim ke HRD.',
          intro: 'Ajukan paling lambat ${info['notice_days']} hari sebelum hari kerja terakhir '
              '(paling cepat ${dateLabel(info['earliest_last_day'] as String?)}). HRD dan atasan Anda akan diberi tahu.',
          fields: const [
            FieldSpec('last_working_day', 'Hari kerja terakhir', date: true),
            FieldSpec('reason', 'Alasan', lines: 3, minLength: 5),
          ],
        ),
      ),
    );
    if (changed == true && mounted) {
      _reload();
    }
  }

  Future<void> _cancel(Map<String, dynamic> exit) async {
    try {
      await SessionScope.of(context).api.post('my/resignation/${exit['id']}/cancel');
      if (mounted) {
        showMessage(context, 'Pengajuan dibatalkan.');
        _reload();
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Pengunduran Diri')),
      body: FutureBuilder<dynamic>(
        future: _data,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text('${snapshot.error}', textAlign: TextAlign.center)));
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final info = Map<String, dynamic>.from(snapshot.data as Map);
          final exits = (info['data'] as List<dynamic>).cast<Map<String, dynamic>>();

          return RefreshIndicator(
            onRefresh: () async => _reload(),
            child: ListView(padding: const EdgeInsets.all(16), children: [
              if (info['can_submit'] == true)
                FilledButton.icon(
                  onPressed: () => _submit(info),
                  icon: const Icon(Icons.logout),
                  label: const Text('Ajukan pengunduran diri'),
                ),
              if (exits.isEmpty)
                const Padding(
                  padding: EdgeInsets.only(top: 24),
                  child: Text('Belum ada pengajuan. Bila ingin berhenti bekerja, ajukan dari sini agar HRD bisa menyiapkan serah terima dan gaji terakhir.',
                      style: TextStyle(color: AppTheme.muted)),
                ),
              for (final exit in exits) ...[
                const SizedBox(height: 16),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Expanded(child: Text('${exit['type_label']}', style: const TextStyle(fontWeight: FontWeight.w600))),
                        StatusChip(exit['status'] == 'selesai' ? 'selesai' : (exit['status'] == 'diajukan' ? 'menunggu' : exit['status'] as String?), exit['status_label'] as String?),
                      ]),
                      const SizedBox(height: 8),
                      InfoRow('Nomor', '${exit['code']}'),
                      InfoRow('Hari kerja terakhir', dateLabel(exit['last_working_day'] as String?)),
                      InfoRow('Alasan', '${exit['reason']}'),
                      if (exit['decision_note'] != null) InfoRow('Catatan HRD', '${exit['decision_note']}'),
                      if ((exit['checklist'] as List<dynamic>).isNotEmpty) ...[
                        const SectionTitle('Pengembalian & serah terima'),
                        for (final row in (exit['checklist'] as List<dynamic>).cast<Map<String, dynamic>>())
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 2),
                            child: Row(children: [
                              Icon(row['done'] == true ? Icons.check_circle : Icons.radio_button_unchecked, size: 18, color: row['done'] == true ? const Color(0xFF2F6B2A) : AppTheme.muted),
                              const SizedBox(width: 8),
                              Expanded(child: Text('${row['item']}')),
                            ]),
                          ),
                      ],
                      if (exit['can_cancel'] == true)
                        Align(
                          alignment: Alignment.centerRight,
                          child: TextButton(onPressed: () => _cancel(exit), child: const Text('Batalkan pengajuan')),
                        ),
                    ]),
                  ),
                ),
              ],
            ]),
          );
        },
      ),
    );
  }
}
