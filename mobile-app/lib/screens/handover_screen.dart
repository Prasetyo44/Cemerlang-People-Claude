import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

typedef Json = Map<String, dynamic>;

List<Json> _list(dynamic value) => (value as List<dynamic>? ?? const []).cast<Json>();

/// Buku jaga dan serah terima tugas: kegiatan per jam, kondisi barang pos, serahkan di akhir shift,
/// dan terima tugas dari shift sebelumnya dengan akun sendiri.
class HandoverScreen extends StatefulWidget {
  const HandoverScreen({super.key});

  @override
  State<HandoverScreen> createState() => _HandoverScreenState();
}

class _HandoverScreenState extends State<HandoverScreen> {
  late Future<Json> _data = _load();

  Future<Json> _load() async => await SessionScope.of(context).api.get('gate/handover') as Json;

  void _reload() {
    final future = _load();
    setState(() {
      _data = future;
    });
  }

  Future<void> _openDuty(Json data, {Json? handover}) async {
    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => DutyForm(options: data, receiveFrom: handover)));
    if (saved == true) {
      _reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Serah Terima Jaga'),
        actions: [
          TextButton.icon(
            icon: const Icon(Icons.calendar_month_outlined),
            label: const Text('Jadwal'),
            onPressed: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => const GuardScheduleScreen())),
          ),
        ],
      ),
      body: FutureBuilder<Json>(
        future: _data,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return _ErrorRetry(error: snapshot.error!, onRetry: _reload);
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final data = snapshot.data!;
          final active = data['active'] as Json?;
          final history = _list(data['history']);

          return RefreshIndicator(
            onRefresh: () async => _reload(),
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 32), children: [
              if (active == null)
                _EmptyLog(onStart: () => _openDuty(data))
              else if (active['status'] == 'diserahkan')
                _WaitingCard(handover: active, onReceive: active['can_receive'] == true ? () => _openDuty(data, handover: active) : null)
              else
                HandoverBody(handover: active, conditions: _list(data['conditions']), onChanged: _reload),
              const SectionTitle('Serah terima sebelumnya'),
              if (history.isEmpty) const Padding(padding: EdgeInsets.all(8), child: Text('Belum ada serah terima.', style: TextStyle(color: AppTheme.muted))),
              for (final row in history)
                Card(
                  child: ListTile(
                    title: Text('${row['shift_name']} · ${dateLabel(row['work_date'] as String?)}'),
                    subtitle: Text('${(row['guards'] as List<dynamic>).join(', ')}'
                        '${(row['item_issues'] as int? ?? 0) > 0 ? '\n${row['item_issues']} barang bermasalah' : ''}'),
                    isThreeLine: (row['item_issues'] as int? ?? 0) > 0,
                    trailing: StatusChip(row['acknowledged_by'] == null ? 'menunggu' : 'diterima', row['acknowledged_by'] == null ? 'Belum diketahui' : 'Diketahui'),
                    onTap: () async {
                      await Navigator.push<void>(context, MaterialPageRoute(builder: (_) => HandoverDetailScreen(id: row['id'] as int, conditions: _list(data['conditions']))));
                      _reload();
                    },
                  ),
                ),
            ]),
          );
        },
      ),
    );
  }
}

class _EmptyLog extends StatelessWidget {
  const _EmptyLog({required this.onStart});

  final VoidCallback onStart;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Icon(Icons.menu_book_outlined, size: 32),
          const SizedBox(height: 8),
          const Text('Belum ada buku jaga berjalan', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 17)),
          const SizedBox(height: 4),
          const Text('Mulai buku jaga bila tidak ada serah terima dari shift sebelumnya.', style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 16),
          SubmitButton(label: 'Mulai buku jaga', busy: false, onPressed: onStart),
        ]),
      ),
    );
  }
}

class _WaitingCard extends StatelessWidget {
  const _WaitingCard({required this.handover, required this.onReceive});

  final Json handover;
  final VoidCallback? onReceive;

