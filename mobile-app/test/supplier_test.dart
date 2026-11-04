import 'dart:convert';

import 'package:cemerlang_people/core/api_client.dart';
import 'package:cemerlang_people/core/session.dart';
import 'package:cemerlang_people/core/theme.dart';
import 'package:cemerlang_people/main.dart';
import 'package:cemerlang_people/screens/supplier_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  testWidgets('security records a supplier vehicle arriving and leaving', (tester) async {
    tester.view.physicalSize = const Size(1080, 3000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({});

    final inside = <Map<String, dynamic>>[];
    Map<String, String>? arrivalFields;
    String? departedPath;
    final session = Session(
      api: ApiClient(client: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/gate/suppliers/options')) {
          return http.Response(jsonEncode({
            'vehicle_types': [
              {'value': 'mobil', 'label': 'Mobil'},
              {'value': 'motor', 'label': 'Motor'},
            ],
            'suppliers': ['PT Kertas Jaya'],
            'max_photos': 3,
          }), 200);
        }
        if (path.endsWith('/gate/suppliers') && request.method == 'POST') {
          arrivalFields = Map.fromEntries(RegExp(r'name="([^"]+)"\r\n\r\n([^\r]*)').allMatches(request.body).map((m) => MapEntry(m.group(1)!, m.group(2)!)));
          inside.add({
            'id': 3, 'vehicle_plate': 'B 9876 KL', 'vehicle_label': 'Mobil', 'supplier_name': 'PT Kertas Jaya', 'driver_name': 'Pak Darto',
            'goods': 'Kertas karton', 'arrived_at': '2026-11-04T09:15:00+07:00', 'left_at': null, 'duration': null, 'is_inside': true,
          });
          return http.Response(jsonEncode({'message': 'ok', 'data': inside.first}), 201);
        }
        if (path.endsWith('/gate/suppliers/3/out')) {
          departedPath = path;
          inside.clear();
          return http.Response(jsonEncode({'message': 'B 9876 KL dicatat keluar.'}), 200);
        }
        if (path.endsWith('/gate/suppliers')) {
          return http.Response(jsonEncode({'data': request.url.queryParameters['filter'] == 'hari_ini' ? [] : inside}), 200);
        }
        return http.Response(jsonEncode({'message': 'tidak terduga'}), 500);
      })),
    );
    await session.init();

    await tester.pumpWidget(SessionScope(session: session, child: MaterialApp(theme: AppTheme.light(), home: const SupplierScreen())));
    await tester.pumpAndSettle();
    expect(find.text('Tidak ada kendaraan supplier di dalam.'), findsOneWidget);

    await tester.tap(find.text('Catat kedatangan'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Plat nomor kendaraan'), 'B 9876 KL');
    await tester.enterText(find.widgetWithText(TextFormField, 'Pengendara / sopir'), 'Pak Darto');
    await tester.enterText(find.widgetWithText(TextFormField, 'Nama PT supplier'), 'PT Kertas Jaya');
    await tester.enterText(find.widgetWithText(TextFormField, 'Nama barang yang dikirim'), 'Kertas karton');
    await tester.tap(find.text('Catat masuk'));
    await tester.pumpAndSettle();

    expect(arrivalFields?['vehicle_type'], 'mobil');
    expect(arrivalFields?['supplier_name'], 'PT Kertas Jaya');
    expect(find.text('B 9876 KL · Mobil'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'Catat keluar'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Catat keluar').last);
    await tester.pumpAndSettle();

    expect(departedPath, isNotNull);
    expect(find.text('Tidak ada kendaraan supplier di dalam.'), findsOneWidget);
  });
}
