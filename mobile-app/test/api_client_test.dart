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
}
