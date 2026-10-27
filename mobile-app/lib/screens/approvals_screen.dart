import 'package:flutter/material.dart';

import '../core/widgets.dart';
import '../main.dart';
import 'request_detail.dart';

/// Kotak masuk persetujuan: cuti, koreksi absen, SPL lembur, dan reimbursement yang menunggu keputusan Anda.
class ApprovalsScreen extends StatefulWidget {
  const ApprovalsScreen({super.key});

  @override
  State<ApprovalsScreen> createState() => _ApprovalsScreenState();
}

class _ApprovalsScreenState extends State<ApprovalsScreen> {
  final _list = GlobalKey<RemoteListState>();

  Future<void> _decide(Map<String, dynamic> step, bool approve) async {
    final api = SessionScope.of(context).api;
    final note = await askNote(
      context,
      title: approve ? 'Setujui pengajuan?' : 'Tolak pengajuan?',
      label: approve ? 'Catatan (boleh kosong)' : 'Alasan penolakan',
      confirm: approve ? 'Setujui' : 'Tolak',
      required: !approve,
    );
    if (note == null || !mounted) {
      return;
    }
    try {
      await api.post('approvals/${step['id']}/${approve ? 'approve' : 'reject'}', {if (note.isNotEmpty) 'note': note});
      if (mounted) {
        showMessage(context, approve ? 'Disetujui.' : 'Ditolak.');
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
      appBar: AppBar(title: const Text('Persetujuan')),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('approvals')),
        emptyMessage: 'Tidak ada pengajuan yang menunggu persetujuan Anda.',
        itemBuilder: (context, step) {
          final subject = step['subject'] as Map<String, dynamic>? ?? const {};
          return Card(
            margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${subject['kind_label'] ?? ''} · ${subject['code'] ?? ''}', style: Theme.of(context).textTheme.labelLarge),
                const SizedBox(height: 4),
                Text('${subject['requester'] ?? ''}', style: Theme.of(context).textTheme.titleMedium),
                Text('${subject['summary'] ?? ''}'),
                Text('Tahap: ${step['label']}', style: Theme.of(context).textTheme.bodySmall),
                const SizedBox(height: 8),
                Row(mainAxisAlignment: MainAxisAlignment.end, children: [
                  TextButton(onPressed: () => _decide(step, false), child: const Text('Tolak')),
                  const SizedBox(width: 8),
                  FilledButton(onPressed: () => _decide(step, true), child: const Text('Setujui')),
                ]),
              ]),
            ),
          );
        },
      ),
    );
  }
}
