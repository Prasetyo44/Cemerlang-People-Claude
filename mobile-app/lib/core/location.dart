import 'package:geolocator/geolocator.dart';

import 'api_client.dart';

/// Mengambil lokasi GPS terbaru. Lokasi palsu tidak ditolak di sini; server yang memutuskan berdasarkan isMocked.
class LocationService {
  static Future<Position> current() async {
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

    try {
      return await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.best, timeLimit: Duration(seconds: 45)),
      );
    } on Exception {
      throw ApiException('GPS belum mendapat lokasi. Pindah ke tempat terbuka lalu coba lagi.');
    }
  }
}
