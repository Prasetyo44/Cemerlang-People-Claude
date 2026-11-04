import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';

import 'api_client.dart';

/// Mengambil lokasi GPS yang benar-benar baru dan tepat.
///
/// HP sering langsung memberi lokasi kasar dari sinyal seluler/wifi atau lokasi lama yang tersimpan, sehingga titik absen
/// bisa meleset ratusan meter. Di sini GPS didengarkan beberapa detik dan diambil titik terbaik: berhenti begitu akurasinya
/// [goodAccuracy] meter atau lebih baik, atau setelah [maxWait]. Lokasi palsu tidak ditolak di sini; server yang memutuskan.
class LocationService {
  static const double goodAccuracy = 20;
  static const Duration maxWait = Duration(seconds: 25);

  /// Lokasi yang umurnya lebih dari ini dianggap lokasi lama tersimpan, bukan posisi sekarang.
  static const Duration _maxAge = Duration(seconds: 10);

  static Future<Position> current({void Function(double accuracy)? onProgress}) async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw ApiException('Lokasi (GPS) di HP mati. Nyalakan lokasi lalu coba lagi.');
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied) {
      throw ApiException('Izin lokasi ditolak. Izinkan lokasi agar bisa absen/kunjungan.');
    }
    if (permission == LocationPermission.deniedForever) {
      await Geolocator.openAppSettings();
      throw ApiException('Izin lokasi diblokir. Buka Pengaturan > Aplikasi > Cemerlang People > Izin > Lokasi.');
    }

    final settings = defaultTargetPlatform == TargetPlatform.android
        ? AndroidSettings(accuracy: LocationAccuracy.best, intervalDuration: const Duration(seconds: 1))
        : const LocationSettings(accuracy: LocationAccuracy.best);
    final deadline = DateTime.now().add(maxWait);
    Position? best;

    try {
      await for (final position in Geolocator.getPositionStream(locationSettings: settings).timeout(maxWait)) {
        final isFresh = DateTime.now().difference(position.timestamp).abs() <= _maxAge;
        if (isFresh && (best == null || position.accuracy < best.accuracy)) {
          best = position;
          onProgress?.call(position.accuracy);
        }
        if ((best != null && best.accuracy <= goodAccuracy) || DateTime.now().isAfter(deadline)) {
          break;
        }
      }
    } on TimeoutException {
      // Pakai titik terbaik yang sudah didapat.
    } on Exception {
      if (best == null) {
        throw ApiException('GPS belum mendapat lokasi. Pindah ke tempat terbuka lalu coba lagi.');
      }
    }

    if (best == null) {
      throw ApiException('GPS belum mendapat lokasi. Pindah ke tempat terbuka lalu coba lagi.');
    }

    return best;
  }
}
