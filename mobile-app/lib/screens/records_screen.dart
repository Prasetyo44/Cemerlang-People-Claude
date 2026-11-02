import 'dart:typed_data';

import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Dokumen pribadi (KTP, kontrak, sertifikat) dan surat HR milik karyawan.
class RecordsScreen extends StatelessWidget {
  const RecordsScreen({super.key, this.initialTab = 0});

  final int initialTab;

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return DefaultTabController(
      length: 2,
      initialIndex: initialTab,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Dokumen & Surat'),
          bottom: const TabBar(tabs: [Tab(text: 'Dokumen saya'), Tab(text: 'Surat HR')]),
        ),
        body: TabBarView(children: [
          RemoteList(
            load: () async => dataOf(await api.get('my/documents')),
            emptyMessage: 'Belum ada dokumen. HRD mengunggah dokumen Anda dari web.',
            itemBuilder: (context, document) {
              final expired = document['is_expired'] == true;
              final soon = document['expires_soon'] == true;
              return ListTile(
                leading: Icon(document['is_image'] == true ? Icons.image_outlined : Icons.description_outlined),
                title: Text('${document['type_label']}${document['number'] != null ? ' · ${document['number']}' : ''}'),
                subtitle: Text([
                  if (document['issued_on'] != null) 'Terbit ${dateLabel(document['issued_on'] as String?)}',
                  if (document['expires_on'] != null) 'Berlaku s.d. ${dateLabel(document['expires_on'] as String?)}',
                  '${document['file_name']}',
                ].join('\n')),
                isThreeLine: true,
                trailing: expired ? const StatusChip('ditolak', 'Kedaluwarsa') : (soon ? const StatusChip('menunggu', 'Segera habis') : null),
                onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => _DocumentView(document: document))),
              );
            },
          ),
          RemoteList(
            load: () async => dataOf(await api.get('my/letters')),
            emptyMessage: 'Belum ada surat HR untuk Anda.',
            itemBuilder: (context, letter) => ListTile(
              leading: Icon(letter['is_warning'] == true ? Icons.report_outlined : Icons.mail_outline),
              title: Text('${letter['type_label']} · ${letter['subject']}', maxLines: 2, overflow: TextOverflow.ellipsis),
              subtitle: Text('${letter['number']}\n${dateLabel(letter['issued_on'] as String?)}'
                  '${letter['valid_until'] != null ? ' · berlaku s.d. ${dateLabel(letter['valid_until'] as String?)}' : ''}'),
              isThreeLine: true,
              trailing: letter['is_voided'] == true
                  ? const StatusChip('dibatalkan', 'Dibatalkan')
                  : (letter['is_active_warning'] == true ? const StatusChip('ditolak', 'Masih berlaku') : null),
              onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => _LetterView(letter: letter))),
            ),
          ),
        ]),
      ),
    );
  }
}

class _DocumentView extends StatefulWidget {
  const _DocumentView({required this.document});

  final Map<String, dynamic> document;

  @override
  State<_DocumentView> createState() => _DocumentViewState();
}

class _DocumentViewState extends State<_DocumentView> {
  Future<Uint8List>? _image;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.document['is_image'] == true) {
      _image ??= SessionScope.of(context).api.getBytes('my/documents/${widget.document['id']}/file');
    }
  }

  @override
  Widget build(BuildContext context) {
    final document = widget.document;

    return Scaffold(
      appBar: AppBar(title: Text('${document['type_label']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (document['number'] != null) InfoRow('Nomor', '${document['number']}'),
        InfoRow('Terbit', dateLabel(document['issued_on'] as String?)),
        InfoRow('Berlaku sampai', document['expires_on'] == null ? 'Tidak ada batas' : dateLabel(document['expires_on'] as String?)),
        InfoRow('File', '${document['file_name']}'),
        if (document['notes'] != null) InfoRow('Catatan', '${document['notes']}'),
        const SizedBox(height: 16),
        if (_image != null)
          FutureBuilder<Uint8List>(
            future: _image,
            builder: (context, snapshot) {
              if (snapshot.hasError) {
                return Text('${snapshot.error}', style: const TextStyle(color: AppTheme.muted));
              }
              if (!snapshot.hasData) {
                return const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator()));
              }
              return InteractiveViewer(child: Image.memory(snapshot.data!));
            },
          )
        else
          const Text('File PDF bisa dibuka dari website Cemerlang People (menu Dokumen di profil Anda).', style: TextStyle(color: AppTheme.muted)),
      ]),
    );
  }
}

class _LetterView extends StatelessWidget {
  const _LetterView({required this.letter});

  final Map<String, dynamic> letter;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('${letter['type_label']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (letter['is_voided'] == true)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Text('Surat ini sudah dibatalkan HRD${letter['void_reason'] != null ? ': ${letter['void_reason']}' : '.'}', style: const TextStyle(color: Color(0xFF9B2C1E))),
          ),
        InfoRow('Nomor', '${letter['number']}'),
        InfoRow('Tanggal', dateLabel(letter['issued_on'] as String?)),
        if (letter['valid_until'] != null) InfoRow('Berlaku sampai', dateLabel(letter['valid_until'] as String?)),
        if (letter['signer'] != null) InfoRow('Ditandatangani', '${letter['signer']}'),
        const SectionTitle('Isi'),
        Text('${letter['subject']}', style: const TextStyle(fontWeight: FontWeight.w600)),
        if (letter['reference'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('Melanggar: ${letter['reference']}')),
        if (letter['details'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${letter['details']}')),
        const SizedBox(height: 16),
        const Text('Versi cetak berkop surat bisa diunduh dari website (menu Surat HR).', style: TextStyle(color: AppTheme.muted)),
      ]),
    );
  }
}
