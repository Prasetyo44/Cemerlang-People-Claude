import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'api_client.dart';
import 'config.dart';

/// Status login aplikasi: token dan ID perangkat disimpan terenkripsi di HP.
class Session extends ChangeNotifier {
  Session({ApiClient? api, FlutterSecureStorage? storage, this.canChangeServer = allowServerChange}) : api = api ?? ApiClient(), _storage = storage ?? const FlutterSecureStorage() {
    this.api.onUnauthorized = () => _clear();
  }

  final ApiClient api;
  final FlutterSecureStorage _storage;

  /// APK uji coba: alamat server bisa diganti dari layar login.
  final bool canChangeServer;

  Map<String, dynamic>? employee;

  /// Profil petugas security pihak ketiga (bukan karyawan). Bila terisi, aplikasi membuka layar Pos Security.
  Map<String, dynamic>? guard;
  bool ready = false;

  bool get isLoggedIn => api.token != null && (employee != null || guard != null);

  bool get isSecurity => employee == null && guard != null;

  /// Boleh absen masuk dan pulang lewat GPS: karyawan lapangan, dan karyawan "Mesin + GPS" (cadangan bila mesin bermasalah).
  bool get isFieldEmployee => const {'lapangan', 'mesin_gps'}.contains(employee?['attendance_mode']);

  /// Absen utama di mesin, GPS aplikasi hanya cadangan.
  bool get usesMachineAndGps => employee?['attendance_mode'] == 'mesin_gps';

  /// Teknisi cat/tinta (dan HRD) mengisi laporan kunjungan teknisi dari HP.
  bool get canUseTechnicianReports => employee?['can_use_technician_reports'] == true;

  bool get canSubmitOvertime => employee?['can_submit_overtime'] == true;

  /// Kepala ke atas, HRD/GA, dan teknisi Maintenance memakai menu Tiket Perbaikan.
  bool get canUseRepairs => employee?['can_use_repairs'] == true;

  bool get canViewTeam => employee?['can_view_team'] == true;

  bool get canViewSales => employee?['can_view_sales'] == true;

  bool get canUsePurchases => employee?['can_use_purchases'] == true;

  /// Fitur yang boleh tampil: gabungan "Fitur Aktif" (Tim IT) dan "Menu per Peran" dari website.
  /// Server lama yang belum mengirim daftar ini dianggap semua fitur aktif.
  bool hasFeature(String key) {
    final features = (employee ?? guard)?['features'];
    return features is! Map || features[key] != false;
  }

  /// Foto profil yang sudah diunduh, disimpan selama aplikasi terbuka dan dimuat ulang hanya bila fotonya diganti.
  Uint8List? photoBytes;
  String? _loadedPhotoVersion;
  bool _loadingPhoto = false;

  String? get photoVersion => employee?['photo_version'] as String?;

  /// Mengunduh foto profil bila ada dan belum dimuat. Gagal unduh tidak mengganggu: avatar tetap menampilkan inisial.
  Future<void> ensurePhoto() async {
    final version = photoVersion;
    if (version == null) {
      if (photoBytes != null) {
        photoBytes = null;
        _loadedPhotoVersion = null;
        notifyListeners();
      }
      return;
    }
    if (_loadingPhoto || version == _loadedPhotoVersion) {
      return;
    }
    _loadingPhoto = true;
    try {
      photoBytes = await api.getBytes('me/photo');
      _loadedPhotoVersion = version;
      notifyListeners();
    } on ApiException {
      // Tetap pakai inisial nama.
    } finally {
      _loadingPhoto = false;
    }
  }

  Future<void> uploadPhoto(String path) async {
    await api.multipart('me/photo', {}, [UploadFile('photo', path)]);
    await refreshProfile();
    await ensurePhoto();
  }

  Future<void> removePhoto() async {
    await api.delete('me/photo');
    await refreshProfile();
    await ensurePhoto();
  }

  /// Akun hasil daftar sendiri yang biodatanya belum diverifikasi HRD: hanya layar Biodata yang terbuka.
  bool get registrationPending => employee?['registration_pending'] == true;

  Future<void> init() async {
    var deviceId = await _storage.read(key: 'device_id');
    if (deviceId == null) {
      final random = Random.secure();
      deviceId = List.generate(16, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
      await _storage.write(key: 'device_id', value: deviceId);
    }
    api.deviceId = deviceId;
    if (canChangeServer) {
      api.baseUrl = await _storage.read(key: 'server_url') ?? apiBaseUrl;
    }
    api.token = await _storage.read(key: 'token');

    if (api.token != null) {
      try {
        await refreshProfile();
      } on ApiException catch (error) {
        if (error.statusCode == 401 || error.statusCode == 403) {
          await _clear();
        }
      }
    }

    ready = true;
    notifyListeners();
  }

  Future<void> login(String login, String password) async {
    final result = await api.post('auth/login', {
      'login': login.trim(),
      'password': password,
      'device_id': api.deviceId,
      'device_name': 'Android ${Platform.operatingSystemVersion}',
      'app_version': appVersion,
    }) as Map<String, dynamic>;

    api.token = result['token'] as String;
    employee = result['employee'] as Map<String, dynamic>?;
    guard = result['guard'] as Map<String, dynamic>?;
    await _storage.write(key: 'token', value: api.token);
    notifyListeners();
  }

  /// Daftar akun baru dengan NIK dari HRD. Setelah berhasil langsung masuk dan diarahkan mengisi biodata.
  Future<void> register({required String nik, required String phone, String? email, required String password}) async {
    final result = await api.post('auth/register', {
      'nik': nik.trim(),
      'phone': phone.trim(),
      if (email != null && email.trim().isNotEmpty) 'email': email.trim(),
      'password': password,
      'password_confirmation': password,
      'device_id': api.deviceId,
      'device_name': 'Android ${Platform.operatingSystemVersion}',
      'app_version': appVersion,
    }) as Map<String, dynamic>;

    api.token = result['token'] as String;
    employee = result['employee'] as Map<String, dynamic>?;
    guard = null;
    await _storage.write(key: 'token', value: api.token);
    notifyListeners();
  }

  /// Mengganti alamat server (APK uji coba). Login di server lama otomatis dilepas.
  Future<void> changeServer(String url) async {
    await api.checkServer(url);
    api.baseUrl = url;
    await _storage.write(key: 'server_url', value: url);
    await _clear();
  }

  Future<void> refreshProfile() async {
    final result = await api.get('me') as Map<String, dynamic>;
    employee = result['data'] as Map<String, dynamic>?;
    guard = result['guard'] as Map<String, dynamic>?;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.post('auth/logout');
    } on ApiException {
      // Token mungkin sudah tidak berlaku; tetap keluar di HP.
    }
    await _clear();
  }

  Future<void> _clear() async {
    api.token = null;
    employee = null;
    guard = null;
    photoBytes = null;
    _loadedPhotoVersion = null;
    await _storage.delete(key: 'token');
    notifyListeners();
  }
}
