import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/location.dart';
import '../core/photo_picker.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Kunjungan customer / dinas luar: foto kamera di lokasi + GPS + hasil kunjungan.
class VisitScreen extends StatefulWidget {
  const VisitScreen({super.key});

  @override
  State<VisitScreen> createState() => _VisitScreenState();
}

class _VisitScreenState extends State<VisitScreen> {
  final _list = GlobalKey<RemoteListState>();

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Kunjungan')),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.add_location_alt),
        label: const Text('Lapor kunjungan'),
        onPressed: () async {
          final created = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const VisitForm()));
          if (created == true) {
            await _list.currentState?.reload();
          }
        },
      ),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('visits')),
        emptyMessage: 'Belum ada laporan kunjungan.',
        itemBuilder: (context, item) => ListTile(
          title: Text(item['customer_name'] as String),
          subtitle: Text([
            '${item['category_label']} · ${dateTimeLabel(item['received_at'] as String)}',
            if ((item['activities_label'] as String).isNotEmpty) item['activities_label'],
            if (item['follow_up_on'] != null) 'Tindak lanjut ${dateLabel(item['follow_up_on'] as String)}',
          ].join('\n')),
          isThreeLine: true,
          trailing: StatusChip(item['outcome'] as String?, item['outcome_label'] as String?),
        ),
      ),
    );
  }
}

class VisitForm extends StatefulWidget {
  const VisitForm({super.key});

  @override
  State<VisitForm> createState() => _VisitFormState();
}

class _VisitFormState extends State<VisitForm> {
  final _form = GlobalKey<FormState>();
  final _customer = TextEditingController();
  final _address = TextEditingController();
  final _contact = TextEditingController();
  final _storeCode = TextEditingController();
  final _reference = TextEditingController();
  final _notes = TextEditingController();
  final _nextAction = TextEditingController();
  late final Future<Map<String, dynamic>> _options = SessionScope.of(context).api.get('visits/options').then((body) {
    final options = body as Map<String, dynamic>;
    _category ??= options['default_category'] as String;
    return options;
  });

  String? _category;
  String? _outcome;
  final Set<String> _activities = {};
  DateTime? _followUp;
  XFile? _photo;
  DateTime? _capturedAt;
  Position? _position;
  bool _locating = false;
  bool _busy = false;

