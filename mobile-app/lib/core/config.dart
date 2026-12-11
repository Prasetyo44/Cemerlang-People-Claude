/// Alamat server HRIS. Diisi saat build:
/// flutter build apk --dart-define=API_BASE_URL=https://api.ichiban.id
const String apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'https://api.ichiban.id');

/// Versi aplikasi yang dikirim saat login, agar IT tahu HP mana yang belum diperbarui.
const String appVersion = String.fromEnvironment('APP_VERSION', defaultValue: '1.28.0');

/// Boleh mengganti alamat server dari layar login. Hanya untuk APK uji coba; APK resmi dikunci ke [apiBaseUrl].
const bool allowServerChange = bool.fromEnvironment('ALLOW_SERVER_CHANGE');

/// Nama merek aplikasi.
const String brandName = 'Ichiban HRIS';

/// Pemilik hak cipta aplikasi (lihat LICENSE di repository).
const String copyrightHolder = 'Prasetyo Utomo';
