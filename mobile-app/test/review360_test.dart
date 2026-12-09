import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:cemerlang_people/core/session.dart';
import 'package:cemerlang_people/core/theme.dart';
import 'package:cemerlang_people/main.dart';
import 'package:cemerlang_people/screens/review360_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('employee rates a colleague and sees only group averages', (tester) async {
    tester.view.physicalSize = const Size(1080, 4000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({});

    Map<String, dynamic>? sent;
    final task = {
      'id': 7, 'employee': 'Rina Kartika', 'position': 'Kepala QC Tinta', 'department': 'QC Tinta', 'relation': 'bawahan',
      'relation_label': 'Bawahan', 'cycle': 'Penilaian 360 Semester 2', 'deadline': '2026-12-19',
      'questions': ['Kualitas kerja', 'Kerja sama'], 'answers': <int>[], 'strengths': null, 'improvements': null,
      'submitted_at': null, 'can_edit': true,
    };
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/review360/tasks/7')) {
          sent = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(jsonEncode({'data': {...task, 'submitted_at': '2026-12-09T10:00:00+07:00'}}), 200);
        }
        if (path.endsWith('/review360/tasks')) {
          return http.Response(jsonEncode({'data': sent == null ? [task] : [{...task, 'submitted_at': '2026-12-09T10:00:00+07:00'}]}), 200);
        }
        if (path.endsWith('/review360/results')) {
          return http.Response(jsonEncode({'data': [
            {
              'id': 1, 'cycle': 'Penilaian 360 Semester 1', 'published_at': '2026-08-01T10:00:00+07:00', 'score': 4.12, 'label': 'Baik',
              'submitted': 8, 'total': 8, 'min_raters': 3,
              'groups': [
                {'relation': 'atasan', 'label': 'Atasan', 'weight': 40, 'total': 1, 'submitted': 1, 'shown': true, 'average': 4.17},
                {'relation': 'bawahan', 'label': 'Bawahan', 'weight': 20, 'total': 1, 'submitted': 1, 'shown': false, 'average': null},
              ],
              'questions': [{'question': 'Kualitas kerja', 'average': 4.1}],
              'strengths': ['Teliti'], 'improvements': [],
            },
          ]}), 200);
        }
        return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
      })),
    );
    await session.init();

    await tester.pumpWidget(SessionScope(session: session, child: MaterialApp(theme: AppTheme.light(), home: const Review360Screen())));
    await tester.pumpAndSettle();
    expect(find.text('Rina Kartika'), findsOneWidget);
    expect(find.text('Belum diisi'), findsOneWidget);

    await tester.tap(find.text('Rina Kartika'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kirim penilaian'));
    await tester.pumpAndSettle();
    expect(sent, isNull, reason: 'Semua pertanyaan wajib dinilai.');

    await tester.tap(find.widgetWithText(ChoiceChip, '4').first);
    await tester.tap(find.widgetWithText(ChoiceChip, '5').last);
    await tester.pump();
    await tester.tap(find.text('Kirim penilaian'));
    await tester.pumpAndSettle();

    expect(sent?['answers'], [4, 5]);
    expect(find.text('Sudah diisi'), findsOneWidget);

    await tester.tap(find.text('Hasil saya'));
    await tester.pumpAndSettle();
    expect(find.text('4,12'), findsOneWidget);
    expect(find.text('Belum ditampilkan: penilai belum cukup, supaya tidak bisa ditebak.'), findsOneWidget);
    expect(find.text('“Teliti”'), findsOneWidget);
  });
}
