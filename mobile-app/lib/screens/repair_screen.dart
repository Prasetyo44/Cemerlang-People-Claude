import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/api_client.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// E-Tiket Perbaikan: Kepala melapor kerusakan, teknisi Maintenance menentukan penanganan,
/// mencatat pengerjaan dengan foto, lalu melaporkan hasil; pemohon memverifikasi.
class RepairScreen extends StatefulWidget {
  const RepairScreen({super.key});

  @override
  State<RepairScreen> createState() => _RepairScreenState();
}

class _RepairScreenState extends State<RepairScreen> {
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
      final options = await SessionScope.of(context).api.get('repairs/options') as Map<String, dynamic>;
      if (mounted) {
        setState(() => _options = options);
      }
    } on Object {
      // Tombol lapor tetap tersembunyi; daftar menampilkan pesan errornya sendiri.
    }
  }

  Future<void> _reload() async {
    await Future.wait([if (_open.currentState != null) _open.currentState!.reload(), if (_closed.currentState != null) _closed.currentState!.reload()]);
  }

  Future<void> _openTicket(Map<String, dynamic> item) async {
    final options = _options;
    if (options == null) {
      return;
    }
    await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => RepairDetail(id: item['id'] as int, options: options)));
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;
    final options = _options;
    final isTechnician = options?['is_technician'] == true;

    Widget list(String filter, GlobalKey<RemoteListState> key, String empty) => RemoteList(
          key: key,
          load: () async => dataOf(await api.get('repairs', query: {'filter': filter})),
          emptyMessage: empty,
          itemBuilder: (context, item) => ListTile(
            title: Text('${item['asset_name']} · ${item['asset_code']}'),
            subtitle: Text('${item['code']} · ${item['department'] ?? '-'}\n'
                '${item['priority_label']}${item['pic'] != null ? ' · PIC ${item['pic']}' : ''}${item['is_overdue'] == true ? ' · Lewat target' : ''}'),
            isThreeLine: true,
            trailing: StatusChip(_chipStatus(item['status'] as String?), item['status_label'] as String?),
            onTap: () => _openTicket(item),
          ),
        );

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Tiket Perbaikan'),
          bottom: const TabBar(tabs: [Tab(text: 'Berjalan'), Tab(text: 'Selesai')]),
        ),
        floatingActionButton: options?['can_submit'] == true
            ? FloatingActionButton.extended(
                icon: const Icon(Icons.build_outlined),
                label: const Text('Lapor kerusakan'),
                onPressed: () async {
                  final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => RepairForm(options: options!)));
                  if (created == true) {
                    await _reload();
                  }
                },
              )
            : null,
        body: TabBarView(children: [
          list('berjalan', _open, isTechnician ? 'Tidak ada tiket yang perlu ditangani.' : 'Belum ada tiket perbaikan yang berjalan.'),
          list('selesai', _closed, 'Belum ada tiket yang selesai.'),
        ]),
      ),
    );
  }
}

String? _chipStatus(String? status) => switch (status) {
      'selesai' => 'selesai',
      'dibatalkan' => 'dibatalkan',
      'baru' || 'menunggu_verifikasi' => 'menunggu',
      _ => status,
    };

/// Lapor kerusakan baru, atau ubah laporan yang belum diperiksa Maintenance (bila [ticket] diisi).
class RepairForm extends StatelessWidget {
  const RepairForm({super.key, required this.options, this.ticket});

  final Map<String, dynamic> options;
  final Map<String, dynamic>? ticket;

  @override
  Widget build(BuildContext context) {
    final editing = ticket != null;
    final forOthers = options['can_submit_for_others'] == true;
    final requesters = (options['requesters'] as List<dynamic>?) ?? const [];
    return ActionForm(
      title: editing ? 'Ubah Laporan' : 'Lapor Kerusakan',
      path: editing ? 'repairs/${ticket!['id']}/update' : 'repairs',
      submitLabel: editing ? 'Simpan perubahan' : 'Kirim ke Maintenance',
      doneMessage: editing ? 'Laporan diperbarui.' : 'Tiket terkirim. Teknisi Maintenance sudah diberi tahu.',
      photoLabel: editing ? 'Tambah foto (opsional)' : 'Foto kerusakan (maks. ${options['max_photos']})',
      maxPhotos: editing ? ((options['max_photos'] as int? ?? 3) - (ticket!['photo_count'] as int? ?? 0)).clamp(0, 3) : options['max_photos'] as int? ?? 3,
      intro: forOthers ? 'Pilih pemohon = pemilik area/atasan yang nanti memeriksa hasil perbaikan. Teknisi tidak bisa jadi PIC untuk laporan atas namanya sendiri.' : null,
      initial: {
        if (!editing) 'requester_employee_id': options['default_requester_id'],
        if (!editing) 'incident_date': apiDate(DateTime.now()),
        ...?ticket,
      },
      fields: [
        if (forOthers && requesters.isNotEmpty) FieldSpec('requester_employee_id', 'Pemohon / pemilik area', choices: requesters, optional: true),
        FieldSpec('asset_type', 'Jenis aset', choices: options['asset_types'] as List<dynamic>),
        const FieldSpec('asset_name', 'Nama aset', hint: 'Contoh: Mixer tinta 200 L'),
        const FieldSpec('asset_code', 'Kode / nomor aset', hint: 'Contoh: MSN-03'),
        const FieldSpec('location', 'Lokasi', hint: 'Contoh: Lantai produksi'),
        const FieldSpec('incident_date', 'Tanggal rusak', date: true),
        FieldSpec('priority', 'Prioritas', choices: options['priorities'] as List<dynamic>),
        FieldSpec('asset_condition', 'Kondisi aset', choices: options['conditions'] as List<dynamic>),
        const FieldSpec('description', 'Kerusakan yang terjadi', hint: 'Ceritakan gejalanya', lines: 3, minLength: 10),
        const FieldSpec('impact', 'Dampak ke pekerjaan', hint: 'Contoh: Produksi tertunda', lines: 2, minLength: 5),
        const FieldSpec('contact', 'Kontak yang bisa dihubungi', hint: 'Contoh: Ext. 214 / nomor HP'),
      ],
    );
  }
}

