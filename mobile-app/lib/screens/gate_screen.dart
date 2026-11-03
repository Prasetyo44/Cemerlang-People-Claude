import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/format.dart';
import '../core/photo_picker.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'guard_shift_screen.dart';
import 'handover_screen.dart';
import 'supplier_screen.dart';

/// Layar utama petugas security: siapa yang masih di luar, izin keluar/dinas luar hari ini, dan catatan hari ini.
class SecurityShell extends StatefulWidget {
  const SecurityShell({super.key});

  @override
  State<SecurityShell> createState() => _SecurityShellState();
}

class _SecurityShellState extends State<SecurityShell> {
  final _outside = GlobalKey<RemoteListState>();
  final _permits = GlobalKey<RemoteListState>();
  final _today = GlobalKey<RemoteListState>();
  Map<String, dynamic>? _options;

  /// Daftar pilihan (jenis, kendaraan, karyawan) diambil sekali lalu disimpan.
  Future<Map<String, dynamic>> _loadOptions() async {
    return _options ??= await SessionScope.of(context).api.get('gate/options') as Map<String, dynamic>;
  }

  Future<void> _reloadAll() async {
    await Future.wait([
      for (final list in [_outside, _permits, _today])
        if (list.currentState != null) list.currentState!.reload(),
    ]);
  }

