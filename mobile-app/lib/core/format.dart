import 'package:intl/intl.dart';

final NumberFormat _rupiah = NumberFormat.currency(locale: 'id_ID', symbol: 'Rp', decimalDigits: 0);

String rupiah(num? amount) => _rupiah.format(amount ?? 0);

String dateLabel(String? iso) => iso == null ? '-' : DateFormat('d MMM yyyy', 'id_ID').format(DateTime.parse(iso).toLocal());

String dateTimeLabel(String? iso) => iso == null ? '-' : DateFormat('d MMM yyyy HH:mm', 'id_ID').format(DateTime.parse(iso).toLocal());

String timeLabel(String? iso) => iso == null ? '--:--' : DateFormat('HH:mm').format(DateTime.parse(iso).toLocal());

String apiDate(DateTime date) => DateFormat('yyyy-MM-dd').format(date);

String apiTime(int hour, int minute) => '${hour.toString().padLeft(2, '0')}:${minute.toString().padLeft(2, '0')}';
