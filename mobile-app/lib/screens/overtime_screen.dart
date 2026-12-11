import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'request_detail.dart';

const Map<String, String> overtimeTimings = {
  'setelah_shift': 'Setelah jam kerja',
  'sebelum_shift': 'Sebelum jam kerja',
  'hari_libur': 'Hari libur',
};

const Map<String, String> overtimeResults = {
  'selesai': 'Selesai',
  'belum_selesai': 'Belum selesai',
  'tidak_terlaksana': 'Tidak terlaksana',
};

/// SPL lembur: daftar SPL yang Anda ajukan atau ikuti. Kepala ke atas bisa mengajukan SPL dan mengisi hasil lembur.
class OvertimeScreen extends StatefulWidget {
  const OvertimeScreen({super.key});

  @override
  State<OvertimeScreen> createState() => _OvertimeScreenState();
}

class _OvertimeScreenState extends State<OvertimeScreen> {
  final _list = GlobalKey<RemoteListState>();

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Lembur (SPL)')),
      floatingActionButton: session.canSubmitOvertime
          ? FloatingActionButton.extended(
              icon: const Icon(Icons.add),
              label: const Text('Ajukan SPL'),
              onPressed: () async {
                final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const OvertimeForm()));
                if (created == true) {
                  await _list.currentState?.reload();
                }
              },
            )
          : null,
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await session.api.get('overtime')),
        emptyMessage: 'Belum ada SPL lembur.',
        itemBuilder: (context, item) => ListTile(
          title: Text('${item['code']} · ${dateLabel(item['work_date'] as String)}'),
          subtitle: Text('${item['timing_label']} · ${timeLabel(item['start_at'] as String)}–${timeLabel(item['end_at'] as String)}\n${item['work_description']}'),
          isThreeLine: true,
          trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
          onTap: () async {
            final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => _OvertimeDetail(item: item)));
            if (changed == true) {
              await _list.currentState?.reload();
            }
          },
        ),
      ),
    );
  }
}

class _OvertimeDetail extends StatelessWidget {
  const _OvertimeDetail({required this.item});

  final Map<String, dynamic> item;

  Future<void> _recordResult(BuildContext context, Map<String, dynamic> participant) async {
    final changed = await showDialog<bool>(
      context: context,
      builder: (_) => _ResultDialog(participant: participant, unitLabel: item['is_piecework'] == true ? (item['unit_label'] as String? ?? 'satuan') : null),
    );
    if (changed == true && context.mounted) {
      Navigator.pop(context, true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final participants = (item['participants'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final isApproved = item['status'] == 'disetujui';

    return RequestDetail(
      item: {...item, 'kind_label': 'Lembur ${item['timing_label']}'},
      cancelPath: 'overtime/${item['id']}/cancel',
      extra: [
        if (item['overtime_type'] != null) InfoRow('Jenis lembur', item['overtime_type'] as String),
        InfoRow('Tanggal', dateLabel(item['work_date'] as String)),
        InfoRow('Jam', '${timeLabel(item['start_at'] as String)}–${timeLabel(item['end_at'] as String)} (istirahat ${item['break_minutes']} menit)'),
        InfoRow('Lokasi', item['location'] as String),
        InfoRow('Pekerjaan', item['work_description'] as String),
        InfoRow('Diajukan oleh', '${item['requester']} · ${item['department']}'),
        const Divider(height: 32),
        Text('Peserta (${participants.length})', style: Theme.of(context).textTheme.titleSmall),
        if (item['can_decide_additions'] == true)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Row(mainAxisAlignment: MainAxisAlignment.end, children: [
              TextButton(
                onPressed: () async {
                  if (await decideOvertimeAdditions(context, item, false) && context.mounted) {
                    Navigator.pop(context, true);
                  }
                },
                child: const Text('Tolak tambahan'),
              ),
              const SizedBox(width: 8),
              FilledButton(
                onPressed: () async {
                  if (await decideOvertimeAdditions(context, item, true) && context.mounted) {
                    Navigator.pop(context, true);
                  }
                },
                child: const Text('Setujui tambahan'),
              ),
            ]),
          ),
        if (item['can_add_participants'] == true)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: OutlinedButton.icon(
              icon: const Icon(Icons.person_add_alt_1),
              label: const Text('Tambah peserta'),
              onPressed: () async {
                final added = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => AddOvertimeParticipants(item: item)));
                if (added == true && context.mounted) {
                  Navigator.pop(context, true);
                }
              },
            ),
          ),
        for (final participant in participants)
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text('${(participant['employee'] as Map)['name']}'),
            subtitle: Text([
              '${participant['paid_hours']} jam dibayar × ${participant['multiplier']}',
              if ((participant['meal_allowance'] as int? ?? 0) > 0) 'uang makan ${rupiah(participant['meal_allowance'] as int)}',
              if (participant['quantity'] != null) 'hasil ${participant['quantity']} ${item['unit_label'] ?? ''}',
              if (participant['calculation_note'] != null) participant['calculation_note'],
              if (participant['result_label'] != null) 'Hasil: ${participant['result_label']} · ${participant['result_note'] ?? ''}',
              if (participant['addition_label'] != null) '${participant['addition_label']} · ${participant['addition_reason'] ?? ''}',
              if (participant['addition_note'] != null) 'Catatan: ${participant['addition_note']}',
            ].join('\n')),
            trailing: isApproved && session.canSubmitOvertime
                ? IconButton(tooltip: 'Isi hasil lembur', icon: const Icon(Icons.fact_check_outlined), onPressed: () => _recordResult(context, participant))
                : null,
          ),
      ],
    );
  }
}

