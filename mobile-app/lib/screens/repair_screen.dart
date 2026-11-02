import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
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

/// Satu isian di formulir tindakan tiket.
class _Field {
  const _Field(this.name, this.label, {this.hint, this.lines = 1, this.number = false, this.date = false, this.choices, this.minLength = 0, this.optional = false, this.showWhen});

  final String name;
  final String label;
  final String? hint;
  final int lines;
  final bool number;
  final bool date;
  final List<dynamic>? choices;
  final int minLength;
  final bool optional;

  /// Isian hanya tampil (dan dikirim) bila syarat ini terpenuhi, misalnya data vendor hanya untuk metode pihak ketiga.
  final bool Function(Map<String, String> values)? showWhen;
}

/// Formulir sederhana untuk setiap tindakan tiket (lapor, keputusan, catat pengerjaan, selesai, verifikasi, batal).
class _ActionForm extends StatefulWidget {
  const _ActionForm({required this.title, required this.path, required this.fields, required this.submitLabel, required this.doneMessage, this.photoLabel, this.maxPhotos = 3, this.fixed = const {}, this.intro, this.initial = const {}});

  final String title;
  final String path;
  final List<_Field> fields;
  final String submitLabel;
  final String doneMessage;

  /// null = tanpa foto.
  final String? photoLabel;
  final int maxPhotos;
  final Map<String, dynamic> fixed;
  final String? intro;

  /// Nilai awal isian, misalnya saat mengubah laporan yang sudah ada.
  final Map<String, dynamic> initial;

  @override
  State<_ActionForm> createState() => _ActionFormState();
}

