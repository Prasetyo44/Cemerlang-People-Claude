import 'package:flutter/material.dart';

import 'api_client.dart';
import '../main.dart';
import 'motion.dart';
import 'theme.dart';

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

/// Label status berbentuk pil: menunggu (kuning), disetujui (hijau lembut), ditolak (merah lembut), dibatalkan (abu).
/// [onDark] dipakai di atas kartu gelap.
class StatusChip extends StatelessWidget {
  const StatusChip(this.status, this.label, {super.key, this.onDark = false});

  final String? status;
  final String? label;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    final (Color background, Color foreground) = switch (status) {
      'disetujui' || 'hadir' || 'dibayar' || 'selesai' || 'order' || 'diterima' || 'baik' => (const Color(0xFFDDEFD9), const Color(0xFF2F6B2A)),
      'ditolak' || 'alpa' || 'tidak_order' || 'tidak_bertemu_pic' || 'rusak' || 'hilang' => (const Color(0xFFF8DCD6), const Color(0xFF9B2C1E)),
      'dibatalkan' || 'libur' => (const Color(0xFFECE8E0), const Color(0xFF6B655C)),
      'terlambat' || 'menunggu' || 'final' || 'perlu_tindak_lanjut' || 'kunjungan_ulang' || 'diserahkan' || 'berjalan' => (AppTheme.goldSoft, AppTheme.goldDeep),
      _ => (const Color(0xFFE9E5DC), AppTheme.ink),
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: onDark ? AppTheme.gold : background, borderRadius: BorderRadius.circular(999)),
      child: Text(label ?? status ?? '-', style: TextStyle(color: onDark ? AppTheme.ink : foreground, fontSize: 12, fontWeight: FontWeight.w500)),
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
    setState(() {
      _items = future;
    });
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
            children.add(const SkeletonList());
          } else if (snapshot.hasError) {
            final error = snapshot.error;
            children.add(_Notice(icon: Icons.cloud_off, text: error is ApiException ? error.message : 'Gagal memuat data.', action: reload));
          } else if (snapshot.data!.isEmpty) {
            children.add(_Notice(icon: Icons.inbox_outlined, text: widget.emptyMessage));
          } else {
            children.addAll(snapshot.data!.indexed.map((entry) {
              final tile = widget.itemBuilder(context, entry.$2 as Map<String, dynamic>);
              return FadeSlideIn(index: entry.$1, child: tile is Card ? tile : Card(child: tile));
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
          decoration: const BoxDecoration(color: AppTheme.goldSoft, shape: BoxShape.circle),
          child: Icon(icon, size: 34, color: AppTheme.ink),
        ),
        const SizedBox(height: 14),
        Text(text, textAlign: TextAlign.center, style: const TextStyle(color: AppTheme.muted)),
        if (action != null) TextButton(onPressed: action, child: const Text('Coba lagi')),
      ]),
    );
  }
}

/// Kotak abu-abu berdenyut pelan selagi data dimuat (seperti aplikasi bank), menggantikan lingkaran berputar.
/// Hanya mengubah opacity, ringan untuk HP murah, dan diam bila pengguna mematikan animasi.
class SkeletonList extends StatefulWidget {
  const SkeletonList({super.key, this.count = 4});

  final int count;

  @override
  State<SkeletonList> createState() => _SkeletonListState();
}

class _SkeletonListState extends State<SkeletonList> with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 900))..repeat(reverse: true);

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);
    Widget bar(double widthFactor, double height) => FractionallySizedBox(
          widthFactor: widthFactor,
          alignment: Alignment.centerLeft,
          child: Container(height: height, decoration: BoxDecoration(color: const Color(0xFFEDE7DA), borderRadius: BorderRadius.circular(8))),
        );
    final cards = Column(children: [
      for (var i = 0; i < widget.count; i++)
        Card(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(18, 18, 18, 18),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  bar(i.isEven ? 0.55 : 0.4, 14),
                  const SizedBox(height: 10),
                  bar(i.isEven ? 0.8 : 0.7, 11),
                ]),
              ),
              const SizedBox(width: 16),
              Container(width: 72, height: 26, decoration: BoxDecoration(color: const Color(0xFFEDE7DA), borderRadius: BorderRadius.circular(99))),
            ]),
          ),
        ),
    ]);

    return Semantics(
      label: 'Memuat data',
      child: still ? cards : FadeTransition(opacity: Tween<double>(begin: 0.45, end: 1).animate(_pulse), child: cards),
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
      height: 54,
      child: FilledButton(
        onPressed: busy ? null : onPressed,
        child: busy ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(label),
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
      child: Text(text, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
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


/// Avatar karyawan: foto profil bila sudah dipasang, selain itu inisial nama di lingkaran emas.
class ProfileAvatar extends StatefulWidget {
  const ProfileAvatar({super.key, required this.name, this.size = 48});

  final String name;
  final double size;

  @override
  State<ProfileAvatar> createState() => _ProfileAvatarState();
}

class _ProfileAvatarState extends State<ProfileAvatar> {
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    SessionScope.of(context).ensurePhoto();
  }

  @override
  Widget build(BuildContext context) {
    final bytes = SessionScope.of(context).photoBytes;
    final initials = widget.name.trim().split(RegExp(r'\s+')).where((part) => part.isNotEmpty).take(2).map((part) => part[0].toUpperCase()).join();

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 250),
      child: Container(
        key: ValueKey(bytes?.length),
        width: widget.size,
        height: widget.size,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: AppTheme.gold,
          shape: BoxShape.circle,
          border: Border.all(color: Colors.white, width: 2),
          boxShadow: [BoxShadow(color: AppTheme.ink.withValues(alpha: 0.12), blurRadius: 10, offset: const Offset(0, 3))],
          image: bytes == null ? null : DecorationImage(image: MemoryImage(bytes), fit: BoxFit.cover),
        ),
        child: bytes != null
            ? null
            : Text(initials, style: TextStyle(color: AppTheme.ink, fontWeight: FontWeight.w600, fontSize: widget.size * 0.34)),
      ),
    );
  }
}