/// Menyetujui atau menolak semua peserta tambahan SPL yang masih menunggu. Mengembalikan true bila berhasil.
Future<bool> decideOvertimeAdditions(BuildContext context, Map<String, dynamic> item, bool approve) async {
  final api = SessionScope.of(context).api;
  final pending = (item['participants'] as List<dynamic>? ?? const [])
      .cast<Map<String, dynamic>>()
      .where((participant) => participant['addition_status'] == 'menunggu')
      .toList();
  if (pending.isEmpty) {
    return false;
  }
  final names = pending.map((participant) => (participant['employee'] as Map)['name']).join(', ');
  final note = await askNote(
    context,
    title: approve ? 'Setujui tambahan: $names?' : 'Tolak tambahan: $names?',
    label: approve ? 'Catatan (boleh kosong)' : 'Alasan penolakan',
    confirm: approve ? 'Setujui' : 'Tolak',
    required: !approve,
  );
  if (note == null || !context.mounted) {
    return false;
  }
  try {
    await api.post('overtime/${item['id']}/additions/${approve ? 'approve' : 'reject'}', {
      'participant_ids': [for (final participant in pending) participant['id']],
      if (note.isNotEmpty) 'note': note,
    });
    if (context.mounted) {
      showMessage(context, approve ? 'Peserta tambahan disetujui.' : 'Peserta tambahan ditolak.');
    }
    return true;
  } on Object catch (error) {
    if (context.mounted) {
      showError(context, error);
    }
    return false;
  }
}

/// Menambah orang ke SPL yang sudah diajukan, misalnya mendadak butuh tenaga menjelang jam pulang.
class AddOvertimeParticipants extends StatefulWidget {
  const AddOvertimeParticipants({super.key, required this.item});

  final Map<String, dynamic> item;

  @override
  State<AddOvertimeParticipants> createState() => _AddOvertimeParticipantsState();
}

class _AddOvertimeParticipantsState extends State<AddOvertimeParticipants> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();
  late final Future<List<dynamic>> _candidates =
      SessionScope.of(context).api.get('overtime/participants', query: {'overtime_request_id': '${widget.item['id']}'}).then(dataOf);
  final Set<int> _employeeIds = {};
  bool _busy = false;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_employeeIds.isEmpty) {
      showMessage(context, 'Pilih minimal satu karyawan.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('overtime/${widget.item['id']}/participants', {
        'employee_ids': _employeeIds.toList(),
        'reason': _reason.text.trim(),
      });
      if (mounted) {
        showMessage(context, 'Peserta ditambahkan. Bila SPL sudah disetujui atasan, tambahan perlu satu persetujuan cepat.');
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
      appBar: AppBar(title: Text('Tambah peserta ${widget.item['code']}')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          TextFormField(
            controller: _reason,
            decoration: const InputDecoration(labelText: 'Alasan penambahan', hintText: 'Misalnya: order mendadak, butuh 3 orang lagi'),
            maxLines: 2,
            validator: (value) => (value ?? '').trim().length < 5 ? 'Alasan wajib diisi (minimal 5 huruf).' : null,
          ),
          const SizedBox(height: 16),
          Text('Pilih karyawan (${_employeeIds.length} dipilih)', style: Theme.of(context).textTheme.titleSmall),
          FutureBuilder<List<dynamic>>(
            future: _candidates,
            builder: (context, snapshot) {
              if (snapshot.hasError) {
                return Text(snapshot.error.toString());
              }
              if (!snapshot.hasData) {
                return const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()));
              }
              return Column(children: [
                for (final employee in snapshot.data!.cast<Map<String, dynamic>>())
                  CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    value: _employeeIds.contains(employee['id']),
                    title: Text(employee['name'] as String),
                    subtitle: Text('${employee['nik']} · ${employee['department'] ?? ''}'),
                    onChanged: (checked) => setState(() => checked == true ? _employeeIds.add(employee['id'] as int) : _employeeIds.remove(employee['id'])),
                  ),
              ]);
            },
          ),
          const SizedBox(height: 16),
          SubmitButton(label: 'Tambahkan', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}