  @override
  Widget build(BuildContext context) {
    return Card(
      color: AppTheme.ink,
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const StatusChip('diserahkan', 'Menunggu diterima', onDark: true),
          const SizedBox(height: 12),
          Text('${handover['shift_name']} · ${dateLabel(handover['work_date'] as String?)}',
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 17)),
          const SizedBox(height: 4),
          Text('Diserahkan ${handover['handed_over_by'] ?? ''} pukul ${timeLabel(handover['handed_over_at'] as String?)}',
              style: const TextStyle(color: Colors.white70)),
          if (handover['summary'] != null) ...[
            const SizedBox(height: 8),
            Text('"${handover['summary']}"', style: const TextStyle(color: Colors.white)),
          ],
          if ((handover['item_issues'] as int? ?? 0) > 0) ...[
            const SizedBox(height: 8),
            Text('${handover['item_issues']} barang bermasalah, periksa sebelum menerima.', style: const TextStyle(color: AppTheme.gold)),
          ],
          const SizedBox(height: 16),
          if (onReceive != null)
            FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: AppTheme.gold, foregroundColor: AppTheme.ink, minimumSize: const Size.fromHeight(48)),
              icon: const Icon(Icons.check_circle_outline),
              label: const Text('Terima tugas'),
              onPressed: onReceive,
            )
          else
            const Text('Menunggu petugas shift berikutnya menerima dengan akunnya sendiri.', style: TextStyle(color: Colors.white70)),
        ]),
      ),
    );
  }
}

/// Isi buku jaga: petugas, barang, uraian kegiatan, dan tombol tindakan bila petugas sedang jaga.
class HandoverBody extends StatefulWidget {
  const HandoverBody({super.key, required this.handover, required this.conditions, required this.onChanged});

  final Json handover;
  final List<Json> conditions;
  final VoidCallback onChanged;

  @override
  State<HandoverBody> createState() => _HandoverBodyState();
}

class _HandoverBodyState extends State<HandoverBody> {
  bool _busy = false;

  Json get h => widget.handover;

  Future<void> _post(String path, Map<String, dynamic> body) async {
    setState(() => _busy = true);
    try {
      final result = await SessionScope.of(context).api.post('gate/handover/${h['id']}/$path', body) as Json;
      if (mounted) {
        showMessage(context, '${result['message']}');
        widget.onChanged();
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

  Future<void> _addEntry() async {
    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => EntryForm(handoverId: h['id'] as int)));
    if (saved == true) {
      widget.onChanged();
    }
  }

  Future<void> _editItems() async {
    final saved = await Navigator.push<bool>(
        context, MaterialPageRoute(builder: (_) => ItemsForm(handoverId: h['id'] as int, items: _list(h['items']), conditions: widget.conditions)));
    if (saved == true) {
      widget.onChanged();
    }
  }

  Future<void> _handOver() async {
    final controller = TextEditingController(text: 'Situasi area aman kondusif, nihil temuan negatif.');
    final summary = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Serahkan tugas'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Setelah diserahkan, buku jaga terkunci. Petugas shift berikutnya menerima dengan akunnya sendiri.', style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 12),
          TextField(controller: controller, maxLines: 3, decoration: const InputDecoration(labelText: 'Situasi saat menyerahkan')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: const Text('Serahkan')),
        ],
      ),
    );
    if (summary != null && summary.isNotEmpty) {
      await _post('hand-over', {'summary': summary});
    }
  }

  @override
  Widget build(BuildContext context) {
    final canWrite = h['can_write'] == true;
    final items = _list(h['items']);
    final entries = _list(h['entries']);
    final label = {for (final c in widget.conditions) c['value']: c['label']};

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(child: Text('${h['shift_name']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 18))),
              StatusChip('${h['status']}', '${h['status_label']}'),
            ]),
            const SizedBox(height: 4),
            Text('${dateLabel(h['work_date'] as String?)} · ${h['time']} · ${h['code']}', style: const TextStyle(color: AppTheme.muted)),
            const SizedBox(height: 8),
            Text('Petugas: ${(h['guards'] as List<dynamic>).join(', ')}'),
            if (h['received_by'] != null) Text('Diterima ${h['received_by']} ${dateTimeLabel(h['received_at'] as String?)}', style: const TextStyle(color: AppTheme.muted)),
            if (h['acknowledged_by'] != null) Text('Diketahui ${h['acknowledged_by']}', style: const TextStyle(color: AppTheme.muted)),
          ]),
        ),
      ),
      Row(children: [
        const Expanded(child: SectionTitle('Barang inventaris pos')),
        if (canWrite) TextButton.icon(onPressed: _busy ? null : _editItems, icon: const Icon(Icons.edit_outlined, size: 18), label: const Text('Periksa')),
      ]),
      Card(
        child: Column(children: [
          if (items.isEmpty) const ListTile(title: Text('Belum ada barang', style: TextStyle(color: AppTheme.muted))),
          for (final item in items)
            ListTile(
              dense: true,
              title: Text('${item['name']}'),
              subtitle: Text(['Jumlah ${item['quantity'] ?? '-'}', if (item['note'] != null) '${item['note']}'].join(' · ')),
              trailing: StatusChip('${item['condition']}', '${label[item['condition']] ?? item['condition']}'),
            ),
        ]),
      ),
      const SectionTitle('Uraian kegiatan'),
      Card(
        child: Column(children: [
          if (entries.isEmpty) const ListTile(title: Text('Belum ada kegiatan dicatat', style: TextStyle(color: AppTheme.muted))),
          for (final entry in entries)
            ListTile(
              leading: Text('${entry['time']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
              title: Text('${entry['description']}'),
              subtitle: Text([if (entry['note'] != null) '${entry['note']}', '${entry['recorded_by'] ?? ''}'].join(' · ')),
            ),
        ]),
      ),
      if (h['summary'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('Situasi saat diserahkan: ${h['summary']}')),
      if (canWrite) ...[
        const SizedBox(height: 16),
        FilledButton.icon(
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : _addEntry,
          icon: const Icon(Icons.add),
          label: const Text('Tambah kegiatan'),
        ),
        const SizedBox(height: 8),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : _handOver,
          icon: const Icon(Icons.swap_horiz),
          label: const Text('Serahkan tugas ke shift berikutnya'),
        ),
      ],
      if (h['can_acknowledge'] == true) ...[
        const SizedBox(height: 16),
        SubmitButton(label: 'Tandai mengetahui (Danru)', busy: _busy, onPressed: () => _post('acknowledge', {})),
      ],
    ]);
  }
}

