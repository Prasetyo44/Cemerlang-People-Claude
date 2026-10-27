import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'request_detail.dart';

/// Pengajuan cuti, izin, sakit, dinas luar, dan koreksi absensi.
class RequestsScreen extends StatefulWidget {
  const RequestsScreen({super.key});

  @override
  State<RequestsScreen> createState() => _RequestsScreenState();
}

class _RequestsScreenState extends State<RequestsScreen> {
  final _list = GlobalKey<RemoteListState>();

  Future<void> _open(Widget form) async {
    final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => form));
    if (created == true) {
      await _list.currentState?.reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Pengajuan Saya')),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.add),
        label: const Text('Ajukan'),
        onPressed: () => showModalBottomSheet<void>(
          context: context,
          builder: (sheet) => SafeArea(
            child: Wrap(children: [
              ListTile(
                leading: const Icon(Icons.event_busy),
                title: const Text('Cuti / Izin / Sakit / Dinas luar'),
                onTap: () {
                  Navigator.pop(sheet);
                  _open(const AbsenceForm());
                },
              ),
              ListTile(
                leading: const Icon(Icons.edit_calendar),
                title: const Text('Koreksi absensi (lupa absen)'),
                onTap: () {
                  Navigator.pop(sheet);
                  _open(const CorrectionForm());
                },
              ),
            ]),
          ),
        ),
      ),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('requests')),
        emptyMessage: 'Belum ada pengajuan.',
        itemBuilder: (context, item) => ListTile(
          title: Text(item['leave_type'] as String? ?? item['kind_label'] as String),
          subtitle: Text('${item['code']} · ${dateLabel(item['start_date'] as String)}'
              '${item['start_date'] != item['end_date'] ? ' – ${dateLabel(item['end_date'] as String)}' : ''}'),
          trailing: StatusChip(item['status'] as String?, item['status_label'] as String?),
          onTap: () async {
            final changed = await Navigator.push<bool>(
              context,
              MaterialPageRoute(builder: (_) => RequestDetail(item: item, cancelPath: 'requests/${item['id']}/cancel')),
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

class AbsenceForm extends StatefulWidget {
  const AbsenceForm({super.key});

  @override
  State<AbsenceForm> createState() => _AbsenceFormState();
}

class _AbsenceFormState extends State<AbsenceForm> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();
  late final Future<List<dynamic>> _leaveTypes = SessionScope.of(context).api.get('leave-types').then(dataOf);
  Map<String, dynamic>? _leaveType;
  DateTimeRange? _range;
  final List<XFile> _photos = [];
  bool _busy = false;

  bool get _needsPhoto => _leaveType?['requires_attachment'] == true || _leaveType?['category'] == 'sakit';

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _pickDates() async {
    final now = DateTime.now();
    final range = await showDateRangePicker(
      context: context,
      firstDate: now.subtract(const Duration(days: 60)),
      lastDate: now.add(const Duration(days: 365)),
      initialDateRange: _range,
      helpText: 'Pilih tanggal mulai dan selesai',
    );
    if (range != null) {
      setState(() => _range = range);
    }
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_range == null) {
      showMessage(context, 'Pilih tanggal terlebih dahulu.', error: true);
      return;
    }
    if (_needsPhoto && _photos.isEmpty) {
      showMessage(context, 'Lampirkan foto surat dokter / bukti.', error: true);
      return;
    }

    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.multipart('requests/absence', {
        'leave_type_id': '${_leaveType!['id']}',
        'start_date': apiDate(_range!.start),
        'end_date': apiDate(_range!.end),
        'reason': _reason.text.trim(),
      }, [
        for (final photo in _photos) UploadFile('attachments[]', photo.path),
      ]);
      if (mounted) {
        showMessage(context, 'Pengajuan terkirim.');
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
      appBar: AppBar(title: const Text('Cuti / Izin / Sakit')),
      body: FutureBuilder<List<dynamic>>(
        future: _leaveTypes,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(child: Text(snapshot.error.toString()));
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final types = snapshot.data!.cast<Map<String, dynamic>>();

          return Form(
            key: _form,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              DropdownButtonFormField<Map<String, dynamic>>(
                initialValue: _leaveType,
                decoration: const InputDecoration(labelText: 'Jenis'),
                items: [for (final type in types) DropdownMenuItem(value: type, child: Text(type['name'] as String))],
                onChanged: (value) => setState(() => _leaveType = value),
                validator: (value) => value == null ? 'Pilih jenis pengajuan' : null,
              ),
              if (_leaveType?['deducts_balance'] == true)
                const Padding(padding: EdgeInsets.only(top: 4), child: Text('Memotong saldo cuti tahunan.', style: TextStyle(fontSize: 12))),
              const SizedBox(height: 16),
              OutlinedButton.icon(
                icon: const Icon(Icons.date_range),
                label: Text(_range == null
                    ? 'Pilih tanggal'
                    : '${dateLabel(_range!.start.toIso8601String())} – ${dateLabel(_range!.end.toIso8601String())}'),
                onPressed: _pickDates,
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _reason,
                decoration: const InputDecoration(labelText: 'Alasan / keterangan'),
                maxLines: 3,
                maxLength: 2000,
                validator: requiredText,
              ),
              if (_needsPhoto) ...[
                const Text('Foto surat dokter / bukti (maks. 3)'),
                const SizedBox(height: 8),
                PhotoStrip(
                  photos: _photos,
                  onAdd: () async {
                    final photo = await PhotoPicker.cameraOrGallery(context);
                    if (photo != null) {
                      setState(() => _photos.add(photo));
                    }
                  },
                  onRemove: (index) => setState(() => _photos.removeAt(index)),
                ),
              ],
              const SizedBox(height: 24),
              SubmitButton(label: 'Kirim pengajuan', busy: _busy, onPressed: _submit),
            ]),
          );
        },
      ),
    );
  }
}

