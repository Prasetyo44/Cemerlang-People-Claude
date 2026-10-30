import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

import 'api_client.dart';

/// Notifikasi push lewat Firebase: tetap muncul di HP walau aplikasi tertutup.
/// Bila APK dibangun tanpa google-services.json, Firebase tidak tersedia dan aplikasi cukup memakai lonceng di beranda.
class PushNotifications {
  PushNotifications._();

  static Future<bool>? _firebase;
  static void Function(String? screen)? _onOpen;
  static void Function(String title, String? screen)? _onForeground;

  /// Mendaftarkan HP ini ke server setiap kali karyawan masuk ke beranda.
  /// [onOpen] dipanggil saat notifikasi diketuk, [onForeground] saat notifikasi tiba ketika aplikasi sedang dibuka.
  static Future<void> start(
    ApiClient api, {
    required void Function(String? screen) onOpen,
    required void Function(String title, String? screen) onForeground,
  }) async {
    _onOpen = onOpen;
    _onForeground = onForeground;
    if (!await (_firebase ??= _initialize(api))) {
      return;
    }
    try {
      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission();
      final token = await messaging.getToken();
      if (token != null) {
        await _register(api, token);
      }
      final initial = await messaging.getInitialMessage();
      if (initial != null) {
        _onOpen?.call(initial.data['screen'] as String?);
      }
    } on Object {
      // Izin ditolak atau Google Play Services tidak ada: lonceng di beranda tetap berfungsi.
    }
  }

  static Future<bool> _initialize(ApiClient api) async {
    try {
      await Firebase.initializeApp();
    } on Object {
      return false;
    }
    final messaging = FirebaseMessaging.instance;
    messaging.onTokenRefresh.listen((token) => unawaited(_register(api, token)));
    FirebaseMessaging.onMessageOpenedApp.listen((message) => _onOpen?.call(message.data['screen'] as String?));
    FirebaseMessaging.onMessage.listen((message) {
      final title = message.notification?.title;
      if (title != null) {
        _onForeground?.call(title, message.data['screen'] as String?);
      }
    });

    return true;
  }

  static Future<void> _register(ApiClient api, String token) async {
    if (api.token == null) {
      return;
    }
    try {
      await api.post('notifications/push-token', {'token': token});
    } on Object {
      // Dicoba lagi saat aplikasi dibuka berikutnya.
    }
  }
}