  Future<void> _checkOut({Map<String, dynamic>? permit}) async {
    final Map<String, dynamic> options;
    try {
      options = await _loadOptions();
    } on Object catch (error) {
      if (mounted) {
        showError(context, error);
      }
      return;
    }
    if (!mounted) {
      return;
    }
    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => GateOutForm(options: options, permit: permit)));
    if (saved == true) {
      await _reloadAll();
    }
  }

  Future<void> _checkIn(Map<String, dynamic> pass) async {
    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => GateInForm(pass: pass)));
    if (saved == true) {
      await _reloadAll();
    }
  }

  Future<void> _logout() async {
    final session = SessionScope.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari aplikasi?'),
        content: const Text('Anda perlu login lagi dengan kode petugas dan kata sandi.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Keluar')),
        ],
      ),
    );
    if (confirmed == true) {
      await session.logout();
    }
  }

  Widget _passTile(Map<String, dynamic> pass, {bool showReturn = true}) {
    final outside = pass['is_outside'] == true;
    final vehicle = pass['vehicle_plate'] != null ? '${pass['vehicle_label']} ${pass['vehicle_plate']}' : 'Tanpa kendaraan';

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 12, 12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text('${pass['person_name']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
            StatusChip(outside ? 'menunggu' : 'selesai', outside ? 'Di luar' : 'Kembali ${timeLabel(pass['in_at'] as String?)}'),
          ]),
          const SizedBox(height: 4),
          Text('${pass['kind_label']} · keluar ${timeLabel(pass['out_at'] as String?)} · $vehicle', style: const TextStyle(color: AppTheme.muted)),
          Text('Tujuan: ${pass['destination']}', style: const TextStyle(color: AppTheme.muted)),
          if (pass['delivery_note_number'] != null) Text('Surat jalan: ${pass['delivery_note_number']}', style: const TextStyle(color: AppTheme.muted)),
          if (pass['without_permit'] == true)
            const Padding(
              padding: EdgeInsets.only(top: 6),
              child: Row(children: [
                Icon(Icons.warning_amber_rounded, size: 18, color: Color(0xFF9B2C1E)),
                SizedBox(width: 6),
                Expanded(child: Text('Tanpa izin di sistem, HRD sudah diberi tahu', style: TextStyle(color: Color(0xFF9B2C1E), fontSize: 13))),
              ]),
            ),
          if (outside && showReturn)
            Align(
              alignment: Alignment.centerRight,
              child: FilledButton.tonalIcon(
                icon: const Icon(Icons.login),
                label: const Text('Catat kembali'),
                onPressed: () => _checkIn(pass),
              ),
            ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final api = session.api;
    final guard = session.guard ?? const {};

    return DefaultTabController(
      length: 3,
      child: Scaffold(
        appBar: AppBar(
          automaticallyImplyLeading: false,
          title: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Pos Security'),
            Text('${guard['name'] ?? ''} · ${guard['code'] ?? ''}', style: const TextStyle(fontSize: 12, color: AppTheme.muted)),
          ]),
          actions: [
            PopupMenuButton<Widget Function()>(
              tooltip: 'Menu pos',
              icon: const Icon(Icons.apps),
              onSelected: (screen) => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => screen())),
              itemBuilder: (context) => [
                PopupMenuItem(value: () => const GuardShiftScreen(), child: const ListTile(leading: Icon(Icons.badge_outlined), title: Text('Absen jaga'))),
                PopupMenuItem(value: () => const SupplierScreen(), child: const ListTile(leading: Icon(Icons.local_shipping_outlined), title: Text('Kendaraan supplier'))),
                PopupMenuItem(value: () => const HandoverScreen(), child: const ListTile(leading: Icon(Icons.swap_horiz), title: Text('Serah terima jaga'))),
                PopupMenuItem(value: () => const GuardScheduleScreen(), child: const ListTile(leading: Icon(Icons.calendar_month_outlined), title: Text('Jadwal jaga'))),
              ],
            ),
            IconButton(tooltip: 'Keluar', icon: const Icon(Icons.logout), onPressed: _logout),
          ],
          bottom: const TabBar(tabs: [Tab(text: 'Di luar'), Tab(text: 'Izin hari ini'), Tab(text: 'Hari ini')]),
        ),
        floatingActionButton: FloatingActionButton.extended(
          icon: const Icon(Icons.logout),
          label: const Text('Catat keluar'),
          onPressed: () => _checkOut(),
        ),
        body: TabBarView(children: [
          RemoteList(
            key: _outside,
            load: () async => dataOf(await api.get('gate')),
            emptyMessage: 'Tidak ada yang sedang di luar.',
            itemBuilder: (context, pass) => _passTile(pass),
          ),
          RemoteList(
            key: _permits,
            load: () async => dataOf(await api.get('gate/permits')),
            emptyMessage: 'Tidak ada izin keluar atau dinas luar yang disetujui hari ini.',
            header: const Padding(
              padding: EdgeInsets.fromLTRB(20, 12, 20, 4),
              child: Text('Ketuk nama untuk langsung mencatat keluar. Yang keluar tanpa izin tetap dicatat, HRD otomatis diberi tahu.', style: TextStyle(color: AppTheme.muted)),
            ),
            itemBuilder: (context, permit) => ListTile(
              title: Text('${permit['employee']}'),
              subtitle: Text('${permit['kind_label']} · ${permit['department'] ?? '-'}\n${permit['reason']}'),
              isThreeLine: true,
              trailing: permit['is_outside'] == true ? const StatusChip('menunggu', 'Di luar') : const Icon(Icons.chevron_right),
              onTap: permit['is_outside'] == true ? null : () => _checkOut(permit: permit),
            ),
          ),
          RemoteList(
            key: _today,
            load: () async => dataOf(await api.get('gate', query: {'filter': 'hari_ini'})),
            emptyMessage: 'Belum ada catatan hari ini.',
            itemBuilder: (context, pass) => _passTile(pass, showReturn: false),
          ),
        ]),
      ),
    );
  }
}

/// Satu foto pemeriksaan yang diambil langsung dari kamera.
class _PhotoButton extends StatelessWidget {
  const _PhotoButton({required this.label, required this.photo, required this.required, required this.onTake, required this.onRemove});

  final String label;
  final XFile? photo;
  final bool required;
  final VoidCallback onTake;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final taken = photo != null;

    return InputChip(
      avatar: Icon(taken ? Icons.check_circle : Icons.photo_camera_outlined, size: 18, color: taken ? const Color(0xFF2F6B2A) : null),
      label: Text('$label${required && !taken ? ' (wajib)' : ''}'),
      onPressed: onTake,
      onDeleted: taken ? onRemove : null,
    );
  }
}

Future<XFile?> _takePhoto() => PhotoPicker.camera();

/// Catat orang/kendaraan keluar: jenis, karyawan, kendaraan, surat jalan, tujuan, dan foto.
class GateOutForm extends StatefulWidget {
  const GateOutForm({super.key, required this.options, this.permit});

