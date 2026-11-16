import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/motion.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'register_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _hidePassword = true;

  @override
  void dispose() {
    _login.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    setState(() => _busy = true);
    try {
      await SessionScope.of(context).login(_login.text, _password.text);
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

  Future<void> _changeServer() async {
    final session = SessionScope.of(context);
    final url = await showDialog<String>(
      context: context,
      builder: (_) => ServerDialog(current: session.api.baseUrl),
    );
    if (url == null || !mounted) {
      return;
    }
    setState(() => _busy = true);
    try {
      await session.changeServer(url);
      if (mounted) {
        showMessage(context, 'Terhubung ke $url');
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
    final theme = Theme.of(context);
    final session = SessionScope.of(context);

    return Scaffold(
      backgroundColor: AppTheme.brandDark,
      body: Container(
        decoration: const BoxDecoration(
          gradient: RadialGradient(center: Alignment(0.9, -0.9), radius: 1.2, colors: [Color(0x40F2C230), Color(0x00F2C230)]),
          color: AppTheme.ink,
        ),
        child: SafeArea(
          bottom: false,
          child: LayoutBuilder(
            builder: (context, constraints) => SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: constraints.maxHeight),
                child: IntrinsicHeight(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      FadeSlideIn(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(28, 40, 28, 32),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(20),
                                  border: Border.all(color: Colors.white12, width: 2),
                                ),
                                child: const LogoMark(size: 64),
                              ),
                              const SizedBox(height: 24),
                              const Text(
                                'Cemerlang People',
                                style: TextStyle(color: Colors.white, fontSize: 34, fontWeight: FontWeight.w300, letterSpacing: -1.2),
                              ),
                              const SizedBox(height: 6),
                              Text('Absensi, pengajuan, dan slip gaji dalam satu aplikasi.', style: TextStyle(color: Colors.white.withValues(alpha: 0.65), fontSize: 15)),
                            ],
                          ),
                        ),
                      ),
                      Expanded(
                        child: FadeSlideIn(
                          index: 2,
                          offset: 28,
                          child: Container(
                            padding: EdgeInsets.fromLTRB(24, 28, 24, 24 + MediaQuery.paddingOf(context).bottom),
                            decoration: const BoxDecoration(
                              color: AppTheme.background,
                              borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
                            ),
                            child: Form(
                              key: _form,
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  Text('Selamat datang', style: theme.textTheme.headlineMedium),
                                  const SizedBox(height: 4),
                                  const Text('Masuk dengan NIK, email kantor, atau kode petugas security', style: TextStyle(color: AppTheme.muted)),
                                  const SizedBox(height: 24),
                                  TextFormField(
                                    controller: _login,
                                    decoration: const InputDecoration(labelText: 'NIK / email / kode security', prefixIcon: Icon(Icons.badge_outlined)),
                                    textInputAction: TextInputAction.next,
                                    autofillHints: const [AutofillHints.username],
                                    validator: requiredText,
                                  ),
                                  const SizedBox(height: 14),
                                  TextFormField(
                                    controller: _password,
                                    obscureText: _hidePassword,
                                    decoration: InputDecoration(
                                      labelText: 'Kata sandi',
                                      prefixIcon: const Icon(Icons.lock_outline),
                                      suffixIcon: IconButton(icon: Icon(_hidePassword ? Icons.visibility : Icons.visibility_off), onPressed: () => setState(() => _hidePassword = !_hidePassword)),
                                    ),
                                    autofillHints: const [AutofillHints.password],
                                    onFieldSubmitted: (_) => _submit(),
                                    validator: requiredText,
                                  ),
                                  const SizedBox(height: 24),
                                  SubmitButton(label: 'Masuk', busy: _busy, onPressed: _submit),
                                  const SizedBox(height: 18),
                                  const Text('Belum punya akun?', textAlign: TextAlign.center, style: TextStyle(color: AppTheme.muted)),
                                  const SizedBox(height: 8),
                                  OutlinedButton.icon(
                                    onPressed: _busy ? null : () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RegisterScreen())),
                                    style: OutlinedButton.styleFrom(
                                      backgroundColor: const Color(0xFFFBEBB5),
                                      foregroundColor: AppTheme.ink,
                                      side: const BorderSide(color: AppTheme.gold),
                                      minimumSize: const Size.fromHeight(50),
                                      shape: const StadiumBorder(),
                                      textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
                                    ),
                                    icon: const Icon(Icons.person_add_alt_1_outlined),
                                    label: const Text('Daftar akun baru dengan NIK'),
                                  ),
                                  const SizedBox(height: 20),
                                  Row(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      const Icon(Icons.phonelink_lock_outlined, size: 18, color: AppTheme.muted),
                                      const SizedBox(width: 8),
                                      Expanded(
                                        child: Text(
                                          'Satu akun hanya bisa dipakai di satu HP. Bila ganti HP, minta HRD/IT mereset perangkat.',
                                          style: theme.textTheme.bodySmall?.copyWith(color: AppTheme.muted),
                                        ),
                                      ),
                                    ],
                                  ),
                                  if (session.canChangeServer) ...[
                                    const SizedBox(height: 12),
                                    TextButton.icon(
                                      onPressed: _busy ? null : _changeServer,
                                      icon: const Icon(Icons.dns_outlined),
                                      label: Text('Server: ${Uri.parse(session.api.baseUrl).host}', overflow: TextOverflow.ellipsis),
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Isian alamat server untuk APK uji coba, misalnya alamat GitHub Codespaces.
class ServerDialog extends StatefulWidget {
  const ServerDialog({super.key, required this.current});

  final String current;

  @override
  State<ServerDialog> createState() => _ServerDialogState();
}

class _ServerDialogState extends State<ServerDialog> {
  final _form = GlobalKey<FormState>();
  late final _url = TextEditingController(text: widget.current);

  @override
  void dispose() {
    _url.dispose();
    super.dispose();
  }

  void _save() {
    if (_form.currentState!.validate()) {
      Navigator.pop(context, ApiClient.normalizeBaseUrl(_url.text));
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Alamat server'),
      content: Form(
        key: _form,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Salin alamat web Cemerlang People dari browser, misalnya https://nama-codespace-8000.app.github.dev'),
            const SizedBox(height: 16),
            TextFormField(
              controller: _url,
              keyboardType: TextInputType.url,
              autocorrect: false,
              decoration: const InputDecoration(labelText: 'Alamat (https://...)'),
              validator: (value) => ApiClient.normalizeBaseUrl(value ?? '') == null ? 'Isi alamat https yang benar' : null,
              onFieldSubmitted: (_) => _save(),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
        FilledButton(onPressed: _save, child: const Text('Simpan')),
      ],
    );
  }
}