class CorrectionForm extends StatefulWidget {
  const CorrectionForm({super.key});

  @override
  State<CorrectionForm> createState() => _CorrectionFormState();
}

class _CorrectionFormState extends State<CorrectionForm> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();
  DateTime? _date;
  TimeOfDay? _checkIn;
  TimeOfDay? _checkOut;
  bool _nextDay = false;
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
    if (_date == null || (_checkIn == null && _checkOut == null)) {
      showMessage(context, 'Pilih tanggal dan minimal satu jam (masuk atau pulang).', error: true);
      return;
    }

    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.post('requests/correction', {
        'work_date': apiDate(_date!),
        if (_checkIn != null) 'check_in_time': apiTime(_checkIn!.hour, _checkIn!.minute),
        if (_checkOut != null) 'check_out_time': apiTime(_checkOut!.hour, _checkOut!.minute),
        'check_out_next_day': _nextDay,
        'reason': _reason.text.trim(),
      });
      if (mounted) {
        showMessage(context, 'Koreksi absensi terkirim.');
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

  Future<TimeOfDay?> _pickTime(TimeOfDay? initial) =>
      showTimePicker(context: context, initialTime: initial ?? const TimeOfDay(hour: 8, minute: 0));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Koreksi Absensi')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          OutlinedButton.icon(
            icon: const Icon(Icons.event),
            label: Text(_date == null ? 'Pilih tanggal' : dateLabel(_date!.toIso8601String())),
            onPressed: () async {
              final now = DateTime.now();
              final date = await showDatePicker(context: context, firstDate: now.subtract(const Duration(days: 60)), lastDate: now, initialDate: _date ?? now);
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
                  final time = await _pickTime(_checkIn);
                  if (time != null) {
                    setState(() => _checkIn = time);
                  }
                },
                child: Text(_checkIn == null ? 'Jam masuk' : 'Masuk ${_checkIn!.format(context)}'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: OutlinedButton(
                onPressed: () async {
                  final time = await _pickTime(_checkOut ?? const TimeOfDay(hour: 17, minute: 0));
                  if (time != null) {
                    setState(() => _checkOut = time);
                  }
                },
                child: Text(_checkOut == null ? 'Jam pulang' : 'Pulang ${_checkOut!.format(context)}'),
              ),
            ),
          ]),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Pulang keesokan harinya (shift malam)'),
            value: _nextDay,
            onChanged: (value) => setState(() => _nextDay = value),
          ),
          TextFormField(
            controller: _reason,
            decoration: const InputDecoration(labelText: 'Alasan'),
            maxLines: 3,
            maxLength: 2000,
            validator: requiredText,
          ),
          const SizedBox(height: 16),
          SubmitButton(label: 'Kirim koreksi', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}