class _ActionFormState extends State<_ActionForm> {
  final _form = GlobalKey<FormState>();
  final Map<String, TextEditingController> _text = {};
  final Map<String, String> _values = {};
  final List<XFile> _photos = [];
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    for (final field in widget.fields) {
      final value = widget.initial[field.name];
      if (value == null) {
        continue;
      }
      if (field.date || field.choices != null) {
        final text = '$value';
        final known = field.date || field.choices!.cast<Map<String, dynamic>>().any((choice) => '${choice['value'] ?? choice['id']}' == text);
        if (known) {
          _values[field.name] = text;
        }
      } else {
        _controller(field.name).text = '$value';
      }
    }
  }

  @override
  void dispose() {
    for (final controller in _text.values) {
      controller.dispose();
    }
    super.dispose();
  }

  TextEditingController _controller(String name) => _text.putIfAbsent(name, TextEditingController.new);

  bool _visible(_Field field) => field.showWhen?.call(_values) ?? true;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    for (final field in widget.fields.where((field) => (field.date || field.choices != null) && !field.optional && _visible(field))) {
      if ((_values[field.name] ?? '').isEmpty) {
        showMessage(context, 'Pilih ${field.label.toLowerCase()}.', error: true);
        return;
      }
    }

    final values = <String, String>{
      for (final field in widget.fields.where(_visible))
        field.name: (field.date || field.choices != null) ? (_values[field.name] ?? '') : _controller(field.name).text.trim(),
    };

    setState(() => _busy = true);
    try {
      final api = SessionScope.of(context).api;
      if (widget.photoLabel != null) {
        await api.multipart(widget.path, {...values, ...widget.fixed.map((key, value) => MapEntry(key, '$value'))}, [
          for (final photo in _photos) UploadFile('photos[]', photo.path),
        ]);
      } else {
        await api.post(widget.path, {...values, ...widget.fixed});
      }
      if (mounted) {
        showMessage(context, widget.doneMessage);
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

  Widget _input(_Field field) {
    if (field.choices != null) {
      return DropdownButtonFormField<String>(
        initialValue: _values[field.name],
        isExpanded: true,
        decoration: InputDecoration(labelText: field.label),
        items: [
          for (final choice in field.choices!.cast<Map<String, dynamic>>())
            DropdownMenuItem(value: '${choice['value'] ?? choice['id']}', child: Text('${choice['label'] ?? choice['name']}', overflow: TextOverflow.ellipsis)),
        ],
        onChanged: (value) => setState(() => _values[field.name] = value ?? ''),
      );
    }

    if (field.date) {
      final value = _values[field.name];
      return OutlinedButton.icon(
        icon: const Icon(Icons.event),
        label: Text(value == null || value.isEmpty ? field.label : '${field.label}: ${dateLabel(value)}'),
        onPressed: () async {
          final now = DateTime.now();
          final past = field.name == 'incident_date';
          final date = await showDatePicker(
            context: context,
            firstDate: past ? now.subtract(const Duration(days: 60)) : now,
            lastDate: past ? now : now.add(const Duration(days: 365)),
            initialDate: now,
          );
          if (date != null) {
            setState(() => _values[field.name] = apiDate(date));
          }
        },
      );
    }

    return TextFormField(
      controller: _controller(field.name),
      decoration: InputDecoration(labelText: field.label, hintText: field.hint, prefixText: field.number ? 'Rp ' : null),
      keyboardType: field.number ? TextInputType.number : (field.lines > 1 ? TextInputType.multiline : TextInputType.text),
      minLines: field.lines,
      maxLines: field.lines > 1 ? field.lines + 3 : 1,
      validator: (value) {
        final text = value?.trim() ?? '';
        if (text.isEmpty) {
          return field.optional ? null : 'Wajib diisi';
        }
        if (field.number && int.tryParse(text) == null) {
          return 'Isi angka tanpa titik';
        }
        if (text.length < field.minLength) {
          return 'Minimal ${field.minLength} huruf';
        }
        return null;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.title)),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          if (widget.intro != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(widget.intro!, style: const TextStyle(color: AppTheme.muted))),
          for (final field in widget.fields.where(_visible)) Padding(padding: const EdgeInsets.only(bottom: 12), child: _input(field)),
          if (widget.photoLabel != null) ...[
            Text(widget.photoLabel!, style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            PhotoStrip(
              photos: _photos,
              max: widget.maxPhotos,
              onAdd: () async {
                final photo = await PhotoPicker.cameraOrGallery(context);
                if (photo != null) {
                  setState(() => _photos.add(photo));
                }
              },
              onRemove: (index) => setState(() => _photos.removeAt(index)),
            ),
            const SizedBox(height: 16),
          ],
          SubmitButton(label: widget.submitLabel, busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}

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
    return _ActionForm(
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
        if (forOthers && requesters.isNotEmpty) _Field('requester_employee_id', 'Pemohon / pemilik area', choices: requesters, optional: true),
        _Field('asset_type', 'Jenis aset', choices: options['asset_types'] as List<dynamic>),
        const _Field('asset_name', 'Nama aset', hint: 'Contoh: Mixer tinta 200 L'),
        const _Field('asset_code', 'Kode / nomor aset', hint: 'Contoh: MSN-03'),
        const _Field('location', 'Lokasi', hint: 'Contoh: Lantai produksi'),
        const _Field('incident_date', 'Tanggal rusak', date: true),
        _Field('priority', 'Prioritas', choices: options['priorities'] as List<dynamic>),
        _Field('asset_condition', 'Kondisi aset', choices: options['conditions'] as List<dynamic>),
        const _Field('description', 'Kerusakan yang terjadi', hint: 'Ceritakan gejalanya', lines: 3, minLength: 10),
        const _Field('impact', 'Dampak ke pekerjaan', hint: 'Contoh: Produksi tertunda', lines: 2, minLength: 5),
        const _Field('contact', 'Kontak yang bisa dihubungi', hint: 'Contoh: Ext. 214 / nomor HP'),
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
          onPressed: () => _open(_ActionForm(
            title: 'Catat Pengerjaan',
            path: '$path/progress',
            submitLabel: 'Simpan catatan',
            doneMessage: 'Catatan pengerjaan tersimpan.',
            photoLabel: 'Foto saat dikerjakan (maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            fields: const [_Field('note', 'Apa yang dikerjakan', hint: 'Contoh: Bearing dilepas, menunggu sparepart', lines: 3, minLength: 5)],
          )),
        ),
        OutlinedButton.icon(
          icon: const Icon(Icons.task_alt),
          label: const Text('Selesai dikerjakan'),
          onPressed: () => _open(_ActionForm(
            title: 'Laporan Selesai',
            path: '$path/complete',
            submitLabel: 'Kirim untuk verifikasi',
            doneMessage: 'Laporan terkirim. Pemohon diminta memverifikasi.',
            photoLabel: 'Foto hasil perbaikan (maks. $maxPhotos)',
            maxPhotos: maxPhotos,
            intro: 'Pemohon akan memeriksa hasilnya. Bila belum beres, tiket dikembalikan ke Anda.',
            fields: const [
              _Field('work_done', 'Pekerjaan yang dilakukan', hint: 'Contoh: Mengganti bearing motor mixer', lines: 3, minLength: 10),
              _Field('test_result', 'Hasil uji fungsi', hint: 'Contoh: Mixer berputar stabil 30 menit', lines: 2, minLength: 10),
              _Field('actual_cost', 'Biaya sebenarnya', number: true, optional: true),
            ],
          )),
        ),
      ],
      if (can['assess'] == true)
        FilledButton.tonalIcon(
          icon: const Icon(Icons.engineering_outlined),
          label: Text(ticket['method'] == null ? 'Tentukan penanganan' : 'Ubah penanganan / PIC'),
          onPressed: () => _open(_ActionForm(
            title: 'Keputusan Penanganan',
            path: '$path/assess',
            submitLabel: 'Simpan keputusan',
            doneMessage: 'Keputusan tersimpan. PIC sudah diberi tahu.',
            fields: [
              _Field('method', 'Cara penanganan', choices: widget.options['methods'] as List<dynamic>),
              const _Field('diagnosis', 'Diagnosis', hint: 'Penyebab kerusakan', lines: 2, minLength: 10),
              const _Field('plan', 'Rencana penanganan', lines: 2, minLength: 10),
              _Field('pic_employee_id', 'PIC (teknisi)', choices: widget.options['technicians'] as List<dynamic>),
              const _Field('target_date', 'Target selesai', date: true),
              const _Field('estimated_cost', 'Estimasi biaya', number: true, optional: true),
              _Field('vendor', 'Nama vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
              _Field('vendor_contact', 'Kontak vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
              _Field('vendor_handover', 'No./rencana serah terima ke vendor', showWhen: (values) => values['method'] == 'pihak_ketiga'),
            ],
          )),
        ),
      if (can['verify'] == true) ...[
        FilledButton.icon(
          icon: const Icon(Icons.verified_outlined),
          label: const Text('Sudah beres'),
          onPressed: () => _open(_ActionForm(
            title: 'Terima Hasil',
            path: '$path/verify',
            submitLabel: 'Terima, tiket selesai',
            doneMessage: 'Terima kasih. Tiket ditutup.',
            fixed: const {'accepted': true},
            fields: const [_Field('note', 'Catatan', hint: 'Contoh: Mesin sudah normal', lines: 2, minLength: 5)],
          ))
        ),
        OutlinedButton.icon(
          icon: const Icon(Icons.replay),
          label: const Text('Belum beres, kembalikan'),
          onPressed: () => _open(_ActionForm(
            title: 'Kembalikan ke Maintenance',
            path: '$path/verify',
            submitLabel: 'Kembalikan',
            doneMessage: 'Tiket dikembalikan ke teknisi.',
            fixed: const {'accepted': false},
            fields: const [_Field('note', 'Apa yang masih bermasalah', lines: 2, minLength: 5)],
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
          onPressed: () => _open(_ActionForm(
            title: 'Batalkan Tiket',
            path: '$path/cancel',
            submitLabel: 'Batalkan tiket',
            doneMessage: 'Tiket dibatalkan.',
            fields: const [_Field('note', 'Alasan pembatalan', lines: 2, minLength: 5)],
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
