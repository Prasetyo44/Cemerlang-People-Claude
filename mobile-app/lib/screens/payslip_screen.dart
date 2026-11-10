import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Slip gaji yang sudah dikonfirmasi Direksi.
class PayslipScreen extends StatelessWidget {
  const PayslipScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(title: const Text('Slip Gaji')),
      body: RemoteList(
        load: () async => dataOf(await api.get('payslips')),
        emptyMessage: 'Belum ada slip gaji yang dikonfirmasi.',
        itemBuilder: (context, item) => ListTile(
          title: Text(item['period_label'] as String),
          subtitle: Text('Dibayar ${dateLabel(item['pay_date'] as String)}'),
          trailing: Text(rupiah(item['net_pay'] as int), style: const TextStyle(fontWeight: FontWeight.bold)),
          onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => _PayslipDetail(item: item))),
        ),
      ),
    );
  }
}

class _PayslipDetail extends StatelessWidget {
  const _PayslipDetail({required this.item});

  final Map<String, dynamic> item;

  @override
  Widget build(BuildContext context) {
    final earnings = item['earnings'] as Map<String, dynamic>;
    final deductions = item['deductions'] as Map<String, dynamic>;
    final title = Theme.of(context).textTheme.titleSmall;
    Widget money(String label, String key, Map<String, dynamic> source, {String? noteKey}) {
      final amount = source[key] as num? ?? 0;
      if (amount == 0) {
        return const SizedBox.shrink();
      }
      final note = noteKey == null ? null : source[noteKey] as String?;
      return InfoRow(note == null ? label : '$label ($note)', rupiah(amount));
    }

    return Scaffold(
      appBar: AppBar(title: Text('Slip ${item['period_label']}')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Text('Pendapatan', style: title),
        money('Gaji pokok / upah (${item['days_worked']} hari)', 'base_pay', earnings),
        money('Tunjangan tetap', 'fixed_allowance', earnings),
        money('Tunjangan lain', 'extra_allowance', earnings, noteKey: 'extra_allowance_note'),
        money('Lembur (${earnings['overtime_hours']} jam)', 'overtime_pay', earnings),
        money('Uang makan lembur', 'meal_allowance', earnings),
        money(earnings['holiday_name'] == null ? 'THR' : 'THR ${earnings['holiday_name']}', 'holiday_bonus', earnings),
        money('Gaji susulan periode lalu', 'adjustment', earnings),
        InfoRow('Total pendapatan', rupiah(earnings['total'] as num), bold: true),
        const Divider(height: 32),
        Text('Potongan', style: title),
        money('BPJS Kesehatan', 'bpjs_health', deductions),
        money('BPJS JHT', 'bpjs_jht', deductions),
        money('BPJS Jaminan Pensiun', 'bpjs_jp', deductions),
        money('PPh 21', 'pph21', deductions),
        money('Potongan', 'deduction', deductions, noteKey: 'deduction_note'),
        money('Koperasi', 'cooperative', deductions),
        money('Kelebihan bayar lalu', 'adjustment', deductions),
        money('Cicilan kasbon', 'loan', deductions),
        InfoRow('Total potongan', rupiah(deductions['total'] as num), bold: true),
        const Divider(height: 32),
        InfoRow('Gaji diterima', rupiah(item['net_pay'] as num), bold: true),
        if (item['bank_account_number'] != null) InfoRow('Rekening', 'BCA ${item['bank_account_number']}'),
        const SizedBox(height: 16),
        StatusChip(item['status'] as String?, item['status_label'] as String?),
      ]),
    );
  }
}
