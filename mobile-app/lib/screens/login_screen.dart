import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/widgets.dart';
import '../main.dart';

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
    final url = await showDialog<String>(context: context, builder: (_) => ServerDialog(current: session.api.baseUrl));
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
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Form(
              key: _form,
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Icon(Icons.groups_rounded, size: 72, color: theme.colorScheme.primary),
                const SizedBox(height: 12),
                Text('Cemerlang People', textAlign: TextAlign.center, style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold)),
                const SizedBox(height: 4),
                const Text('Masuk dengan NIK atau email kantor', textAlign: TextAlign.center),
                const SizedBox(height: 32),
                TextFormField(
                  controller: _login,
                  decoration: const InputDecoration(labelText: 'NIK atau email', prefixIcon: Icon(Icons.badge_outlined)),
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.username],
                  validator: requiredText,
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _password,
                  obscureText: _hidePassword,
                  decoration: InputDecoration(
                    labelText: 'Kata sandi',
                    prefixIcon: const Icon(Icons.lock_outline),
                    suffixIcon: IconButton(
                      icon: Icon(_hidePassword ? Icons.visibility : Icons.visibility_off),
                      onPressed: () => setState(() => _hidePassword = !_hidePassword),
                    ),
                  ),
                  autofillHints: const [AutofillHints.password],
                  onFieldSubmitted: (_) => _submit(),
                  validator: requiredText,
                ),
                const SizedBox(height: 24),
                SubmitButton(label: 'Masuk', busy: _busy, onPressed: _submit),
                const SizedBox(height: 24),
                Text(
                  'Satu akun hanya bisa dipakai di satu HP. Bila ganti HP, minta HRD/IT mereset perangkat.',
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodySmall,
                ),
                if (session.canChangeServer) ...[
                  const SizedBox(height: 16),
                  TextButton.icon(
                    onPressed: _busy ? null : _changeServer,
                    icon: const Icon(Icons.dns_outlined),
                    label: Text('Server: ${Uri.parse(session.api.baseUrl).host}', overflow: TextOverflow.ellipsis),
                  ),
                ],
              ]),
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
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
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
        ]),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
        FilledButton(onPressed: _save, child: const Text('Simpan')),
      ],
    );
  }
}