  final Map<String, dynamic> options;

  /// Izin/dinas luar yang dipilih dari daftar "Izin hari ini" (mengisi otomatis jenis dan karyawan).
  final Map<String, dynamic>? permit;

  @override
  State<GateOutForm> createState() => _GateOutFormState();
}

class _GateOutFormState extends State<GateOutForm> {
  final _form = GlobalKey<FormState>();
  final _personName = TextEditingController();
  final _plate = TextEditingController();
  final _driver = TextEditingController();
  final _deliveryNote = TextEditingController();
  final _destination = TextEditingController();
  final _purpose = TextEditingController();
  final _goods = TextEditingController();
  final _note = TextEditingController();
  final Map<String, XFile> _photos = {};
  late String _kind = widget.permit?['kind'] as String? ?? 'dinas_luar';
  String _vehicle = 'tanpa_kendaraan';
  bool _companyVehicle = false;
  Map<String, dynamic>? _employee;
  bool _busy = false;

  List<Map<String, dynamic>> get _kinds => (widget.options['kinds'] as List<dynamic>).cast<Map<String, dynamic>>();
  List<Map<String, dynamic>> get _vehicles => (widget.options['vehicle_types'] as List<dynamic>).cast<Map<String, dynamic>>();
  List<Map<String, dynamic>> get _employees => (widget.options['employees'] as List<dynamic>).cast<Map<String, dynamic>>();

  bool get _needsEmployee => _kinds.firstWhere((kind) => kind['value'] == _kind, orElse: () => const {})['needs_employee'] == true;
  bool get _hasVehicle => _vehicle != 'tanpa_kendaraan';
  bool get _needsCabin => _vehicles.firstWhere((type) => type['value'] == _vehicle, orElse: () => const {})['needs_cabin_photo'] == true;
  bool get _isDelivery => _kind == 'pengiriman';

  @override
  void initState() {
    super.initState();
    final permit = widget.permit;
    if (permit != null) {
      _employee = _employees.where((employee) => employee['id'] == permit['employee_id']).firstOrNull;
      _purpose.text = permit['reason'] as String? ?? '';
    }
  }

