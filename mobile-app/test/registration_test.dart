import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:cemerlang_people/core/session.dart';
import 'package:cemerlang_people/main.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

List<Map<String, String>> options(Map<String, String> items) => [for (final entry in items.entries) {'value': entry.key, 'label': entry.value}];

Map<String, dynamic> biodata(String status) => {
      'data': {'phone': '081234567890', 'children_count': 0},
      'status': status,
      'status_label': status == 'belum_diisi' ? 'Belum diisi' : 'Menunggu verifikasi HRD',
      'review_note': null,
      'editable': true,
      'has_ktp_photo': status != 'belum_diisi',
      'registration_pending': true,
      'options': {
        'gender': options({'L': 'Laki-laki', 'P': 'Perempuan'}),
        'religion': options({'islam': 'Islam'}),
        'marital_status': options({'menikah': 'Menikah'}),
        'last_education': options({'sma': 'SMA / SMK'}),
        'blood_type': options({'O': 'O'}),
      },
    };

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('a new employee registers with the NIK and is held on the biodata screen until HRD verifies', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({});

    late Map<String, dynamic> registerBody;
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/auth/register')) {
          registerBody = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(jsonEncode({
            'token': '1|token',
            'employee': {'id': 7, 'nik': '1024', 'name': 'Rizky Ramadhan', 'attendance_mode': 'mesin', 'biodata_status': 'belum_diisi', 'registration_pending': true},
          }), 201);
        }
        if (request.url.path.endsWith('/my/biodata')) {
          return http.Response(jsonEncode(biodata('belum_diisi')), 200);
        }
        return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Daftar akun baru dengan NIK'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).at(0), ' 1024 ');
    await tester.enterText(find.byType(TextFormField).at(1), '081234567890');
    await tester.enterText(find.byType(TextFormField).at(3), 'rahasia123');
    await tester.enterText(find.byType(TextFormField).at(4), 'rahasia12');
    await tester.tap(find.text('Daftar'));
    await tester.pumpAndSettle();
    expect(find.text('Kata sandi tidak sama'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).at(4), 'rahasia123');
    await tester.tap(find.text('Daftar'));
    await tester.pumpAndSettle();

    expect(registerBody['nik'], '1024');
    expect(registerBody['password_confirmation'], 'rahasia123');
    expect(registerBody.containsKey('email'), isFalse);
    expect(find.text('Biodata Saya'), findsOneWidget);
    expect(find.textContaining('Menu lain terbuka setelah HRD memverifikasi'), findsOneWidget);
    expect(find.byType(BackButton), findsNothing);

    await tester.tap(find.text('Isi biodata'));
    await tester.pumpAndSettle();
    expect(find.text('NIK KTP (16 angka)'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Foto KTP'), 400, scrollable: find.descendant(of: find.byType(ListView).last, matching: find.byType(Scrollable)).first);
    expect(find.text('Foto KTP'), findsOneWidget);
    expect(find.text('Kirim ke HRD'), findsOneWidget);
  });

  testWidgets('register screen has a clear way back to the login screen', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({});
    final session = Session(api: ApiClient(client: MockClient((_) async => http.Response('{}', 200))));
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Daftar akun baru dengan NIK'));
    await tester.pumpAndSettle();
    expect(find.text('Daftar akun'), findsOneWidget);

    final back = find.text('Sudah punya akun? Masuk');
    await tester.ensureVisible(back);
    await tester.pumpAndSettle();
    await tester.tap(back);
    await tester.pumpAndSettle();
    expect(find.text('Selamat datang'), findsOneWidget);

    await tester.tap(find.text('Daftar akun baru dengan NIK'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Kembali ke halaman masuk'));
    await tester.pumpAndSettle();
    expect(find.text('Selamat datang'), findsOneWidget);
  });
}
