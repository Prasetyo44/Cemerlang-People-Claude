import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:cemerlang_people/core/session.dart';
import 'package:cemerlang_people/core/theme.dart';
import 'package:cemerlang_people/main.dart';
import 'package:cemerlang_people/screens/technician_report_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

List<Map<String, String>> _pairs(Map<String, String> labels) => [
  for (final entry in labels.entries) {'key': entry.key, 'label': entry.value},
];

final _options = {
  'forms': [
    {
      'value': 'cat',
      'label': 'Teknisi Cat',
      'title': 'LAPORAN KUNJUNGAN TEKNISI',
      'document_no': 'FR-CAT-TS-01',
      'has_conclusion': true,
      'purposes': [
        {'value': 'trial', 'label': 'Trial'},
        {'value': 'survey', 'label': 'Survey'},
      ],
    },
    {
      'value': 'tinta',
      'label': 'Teknisi Tinta',
      'title': 'CUSTOMER VISIT REPORT',
      'document_no': 'FR-INK-TS-03',
      'has_conclusion': false,
      'purposes': [
        {'value': 'trial', 'label': 'TRIAL'},
        {'value': 'supervisi', 'label': 'SUPERVISI'},
        {'value': 'komplain', 'label': 'HANDLE COMPLAIN'},
      ],
    },
  ],
  'paint_measurements': _pairs({'visco_base': 'Visco Base', 'color': 'Warna'}),
  'ink_trial_fields': _pairs({'machine': 'Machine', 'speed': 'Speed'}),
  'ink_unit_columns': _pairs({'unit': 'Unit Printing', 'temp': 'Temp.', 'batch_number': 'Batch Number'}),
  'ink_lot_fields': _pairs({'lot_medium': 'No.Lot. Medium'}),
  'ink_unit_rows': 9,
  'max_photos': 4,
  'default_form': 'tinta',
  'employee_name': 'Yusuf Hidayat',
};

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('ink technician fills a customer visit report with unit rows from the phone', (tester) async {
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({});

    Map<String, String>? sent;
    final reports = <Map<String, dynamic>>[];
    final session = Session(
      api: ApiClient(
        client: MockClient((request) async {
          final path = request.url.path;
          if (path.endsWith('/technician-reports/options')) {
            return http.Response(jsonEncode(_options), 200);
          }
          if (path.endsWith('/technician-reports') && request.method == 'POST') {
            sent = Map.fromEntries(RegExp(r'name="([^"]+)"\r\n\r\n([^\r]*)').allMatches(request.body).map((m) => MapEntry(m.group(1)!, m.group(2)!)));
            reports.add({
              'id': 1,
              'form': 'tinta',
              'form_label': 'Teknisi Tinta',
              'customer_name': sent!['customer_name'],
              'visit_date': sent!['visit_date'],
              'purposes_label': 'TRIAL',
              'topic': null,
            });
            return http.Response(jsonEncode({'data': reports.first}), 201);
          }
          if (path.endsWith('/technician-reports')) {
            return http.Response(jsonEncode({'data': reports}), 200);
          }
          return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
        }),
      ),
    );
    await session.init();

    await tester.pumpWidget(
      SessionScope(
        session: session,
        child: MaterialApp(theme: AppTheme.light(), home: const TechnicianReportScreen()),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Belum ada laporan kunjungan teknisi.'), findsOneWidget);

    await tester.tap(find.text('Isi laporan'));
    await tester.pumpAndSettle();
    expect(find.text('CUSTOMER VISIT REPORT · FR-INK-TS-03'), findsOneWidget);
    expect(find.widgetWithText(TextFormField, 'Kesimpulan'), findsNothing);

    await tester.tap(find.text('TRIAL'));
    await tester.enterText(find.widgetWithText(TextFormField, 'Customer'), 'PT Kemasan Prima');
    await tester.enterText(find.widgetWithText(TextFormField, 'Machine'), 'Rotogravure 8 warna');
    await tester.tap(find.textContaining('Tambah unit printing'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Unit Printing'), 'Putih');
    await tester.enterText(find.widgetWithText(TextFormField, 'Batch Number'), 'B-2211');
    await tester.enterText(find.widgetWithText(TextFormField, 'Report'), 'Trial berjalan lancar.');
    await tester.tap(find.text('Simpan laporan'));
    await tester.pumpAndSettle();

    expect(sent?['form'], 'tinta');
    expect(sent?['purposes[0]'], 'trial');
    expect(sent?['sales_name'], 'Yusuf Hidayat');
    expect(sent?['details[machine]'], 'Rotogravure 8 warna');
    expect(sent?['details[units][0][unit]'], 'Putih');
    expect(sent?['details[units][0][batch_number]'], 'B-2211');
    expect(sent?.containsKey('conclusion'), isFalse);
    expect(find.text('PT Kemasan Prima'), findsOneWidget);
  });
}
