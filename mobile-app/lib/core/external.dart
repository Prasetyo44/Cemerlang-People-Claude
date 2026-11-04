import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'widgets.dart';

/// Membuka link di browser HP atau membagikannya (WhatsApp, email) lewat fitur bawaan Android, tanpa paket tambahan.
/// Bila gagal (misalnya di iPhone sebelum disiapkan), link disalin agar bisa ditempel manual.
class ExternalApps {
  static const _channel = MethodChannel('cemerlang/external');

  static Future<void> openUrl(BuildContext context, String url) => _call(context, 'openUrl', {'url': url}, url);

  static Future<void> share(BuildContext context, String text, {String? subject}) => _call(context, 'shareText', {'text': text, 'subject': subject}, text);

  static Future<void> _call(BuildContext context, String method, Map<String, Object?> arguments, String fallbackText) async {
    try {
      await _channel.invokeMethod<void>(method, arguments);
    } on Object {
      await Clipboard.setData(ClipboardData(text: fallbackText));
      if (context.mounted) {
        showMessage(context, 'Link disalin. Tempel di browser atau WhatsApp.');
      }
    }
  }
}
