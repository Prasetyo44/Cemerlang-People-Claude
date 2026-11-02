import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../main.dart';
import 'api_client.dart';
import 'format.dart';
import 'photo_picker.dart';
import 'theme.dart';
import 'widgets.dart';

/// Satu isian di formulir tindakan (tiket, kasbon, peminjaman, dll.).
class FieldSpec {
  const FieldSpec(this.name, this.label, {this.hint, this.lines = 1, this.number = false, this.date = false, this.pastDate = false, this.choices, this.minLength = 0, this.optional = false, this.showWhen, this.prefix, this.digits});

  final String name;
  final String label;
  final String? hint;
  final int lines;
  final bool number;
  final bool date;

  /// Tanggal lampau jauh, misalnya tanggal lahir.
  final bool pastDate;

  /// Jumlah angka yang wajib, misalnya 16 untuk NIK KTP.
  final int? digits;
  final List<dynamic>? choices;
  final int minLength;
  final bool optional;

  /// Awalan isian angka; bawaan "Rp " untuk nominal uang. Isi '' untuk angka biasa (misal jumlah cicilan).
  final String? prefix;

  /// Isian hanya tampil (dan dikirim) bila syarat ini terpenuhi, misalnya data vendor hanya untuk metode pihak ketiga.
  final bool Function(Map<String, String> values)? showWhen;
}

/// Formulir sederhana untuk satu tindakan: isian teks/angka/tanggal/pilihan, foto opsional, lalu dikirim ke [path].
class ActionForm extends StatefulWidget {
  const ActionForm({super.key, required this.title, required this.path, required this.fields, required this.submitLabel, required this.doneMessage, this.photoLabel, this.maxPhotos = 3, this.fixed = const {}, this.intro, this.initial = const {}, this.photoField = 'photos[]', this.photoRequired = false});

  final String title;
  final String path;
  final List<FieldSpec> fields;
  final String submitLabel;
  final String doneMessage;

  /// null = tanpa foto.
  final String? photoLabel;
  final int maxPhotos;
  final Map<String, dynamic> fixed;
  final String? intro;

  /// Nilai awal isian, misalnya saat mengubah laporan yang sudah ada.
  final Map<String, dynamic> initial;

  /// Nama isian foto yang dikirim ke server, misalnya 'ktp_photo'.
  final String photoField;
  final bool photoRequired;

  @override
  State<ActionForm> createState() => _ActionFormState();
}

class _ActionFormState extends State<ActionForm> {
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

  bool _visible(FieldSpec field) => field.showWhen?.call(_values) ?? true;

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

    if (widget.photoRequired && _photos.isEmpty) {
      showMessage(context, 'Tambahkan ${widget.photoLabel!.toLowerCase()}.', error: true);
      return;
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
          for (final photo in _photos) UploadFile(widget.photoField, photo.path),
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

  Widget _input(FieldSpec field) {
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
          final current = DateTime.tryParse(value ?? '');
          final date = await showDatePicker(
            context: context,
            firstDate: field.pastDate ? DateTime(now.year - 80) : (past ? now.subtract(const Duration(days: 60)) : now),
            lastDate: field.pastDate || past ? now : now.add(const Duration(days: 365)),
            initialDate: current ?? (field.pastDate ? DateTime(now.year - 25) : now),
            initialDatePickerMode: field.pastDate && current == null ? DatePickerMode.year : DatePickerMode.day,
          );
          if (date != null) {
            setState(() => _values[field.name] = apiDate(date));
          }
        },
      );
    }

    return TextFormField(
      controller: _controller(field.name),
      decoration: InputDecoration(labelText: field.label, hintText: field.hint, prefixText: field.number ? (field.prefix ?? 'Rp ') : field.prefix),
      keyboardType: field.number || field.digits != null ? TextInputType.number : (field.lines > 1 ? TextInputType.multiline : TextInputType.text),
      minLines: field.lines,
      maxLines: field.lines > 1 ? field.lines + 3 : 1,
      validator: (value) {
        final text = value?.trim() ?? '';
        if (text.isEmpty) {
          return field.optional ? null : 'Wajib diisi';
        }
        if (field.digits != null && !RegExp('^[0-9]{${field.digits}}\$').hasMatch(text)) {
          return 'Harus ${field.digits} angka';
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

