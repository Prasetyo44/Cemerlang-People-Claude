/// Alamat server HRIS. Diisi saat build:
/// flutter build apk --dart-define=API_BASE_URL=https://api.ichiban.id
const String apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'https://api.ichiban.id');

/// Versi aplikasi yang dikirim saat login, agar IT tahu HP mana yang belum diperbarui.
const String appVersion = String.fromEnvironment('APP_VERSION', defaultValue: '1.0.0');