/// Detail satu buku jaga dari riwayat, termasuk tombol "Mengetahui" untuk Danru.
class HandoverDetailScreen extends StatefulWidget {
  const HandoverDetailScreen({super.key, required this.id, required this.conditions});

  final int id;
  final List<Json> conditions;

  @override
  State<HandoverDetailScreen> createState() => _HandoverDetailScreenState();
}

class _HandoverDetailScreenState extends State<HandoverDetailScreen> {
  late Future<Json> _data = _load();

  Future<Json> _load() async => (await SessionScope.of(context).api.get('gate/handover/${widget.id}') as Json)['data'] as Json;

  void _reload() {
    final future = _load();
    setState(() {
      _data = future;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Buku jaga')),
      body: FutureBuilder<Json>(
        future: _data,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return _ErrorRetry(error: snapshot.error!, onRetry: _reload);
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          return ListView(padding: const EdgeInsets.all(16), children: [
            HandoverBody(handover: snapshot.data!, conditions: widget.conditions, onChanged: _reload),
          ]);
        },
      ),
    );
  }
}

/// Buka buku jaga baru atau terima tugas: pilih shift, tanggal, dan rekan yang jaga.
class DutyForm extends StatefulWidget {
  const DutyForm({super.key, required this.options, this.receiveFrom});

  final Json options;
  final Json? receiveFrom;

  @override
  State<DutyForm> createState() => _DutyFormState();
}

class _DutyFormState extends State<DutyForm> {
  late final Json _defaults = widget.options['defaults'] as Json? ?? const {};
  late int? _shiftId = _defaults['shift_id'] as int?;
  late DateTime _date = DateTime.tryParse('${_defaults['work_date']}') ?? DateTime.now();
  late final Set<int> _guards = {...(_defaults['guard_ids'] as List<dynamic>? ?? const []).cast<int>()};
  final _note = TextEditingController();
  bool _busy = false;

