import 'package:flutter/material.dart';

import '../core/action_form.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Biodata Saya. Untuk akun hasil daftar sendiri ([onboarding]), layar ini satu-satunya yang terbuka sampai HRD memverifikasi.
class BiodataScreen extends StatefulWidget {
  const BiodataScreen({super.key, this.onboarding = false});

  final bool onboarding;

  @override
  State<BiodataScreen> createState() => _BiodataScreenState();
}

class _BiodataScreenState extends State<BiodataScreen> {
  Map<String, dynamic>? _biodata;
  Object? _error;
  bool _loading = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_biodata == null && !_loading) {
      _load();
    }
  }

  Future<void> _load() async {
    final session = SessionScope.of(context);
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final biodata = await session.api.get('my/biodata') as Map<String, dynamic>;
      if (!mounted) {
        return;
      }
      setState(() => _biodata = biodata);
      if (widget.onboarding && biodata['registration_pending'] != true) {
        await session.refreshProfile();
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = error);
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _openForm() async {
    final biodata = _biodata!;
    final options = biodata['options'] as Map<String, dynamic>;
    List<dynamic> choices(String key) => options[key] as List<dynamic>;
    final hasPhoto = biodata['has_ktp_photo'] == true;

    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => ActionForm(
          title: 'Isi biodata',
          path: 'my/biodata',
          intro: 'Isi sesuai KTP. Data ini hanya dilihat HRD.',
          initial: biodata['data'] as Map<String, dynamic>? ?? const {},
          fields: [
            const FieldSpec('ktp_number', 'NIK KTP (16 angka)', digits: 16),
            FieldSpec('gender', 'Jenis kelamin', choices: choices('gender')),
            const FieldSpec('birth_place', 'Tempat lahir'),
            const FieldSpec('birth_date', 'Tanggal lahir', date: true, pastDate: true),
            FieldSpec('religion', 'Agama', choices: choices('religion')),
            FieldSpec('marital_status', 'Status perkawinan', choices: choices('marital_status')),
            const FieldSpec('children_count', 'Jumlah anak', number: true, prefix: ''),
            FieldSpec('blood_type', 'Golongan darah (boleh kosong)', choices: choices('blood_type'), optional: true),
            FieldSpec('last_education', 'Pendidikan terakhir', choices: choices('last_education')),
            const FieldSpec('phone', 'No. HP / WhatsApp', minLength: 8),
            const FieldSpec('ktp_address', 'Alamat sesuai KTP', lines: 2),
            const FieldSpec('domicile_address', 'Alamat tinggal sekarang', lines: 2),
            const FieldSpec('emergency_name', 'Kontak darurat: nama'),
            const FieldSpec('emergency_relation', 'Kontak darurat: hubungan', hint: 'Istri, suami, orang tua...'),
            const FieldSpec('emergency_phone', 'Kontak darurat: no. HP', minLength: 8),
            const FieldSpec('bank_account_number', 'No. rekening BCA (boleh kosong)', digits: 10, optional: true),
            const FieldSpec('bank_account_name', 'Nama pemilik rekening (boleh kosong)', optional: true),
            const FieldSpec('npwp', 'NPWP (boleh kosong)', optional: true),
            const FieldSpec('bpjs_health_number', 'No. BPJS Kesehatan (boleh kosong)', optional: true),
            const FieldSpec('bpjs_employment_number', 'No. BPJS Ketenagakerjaan (boleh kosong)', optional: true),
          ],
          photoLabel: hasPhoto ? 'Foto KTP baru (boleh kosong bila tidak diganti)' : 'Foto KTP',
          photoField: 'ktp_photo',
          maxPhotos: 1,
          photoRequired: !hasPhoto,
          submitLabel: 'Kirim ke HRD',
          doneMessage: 'Biodata terkirim. HRD akan memeriksanya.',
        ),
      ),
    );
    if (saved == true && mounted) {
      await _load();
    }
  }

  String _label(String optionKey, Object? value) {
    final options = (_biodata?['options'] as Map<String, dynamic>?)?[optionKey] as List<dynamic>? ?? const [];
    for (final option in options.cast<Map<String, dynamic>>()) {
      if (option['value'] == value) {
        return option['label'] as String;
      }
    }
    return '-';
  }

  String _message(Map<String, dynamic> biodata) => switch (biodata['status']) {
    'belum_diisi' => widget.onboarding ? 'Selamat datang! Lengkapi biodata lalu kirim ke HRD. Menu lain terbuka setelah HRD memverifikasi.' : 'Lengkapi biodata Anda lalu kirim ke HRD.',
    'menunggu_verifikasi' => 'Biodata sudah dikirim. Tunggu verifikasi HRD. Selama belum diverifikasi, Anda masih boleh memperbaikinya.',
    'perlu_perbaikan' => 'HRD meminta perbaikan: ${biodata['review_note'] ?? '-'}',
    _ => 'Biodata sudah diverifikasi HRD. Untuk mengubahnya, hubungi HRD.',
  };

  Widget _body() {
    if (_biodata == null) {
      return _error == null
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(24),
              children: [
                Text('$_error'),
                const SizedBox(height: 12),
                OutlinedButton(onPressed: _load, child: const Text('Coba lagi')),
              ],
            );
    }

    final biodata = _biodata!;
    final data = biodata['data'] as Map<String, dynamic>? ?? const {};
    final status = biodata['status'] as String?;
    final editable = biodata['editable'] == true;
    String text(String key) => (data[key] as Object?)?.toString().trim().isNotEmpty == true ? '${data[key]}' : '-';

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.only(bottom: 32),
        children: [
          Card(
            margin: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  StatusChip(status == 'terverifikasi' ? 'disetujui' : (status == 'perlu_perbaikan' ? 'ditolak' : 'menunggu'), biodata['status_label'] as String?),
                  const SizedBox(height: 10),
                  Text(_message(biodata)),
                  if (editable) ...[
                    const SizedBox(height: 14),
                    FilledButton.icon(onPressed: _openForm, icon: const Icon(Icons.edit_note), label: Text(status == 'belum_diisi' ? 'Isi biodata' : 'Ubah biodata')),
                  ],
                  if (widget.onboarding && status == 'menunggu_verifikasi') ...[
                    const SizedBox(height: 8),
                    OutlinedButton.icon(onPressed: _loading ? null : _load, icon: const Icon(Icons.refresh), label: const Text('Cek status verifikasi')),
                  ],
                ],
              ),
            ),
          ),
          if (status != 'belum_diisi') ...[
            const SectionTitle('Data diri'),
            Card(
              margin: const EdgeInsets.symmetric(horizontal: 16),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: Column(
                  children: [
                    InfoRow('NIK KTP', text('ktp_number')),
                    InfoRow('Jenis kelamin', _label('gender', data['gender'])),
                    InfoRow('Tempat, tgl lahir', '${text('birth_place')}, ${data['birth_date'] == null ? '-' : dateLabel(data['birth_date'] as String)}'),
                    InfoRow('Agama', _label('religion', data['religion'])),
                    InfoRow('Status', '${_label('marital_status', data['marital_status'])} · ${text('children_count')} anak'),
                    InfoRow('Pendidikan', _label('last_education', data['last_education'])),
                    InfoRow('No. HP', text('phone')),
                    InfoRow('Alamat KTP', text('ktp_address')),
                    InfoRow('Alamat tinggal', text('domicile_address')),
                    InfoRow('Kontak darurat', '${text('emergency_name')} (${text('emergency_relation')}) ${text('emergency_phone')}'),
                    InfoRow('Rekening BCA', text('bank_account_number')),
                    InfoRow('Foto KTP', biodata['has_ktp_photo'] == true ? 'Sudah ada' : 'Belum ada'),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Biodata Saya'),
        automaticallyImplyLeading: !widget.onboarding,
        actions: [
          if (widget.onboarding)
            TextButton.icon(
              onPressed: () => session.logout(),
              icon: const Icon(Icons.logout, color: AppTheme.muted),
              label: const Text('Keluar', style: TextStyle(color: AppTheme.muted)),
            ),
        ],
      ),
      body: _body(),
    );
  }
}
