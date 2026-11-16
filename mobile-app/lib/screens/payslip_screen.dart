import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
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
          leading: const CircleAvatar(backgroundColor: Color(0xFFDDEFD9), child: Icon(Icons.payments_outlined, color: Color(0xFF2F6B2A))),
          trailing: Text(rupiah(item['net_pay'] as int), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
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
        _NetPayCard(item: item, earnings: earnings['total'] as num, deductions: deductions['total'] as num),
        const SizedBox(height: 16),
        Row(children: [
          const Icon(Icons.add_circle_outline, size: 18, color: Color(0xFF2F6B2A)),
          const SizedBox(width: 6),
          Text('Pendapatan', style: title),
        ]),
        money('Gaji pokok / upah (${item['days_worked']} hari)', 'base_pay', earnings),
        money('Tunjangan tetap', 'fixed_allowance', earnings),
        money('Tunjangan lain', 'extra_allowance', earnings, noteKey: 'extra_allowance_note'),
        money('Lembur (${earnings['overtime_hours']} jam)', 'overtime_pay', earnings),
        money('Uang makan lembur', 'meal_allowance', earnings),
        money(earnings['holiday_name'] == null ? 'THR' : 'THR ${earnings['holiday_name']}', 'holiday_bonus', earnings),
        money('Gaji susulan periode lalu', 'adjustment', earnings),
        InfoRow('Total pendapatan', rupiah(earnings['total'] as num), bold: true),
        const Divider(height: 32),
        Row(children: [
          const Icon(Icons.remove_circle_outline, size: 18, color: Color(0xFF9B3B22)),
          const SizedBox(width: 6),
          Text('Potongan', style: title),
        ]),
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
        const SizedBox(height: 16),
      ]),
    );
  }
}

/// Kartu gelap di atas slip: gaji diterima besar, rekening, dan perbandingan pendapatan vs potongan.
class _NetPayCard extends StatelessWidget {
  const _NetPayCard({required this.item, required this.earnings, required this.deductions});

  final Map<String, dynamic> item;
  final num earnings;
  final num deductions;

  @override
  Widget build(BuildContext context) {
    final soft = Colors.white.withValues(alpha: 0.65);
    final share = earnings <= 0 ? 0.0 : (deductions / earnings).clamp(0, 1).toDouble();

    return Container(
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 18),
      decoration: BoxDecoration(
        gradient: AppTheme.brandGradient,
        borderRadius: BorderRadius.circular(28),
        boxShadow: [BoxShadow(color: AppTheme.ink.withValues(alpha: 0.22), blurRadius: 30, spreadRadius: -10, offset: const Offset(0, 16))],
      ),
      foregroundDecoration: BoxDecoration(
        borderRadius: BorderRadius.circular(28),
        gradient: const RadialGradient(center: Alignment(1, -1), radius: 0.9, colors: [Color(0x2EF2C230), Color(0x00F2C230)]),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text('Gaji diterima', style: TextStyle(color: soft, fontSize: 14))),
          StatusChip(item['status'] as String?, item['status_label'] as String?, onDark: true),
        ]),
        const SizedBox(height: 4),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.centerLeft,
          child: Text(rupiah(item['net_pay'] as num), style: const TextStyle(color: Colors.white, fontSize: 36, fontWeight: FontWeight.w300, letterSpacing: -1)),
        ),
        const SizedBox(height: 4),
        Text(
          [
            if (item['pay_date'] != null) 'Dibayar ${dateLabel(item['pay_date'] as String)}',
            if (item['bank_account_number'] != null) 'BCA ${item['bank_account_number']}',
          ].join(' · '),
          style: TextStyle(color: soft, fontSize: 12.5),
        ),
        const SizedBox(height: 16),
        ClipRRect(
          borderRadius: BorderRadius.circular(99),
          child: LinearProgressIndicator(value: 1 - share, minHeight: 8, color: const Color(0xFF7BB672), backgroundColor: const Color(0xFFE59A84)),
        ),
        const SizedBox(height: 8),
        Row(children: [
          Expanded(child: Text('Pendapatan ${rupiah(earnings)}', style: TextStyle(color: soft, fontSize: 12))),
          Text('Potongan ${rupiah(deductions)}', style: TextStyle(color: soft, fontSize: 12)),
        ]),
      ]),
    );
  }
}