  Future<void> _submit() async {
    if (_shiftId == null) {
      showMessage(context, 'Pilih shift.', error: true);
      return;
    }
    setState(() => _busy = true);
    final api = SessionScope.of(context).api;
    final body = {'shift_id': _shiftId, 'work_date': apiDate(_date), 'guard_ids': _guards.toList(), if (widget.receiveFrom != null) 'note': _note.text.trim()};
    try {
      final result = await api.post(widget.receiveFrom == null ? 'gate/handover' : 'gate/handover/${widget.receiveFrom!['id']}/receive', body) as Json;
      if (mounted) {
        showMessage(context, '${result['message']}');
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
    final shifts = _list(widget.options['shifts']);
    final guards = _list(widget.options['guards']);
    final today = DateTime.now();
    final dates = [today.subtract(const Duration(days: 1)), today, today.add(const Duration(days: 1))];

    return Scaffold(
      appBar: AppBar(title: Text(widget.receiveFrom == null ? 'Mulai buku jaga' : 'Terima tugas')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (widget.receiveFrom != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Text('Dari ${widget.receiveFrom!['shift_name']} (${(widget.receiveFrom!['guards'] as List<dynamic>).join(', ')}). '
                'Periksa barang dan situasi pos sebelum menerima.', style: const TextStyle(color: AppTheme.muted)),
          ),
        if (shifts.isEmpty) const Text('Belum ada shift security. Minta HRD membuatnya di website.', style: TextStyle(color: Color(0xFF9B2C1E))),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: _shiftId,
          decoration: const InputDecoration(labelText: 'Shift'),
          items: [for (final shift in shifts) DropdownMenuItem(value: shift['value'] as int, child: Text('${shift['label']}'))],
          onChanged: (value) => setState(() => _shiftId = value),
        ),
        const SizedBox(height: 16),
        const Text('Tanggal shift', style: TextStyle(color: AppTheme.muted)),
        Wrap(spacing: 8, children: [
          for (final date in dates)
            ChoiceChip(
              label: Text(DateUtils.isSameDay(date, today) ? 'Hari ini' : dateLabel(apiDate(date))),
              selected: DateUtils.isSameDay(date, _date),
              onSelected: (_) => setState(() => _date = date),
            ),
        ]),
        const SectionTitle('Petugas jaga'),
        for (final guard in guards)
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            title: Text('${guard['label']}'),
            value: _guards.contains(guard['value']),
            onChanged: (checked) => setState(() => checked == true ? _guards.add(guard['value'] as int) : _guards.remove(guard['value'])),
          ),
        const Text('Anda otomatis tercatat sebagai petugas jaga.', style: TextStyle(color: AppTheme.muted, fontSize: 13)),
        if (widget.receiveFrom != null) ...[
          const SizedBox(height: 16),
          TextField(controller: _note, maxLines: 2, decoration: const InputDecoration(labelText: 'Catatan penerimaan (boleh kosong)')),
        ],
        const SizedBox(height: 24),
        SubmitButton(label: widget.receiveFrom == null ? 'Mulai buku jaga' : 'Terima tugas', busy: _busy, onPressed: _submit),
      ]),
    );
  }
}

/// Catat satu kegiatan: jam dan uraiannya.
class EntryForm extends StatefulWidget {
  const EntryForm({super.key, required this.handoverId});

  final int handoverId;

  @override
  State<EntryForm> createState() => _EntryFormState();
}

class _EntryFormState extends State<EntryForm> {
  TimeOfDay _time = TimeOfDay.now();
  final _description = TextEditingController();
  final _note = TextEditingController();
  bool _busy = false;

  static const _templates = [
    'Patroli area, situasi aman kondusif, nihil temuan negatif.',
    'Pengecekan area dan gudang, terpantau aman.',
    'Situasi area aman kondusif.',
  ];

  Future<void> _submit() async {
    if (_description.text.trim().length < 5) {
      showMessage(context, 'Tuliskan uraian kegiatan.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('gate/handover/${widget.handoverId}/entries', {
        'time': apiTime(_time.hour, _time.minute),
        'description': _description.text.trim(),
        'note': _note.text.trim().isEmpty ? null : _note.text.trim(),
      });
      if (mounted) {
        showMessage(context, 'Kegiatan dicatat.');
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
      appBar: AppBar(title: const Text('Tambah kegiatan')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: const Icon(Icons.schedule),
          title: Text('Jam ${_time.format(context)}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
          trailing: const Text('Ubah'),
          onTap: () async {
            final picked = await showTimePicker(context: context, initialTime: _time);
            if (picked != null) {
              setState(() => _time = picked);
            }
          },
        ),
        TextField(controller: _description, maxLines: 4, decoration: const InputDecoration(labelText: 'Uraian kegiatan')),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 4, children: [
          for (final text in _templates) ActionChip(label: Text(text, style: const TextStyle(fontSize: 12)), onPressed: () => _description.text = text),
        ]),
        const SizedBox(height: 12),
        TextField(controller: _note, decoration: const InputDecoration(labelText: 'Keterangan (boleh kosong)')),
        const SizedBox(height: 24),
        SubmitButton(label: 'Simpan kegiatan', busy: _busy, onPressed: _submit),
      ]),
    );
  }
}