class _ResultDialog extends StatefulWidget {
  const _ResultDialog({required this.participant, this.unitLabel});

  final Map<String, dynamic> participant;

  /// Diisi untuk lembur borongan: jumlah hasil wajib diisi.
  final String? unitLabel;

  @override
  State<_ResultDialog> createState() => _ResultDialogState();
}

class _ResultDialogState extends State<_ResultDialog> {
  final _form = GlobalKey<FormState>();
  late String _result = widget.participant['result'] as String? ?? 'selesai';
  late final _note = TextEditingController(text: widget.participant['result_note'] as String?);
  late final _followUp = TextEditingController(text: widget.participant['follow_up'] as String?);
  late final _quantity = TextEditingController(text: widget.participant['quantity']?.toString());
  bool _busy = false;

  @override
  void dispose() {
    _note.dispose();
    _followUp.dispose();
    _quantity.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('overtime/participants/${widget.participant['id']}/result', {
        'result': _result,
        'note': _note.text.trim(),
        if (_followUp.text.trim().isNotEmpty) 'follow_up': _followUp.text.trim(),
        if (widget.unitLabel != null && _quantity.text.trim().isNotEmpty) 'quantity': num.tryParse(_quantity.text.trim().replaceAll(',', '.')),
      });
      if (mounted) {
        showMessage(context, 'Hasil lembur disimpan.');
        Navigator.pop(context, true);
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Hasil lembur ${(widget.participant['employee'] as Map)['name']}'),
      content: Form(
        key: _form,
        child: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            DropdownButtonFormField<String>(
              initialValue: _result,
              decoration: const InputDecoration(labelText: 'Hasil'),
              items: [for (final entry in overtimeResults.entries) DropdownMenuItem(value: entry.key, child: Text(entry.value))],
              onChanged: (value) => setState(() => _result = value!),
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _note, decoration: const InputDecoration(labelText: 'Keterangan hasil'), maxLines: 2, validator: requiredText),
            const SizedBox(height: 12),
            TextFormField(controller: _followUp, decoration: const InputDecoration(labelText: 'Tindak lanjut (boleh kosong)'), maxLines: 2),
            if (widget.unitLabel != null) ...[
              const SizedBox(height: 12),
              TextFormField(
                controller: _quantity,
                decoration: InputDecoration(labelText: 'Jumlah hasil (${widget.unitLabel})'),
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
              ),
            ],
          ]),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
        FilledButton(onPressed: _busy ? null : _save, child: const Text('Simpan')),
      ],
    );
  }
}

class OvertimeForm extends StatefulWidget {
  const OvertimeForm({super.key});

  @override
  State<OvertimeForm> createState() => _OvertimeFormState();
}

class _OvertimeFormState extends State<OvertimeForm> {
  final _form = GlobalKey<FormState>();
  final _description = TextEditingController();
  final _location = TextEditingController();
  final _break = TextEditingController(text: '0');
  late final Future<dynamic> _options = SessionScope.of(context).api.get('overtime/participants');
  late final Future<List<dynamic>> _candidates = _options.then(dataOf);
  late final Future<List<dynamic>> _types = _options.then((body) => body is Map ? (body['overtime_types'] as List<dynamic>? ?? const []) : const []);
  final Set<int> _participantIds = {};
  String _timing = 'setelah_shift';
  int? _typeId;
  DateTime? _date;
  TimeOfDay? _start;
  TimeOfDay? _end;
  bool _busy = false;