  @override
  void dispose() {
    for (final controller in [_personName, _plate, _driver, _deliveryNote, _destination, _purpose, _goods, _note]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _pickEmployee() async {
    final picked = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _EmployeePicker(employees: _employees),
    );
    if (picked != null) {
      setState(() => _employee = picked);
    }
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    if (_needsEmployee && _employee == null) {
      showMessage(context, 'Pilih karyawan yang keluar.', error: true);
      return;
    }
    if (_needsCabin && !_photos.containsKey('cabin')) {
      showMessage(context, 'Foto bagian dalam kendaraan wajib untuk mobil dan truk.', error: true);
      return;
    }
    if (_isDelivery && !_photos.containsKey('delivery_note')) {
      showMessage(context, 'Foto surat jalan wajib untuk pengiriman barang.', error: true);
      return;
    }

    setState(() => _busy = true);
    try {
      final result = await SessionScope.of(context).api.multipart('gate/out', {
        'kind': _kind,
        if (_employee != null) 'employee_id': '${_employee!['id']}',
        if (_employee == null) 'person_name': _personName.text.trim(),
        'vehicle_type': _vehicle,
        if (_hasVehicle) ...{
          'vehicle_plate': _plate.text.trim(),
          'is_company_vehicle': _companyVehicle ? '1' : '0',
          'driver_name': _driver.text.trim(),
        },
        if (_isDelivery) 'delivery_note_number': _deliveryNote.text.trim(),
        'destination': _destination.text.trim(),
        'purpose': _purpose.text.trim(),
        'goods': _goods.text.trim(),
        'note': _note.text.trim(),
      }, [
        for (final entry in _photos.entries) UploadFile('photos[${entry.key}]', entry.value.path),
      ]) as Map<String, dynamic>;
      final pass = result['data'] as Map<String, dynamic>? ?? const {};
      if (mounted) {
        showMessage(
          context,
          pass['without_permit'] == true ? 'Tercatat keluar. Tidak ada izin di sistem, HRD dan atasannya sudah diberi tahu.' : 'Tercatat keluar.',
          error: pass['without_permit'] == true,
        );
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
    final slots = (widget.options['photo_slots'] as List<dynamic>).cast<Map<String, dynamic>>();

    return Scaffold(
      appBar: AppBar(title: const Text('Catat Keluar')),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          DropdownButtonFormField<String>(
            initialValue: _kind,
            decoration: const InputDecoration(labelText: 'Jenis keluar'),
            items: [for (final kind in _kinds) DropdownMenuItem(value: kind['value'] as String, child: Text(kind['label'] as String))],
            onChanged: (value) => setState(() => _kind = value ?? _kind),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            icon: const Icon(Icons.person_search),
            label: Text(_employee == null ? (_needsEmployee ? 'Pilih karyawan (wajib)' : 'Pilih karyawan (bila karyawan)') : '${_employee!['name']} · ${_employee!['nik']}'),
            onPressed: _pickEmployee,
          ),
          if (_employee != null && !_needsEmployee)
            TextButton(onPressed: () => setState(() => _employee = null), child: const Text('Bukan karyawan')),
          if (_employee == null && !_needsEmployee) ...[
            const SizedBox(height: 12),
            TextFormField(
              controller: _personName,
              decoration: const InputDecoration(labelText: 'Nama orang yang keluar', hintText: 'Contoh: Sopir ekspedisi'),
              validator: requiredText,
            ),
          ],
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            initialValue: _vehicle,
            decoration: const InputDecoration(labelText: 'Kendaraan'),
            items: [for (final type in _vehicles) DropdownMenuItem(value: type['value'] as String, child: Text(type['label'] as String))],
            onChanged: (value) => setState(() => _vehicle = value ?? _vehicle),
          ),
          if (_hasVehicle) ...[
            const SizedBox(height: 12),
            TextFormField(
              controller: _plate,
              textCapitalization: TextCapitalization.characters,
              decoration: const InputDecoration(labelText: 'Nomor polisi', hintText: 'B 1234 XYZ'),
              validator: requiredText,
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Kendaraan kantor'),
              value: _companyVehicle,
              onChanged: (value) => setState(() => _companyVehicle = value),
            ),
            TextFormField(
              controller: _driver,
              decoration: const InputDecoration(labelText: 'Nama sopir'),
              validator: _isDelivery ? requiredText : null,
            ),
          ],
          if (_isDelivery) ...[
            const SizedBox(height: 12),
            TextFormField(controller: _deliveryNote, decoration: const InputDecoration(labelText: 'Nomor surat jalan'), validator: requiredText),
          ],
          const SizedBox(height: 12),
          TextFormField(controller: _destination, decoration: const InputDecoration(labelText: 'Tujuan'), validator: requiredText),
          const SizedBox(height: 12),
          TextFormField(controller: _purpose, decoration: const InputDecoration(labelText: 'Keperluan'), minLines: 2, maxLines: 4, validator: requiredText),
          const SizedBox(height: 12),
          TextFormField(controller: _goods, decoration: const InputDecoration(labelText: 'Barang yang dibawa (boleh kosong)'), minLines: 1, maxLines: 3),
          const SizedBox(height: 16),
          Text('Foto pemeriksaan', style: Theme.of(context).textTheme.titleSmall),
          const SizedBox(height: 8),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final slot in slots)
              _PhotoButton(
                label: slot['label'] as String,
                photo: _photos[slot['value']],
                required: (slot['value'] == 'cabin' && _needsCabin) || (slot['value'] == 'delivery_note' && _isDelivery),
                onTake: () async {
                  final photo = await _takePhoto();
                  if (photo != null) {
                    setState(() => _photos[slot['value'] as String] = photo);
                  }
                },
                onRemove: () => setState(() => _photos.remove(slot['value'])),
              ),
          ]),
          const SizedBox(height: 12),
          TextFormField(controller: _note, decoration: const InputDecoration(labelText: 'Catatan pemeriksaan (boleh kosong)'), minLines: 1, maxLines: 3),
          const SizedBox(height: 20),
          SubmitButton(label: 'Simpan, izinkan keluar', busy: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}

class _EmployeePicker extends StatefulWidget {
  const _EmployeePicker({required this.employees});

  final List<Map<String, dynamic>> employees;

  @override
  State<_EmployeePicker> createState() => _EmployeePickerState();
}

class _EmployeePickerState extends State<_EmployeePicker> {
  String _query = '';

  @override
  Widget build(BuildContext context) {
    final query = _query.toLowerCase();
    final matches = widget.employees
        .where((employee) => query.isEmpty || '${employee['name']} ${employee['nik']} ${employee['department']}'.toLowerCase().contains(query))
        .take(50)
        .toList();

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
        child: SizedBox(
          height: MediaQuery.of(context).size.height * 0.75,
          child: Column(children: [
            Padding(
              padding: const EdgeInsets.all(16),
              child: TextField(
                autofocus: true,
                decoration: const InputDecoration(labelText: 'Cari nama / NIK', prefixIcon: Icon(Icons.search)),
                onChanged: (value) => setState(() => _query = value),
              ),
            ),
            Expanded(
              child: ListView(children: [
                for (final employee in matches)
                  ListTile(
                    title: Text('${employee['name']}'),
                    subtitle: Text('${employee['nik']} · ${employee['department'] ?? '-'}'),
                    onTap: () => Navigator.pop(context, employee),
                  ),
              ]),
            ),
          ]),
        ),
      ),
    );
  }
}

