import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  test('sends token and device id, and returns decoded JSON', () async {
    late http.Request sent;
    final api = ApiClient(client: MockClient((request) async {
      sent = request;
      return http.Response(jsonEncode({'data': []}), 200);
    }))
      ..token = 'abc'
      ..deviceId = 'hp-1';

    final body = await api.get('requests', query: {'page': '2'});

    expect(body, {'data': []});
    expect(sent.url.path, '/api/v1/requests');
    expect(sent.url.queryParameters['page'], '2');
    expect(sent.headers['Authorization'], 'Bearer abc');
    expect(sent.headers['X-Device-Id'], 'hp-1');
  });

  test('shows the first validation error from Laravel', () async {
    final api = ApiClient(client: MockClient((_) async => http.Response(
          jsonEncode({'message': 'The given data was invalid.', 'errors': {'photo': ['Foto kunjungan wajib diisi.']}}),
          422,
        )));

    expect(() => api.post('visits'), throwsA(isA<ApiException>().having((e) => e.message, 'message', 'Foto kunjungan wajib diisi.')));
  });

  test('business rule messages are passed through', () {
    expect(ApiClient.messageFrom({'message': 'Terdeteksi aplikasi lokasi palsu (fake GPS).'}, 422), 'Terdeteksi aplikasi lokasi palsu (fake GPS).');
    expect(ApiClient.messageFrom(null, 503), 'Server sedang bermasalah. Hubungi IT bila berlanjut.');
  });

  test('a rejected token signs the app out', () async {
    var signedOut = false;
    final api = ApiClient(client: MockClient((_) async => http.Response(jsonEncode({'message': 'Unauthenticated.'}), 401)))
      ..token = 'lama'
      ..onUnauthorized = () => signedOut = true;

    await expectLater(api.get('me'), throwsA(isA<ApiException>()));
    expect(signedOut, isTrue);
  });

  test('server address typed by a person is tidied to an https base URL', () {
    expect(ApiClient.normalizeBaseUrl(' cemerlang-abc-8000.app.github.dev/login '), 'https://cemerlang-abc-8000.app.github.dev');
    expect(ApiClient.normalizeBaseUrl('https://hr.ichiban.id/api/v1/'), 'https://hr.ichiban.id');
    expect(ApiClient.normalizeBaseUrl('http://hr.ichiban.id'), isNull, reason: 'Hanya https agar kata sandi tidak terkirim tanpa enkripsi.');
    expect(ApiClient.normalizeBaseUrl('bukan alamat'), isNull);
  });

  test('requests go to the chosen server', () async {
    final sent = <String>[];
    final api = ApiClient(client: MockClient((request) async {
      sent.add(request.url.toString());
      return http.Response(request.url.path == '/up' ? '<p>Application up</p>' : '{}', 200);
    }))
      ..baseUrl = 'https://uji-8000.app.github.dev';

    await api.get('me');
    await api.checkServer('https://uji-8000.app.github.dev');

    expect(sent, ['https://uji-8000.app.github.dev/api/v1/me', 'https://uji-8000.app.github.dev/up']);
  });

  test('a private Codespaces port (GitHub sign-in page) is not accepted as the server', () {
    final api = ApiClient(client: MockClient((_) async => http.Response('<title>Sign in to GitHub</title>', 200)));

    expect(() => api.checkServer('https://uji-8000.app.github.dev'), throwsA(isA<ApiException>().having((e) => e.message, 'message', contains('Public'))));
  });
}
