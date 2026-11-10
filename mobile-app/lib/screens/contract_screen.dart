import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/external.dart';
import '../core/format.dart';
import '../core/signature_pad.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Kontrak kerja digital: karyawan membaca isi kontrak lalu menandatangani dengan jari, di mana pun berada.
class ContractScreen extends StatefulWidget {
  const ContractScreen({super.key});

  @override
  State<ContractScreen> createState() => _ContractScreenState();
}

class _ContractScreenState extends State<ContractScreen> {
  final _list = GlobalKey<RemoteListState>();

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Kontrak Kerja')),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('my/contracts')),
        emptyMessage: 'Belum ada kontrak kerja digital untuk Anda.',
        itemBuilder: (context, contract) => ListTile(
          leading: Icon(contract['can_sign'] == true ? Icons.draw_outlined : Icons.verified_outlined),
          title: Text('${contract['type_label']} · ${contract['code']}'),
          subtitle: Text('${dateLabel(contract['start_date'] as String?)} – '
              '${contract['end_date'] == null ? 'tidak ditentukan' : dateLabel(contract['end_date'] as String?)}'),
          trailing: contract['can_sign'] == true
              ? const StatusChip('menunggu', 'Perlu tanda tangan')
              : const StatusChip('disetujui', 'Ditandatangani'),
          onTap: () async {
            await Navigator.push<void>(context, MaterialPageRoute(builder: (_) => _ContractView(contract: contract)));
            await _list.currentState?.reload();
          },
        ),
      ),
    );
  }
}

class _ContractView extends StatefulWidget {
  const _ContractView({required this.contract});

  final Map<String, dynamic> contract;

  @override
  State<_ContractView> createState() => _ContractViewState();
}

class _ContractViewState extends State<_ContractView> {
  late Map<String, dynamic> _contract = widget.contract;
  Uint8List? _signature;
  bool _agreed = false;
  bool _busy = false;

  Future<void> _draw() async {
    final bytes = await Navigator.push<Uint8List>(
      context,
      MaterialPageRoute(builder: (_) => const SignaturePadScreen(title: 'Tanda tangan Anda', hint: 'Tanda tangani di kotak di bawah dengan jari, sama seperti di atas kertas.')),
    );
    if (bytes != null && mounted) {
      setState(() => _signature = bytes);
    }
  }

  Future<void> _sign() async {
    if (_signature == null || !_agreed) {
      showMessage(context, 'Buat tanda tangan dan centang pernyataan terlebih dahulu.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final file = File('${Directory.systemTemp.path}/ttd-kontrak-${DateTime.now().millisecondsSinceEpoch}.png');
      await file.writeAsBytes(_signature!);
      if (!mounted) {
        return;
      }
      final api = SessionScope.of(context).api;
      final response = await api.multipart('my/contracts/${_contract['id']}/sign', {'agreed': '1'}, [UploadFile('signature', file.path)]);
      if (mounted) {
        setState(() => _contract = Map<String, dynamic>.from((response as Map)['data'] as Map));
        showMessage(context, 'Kontrak ditandatangani. Terima kasih!');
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
    final contract = _contract;
    final canSign = contract['can_sign'] == true;

    return Scaffold(
        appBar: AppBar(title: Text('${contract['code']}')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          Text('${contract['title']}', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 8),
          InfoRow('Status', '${contract['status_label']}'),
          InfoRow('Jabatan', '${contract['position'] ?? '-'}'),
          InfoRow('Mulai', dateLabel(contract['start_date'] as String?)),
          InfoRow('Berakhir', contract['end_date'] == null ? 'Tidak ditentukan (karyawan tetap)' : dateLabel(contract['end_date'] as String?)),
          InfoRow('Upah', '${contract['wage']}'),
          if (contract['company_signer'] != null) InfoRow('Ditandatangani perusahaan', '${contract['company_signer']} · ${dateTimeLabel(contract['company_signed_at'] as String?)}'),
          if (contract['employee_signed_at'] != null) InfoRow('Anda tanda tangan', dateTimeLabel(contract['employee_signed_at'] as String?)),
          const SectionTitle('Isi kontrak'),
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20), border: Border.all(color: const Color(0xFFE4DDD0))),
            child: SelectableText('${contract['body']}', style: const TextStyle(height: 1.55)),
          ),
          const SizedBox(height: 16),
          if (canSign) ...[
            const SectionTitle('Tanda tangan'),
            if (_signature != null) ...[SignaturePreview(_signature!), const SizedBox(height: 8)],
            OutlinedButton.icon(
              onPressed: _busy ? null : _draw,
              icon: const Icon(Icons.draw_outlined),
              label: Text(_signature == null ? 'Buat tanda tangan' : 'Ulangi tanda tangan'),
            ),
            CheckboxListTile(
              contentPadding: EdgeInsets.zero,
              controlAffinity: ListTileControlAffinity.leading,
              value: _agreed,
              onChanged: _busy ? null : (value) => setState(() => _agreed = value ?? false),
              title: const Text('Saya sudah membaca, memahami, dan menyetujui seluruh isi kontrak ini.'),
            ),
            const Text('Waktu, alamat jaringan, dan HP Anda dicatat sebagai bukti tanda tangan.', style: TextStyle(color: AppTheme.muted, fontSize: 13)),
            const SizedBox(height: 12),
            SubmitButton(label: 'Tanda tangani kontrak', busy: _busy, onPressed: _sign),
          ] else
            OutlinedButton.icon(
              onPressed: () => ExternalApps.openUrl(context, '${contract['print_url']}'),
              icon: const Icon(Icons.picture_as_pdf_outlined),
              label: const Text('Buka versi cetak / PDF (perlu login website)'),
            ),
        ]),
    );
  }
}