  @override
  void dispose() {
    _description.dispose();
    _location.dispose();
    _break.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_date == null || _start == null || _end == null) {
      showMessage(context, 'Lengkapi tanggal, jam mulai, dan jam selesai.', error: true);
      return;
    }
    if (_participantIds.isEmpty) {
      showMessage(context, 'Pilih minimal satu peserta lembur.', error: true);
      return;
    }

    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('overtime', {
        'work_date': apiDate(_date!),
        'timing': _timing,
        'start_time': apiTime(_start!.hour, _start!.minute),
        'end_time': apiTime(_end!.hour, _end!.minute),
        'break_minutes': int.tryParse(_break.text) ?? 0,
        'work_description': _description.text.trim(),
        'location': _location.text.trim(),
        'participant_ids': _participantIds.toList(),
        if (_typeId != null) 'overtime_type_id': _typeId,
      });
      if (mounted) {
        showMessage(context, 'SPL terkirim untuk persetujuan.');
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
      appBar: AppBar(title: const Text('Ajukan SPL')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          FutureBuilder<List<dynamic>>(
            future: _types,
            builder: (context, snapshot) {
              final types = (snapshot.data ?? const []).cast<Map<String, dynamic>>();
              if (types.isEmpty) {
                return const SizedBox.shrink();
              }
              final selected = _typeId ?? types.firstWhere((type) => type['is_default'] == true, orElse: () => types.first)['id'] as int;
              final summary = types.firstWhere((type) => type['id'] == selected, orElse: () => types.first)['summary'] as String?;
              return Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: DropdownButtonFormField<int>(
                  initialValue: selected,
                  decoration: InputDecoration(labelText: 'Jenis lembur', helperText: summary),
                  items: [for (final type in types) DropdownMenuItem(value: type['id'] as int, child: Text(type['name'] as String))],
                  onChanged: (value) => setState(() => _typeId = value),
                ),
              );
            },
          ),
          DropdownButtonFormField<String>(
            initialValue: _timing,
            decoration: const InputDecoration(labelText: 'Waktu lembur', helperText: 'Sabtu, Minggu, dan libur nasional pilih "Hari libur".'),
            items: [for (final entry in overtimeTimings.entries) DropdownMenuItem(value: entry.key, child: Text(entry.value))],
            onChanged: (value) => setState(() => _timing = value!),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            icon: const Icon(Icons.event),
            label: Text(_date == null ? 'Tanggal lembur' : dateLabel(_date!.toIso8601String())),
            onPressed: () async {
              final now = DateTime.now();
              final date = await showDatePicker(context: context, firstDate: DateTime(now.year, now.month, now.day), lastDate: now.add(const Duration(days: 60)), initialDate: _date ?? now);
              if (date != null) {
                setState(() => _date = date);
              }
            },
          ),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(
              child: OutlinedButton(
                onPressed: () async {
                  final time = await showTimePicker(context: context, initialTime: _start ?? const TimeOfDay(hour: 17, minute: 0));
                  if (time != null) {
                    setState(() => _start = time);
                  }
                },
                child: Text(_start == null ? 'Jam mulai' : 'Mulai ${_start!.format(context)}'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: OutlinedButton(
                onPressed: () async {
                  final time = await showTimePicker(context: context, initialTime: _end ?? const TimeOfDay(hour: 20, minute: 0));
                  if (time != null) {
                    setState(() => _end = time);
                  }
                },
                child: Text(_end == null ? 'Jam selesai' : 'Selesai ${_end!.format(context)}'),
              ),
            ),
          ]),
          const SizedBox(height: 12),
          TextFormField(controller: _break, decoration: const InputDecoration(labelText: 'Istirahat (menit)'), keyboardType: TextInputType.number),
          const SizedBox(height: 12),
          TextFormField(controller: _description, decoration: const InputDecoration(labelText: 'Pekerjaan yang dilakukan'), maxLines: 3, validator: requiredText),
          const SizedBox(height: 12),
          TextFormField(controller: _location, decoration: const InputDecoration(labelText: 'Lokasi'), validator: requiredText),
          const SizedBox(height: 16),
          Text('Peserta (${_participantIds.length} dipilih)', style: Theme.of(context).textTheme.titleSmall),
          FutureBuilder<List<dynamic>>(
            future: _candidates,
            builder: (context, snapshot) {
              if (snapshot.hasError) {
                return Text(snapshot.error.toString());
              }
              if (!snapshot.hasData) {
                return const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()));
              }
              return Column(children: [
                for (final employee in snapshot.data!.cast<Map<String, dynamic>>())
                  CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    value: _participantIds.contains(employee['id']),
                    title: Text(employee['name'] as String),
                    subtitle: Text('${employee['nik']} · ${employee['department'] ?? ''}'),
                    onChanged: (checked) => setState(() => checked == true ? _participantIds.add(employee['id'] as int) : _participantIds.remove(employee['id'])),
                  ),
              ]);
            },
          ),
          const SizedBox(height: 16),
          SubmitButton(label: 'Kirim SPL', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}
