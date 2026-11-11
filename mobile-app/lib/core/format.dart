import 'package:flutter/material.dart' show DateUtils;
import 'package:intl/intl.dart';

final NumberFormat _rupiah = NumberFormat.currency(locale: 'id_ID', symbol: 'Rp', decimalDigits: 0);

String rupiah(num? amount) => _rupiah.format(amount ?? 0);

String dateLabel(String? iso) => iso == null ? '-' : DateFormat('d MMM yyyy', 'id_ID').format(DateTime.parse(iso).toLocal());

/// Tanggal dengan nama hari, misalnya "Rab, 11 Nov 2026".
String dayDateLabel(String? iso) => iso == null ? '-' : DateFormat('EEE, d MMM yyyy', 'id_ID').format(DateTime.parse(iso).toLocal());

/// Rentang tanggal ringkas supaya muat satu baris: "16–17 Nov 2026", "30 Nov – 2 Des 2026", atau satu tanggal bila sama.
String dateRangeLabel(String? startIso, String? endIso) {
  if (startIso == null) {
    return '-';
  }
  final start = DateTime.parse(startIso).toLocal();
  final end = endIso == null ? start : DateTime.parse(endIso).toLocal();
  if (DateUtils.isSameDay(start, end)) {
    return dateLabel(startIso);
  }
  final endText = DateFormat('d MMM yyyy', 'id_ID').format(end);
  if (start.year == end.year && start.month == end.month) {
    return '${start.day}–$endText';
  }
  if (start.year == end.year) {
    return '${DateFormat('d MMM', 'id_ID').format(start)} – $endText';
  }
  return '${dateLabel(startIso)} – $endText';
}

String dateTimeLabel(String? iso) => iso == null ? '-' : DateFormat('d MMM yyyy HH:mm', 'id_ID').format(DateTime.parse(iso).toLocal());

String timeLabel(String? iso) => iso == null ? '--:--' : DateFormat('HH:mm').format(DateTime.parse(iso).toLocal());

String apiDate(DateTime date) => DateFormat('yyyy-MM-dd').format(date);

String apiTime(int hour, int minute) => '${hour.toString().padLeft(2, '0')}:${minute.toString().padLeft(2, '0')}';