/// Detail tiket dengan riwayat dan tombol tindakan sesuai peran pengguna.
class RepairDetail extends StatefulWidget {
  const RepairDetail({super.key, required this.id, required this.options});

  final int id;
  final Map<String, dynamic> options;

  @override
  State<RepairDetail> createState() => _RepairDetailState();
}

class _RepairDetailState extends State<RepairDetail> {
  late Future<Map<String, dynamic>> _ticket = _load();

  Future<Map<String, dynamic>> _load() async {
    final body = await SessionScope.of(context).api.get('repairs/${widget.id}') as Map<String, dynamic>;
    return body['data'] as Map<String, dynamic>;
  }

  void _reload() {
    final future = _load();
    setState(() {
      _ticket = future;
    });
  }

  Future<void> _open(Widget form) async {
    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => form));
    if (changed == true && mounted) {
      _reload();
    }
  }

  List<Widget> _actions(Map<String, dynamic> ticket) {
    final can = ticket['can'] as Map<String, dynamic>? ?? const {};
    final path = 'repairs/${ticket['id']}';
    final maxPhotos = widget.options['max_photos'] as int? ?? 3;

    return [
      if (can['work'] == true) ...[
        FilledButton.icon(
          icon: const Icon(Icons.add_a_photo_outlined),
          label: const Text('Catat pengerjaan + foto'),
          onPressed: () => _open(ActionForm(
            title: 'Catat Pengerjaan',
            path: '$path/progress',
            submitLabel: 'Simpan catatan',
            doneMessage: 'Catatan pengerjaan tersimpan.',
            photoLabel: 'Foto saat dikerjakan (maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            fields: const [FieldSpec('note', 'Apa yang dikerjakan', hint: 'Contoh: Bearing dilepas, menunggu sparepart', lines: 3, minLength: 5)],
          )),
        ),
        OutlinedButton.icon(
          icon: const Icon(Icons.task_alt),
          label: const Text('Selesai dikerjakan'),
          onPressed: () => _open(ActionForm(
            title: 'Laporan Selesai',
            path: '$path/complete',
            submitLabel: 'Kirim untuk verifikasi',
            doneMessage: 'Laporan terkirim. Pemohon diminta memverifikasi.',
            photoLabel: 'Foto hasil perbaikan (maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            intro: 'Pemohon akan memeriksa hasilnya. Bila belum beres, tiket dikembalikan ke Anda.',
            fields: const [
              FieldSpec('work_done', 'Pekerjaan yang dilakukan', hint: 'Contoh: Mengganti bearing motor mixer', lines: 3, minLength: 10),
              FieldSpec('test_result', 'Hasil uji fungsi', hint: 'Contoh: Mixer berputar stabil 30 menit', lines: 2, minLength: 10),
              FieldSpec('actual_cost', 'Biaya sebenarnya', number: true, optional: true),
            ],
          )),
        ),
      ],
      if (can['assess'] == true)
        FilledButton.tonalIcon(
          icon: const Icon(Icons.engineering_outlined),
          label: Text(ticket['method'] == null ? 'Tentukan penanganan' : 'Ubah penanganan / PIC'),
          onPressed: () => _open(ActionForm(
            title: 'Keputusan Penanganan',
            path: '$path/assess',
            submitLabel: 'Simpan keputusan',
            doneMessage: 'Keputusan tersimpan. PIC sudah diberi tahu.',
            fields: [
              FieldSpec('method', 'Cara penanganan', choices: widget.options['methods'] as List<dynamic>),
              const FieldSpec('diagnosis', 'Diagnosis', hint: 'Penyebab kerusakan', lines: 2, minLength: 10),
              const FieldSpec('plan', 'Rencana penanganan', lines: 2, minLength: 10),
              FieldSpec('pic_employee_id', 'PIC (teknisi)', choices: widget.options['technicians'] as List<dynamic>),
              const FieldSpec('target_date', 'Target selesai', date: true),
              const FieldSpec('estimated_cost', 'Estimasi biaya', number: true, optional: true),
              FieldSpec('vendor', 'Nama vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
              FieldSpec('vendor_contact', 'Kontak vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
              FieldSpec('vendor_handover', 'No./rencana serah terima ke vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
            ],
          )),
        ),
      if (can['verify'] == true) ...[
        FilledButton.icon(
          icon: const Icon(Icons.verified_outlined),
          label: const Text('Sudah beres'),
          onPressed: () => _open(ActionForm(
            title: 'Terima Hasil',
            path: '$path/verify',
            submitLabel: 'Terima, tiket selesai',
            doneMessage: 'Terima kasih. Tiket ditutup.',
            fixed: const {'accepted': true},
            fields: const [FieldSpec('note', 'Catatan', hint: 'Contoh: Mesin sudah normal', lines: 2, minLength: 5)],
          ))
        ),
        OutlinedButton.icon(
          icon: const Icon(Icons.replay),
          label: const Text('Belum beres, kembalikan'),
          onPressed: () => _open(ActionForm(
            title: 'Kembalikan ke Maintenance',
            path: '$path/verify',
            submitLabel: 'Kembalikan',
            doneMessage: 'Tiket dikembalikan ke teknisi.',
            fixed: const {'accepted': false},
            fields: const [FieldSpec('note', 'Apa yang masih bermasalah', lines: 2, minLength: 5)],
          ))
        ),
      ],
      if (can['edit'] == true)
        OutlinedButton.icon(
          icon: const Icon(Icons.edit_outlined),
          label: const Text('Ubah laporan'),
          onPressed: () => _open(RepairForm(options: widget.options, ticket: ticket)),
        ),
      if (can['cancel'] == true)
        TextButton.icon(
          icon: const Icon(Icons.delete_outline),
          label: const Text('Hapus / batalkan tiket'),
          onPressed: () => _open(ActionForm(
            title: 'Batalkan Tiket',
            path: '$path/cancel',
            submitLabel: 'Batalkan tiket',
            doneMessage: 'Tiket dibatalkan.',
            fields: const [FieldSpec('note', 'Alasan pembatalan', lines: 2, minLength: 5)],
          )),
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Detail Tiket')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _ticket,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(error is ApiException ? error.message : 'Gagal memuat tiket.')));
          }

          final ticket = snapshot.data!;
          final events = (ticket['events'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          final actions = _actions(ticket);

          return RefreshIndicator(
            onRefresh: () async {
              _reload();
              await _ticket;
            },
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Row(children: [
                Expanded(child: Text('${ticket['asset_name']}', style: Theme.of(context).textTheme.titleMedium)),
                StatusChip(_chipStatus(ticket['status'] as String?), ticket['status_label'] as String?),
              ]),
              const SizedBox(height: 8),
              InfoRow('Nomor tiket', '${ticket['code']}'),
              InfoRow('Aset', '${ticket['asset_type_label']} · ${ticket['asset_code']}'),
              InfoRow('Lokasi', '${ticket['location']}'),
              InfoRow('Pemohon', '${ticket['requester'] ?? '-'} (${ticket['department'] ?? '-'})'),
              InfoRow('Kontak', '${ticket['contact']}'),
              InfoRow('Prioritas', '${ticket['priority_label']}'),
              InfoRow('Kondisi', '${ticket['asset_condition_label']}'),
              InfoRow('Tanggal rusak', dateLabel(ticket['incident_date'] as String?)),
              InfoRow('Kerusakan', '${ticket['description']}'),
              InfoRow('Dampak', '${ticket['impact']}'),
              if (ticket['method'] != null) ...[
                const Divider(height: 24),
                InfoRow('Penanganan', '${ticket['method_label']}', bold: true),
                InfoRow('Diagnosis', '${ticket['diagnosis']}'),
                InfoRow('Rencana', '${ticket['plan']}'),
                InfoRow('PIC', '${ticket['pic'] ?? '-'}'),
                InfoRow('Target', '${dateLabel(ticket['target_date'] as String?)}${ticket['is_overdue'] == true ? ' (lewat)' : ''}'),
              ],
              if (ticket['work_done'] != null) ...[
                const Divider(height: 24),
                InfoRow('Pekerjaan', '${ticket['work_done']}'),
                InfoRow('Uji fungsi', '${ticket['test_result']}'),
                InfoRow('Biaya', rupiah(ticket['actual_cost'] as int?)),
              ],
              InfoRow('Foto terlampir', '${ticket['photo_count']}'),
              if (actions.isNotEmpty) ...[
                const SizedBox(height: 16),
                for (final action in actions) Padding(padding: const EdgeInsets.only(bottom: 8), child: SizedBox(width: double.infinity, height: 48, child: action)),
              ],
              const SectionTitle('Riwayat'),
              for (final event in events)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.history, color: AppTheme.muted),
                  title: Text('${event['action']}'),
                  subtitle: Text('${event['note'] != null ? '${event['note']}\n' : ''}${event['actor'] ?? ''} · ${dateTimeLabel(event['at'] as String?)}'),
                ),
              const SizedBox(height: 32),
            ]),
          );
        },
      ),
    );
  }
}
