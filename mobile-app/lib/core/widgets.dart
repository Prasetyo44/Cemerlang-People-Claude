import 'package:flutter/material.dart';

import 'api_client.dart';

void showMessage(BuildContext context, String message, {bool error = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(message),
      backgroundColor: error ? Theme.of(context).colorScheme.error : null,
      duration: Duration(seconds: error ? 6 : 3),
    ));
}

void showError(BuildContext context, Object error) =>
    showMessage(context, error is ApiException ? error.message : 'Terjadi kesalahan: $error', error: true);

/// Label status berwarna: menunggu, disetujui, ditolak, dibatalkan, dibayar, dst.
class StatusChip extends StatelessWidget {
  const StatusChip(this.status, this.label, {super.key});

  final String? status;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final color = switch (status) {
      'disetujui' || 'hadir' || 'dibayar' || 'selesai' || 'order' => Colors.green,
      'ditolak' || 'alpa' || 'tidak_order' || 'tidak_bertemu_pic' => Colors.red,
      'dibatalkan' || 'libur' => Colors.grey,
      'terlambat' || 'menunggu' || 'final' || 'perlu_tindak_lanjut' || 'kunjungan_ulang' => Colors.orange,
      _ => Colors.blueGrey,
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(12)),
      child: Text(label ?? status ?? '-', style: TextStyle(color: color.shade800, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}

/// Daftar data dari server dengan tarik-untuk-muat-ulang, pesan kosong, dan pesan error yang jelas.
class RemoteList extends StatefulWidget {
  const RemoteList({super.key, required this.load, required this.itemBuilder, required this.emptyMessage, this.header});

  final Future<List<dynamic>> Function() load;
  final Widget Function(BuildContext context, Map<String, dynamic> item) itemBuilder;
  final String emptyMessage;
  final Widget? header;

  @override
  State<RemoteList> createState() => RemoteListState();
}

class RemoteListState extends State<RemoteList> {
  late Future<List<dynamic>> _items = widget.load();

  Future<void> reload() async {
    final future = widget.load();
    setState(() => _items = future);
    try {
      await future;
    } on Object {
      // Ditampilkan oleh FutureBuilder.
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: reload,
      child: FutureBuilder<List<dynamic>>(
        future: _items,
        builder: (context, snapshot) {
          final children = <Widget>[if (widget.header != null) widget.header!];

          if (snapshot.connectionState != ConnectionState.done) {
            children.add(const Padding(padding: EdgeInsets.all(32), child: Center(child: CircularProgressIndicator())));
          } else if (snapshot.hasError) {
            final error = snapshot.error;
            children.add(_Notice(icon: Icons.cloud_off, text: error is ApiException ? error.message : 'Gagal memuat data.', action: reload));
          } else if (snapshot.data!.isEmpty) {
            children.add(_Notice(icon: Icons.inbox_outlined, text: widget.emptyMessage));
          } else {
            children.addAll(snapshot.data!.map((item) {
              final tile = widget.itemBuilder(context, item as Map<String, dynamic>);
              return tile is Card ? tile : Card(child: tile);
            }));
          }

          children.add(const SizedBox(height: 88));

          return ListView(physics: const AlwaysScrollableScrollPhysics(), children: children);
        },
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.icon, required this.text, this.action});

  final IconData icon;
  final String text;
  final VoidCallback? action;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(32),
      child: Column(children: [
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.07), shape: BoxShape.circle),
          child: Icon(icon, size: 36, color: Theme.of(context).colorScheme.primary),
        ),
        const SizedBox(height: 14),
        Text(text, textAlign: TextAlign.center, style: TextStyle(color: Colors.grey.shade700)),
        if (action != null) TextButton(onPressed: action, child: const Text('Coba lagi')),
      ]),
    );
  }
}

/// Tombol simpan yang menampilkan loading dan mencegah tekan dua kali.
class SubmitButton extends StatelessWidget {
  const SubmitButton({super.key, required this.label, required this.busy, required this.onPressed});

  final String label;
  final bool busy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      height: 52,
      child: FilledButton(
        onPressed: busy ? null : onPressed,
        child: busy ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2)) : Text(label),
      ),
    );
  }
}

/// Judul kecil di atas sekelompok kartu.
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
      child: Text(text, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
    );
  }
}

class InfoRow extends StatelessWidget {
  const InfoRow(this.label, this.value, {super.key, this.bold = false});

  final String label;
  final String value;
  final bool bold;

  @override
  Widget build(BuildContext context) {
    final style = bold ? const TextStyle(fontWeight: FontWeight.bold) : null;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(flex: 5, child: Text(label, style: style)),
        Expanded(flex: 6, child: Text(value, textAlign: TextAlign.right, style: style)),
      ]),
    );
  }
}

/// Mengambil isi "data" dari jawaban daftar Laravel (dengan atau tanpa pagination).
List<dynamic> dataOf(dynamic body) => body is Map ? (body['data'] as List<dynamic>? ?? const []) : (body as List<dynamic>? ?? const []);

String? requiredText(String? value) => value == null || value.trim().isEmpty ? 'Wajib diisi' : null;