/// Catat kembali: foto bagian dalam kendaraan (wajib untuk mobil/truk) dan barang bawaan.
class GateInForm extends StatefulWidget {
  const GateInForm({super.key, required this.pass});

  final Map<String, dynamic> pass;

  @override
  State<GateInForm> createState() => _GateInFormState();
}

class _GateInFormState extends State<GateInForm> {
  final _note = TextEditingController();
  final Map<String, XFile> _photos = {};
  bool _busy = false;

  bool get _needsCabin => widget.pass['needs_cabin_photo'] == true;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_needsCabin && !_photos.containsKey('cabin')) {
      showMessage(context, 'Foto bagian dalam kendaraan saat kembali wajib untuk mobil dan truk.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).api.multipart('gate/${widget.pass['id']}/in', {'note': _note.text.trim()}, [
        for (final entry in _photos.entries) UploadFile('photos[${entry.key}]', entry.value.path),
      ]);
      if (mounted) {
        showMessage(context, '${widget.pass['person_name']} tercatat kembali.');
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
    final pass = widget.pass;

    return Scaffold(
      appBar: AppBar(title: const Text('Catat Kembali')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Text('${pass['person_name']}', style: Theme.of(context).textTheme.titleMedium),
        const SizedBox(height: 8),
        InfoRow('Jenis', '${pass['kind_label']}'),
        InfoRow('Keluar', dateTimeLabel(pass['out_at'] as String?)),
        InfoRow('Kendaraan', pass['vehicle_plate'] != null ? '${pass['vehicle_label']} ${pass['vehicle_plate']}' : 'Tanpa kendaraan'),
        InfoRow('Tujuan', '${pass['destination']}'),
        if (pass['goods'] != null) InfoRow('Barang saat keluar', '${pass['goods']}'),
        const SizedBox(height: 16),
        Text(_needsCabin ? 'Periksa dan foto bagian dalam kendaraan.' : 'Periksa barang bawaan.', style: const TextStyle(color: AppTheme.muted)),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final (slot, label) in [('cabin', 'Dalam kendaraan'), ('goods', 'Barang bawaan')])
            if (slot != 'cabin' || pass['vehicle_type'] != 'tanpa_kendaraan')
              _PhotoButton(
                label: label,
                photo: _photos[slot],
                required: slot == 'cabin' && _needsCabin,
                onTake: () async {
                  final photo = await _takePhoto();
                  if (photo != null) {
                    setState(() => _photos[slot] = photo);
                  }
                },
                onRemove: () => setState(() => _photos.remove(slot)),
              ),
        ]),
        const SizedBox(height: 12),
        TextField(controller: _note, decoration: const InputDecoration(labelText: 'Catatan (boleh kosong)'), minLines: 1, maxLines: 3),
        const SizedBox(height: 20),
        SubmitButton(label: 'Simpan, sudah kembali', busy: _busy, onPressed: _submit),
      ]),
    );
  }
}