/// Periksa jumlah dan kondisi barang inventaris pos.
class ItemsForm extends StatefulWidget {
  const ItemsForm({super.key, required this.handoverId, required this.items, required this.conditions});

  final int handoverId;
  final List<Json> items;
  final List<Json> conditions;

  @override
  State<ItemsForm> createState() => _ItemsFormState();
}

class _ItemsFormState extends State<ItemsForm> {
  late final List<Map<String, dynamic>> _items = [for (final item in widget.items) {...item}];
  late final List<TextEditingController> _quantities = [for (final item in _items) TextEditingController(text: '${item['quantity'] ?? ''}')];
  late final List<TextEditingController> _notes = [for (final item in _items) TextEditingController(text: '${item['note'] ?? ''}')];
  bool _busy = false;

  Future<void> _submit() async {
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('gate/handover/${widget.handoverId}/items', {
        'items': [
          for (var i = 0; i < _items.length; i++)
            {'name': _items[i]['name'], 'quantity': _quantities[i].text.trim(), 'condition': _items[i]['condition'], 'note': _notes[i].text.trim().isEmpty ? null : _notes[i].text.trim()},
        ],
      });
      if (mounted) {
        showMessage(context, 'Kondisi barang disimpan.');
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
      appBar: AppBar(title: const Text('Periksa barang')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        const Text('Barang yang rusak atau hilang wajib diberi keterangan.', style: TextStyle(color: AppTheme.muted)),
        for (var i = 0; i < _items.length; i++)
          Card(
            margin: const EdgeInsets.only(top: 12),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${_items[i]['name']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                const SizedBox(height: 8),
                Wrap(spacing: 8, children: [
                  for (final condition in widget.conditions)
                    ChoiceChip(
                      label: Text('${condition['label']}'),
                      selected: _items[i]['condition'] == condition['value'],
                      onSelected: (_) => setState(() => _items[i]['condition'] = condition['value']),
                    ),
                ]),
                Row(children: [
                  SizedBox(width: 90, child: TextField(controller: _quantities[i], decoration: const InputDecoration(labelText: 'Jumlah'))),
                  const SizedBox(width: 12),
                  Expanded(child: TextField(controller: _notes[i], decoration: const InputDecoration(labelText: 'Keterangan'))),
                ]),
              ]),
            ),
          ),
        const SizedBox(height: 24),
        SubmitButton(label: 'Simpan kondisi barang', busy: _busy, onPressed: _submit),
      ]),
    );
  }
}

/// Jadwal jaga 7 hari di lokasi petugas. Diatur HRD atau Danru dari website.
class GuardScheduleScreen extends StatelessWidget {
  const GuardScheduleScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Jadwal jaga')),
      body: RemoteList(
        load: () async => dataOf(await api.get('gate/schedule')),
        emptyMessage: 'Belum ada jadwal jaga.',
        header: const Padding(
          padding: EdgeInsets.fromLTRB(20, 12, 20, 4),
          child: Text('Jadwal diatur HRD atau Danru dari website menu Jadwal Jaga Security.', style: TextStyle(color: AppTheme.muted)),
        ),
        itemBuilder: (context, day) {
          final shifts = _list(day['shifts']);
          return Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Expanded(child: Text('${day['label']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
                  StatusChip(day['my_shift'] == null ? 'libur' : 'berjalan', day['my_shift'] == null ? 'Anda libur' : 'Anda: ${day['my_shift']}'),
                ]),
                if (shifts.isEmpty) const Text('Belum diatur', style: TextStyle(color: AppTheme.muted)),
                for (final shift in shifts)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text('${shift['name']} ${shift['time']}: ${(shift['guards'] as List<dynamic>).join(', ')}'),
                  ),
              ]),
            ),
          );
        },
      ),
    );
  }
}

class _ErrorRetry extends StatelessWidget {
  const _ErrorRetry({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text('$error', textAlign: TextAlign.center),
          const SizedBox(height: 12),
          OutlinedButton(onPressed: onRetry, child: const Text('Coba lagi')),
        ]),
      ),
    );
  }
}
