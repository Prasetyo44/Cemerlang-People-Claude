import 'package:cemerlang_people/core/format.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  test('date range stays short enough for one line', () {
    expect(dateRangeLabel('2026-11-16', '2026-11-16'), '16 Nov 2026');
    expect(dateRangeLabel('2026-11-16', '2026-11-17'), '16–17 Nov 2026');
    expect(dateRangeLabel('2026-11-30', '2026-12-02'), '30 Nov – 2 Des 2026');
    expect(dateRangeLabel('2026-12-31', '2027-01-02'), '31 Des 2026 – 2 Jan 2027');
    expect(dateRangeLabel(null, null), '-');
  });

  test('attendance dates show the day name', () {
    expect(dayDateLabel('2026-11-11'), 'Rab, 11 Nov 2026');
  });
}