  @override
  void dispose() {
    for (final controller in [_customer, _address, _contact, _storeCode, _reference, _notes, _nextAction]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _takePhoto() async {
    final photo = await PhotoPicker.camera();
    if (photo == null) {
      return;
    }
    setState(() {
      _photo = photo;
      _capturedAt = DateTime.now();
      _position = null;
      _locating = true;
    });
    try {
      final position = await LocationService.current();
      if (mounted) {
        setState(() => _position = position);
      }
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
    } finally {
      if (mounted) {
        setState(() => _locating = false);
      }
    }
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_photo == null || _position == null || _capturedAt == null) {
      showMessage(context, 'Ambil foto di lokasi dan tunggu GPS terkunci.', error: true);
      return;
    }

    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.multipart('visits', {
        'category': _category!,
        for (final (index, activity) in _activities.indexed) 'activities[$index]': activity,
        'customer_name': _customer.text.trim(),
        'address': _address.text.trim(),
        'contact_person': _contact.text.trim(),
        'store_code': _storeCode.text.trim(),
        'reference_no': _reference.text.trim(),
        'outcome': _outcome!,
        'notes': _notes.text.trim(),
        'next_action': _nextAction.text.trim(),
        if (_followUp != null) 'follow_up_on': apiDate(_followUp!),
        'latitude': '${_position!.latitude}',
        'longitude': '${_position!.longitude}',
        'accuracy_m': '${_position!.accuracy.ceil()}',
        'is_mock': _position!.isMocked ? '1' : '0',
        'captured_at': _capturedAt!.toUtc().toIso8601String(),
      }, [
        UploadFile('photo', _photo!.path),
      ]);
      if (mounted) {
        showMessage(context, 'Laporan kunjungan terkirim.');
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
      appBar: AppBar(title: const Text('Lapor Kunjungan')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _options,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Center(child: Text(snapshot.error.toString()));
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          final options = snapshot.data!;
          List<Map<String, dynamic>> list(String key) => (options[key] as List<dynamic>).cast<Map<String, dynamic>>();
          final isRetail = _category == 'sales_retail' || _category == 'sales_industri';

          return Form(
            key: _form,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Card(
                child: ListTile(
                  leading: Icon(_photo == null ? Icons.photo_camera : Icons.check_circle, color: _photo == null ? null : Colors.green),
                  title: Text(_photo == null ? 'Ambil foto di lokasi' : 'Foto ${timeLabel(_capturedAt!.toIso8601String())}'),
                  subtitle: Text(_locating
                      ? 'Mencari lokasi GPS…'
                      : _position == null
                          ? 'Foto harus diambil di lokasi, paling lama ${options['max_photo_age_minutes']} menit sebelum dikirim.'
                          : 'GPS ${_position!.latitude.toStringAsFixed(5)}, ${_position!.longitude.toStringAsFixed(5)} · akurasi ${_position!.accuracy.round()} m'
                              '${_position!.accuracy > (options['max_accuracy_m'] as num) ? ' (terlalu lemah, ambil ulang)' : ''}'),
                  trailing: TextButton(onPressed: _locating ? null : _takePhoto, child: Text(_photo == null ? 'Kamera' : 'Ulangi')),
                ),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _category,
                decoration: const InputDecoration(labelText: 'Kelompok kunjungan'),
                items: [for (final option in list('categories')) DropdownMenuItem(value: option['value'] as String, child: Text(option['label'] as String))],
                onChanged: (value) => setState(() {
                  _category = value;
                  if (value != 'sales_retail' && value != 'sales_industri') {
                    _activities.clear();
                  }
                }),
              ),
              if (isRetail) ...[
                const SizedBox(height: 12),
                const Text('Kegiatan (boleh lebih dari satu)'),
                Wrap(spacing: 8, children: [
                  for (final option in list('activities'))
                    FilterChip(
                      label: Text(option['label'] as String),
                      selected: _activities.contains(option['value']),
                      onSelected: (selected) => setState(() => selected ? _activities.add(option['value'] as String) : _activities.remove(option['value'])),
                    ),
                ]),
              ],
              const SizedBox(height: 12),
              TextFormField(controller: _customer, decoration: const InputDecoration(labelText: 'Nama toko / customer'), validator: requiredText),
              const SizedBox(height: 12),
              TextFormField(controller: _address, decoration: const InputDecoration(labelText: 'Alamat / lokasi'), maxLines: 2, validator: requiredText),
              const SizedBox(height: 12),
              TextFormField(controller: _contact, decoration: const InputDecoration(labelText: 'Kontak / PIC (boleh kosong)')),
              const SizedBox(height: 12),
              Row(children: [
                Expanded(child: TextFormField(controller: _storeCode, decoration: const InputDecoration(labelText: 'Kode toko'))),
                const SizedBox(width: 12),
                Expanded(child: TextFormField(controller: _reference, decoration: const InputDecoration(labelText: 'No. invoice/order'))),
              ]),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _outcome,
                decoration: const InputDecoration(labelText: 'Hasil kunjungan'),
                items: [for (final option in list('outcomes')) DropdownMenuItem(value: option['value'] as String, child: Text(option['label'] as String))],
                onChanged: (value) => setState(() => _outcome = value),
                validator: (value) => value == null ? 'Pilih hasil kunjungan' : null,
              ),
              const SizedBox(height: 12),
              TextFormField(controller: _notes, decoration: const InputDecoration(labelText: 'Catatan hasil kunjungan'), maxLines: 3, maxLength: 2000, validator: requiredText),
              TextFormField(controller: _nextAction, decoration: const InputDecoration(labelText: 'Tindak lanjut (boleh kosong)'), maxLines: 2),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                icon: const Icon(Icons.event_repeat),
                label: Text(_followUp == null ? 'Tanggal tindak lanjut (boleh kosong)' : 'Tindak lanjut ${dateLabel(_followUp!.toIso8601String())}'),
                onPressed: () async {
                  final now = DateTime.now();
                  final date = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 365)), initialDate: _followUp ?? now);
                  setState(() => _followUp = date);
                },
              ),
              const SizedBox(height: 24),
              SubmitButton(label: 'Kirim laporan', busy: _busy || _locating, onPressed: _submit),
            ]),
          );
        },
      ),
    );
  }
}
