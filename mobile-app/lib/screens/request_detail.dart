import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Detail satu pengajuan beserta alur persetujuannya. Bisa dibatalkan selama masih menunggu.
class RequestDetail extends StatefulWidget {
  const RequestDetail({super.key, required this.item, required this.cancelPath, this.extra = const []});

  final Map<String, dynamic> item;
  final String? cancelPath;
  final List<Widget> extra;

  @override
  State<RequestDetail> createState() => _RequestDetailState();
}

class _RequestDetailState extends State<RequestDetail> {
  bool _busy = false;

  Future<void> _cancel() async {
    final note = await askNote(context, title: 'Batalkan pengajuan?', label: 'Alasan pembatalan', confirm: 'Batalkan');
    if (note == null || !mounted) {
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post(widget.cancelPath!, {'note': note});
      if (mounted) {
        showMessage(context, 'Pengajuan dibatalkan.');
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
    final item = widget.item;
    final steps = (item['steps'] ?? item['approval_steps']) as List<dynamic>? ?? const [];

    return Scaffold(
      appBar: AppBar(title: Text(item['code'] as String? ?? 'Detail')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Row(children: [
          Expanded(child: Text(item['leave_type'] as String? ?? item['kind_label'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium)),
          StatusChip(item['status'] as String?, item['status_label'] as String?),
        ]),
        const SizedBox(height: 8),
        if (item['start_date'] != null) InfoRow('Tanggal', '${dateLabel(item['start_date'] as String)} – ${dateLabel(item['end_date'] as String)}'),
        if (item['days'] != null) InfoRow('Jumlah hari', '${item['days']}'),
        if (item['reason'] != null) InfoRow('Alasan', item['reason'] as String),
        ...widget.extra,
        if (steps.isNotEmpty) ...[
          const Divider(height: 32),
          Text('Alur persetujuan', style: Theme.of(context).textTheme.titleSmall),
          for (final step in steps.cast<Map<String, dynamic>>())
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: CircleAvatar(radius: 14, child: Text('${step['order']}')),
              title: Text('${step['label']} · ${step['approver']}'),
              subtitle: Text([
                if (step['acted_by'] != null) '${step['acted_by']} · ${dateTimeLabel(step['acted_at'] as String?)}',
                if (step['note'] != null) '"${step['note']}"',
              ].join('\n')),
              trailing: StatusChip(step['status'] as String?, step['status_label'] as String?),
            ),
        ],
        if (widget.cancelPath != null && item['status'] == 'menunggu') ...[
          const SizedBox(height: 24),
          OutlinedButton.icon(
            onPressed: _busy ? null : _cancel,
            icon: const Icon(Icons.cancel_outlined),
            label: const Text('Batalkan pengajuan'),
          ),
        ],
      ]),
    );
  }
}

/// Dialog isian catatan, misalnya alasan batal atau tolak. Mengembalikan null bila dibatalkan.
Future<String?> askNote(BuildContext context, {required String title, required String label, required String confirm, bool required = true}) {
  final controller = TextEditingController();
  final form = GlobalKey<FormState>();

  return showDialog<String>(
    context: context,
    builder: (dialog) => AlertDialog(
      title: Text(title),
      content: Form(
        key: form,
        child: TextFormField(
          controller: controller,
          autofocus: true,
          maxLines: 3,
          decoration: InputDecoration(labelText: label),
          validator: required ? requiredText : null,
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(dialog), child: const Text('Kembali')),
        FilledButton(
          onPressed: () {
            if (form.currentState!.validate()) {
              Navigator.pop(dialog, controller.text.trim());
            }
          },
          child: Text(confirm),
        ),
      ],
    ),
  ).whenComplete(controller.dispose);
}
