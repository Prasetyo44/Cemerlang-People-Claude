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

Map<String, dynamic> employee({String mode = 'lapangan'}) => {
      'id': 1,
      'nik': 'TGR-0012',
      'name': 'Agus Salim',
      'department': 'Sales Retail',
      'branch': 'Tangerang',
      'position': 'Sales',
      'attendance_mode': mode,
      'attendance_mode_label': mode == 'lapangan' ? 'GPS (lapangan)' : 'Mesin',
      'can_submit_overtime': false,
      'shift': {'name': 'Pagi', 'start_time': '08:00', 'end_time': '17:00'},
      'leave_balance': {'year': 2026, 'remaining_days': 12, 'used_days': 0},
    };

/// Ukuran layar HP biasa (1080x2400), bukan layar uji bawaan 800x600.
void usePhoneScreen(WidgetTester tester) {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
}

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('login with NIK binds this phone and opens the home menu', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({});
    late Map<String, dynamic> loginBody;
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        loginBody = jsonDecode(request.body) as Map<String, dynamic>;
        return http.Response(jsonEncode({'token': '1|token', 'employee': employee()}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    expect(find.text('Masuk dengan NIK, email kantor, atau kode petugas security'), findsOneWidget);

    await tester.tap(find.text('Masuk'));
    await tester.pump();
    expect(find.text('Wajib diisi'), findsNWidgets(2));

    await tester.enterText(find.byType(TextFormField).at(0), ' TGR-0012 ');
    await tester.enterText(find.byType(TextFormField).at(1), 'rahasia123');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(loginBody['login'], 'TGR-0012');
    expect(loginBody['device_id'], hasLength(32));
    expect(find.text('Agus Salim'), findsOneWidget);
    expect(find.text('Absen GPS'), findsOneWidget);
    expect(find.text('Sisa cuti 2026'), findsOneWidget);
    expect(find.text('12 hari'), findsOneWidget);
    expect(find.text('Absen dengan GPS'), findsOneWidget);
  });

  testWidgets('profile photo replaces the initials and can be changed from the account tab', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({});
    final photoRequests = <String>[];
    final png = base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('me/photo')) {
          photoRequests.add(request.method);
          return http.Response.bytes(png, 200, headers: {'content-type': 'image/png'});
        }
        return http.Response(jsonEncode({'token': '1|token', 'employee': {...employee(), 'photo_version': 'abc123'}}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'TGR-0012');
    await tester.enterText(find.byType(TextFormField).at(1), 'rahasia123');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(photoRequests, ['GET']);
    expect(session.photoBytes, isNotNull);
    expect(find.text('AS'), findsNothing);

    await tester.tap(find.text('Akun'));
    await tester.pumpAndSettle();
    expect(find.text('Ganti foto profil'), findsOneWidget);
    expect(photoRequests, ['GET'], reason: 'Foto yang sama tidak diunduh ulang.');

    await tester.tap(find.text('Ganti foto profil'));
    await tester.pumpAndSettle();
    expect(find.text('Ambil foto'), findsOneWidget);
    expect(find.text('Hapus foto'), findsOneWidget);

    await tester.tapAt(const Offset(20, 20));
    await tester.pumpAndSettle();
    final copyright = find.textContaining('Prasetyo Utomo. Ichiban HRIS. Hak cipta dilindungi.');
    await tester.dragUntilVisible(copyright, find.byType(ListView).last, const Offset(0, -300));
    expect(copyright, findsOneWidget);
  });

  testWidgets('wrong password shows the server message', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({});
    final session = Session(
      api: ApiClient(client: MockClient((_) async => http.Response(jsonEncode({'message': 'Email/NIK atau kata sandi salah.'}), 422))),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'TGR-0012');
    await tester.enterText(find.byType(TextFormField).at(1), 'salah');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Email/NIK atau kata sandi salah.'), findsOneWidget);
    expect(session.isLoggedIn, isFalse);
  });

  testWidgets('office staff see machine attendance history instead of GPS buttons', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: 'mesin')}), 200);
        }
        if (request.url.path.endsWith('/announcements')) {
          return http.Response(jsonEncode({'data': []}), 200);
        }
        return http.Response(jsonEncode({
          'data': [
            {'work_date': '2020-01-06', 'status': 'terlambat', 'status_label': 'Terlambat', 'check_in_at': '2020-01-06T08:12:00+07:00', 'check_out_at': null, 'late_minutes': 12},
          ],
        }), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Absensi Saya'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Absensi Saya'));
    await tester.pumpAndSettle();

    expect(find.text('Absen masuk'), findsNothing);
    expect(find.textContaining('memakai mesin'), findsOneWidget);
    expect(find.text('Terlambat'), findsOneWidget);
    expect(find.textContaining('terlambat 12 menit'), findsOneWidget);
  });

  /// Sesi uji dengan absensi hari ini yang sudah berisi jam masuk.
  Future<Session> sessionCheckedInToday({required String mode, required String source}) async {
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final now = DateTime.now();
    final today = '${now.year}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: mode)}), 200);
        }
        if (request.url.path.endsWith('/attendances')) {
          return http.Response(jsonEncode({
            'data': [
              {'work_date': today, 'status': 'hadir', 'status_label': 'Hadir', 'check_in_at': '${today}T07:55:00+07:00', 'check_out_at': null, 'check_in_source': source, 'late_minutes': 0},
            ],
          }), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();
    return session;
  }

  testWidgets('field staff cannot press clock-in again after clocking in today', (tester) async {
    usePhoneScreen(tester);
    final session = await sessionCheckedInToday(mode: 'lapangan', source: 'gps');

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Absen GPS').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Absen GPS').last);
    await tester.pumpAndSettle();

    expect(tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Sudah masuk')).onPressed, isNull);
    expect(tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Absen pulang')).onPressed, isNotNull);
  });

  testWidgets('office staff who clocked in at the machine can clock out from the phone', (tester) async {
    usePhoneScreen(tester);
    final session = await sessionCheckedInToday(mode: 'mesin', source: 'mesin');

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    expect(find.text('Absen pulang dari luar kantor'), findsOneWidget);

    await tester.tap(find.text('Absen pulang dari luar kantor'));
    await tester.pumpAndSettle();

    expect(find.text('Absen masuk'), findsNothing);
    expect(find.textContaining('(mesin)'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Absen pulang dari luar kantor'));
    await tester.pumpAndSettle();
    expect(find.text('Absen pulang dari luar kantor?'), findsOneWidget);
  });

  testWidgets('features switched off by IT disappear from the home menu and bottom bar', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/me')) {
          return http.Response(jsonEncode({
            'data': {
              ...employee(mode: 'mesin'),
              'features': {'requests': false, 'loans': false, 'overtime': true, 'payslips': true},
            },
          }), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();

    expect(session.hasFeature('loans'), isFalse);
    expect(session.hasFeature('purchase'), isTrue, reason: 'Fitur yang tidak dikirim server dianggap aktif.');
    expect(find.text('Kasbon'), findsNothing);
    expect(find.text('Cuti / Izin / Sakit'), findsNothing);
    expect(find.text('Pengajuan'), findsNothing);
    expect(find.text('Lembur (SPL)'), findsOneWidget);
    expect(find.text('Akun'), findsOneWidget);

    await tester.tap(find.text('Akun'));
    await tester.pumpAndSettle();
    expect(find.text('Akun'), findsNWidgets(2), reason: 'Tab Akun (judul + menu bawah) tetap terbuka walau tab Pengajuan hilang.');
  });

  testWidgets('home shows the latest announcements and opens the full text', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: 'mesin')}), 200);
        }
        if (request.url.path.endsWith('/announcements')) {
          return http.Response(jsonEncode({
            'data': [
              {'id': 2, 'title': 'Cuti bersama akhir tahun', 'body': 'Kantor libur 25 Desember.\nCuti bersama 26 Desember.', 'is_pinned': true, 'audience': 'Semua karyawan', 'published_at': '2026-11-02T09:00:00+07:00', 'expires_on': null},
              {'id': 1, 'title': 'Pemeriksaan kesehatan', 'body': 'Kamis depan jam 08.00.', 'is_pinned': false, 'audience': 'Semua karyawan', 'published_at': '2026-11-03T13:30:00+07:00', 'expires_on': '2026-11-14'},
            ],
          }), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();

    expect(find.text('Pengumuman terbaru'), findsOneWidget);
    expect(find.text('Cuti bersama akhir tahun'), findsOneWidget);

    await tester.tap(find.text('Cuti bersama akhir tahun'));
    await tester.pumpAndSettle();

    expect(find.text('Kantor libur 25 Desember.\nCuti bersama 26 Desember.'), findsOneWidget);
    expect(find.textContaining('Semua karyawan'), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Lihat semua'));
    await tester.tap(find.text('Lihat semua'));
    await tester.pumpAndSettle();

    expect(find.text('Pemeriksaan kesehatan'), findsOneWidget);
  });

  testWidgets('bell shows unread notifications and opens the approval inbox', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final readPaths = <String>[];
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        if (request.url.path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: 'mesin')}), 200);
        }
        if (request.url.path.endsWith('/notifications')) {
          return http.Response(jsonEncode({
            'data': [
              {'id': 'n-2', 'title': 'Cuti CT/202611/0004 mohon persetujuan', 'body': 'Joko Staff · 9-10 Nov', 'status': null, 'screen': 'approvals', 'is_read': false, 'created_at': '2026-11-04T08:30:00+07:00'},
              {'id': 'n-1', 'title': 'Gaji Oktober 2026 sudah ditransfer', 'body': null, 'status': 'success', 'screen': 'payslips', 'is_read': true, 'created_at': '2026-10-28T10:00:00+07:00'},
            ],
            'meta': {'unread_count': readPaths.isEmpty ? 1 : 0},
          }), 200);
        }
        if (request.method == 'POST') {
          readPaths.add(request.url.path);
          return http.Response(jsonEncode({'unread_count': 0}), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    expect(find.descendant(of: find.byTooltip('Notifikasi'), matching: find.text('1')), findsOneWidget);

    await tester.tap(find.byTooltip('Notifikasi'));
    await tester.pumpAndSettle();
    expect(find.text('Gaji Oktober 2026 sudah ditransfer'), findsOneWidget);

    await tester.tap(find.text('Cuti CT/202611/0004 mohon persetujuan'));
    await tester.pumpAndSettle();
    expect(readPaths, ['/api/v1/notifications/n-2/read']);
    expect(find.text('Persetujuan'), findsWidgets);
  });

  testWidgets('technician opens a repair ticket from the home menu and logs work with the PIC button', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String>[];
    final ticket = {
      'id': 7, 'code': 'TKT/202611/0001', 'status': 'dikerjakan', 'status_label': 'Sedang dikerjakan', 'priority': 'tinggi', 'priority_label': 'Tinggi',
      'asset_type_label': 'Mesin', 'asset_name': 'Mixer tinta 200 L', 'asset_code': 'MSN-03', 'location': 'Lantai produksi', 'incident_date': '2026-11-02',
      'asset_condition_label': 'Terbatas', 'description': 'Motor berbunyi keras.', 'impact': 'Produksi tertunda', 'contact': 'Ext. 214',
      'requester': 'Rina', 'department': 'Produksi', 'method': 'perbaiki_sendiri', 'method_label': 'Perbaiki sendiri', 'diagnosis': 'Bearing aus.',
      'plan': 'Ganti bearing.', 'pic': 'Hendra', 'pic_employee_id': 10, 'target_date': '2026-11-04', 'is_overdue': false, 'work_done': null,
      'test_result': null, 'actual_cost': null, 'photo_count': 1, 'created_at': '2026-11-02T08:00:00+07:00', 'updated_at': '2026-11-02T09:00:00+07:00',
      'events': [{'action': 'Keputusan: Perbaiki sendiri', 'note': 'PIC Hendra', 'actor': 'Hendra', 'at': '2026-11-02T09:00:00+07:00'}],
      'can': {'assess': true, 'work': true, 'verify': false, 'cancel': false},
    };
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': {...employee(mode: 'mesin'), 'can_use_repairs': true}}), 200);
        }
        if (path.endsWith('/repairs/options')) {
          return http.Response(jsonEncode({'can_submit': true, 'is_technician': true, 'asset_types': [], 'priorities': [], 'conditions': [], 'methods': [], 'technicians': [], 'max_photos': 3}), 200);
        }
        if (path.endsWith('/repairs') && request.url.queryParameters['filter'] == 'berjalan') {
          return http.Response(jsonEncode({'data': [ticket]}), 200);
        }
        if (path.endsWith('/repairs/7')) {
          return http.Response(jsonEncode({'data': ticket}), 200);
        }
        if (request.method == 'POST') {
          posted.add(path);
          return http.Response(jsonEncode({'data': ticket}), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Tiket Perbaikan'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tiket Perbaikan'));
    await tester.pumpAndSettle();

    expect(find.text('Mixer tinta 200 L · MSN-03'), findsOneWidget);
    expect(find.text('Lapor kerusakan'), findsOneWidget);

    await tester.tap(find.text('Mixer tinta 200 L · MSN-03'));
    await tester.pumpAndSettle();
    expect(find.text('Bearing aus.'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Ubah penanganan / PIC'), 200, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    expect(find.text('Catat pengerjaan + foto'), findsOneWidget);
    expect(find.text('Ubah penanganan / PIC'), findsOneWidget);

    await tester.tap(find.text('Catat pengerjaan + foto'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField), 'Bearing dilepas');
    await tester.tap(find.text('Simpan catatan'));
    await tester.pumpAndSettle();

    expect(posted, ['/api/v1/repairs/7/progress']);
  });

  testWidgets('security guard sees who is outside and records the return', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String>[];
    final pass = {
      'id': 3, 'code': 'GTP/202611/0003', 'kind': 'dinas_luar', 'kind_label': 'Dinas luar', 'person_name': 'Agus Salim', 'department': 'Sales Retail',
      'permit_code': null, 'without_permit': true, 'vehicle_type': 'motor', 'vehicle_label': 'Motor', 'needs_cabin_photo': false, 'is_company_vehicle': false,
      'vehicle_plate': 'B 3321 TTA', 'driver_name': null, 'delivery_note_number': null, 'destination': 'Toko cat Cikarang', 'purpose': 'Kunjungan',
      'goods': null, 'out_at': '2026-11-04T09:05:00+07:00', 'in_at': null, 'is_outside': true, 'photo_count': 1,
    };
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': null, 'guard': {'id': 1, 'code': 'GAS-0112', 'name': 'Slamet Riyadi', 'vendor': 'PT Garda', 'branch': 'Tangerang'}}), 200);
        }
        if (path.endsWith('/gate/shift')) {
          return http.Response(jsonEncode({'guard': {'name': 'Slamet Riyadi', 'code': 'GAS-0112', 'branch': 'Tangerang', 'shift': 'Pagi'}, 'open_shift': null, 'history': [], 'max_accuracy_meters': 200}), 200);
        }
        if (path.endsWith('/gate') && request.url.queryParameters['filter'] == null) {
          return http.Response(jsonEncode({'data': posted.isEmpty ? [pass] : []}), 200);
        }
        if (request.method == 'POST') {
          posted.add(path);
          return http.Response(jsonEncode({'data': {...pass, 'is_outside': false}}), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();

    expect(find.text('Pos Security'), findsOneWidget);
    expect(find.text('Agus Salim'), findsOneWidget);
    expect(find.text('Tanpa izin di sistem, HRD sudah diberi tahu'), findsOneWidget);

    await tester.tap(find.text('Catat kembali'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Simpan, sudah kembali'));
    await tester.pumpAndSettle();

    expect(posted, ['/api/v1/gate/3/in']);
    expect(find.text('Tidak ada yang sedang di luar.'), findsOneWidget);

    await tester.tap(find.byTooltip('Menu pos'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Absen jaga'));
    await tester.pumpAndSettle();
    expect(find.text('Belum absen masuk'), findsOneWidget);
    expect(find.text('Absen masuk jaga'), findsOneWidget);
  });

  testWidgets('requester edits a new repair report from the ticket detail', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String, String>{};
    final ticket = {
      'id': 9, 'code': 'TKT/202611/0002', 'status': 'baru', 'status_label': 'Baru', 'priority': 'tinggi', 'priority_label': 'Tinggi',
      'asset_type': 'mesin', 'asset_type_label': 'Mesin', 'asset_name': 'Kompresor', 'asset_code': 'KMP-01', 'location': 'Gudang', 'incident_date': '2026-11-02',
      'asset_condition': 'terbatas', 'asset_condition_label': 'Terbatas', 'description': 'Tekanan angin turun terus.', 'impact': 'Pengecatan lambat', 'contact': 'Ext. 9',
      'requester': 'Rina', 'requester_employee_id': 1, 'department': 'Produksi', 'method': null, 'method_label': null, 'diagnosis': null, 'plan': null, 'pic': null,
      'pic_employee_id': null, 'target_date': null, 'is_overdue': false, 'work_done': null, 'test_result': null, 'actual_cost': null, 'photo_count': 0,
      'created_at': '2026-11-02T08:00:00+07:00', 'updated_at': '2026-11-02T08:00:00+07:00', 'events': [],
      'can': {'assess': false, 'work': false, 'verify': false, 'edit': true, 'cancel': true},
    };
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': {...employee(mode: 'mesin'), 'can_use_repairs': true}}), 200);
        }
        if (path.endsWith('/repairs/options')) {
          return http.Response(jsonEncode({
            'can_submit': true, 'is_technician': false, 'can_submit_for_others': false, 'requesters': [], 'default_requester_id': 1,
            'asset_types': [{'value': 'mesin', 'label': 'Mesin'}], 'priorities': [{'value': 'tinggi', 'label': 'Tinggi'}],
            'conditions': [{'value': 'terbatas', 'label': 'Terbatas'}], 'methods': [], 'technicians': [], 'max_photos': 3,
          }), 200);
        }
        if (path.endsWith('/repairs') && request.url.queryParameters['filter'] == 'berjalan') {
          return http.Response(jsonEncode({'data': [ticket]}), 200);
        }
        if (path.endsWith('/repairs/9')) {
          return http.Response(jsonEncode({'data': ticket}), 200);
        }
        if (request.method == 'POST') {
          posted[path] = request.body;
          return http.Response(jsonEncode({'data': ticket}), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Tiket Perbaikan'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tiket Perbaikan'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kompresor · KMP-01'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Ubah laporan'), 200, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    expect(find.text('Hapus / batalkan tiket'), findsOneWidget);

    await tester.tap(find.text('Ubah laporan'));
    await tester.pumpAndSettle();
    expect(find.text('Kompresor'), findsOneWidget);
    await tester.enterText(find.widgetWithText(TextFormField, 'Kompresor'), 'Kompresor 10 HP');
    tester.testTextInput.hide();
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Simpan perubahan'), 300, scrollable: find.descendant(of: find.byType(ListView).last, matching: find.byType(Scrollable)).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Simpan perubahan'));
    await tester.pumpAndSettle();

    expect(posted.keys, ['/api/v1/repairs/9/update']);
    final body = posted['/api/v1/repairs/9/update']!;
    expect(body, contains('Kompresor 10 HP'));
    expect(body, contains('name="asset_type"\r\n\r\nmesin'));
    expect(body, contains('name="incident_date"\r\n\r\n2026-11-02'));
  });

  testWidgets('employee asks for a loan and orders stationery from the home menu', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String, Map<String, dynamic>>{};
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: 'mesin')}), 200);
        }
        if (path.endsWith('/loans/options')) {
          return http.Response(jsonEncode({'min_amount': 100000, 'max_amount': 100000000, 'max_installments': 24, 'is_director': false}), 200);
        }
        if (path.endsWith('/stationery/options')) {
          return http.Response(jsonEncode({
            'items': [{'id': 5, 'name': 'Pulpen hitam', 'specification': null, 'unit': 'pcs', 'stock': 20}],
            'service_day': 'Rabu', 'next_service_date': '2026-11-04', 'max_lines': 20,
          }), 200);
        }
        if (request.method == 'POST') {
          posted[path] = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(jsonEncode({'data': {}}), 201);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Kasbon'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kasbon'));
    await tester.pumpAndSettle();
    expect(find.text('Belum ada kasbon.'), findsOneWidget);

    await tester.tap(find.text('Ajukan kasbon'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Nominal kasbon'), '1500000');
    await tester.enterText(find.widgetWithText(TextFormField, 'Berapa kali cicilan'), '3');
    await tester.enterText(find.widgetWithText(TextFormField, 'Keperluan'), 'Biaya sekolah anak');
    await tester.tap(find.text('Kirim ke Direksi'));
    await tester.pumpAndSettle();
    expect(posted['/api/v1/loans'], {'amount': '1500000', 'installments': '3', 'reason': 'Biaya sekolah anak'});

    await tester.tap(find.byType(BackButton));
    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Bon ATK'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bon ATK'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Minta ATK'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Keperluan'), 'Kebutuhan admin gudang');
    await tester.tap(find.text('Barang 1'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pulpen hitam (stok 20 pcs)').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Jumlah'), '4');
    await tester.tap(find.text('Kirim bon ATK'));
    await tester.pumpAndSettle();

    expect(posted['/api/v1/stationery'], {
      'purpose': 'Kebutuhan admin gudang',
      'lines': [{'stationery_item_id': 5, 'quantity': 4}],
    });
  });

  testWidgets('head submits a purchase with one item from the phone', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String, String>{};
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': {...employee(mode: 'mesin'), 'can_use_purchases': true}}), 200);
        }
        if (path.endsWith('/purchases/options')) {
          return http.Response(jsonEncode({
            'can_submit': true, 'categories': [{'value': 'peralatan_kantor', 'label': 'Peralatan kantor'}], 'repair_tickets': [], 'max_lines': 30, 'max_photos': 3,
          }), 200);
        }
        if (request.method == 'POST') {
          posted[path] = request.body;
          return http.Response(jsonEncode({'data': {}}), 201);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Purchase'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Purchase'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ajukan purchase'));
    await tester.pumpAndSettle();

    await tester.enterText(find.widgetWithText(TextFormField, 'Untuk keperluan apa'), 'Kursi operator yang patah');
    await tester.enterText(find.widgetWithText(TextFormField, 'Barang diterima di'), 'Lantai produksi');
    await tester.enterText(find.widgetWithText(TextFormField, 'Nama barang'), 'Kursi kerja');
    await tester.enterText(find.widgetWithText(TextFormField, 'Jumlah'), '2');
    await tester.tap(find.text('Kategori'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Peralatan kantor').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Perkiraan harga satuan'), '500000');
    await tester.pumpAndSettle();
    tester.testTextInput.hide();
    await tester.scrollUntilVisible(find.text('Kirim pengajuan'), 300, scrollable: find.descendant(of: find.byType(ListView).last, matching: find.byType(Scrollable)).first);
    await tester.pumpAndSettle();
    expect(find.textContaining('1.000.000'), findsOneWidget);
    await tester.tap(find.text('Kirim pengajuan'));
    await tester.pumpAndSettle();

    final body = posted['/api/v1/purchases']!;
    expect(body, contains('name="lines[0][name]"\r\n\r\nKursi kerja'));
    expect(body, contains('name="lines[0][category]"\r\n\r\nperalatan_kantor'));
    expect(body, contains('name="lines[0][unit_price]"\r\n\r\n500000'));
  });

  testWidgets('supervisor fills in a performance review and publishes it', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final posted = <String, Map<String, dynamic>>{};
    final review = {
      'id': 4, 'employee': 'Dewi', 'department': 'QC', 'period': 'Triwulan 3 2026', 'status': 'draft', 'score': null, 'grade': null, 'grade_label': null,
      'strengths': null, 'improvements': null, 'published_at': null, 'can_edit': true,
      'lines': [
        {'id': 11, 'name': 'Pengujian sesuai SLA', 'weight': 100, 'target': 95, 'unit': '%', 'direction': 'higher', 'direction_label': 'Makin tinggi makin baik',
          'evidence_source': 'Log sampel', 'actual': null, 'score': null, 'evidence_note': null},
      ],
    };
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': employee(mode: 'mesin')}), 200);
        }
        if (path.endsWith('/reviews') && request.url.queryParameters['filter'] == 'menilai') {
          return http.Response(jsonEncode({'data': posted.isEmpty ? [review] : []}), 200);
        }
        if (request.method == 'POST') {
          posted[path] = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(jsonEncode({'data': {...review, 'status': 'terbit', 'score': 100, 'grade': 'B', 'can_edit': false}}), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Penilaian Kinerja'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Penilaian Kinerja'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Perlu saya nilai'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Dewi · Triwulan 3 2026'));
    await tester.pumpAndSettle();

    await tester.enterText(find.widgetWithText(TextField, 'Capaian'), '95');
    await tester.enterText(find.widgetWithText(TextField, 'Kekuatan'), 'Teliti');
    await tester.enterText(find.widgetWithText(TextField, 'Yang perlu ditingkatkan'), 'Dokumentasi');
    tester.testTextInput.hide();
    await tester.scrollUntilVisible(find.text('Simpan & terbitkan'), 300, scrollable: find.descendant(of: find.byType(ListView).last, matching: find.byType(Scrollable)).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Simpan & terbitkan'));
    await tester.pumpAndSettle();

    expect(posted['/api/v1/reviews/4'], {
      'actuals': {'11': {'actual': '95', 'evidence_note': ''}},
      'strengths': 'Teliti',
      'improvements': 'Dokumentasi',
      'publish': true,
    });
    expect(find.text('Tidak ada penilaian yang perlu Anda isi. Penilaian baru dibuat atasan/HRD dari website.'), findsOneWidget);
  });

  testWidgets('head opens the team summary and the sales monitor from the home menu', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({'token': '1|token', 'device_id': 'abc'});
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/me')) {
          return http.Response(jsonEncode({'data': {...employee(mode: 'mesin'), 'can_view_team': true, 'can_view_sales': true}}), 200);
        }
        if (path.endsWith('/overview/team')) {
          return http.Response(jsonEncode({
            'scope': 'Tim Anda',
            'attendance': {'total': 5, 'present': 3, 'late': 1, 'away': 1, 'not_yet': 1},
            'late_people': [{'name': 'Lina', 'department': 'Sales Industri', 'time': '08:20'}],
            'not_yet_people': [{'name': 'Rudi', 'department': 'Sales Industri'}],
            'waiting': {'approvals': 2, 'purchases': 1, 'loans': 0},
            'company': null,
          }), 200);
        }
        if (path.endsWith('/overview/sales')) {
          return http.Response(jsonEncode({
            'teams': [{'id': 3, 'name': 'Sales Industri'}], 'team_id': 3, 'date': '2026-11-04', 'leaders': ['Rudi'],
            'stats': {'members': 2, 'visited': 1, 'visits': 2, 'orders': 1, 'overdue': 0, 'week_visits': 5},
            'rows': [
              {'name': 'Lina', 'position': 'Sales', 'visits': 2, 'orders': 1, 'first_at': '2026-11-04T09:10:00+07:00', 'last_at': '2026-11-04T13:45:00+07:00',
                'last_customer': 'PT Plastindo', 'last_outcome': 'Order', 'week_visits': 5, 'overdue': 0, 'map_url': 'https://www.google.com/maps?q=-6.2,106.8'},
            ],
            'overdue': [],
          }), 200);
        }
        return http.Response(jsonEncode({'data': []}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Ringkasan Tim'), 200, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ringkasan Tim'));
    await tester.pumpAndSettle();
    expect(find.text('3 / 5'), findsOneWidget);
    expect(find.text('Lina'), findsOneWidget);
    expect(find.text('Rudi'), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Pantauan Sales'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pantauan Sales'));
    await tester.pumpAndSettle();
    expect(find.text('Sales Industri'), findsOneWidget);
    expect(find.text('1 / 2'), findsOneWidget);
    expect(find.textContaining('PT Plastindo'), findsOneWidget);
  });

  testWidgets('trial build lets the tester point the app to another server', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({});
    final requested = <String>[];
    final session = Session(
      canChangeServer: true,
      api: ApiClient(client: MockClient((request) async {
        requested.add(request.url.toString());
        if (request.url.path == '/up') {
          return http.Response('<p>Application up</p>', 200);
        }
        return http.Response(jsonEncode({'token': '1|token', 'employee': employee()}), 200);
      })),
    );
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.textContaining('Server:'));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Server:'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).last, 'uji-8000.app.github.dev');
    await tester.tap(find.text('Simpan'));
    await tester.pumpAndSettle();

    expect(find.text('Server: uji-8000.app.github.dev'), findsOneWidget);
    expect(requested.single, 'https://uji-8000.app.github.dev/up');

    await tester.enterText(find.byType(TextFormField).at(0), 'TGR-0012');
    await tester.enterText(find.byType(TextFormField).at(1), 'rahasia123');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(requested, contains('https://uji-8000.app.github.dev/api/v1/auth/login'));
    expect(requested.where((url) => !url.startsWith('https://uji-8000.app.github.dev/')), isEmpty);
  });

  testWidgets('official build hides the server setting', (tester) async {
    usePhoneScreen(tester);
    FlutterSecureStorage.setMockInitialValues({});
    final session = Session(api: ApiClient(client: MockClient((_) async => http.Response('{}', 200))));
    await session.init();

    await tester.pumpWidget(CemerlangPeopleApp(session: session));
    await tester.pumpAndSettle();

    expect(find.textContaining('Server:'), findsNothing);
  });
}
