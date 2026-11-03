import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:cemerlang_people/core/session.dart';
import 'package:cemerlang_people/core/theme.dart';
import 'package:cemerlang_people/main.dart';
import 'package:cemerlang_people/screens/handover_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

Map<String, dynamic> handover(String status, {bool canWrite = false, bool canReceive = false}) => {
      'id': 5,
      'code': 'SRT/20261104/01',
      'work_date': '2026-11-04',
      'shift_name': 'Security Pagi',
      'time': '08:00 - 20:00',
      'status': status,
      'status_label': status == 'berjalan' ? 'Sedang jaga' : 'Menunggu diterima',
      'guards': ['Slamet Riyadi'],
      'item_issues': 1,
      'acknowledged_by': null,
      'items': [
        {'name': 'Senter', 'quantity': '3', 'condition': 'rusak', 'note': '1 mati'},
      ],
      'entries': [
        {'id': 1, 'time': '10:08', 'description': 'Patroli awal, situasi area aman.', 'note': null, 'recorded_by': 'Slamet Riyadi', 'can_delete': true},
      ],
      'summary': status == 'berjalan' ? null : 'Situasi aman kondusif.',
      'handed_over_by': status == 'berjalan' ? null : 'Slamet Riyadi',
      'handed_over_at': status == 'berjalan' ? null : '2026-11-04T19:40:00+07:00',
      'can_write': canWrite,
      'can_receive': canReceive,
      'can_acknowledge': false,
    };

Map<String, dynamic> current(Map<String, dynamic>? active) => {
      'active': active,
      'is_squad_leader': false,
      'defaults': {'shift_id': 2, 'work_date': '2026-11-04', 'guard_ids': [9]},
      'shifts': [
        {'value': 1, 'label': 'Security Pagi (08:00 - 20:00)'},
        {'value': 2, 'label': 'Security Malam (20:00 - 08:00)'},
      ],
      'guards': [
        {'value': 9, 'label': 'Bambang Hartono (GAS-0145)'},
      ],
      'conditions': [
        {'value': 'baik', 'label': 'Baik'},
        {'value': 'rusak', 'label': 'Rusak / pecah'},
      ],
      'history': [],
    };

Future<Session> sessionWith(Future<http.Response> Function(http.Request request) handler) async {
  FlutterSecureStorage.setMockInitialValues({});
  final session = Session(api: ApiClient(client: MockClient(handler)));
  await session.init();
  return session;
}

Widget app(Session session) => SessionScope(session: session, child: MaterialApp(theme: AppTheme.light(), home: const HandoverScreen()));

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('a guard on duty sees the log and hands over with a situation summary', (tester) async {
    tester.view.physicalSize = const Size(1080, 3000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    Map<String, dynamic>? handOverBody;
    final session = await sessionWith((request) async {
      if (request.url.path.endsWith('/gate/handover')) {
        return http.Response(jsonEncode(current(handover('berjalan', canWrite: true))), 200);
      }
      if (request.url.path.endsWith('/gate/handover/5/hand-over')) {
        handOverBody = jsonDecode(request.body) as Map<String, dynamic>;
        return http.Response(jsonEncode({'message': 'Tugas diserahkan.', 'data': handover('diserahkan')}), 200);
      }
      return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
    });

    await tester.pumpWidget(app(session));
    await tester.pumpAndSettle();

    expect(find.text('Security Pagi'), findsOneWidget);
    expect(find.text('Rusak / pecah'), findsOneWidget);
    expect(find.text('Patroli awal, situasi area aman.'), findsOneWidget);

    await tester.tap(find.text('Serahkan tugas ke shift berikutnya'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Serahkan'));
    await tester.pumpAndSettle();

    expect(handOverBody, {'summary': 'Situasi area aman kondusif, nihil temuan negatif.'});
  });

  testWidgets('the next guard receives the duty with the scheduled shift preselected', (tester) async {
    tester.view.physicalSize = const Size(1080, 3000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    Map<String, dynamic>? receiveBody;
    final session = await sessionWith((request) async {
      if (request.url.path.endsWith('/gate/handover')) {
        return http.Response(jsonEncode(current(handover('diserahkan', canReceive: true))), 200);
      }
      if (request.url.path.endsWith('/gate/handover/5/receive')) {
        receiveBody = jsonDecode(request.body) as Map<String, dynamic>;
        return http.Response(jsonEncode({'message': 'Tugas diterima.', 'data': handover('berjalan', canWrite: true)}), 200);
      }
      return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
    });

    await tester.pumpWidget(app(session));
    await tester.pumpAndSettle();

    expect(find.textContaining('Situasi aman kondusif.'), findsOneWidget);
    await tester.tap(find.text('Terima tugas'));
    await tester.pumpAndSettle();
    expect(find.text('Security Malam (20:00 - 08:00)'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'Terima tugas'));
    await tester.pumpAndSettle();

    expect(receiveBody?['shift_id'], 2);
    expect(receiveBody?['guard_ids'], [9]);
  });
}
