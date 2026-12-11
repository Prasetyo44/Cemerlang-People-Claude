import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'request_detail.dart';

/// Reimbursement: ajukan penggantian biaya dengan foto nota, pantau persetujuan dan pencairan.
class ReimbursementScreen extends StatefulWidget {
  const ReimbursementScreen({super.key});

  @override
  State<ReimbursementScreen> createState() => _ReimbursementScreenState();
}

class _ReimbursementScreenState extends State<ReimbursementScreen> {
  final _list = GlobalKey<RemoteListState>();
  String _limit = '';

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Reimbursement')),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.add),
        label: const Text('Ajukan'),
        onPressed: () async {
          final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const ReimbursementForm()));
          if (created == true) {
            await _list.currentState?.reload();
          }
        },
      ),
      body: RemoteList(
        key: _list,
        load: () async {
          final response = await api.get('reimbursements');
          final limit = (response as Map<String, dynamic>)['limit'] as Map<String, dynamic>?;
          if (mounted) {
            setState(() => _limit = limit == null || limit['limit'] == null
                ? ''
                : 'Sisa plafon ${limit['year']}: ${rupiah(limit['remaining'] as int)} dari ${rupiah(limit['limit'] as int)}');
          }
          return dataOf(response);
        },
        header: _limit.isEmpty
            ? null
            : Padding(padding: const EdgeInsets.fromLTRB(16, 12, 16, 4), child: Text(_limit, style: const TextStyle(fontWeight: FontWeight.w600))),
        emptyMessage: 'Belum ada reimbursement.',
        itemBuilder: (context, item) => ListTile(
          title: Text(item['purpose'] as String),
          subtitle: Text('${item['code']} · ${rupiah(item['total_amount'] as int)}'
              '${item['payment_status_label'] != null ? '\n${item['payment_status_label']}' : ''}'),
          isThreeLine: item['payment_status_label'] != null,
          trailing: StatusChip(item['payment_status'] == 'dibayar' ? 'dibayar' : item['status'] as String?,
              item['payment_status'] == 'dibayar' ? 'Dibayar' : item['status_label'] as String?),
          onTap: () async {
            final items = (item['items'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
            final changed = await Navigator.push<bool>(
              context,
              MaterialPageRoute(
                builder: (_) => RequestDetail(
                  item: {...item, 'kind_label': 'Reimbursement'},
                  cancelPath: 'reimbursements/${item['id']}/cancel',
                  extra: [
                    InfoRow('Kebutuhan', item['purpose'] as String),
                    InfoRow('Total', rupiah(item['total_amount'] as int), bold: true),
                    if (item['paid_on'] != null) InfoRow('Dibayar', dateLabel(item['paid_on'] as String)),
                    const Divider(height: 24),
                    for (final receipt in items)
                      InfoRow('${dateLabel(receipt['expense_date'] as String)} · ${receipt['description']}', rupiah(receipt['amount'] as int)),
                  ],
                ),
              ),
            );
            if (changed == true) {
              await _list.currentState?.reload();
            }
          },
        ),
      ),
    );
  }
}

class _ReceiptDraft {
  DateTime? date;
  final description = TextEditingController();
  final amount = TextEditingController();
  final List<XFile> photos = [];

  void dispose() {
    description.dispose();
    amount.dispose();
  }
}

class ReimbursementForm extends StatefulWidget {
  const ReimbursementForm({super.key});

  @override
  State<ReimbursementForm> createState() => _ReimbursementFormState();
}

class _ReimbursementFormState extends State<ReimbursementForm> {
  final _form = GlobalKey<FormState>();
  final _purpose = TextEditingController();
  final List<_ReceiptDraft> _receipts = [_ReceiptDraft()];
  bool _busy = false;

  int get _total => _receipts.fold(0, (sum, receipt) => sum + (int.tryParse(receipt.amount.text) ?? 0));

  @override
  void dispose() {
    _purpose.dispose();
    for (final receipt in _receipts) {
      receipt.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    for (final (index, receipt) in _receipts.indexed) {
      if (receipt.date == null || receipt.photos.isEmpty) {
        showMessage(context, 'Nota ${index + 1}: isi tanggal dan minimal satu foto nota.', error: true);
        return;
      }
    }

    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.multipart('reimbursements', {
        'purpose': _purpose.text.trim(),
        for (final (index, receipt) in _receipts.indexed) ...{
          'items[$index][expense_date]': apiDate(receipt.date!),
          'items[$index][description]': receipt.description.text.trim(),
          'items[$index][amount]': receipt.amount.text.trim(),
        },
      }, [
        for (final (index, receipt) in _receipts.indexed)
          for (final photo in receipt.photos) UploadFile('items[$index][receipts][]', photo.path),
      ]);
      if (mounted) {
        showMessage(context, 'Reimbursement terkirim untuk persetujuan.');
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
      appBar: AppBar(title: const Text('Ajukan Reimbursement')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          TextFormField(
            controller: _purpose,
            decoration: const InputDecoration(labelText: 'Kebutuhan', hintText: 'Contoh: Bensin & tol kunjungan customer Bekasi'),
            validator: requiredText,
          ),
          for (final (index, receipt) in _receipts.indexed)
            Card(
              margin: const EdgeInsets.only(top: 16),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text('Nota ${index + 1}', style: Theme.of(context).textTheme.titleSmall)),
                    if (_receipts.length > 1)
                      IconButton(
                        icon: const Icon(Icons.delete_outline),
                        onPressed: () => setState(() => _receipts.removeAt(index).dispose()),
                      ),
                  ]),
                  OutlinedButton.icon(
                    icon: const Icon(Icons.event),
                    label: Text(receipt.date == null ? 'Tanggal nota' : dateLabel(receipt.date!.toIso8601String())),
                    onPressed: () async {
                      final now = DateTime.now();
                      final date = await showDatePicker(context: context, firstDate: now.subtract(const Duration(days: 365)), lastDate: now, initialDate: receipt.date ?? now);
                      if (date != null) {
                        setState(() => receipt.date = date);
                      }
                    },
                  ),
                  const SizedBox(height: 8),
                  TextFormField(controller: receipt.description, decoration: const InputDecoration(labelText: 'Keterangan'), validator: requiredText),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: receipt.amount,
                    decoration: const InputDecoration(labelText: 'Nominal', prefixText: 'Rp '),
                    keyboardType: TextInputType.number,
                    onChanged: (_) => setState(() {}),
                    validator: (value) => (int.tryParse(value ?? '') ?? 0) <= 0 ? 'Isi nominal tanpa titik' : null,
                  ),
                  const SizedBox(height: 8),
                  PhotoStrip(
                    photos: receipt.photos,
                    onAdd: () async {
                      final photo = await PhotoPicker.cameraOrGallery(context);
                      if (photo != null) {
                        setState(() => receipt.photos.add(photo));
                      }
                    },
                    onRemove: (photoIndex) => setState(() => receipt.photos.removeAt(photoIndex)),
                  ),
                ]),
              ),
            ),
          const SizedBox(height: 8),
          if (_receipts.length < 30)
            TextButton.icon(icon: const Icon(Icons.add), label: const Text('Tambah nota'), onPressed: () => setState(() => _receipts.add(_ReceiptDraft()))),
          const SizedBox(height: 8),
          InfoRow('Total', rupiah(_total), bold: true),
          const SizedBox(height: 16),
          SubmitButton(label: 'Kirim reimbursement', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}
