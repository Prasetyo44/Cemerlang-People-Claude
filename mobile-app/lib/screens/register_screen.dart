import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Daftar akun mandiri: cukup NIK dari HRD (sama dengan nomor di mesin absen). Setelah daftar, isi biodata lalu tunggu verifikasi HRD.
class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _nik = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  bool _hidePassword = true;

  @override
  void dispose() {
    for (final controller in [_nik, _phone, _email, _password, _confirm]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).register(nik: _nik.text, phone: _phone.text, email: _email.text, password: _password.text);
      if (mounted) {
        Navigator.of(context).popUntil((route) => route.isFirst);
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
      appBar: AppBar(
        title: const Text('Daftar akun'),
        leading: IconButton(icon: const Icon(Icons.arrow_back), tooltip: 'Kembali ke halaman masuk', onPressed: () => Navigator.pop(context)),
      ),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            const Text(
              'Belum tahu NIK? Tanyakan ke HRD. NIK sama dengan nomor Anda di mesin absen. '
              'Setelah daftar, isi biodata lalu tunggu verifikasi HRD.',
              style: TextStyle(color: AppTheme.muted),
            ),
            const SizedBox(height: 20),
            TextFormField(
              controller: _nik,
              decoration: const InputDecoration(labelText: 'NIK karyawan', prefixIcon: Icon(Icons.badge_outlined)),
              textInputAction: TextInputAction.next,
              validator: requiredText,
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _phone,
              decoration: const InputDecoration(labelText: 'No. HP / WhatsApp', prefixIcon: Icon(Icons.phone_outlined)),
              keyboardType: TextInputType.phone,
              textInputAction: TextInputAction.next,
              validator: (value) => (value ?? '').trim().length < 8 ? 'Isi nomor HP yang benar' : null,
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _email,
              decoration: const InputDecoration(labelText: 'Email (boleh kosong)', prefixIcon: Icon(Icons.alternate_email)),
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.next,
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _password,
              obscureText: _hidePassword,
              decoration: InputDecoration(
                labelText: 'Buat kata sandi',
                prefixIcon: const Icon(Icons.lock_outline),
                suffixIcon: IconButton(icon: Icon(_hidePassword ? Icons.visibility : Icons.visibility_off), onPressed: () => setState(() => _hidePassword = !_hidePassword)),
              ),
              validator: (value) => (value ?? '').length < 8 ? 'Minimal 8 karakter' : null,
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _confirm,
              obscureText: _hidePassword,
              decoration: const InputDecoration(labelText: 'Ulangi kata sandi', prefixIcon: Icon(Icons.lock_outline)),
              onFieldSubmitted: (_) => _submit(),
              validator: (value) => value != _password.text ? 'Kata sandi tidak sama' : null,
            ),
            const SizedBox(height: 24),
            SubmitButton(label: 'Daftar', busy: _busy, onPressed: _submit),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: _busy ? null : () => Navigator.pop(context),
              style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(50), shape: const StadiumBorder(), foregroundColor: AppTheme.ink),
              icon: const Icon(Icons.arrow_back),
              label: const Text('Sudah punya akun? Masuk'),
            ),
            const SizedBox(height: 12),
            const Text('Akun ini akan terkunci di HP ini. Setelah daftar, Anda bisa masuk dengan NIK dan kata sandi tadi.', style: TextStyle(color: AppTheme.muted, fontSize: 12)),
          ],
        ),
      ),
    );
  }
}
