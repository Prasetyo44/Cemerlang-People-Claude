import 'package:flutter/material.dart';

import '../main.dart';
import 'approvals_screen.dart';
import 'attendance_screen.dart';
import 'overtime_screen.dart';
import 'payslip_screen.dart';
import 'reimbursement_screen.dart';
import 'requests_screen.dart';
import 'visit_screen.dart';

class HomeScreen extends StatelessWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final employee = session.employee!;
    final shift = employee['shift'] as Map<String, dynamic>?;
    final balance = employee['leave_balance'] as Map<String, dynamic>?;
    final theme = Theme.of(context);

    final menus = <(IconData, String, Widget)>[
      (Icons.fingerprint, session.isFieldEmployee ? 'Absen GPS' : 'Absensi Saya', const AttendanceScreen()),
      (Icons.event_note, 'Cuti / Izin / Sakit', const RequestsScreen()),
      (Icons.task_alt, 'Persetujuan', const ApprovalsScreen()),
      (Icons.more_time, 'Lembur (SPL)', const OvertimeScreen()),
      (Icons.receipt_long, 'Reimbursement', const ReimbursementScreen()),
      (Icons.storefront, 'Kunjungan', const VisitScreen()),
      (Icons.payments_outlined, 'Slip Gaji', const PayslipScreen()),
    ];

    return Scaffold(
      appBar: AppBar(
        title: const Text('Cemerlang People'),
        actions: [
          IconButton(
            tooltip: 'Keluar',
            icon: const Icon(Icons.logout),
            onPressed: () async {
              final confirmed = await showDialog<bool>(
                context: context,
                builder: (context) => AlertDialog(
                  title: const Text('Keluar dari aplikasi?'),
                  actions: [
                    TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
                    FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Keluar')),
                  ],
                ),
              );
              if (confirmed == true) {
                await session.logout();
              }
            },
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: session.refreshProfile,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          Card(
            color: theme.colorScheme.primaryContainer,
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(employee['name'] as String, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
                Text('${employee['nik']} · ${employee['position'] ?? '-'}'),
                Text('${employee['department'] ?? '-'} · ${employee['branch'] ?? '-'}'),
                const Divider(),
                Text(shift == null ? 'Belum ada shift' : 'Shift ${shift['name']}: ${shift['start_time']}–${shift['end_time']}'),
                Text('Absensi: ${employee['attendance_mode_label']}'),
                if (balance != null) Text('Sisa cuti ${balance['year']}: ${balance['remaining_days']} hari'),
              ]),
            ),
          ),
          const SizedBox(height: 8),
          GridView.count(
            crossAxisCount: 3,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 8,
            crossAxisSpacing: 8,
            children: [
              for (final (icon, label, screen) in menus)
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: InkWell(
                    onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => screen)),
                    child: Padding(
                      padding: const EdgeInsets.all(8),
                      child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                        Icon(icon, size: 32, color: theme.colorScheme.primary),
                        const SizedBox(height: 8),
                        Text(label, textAlign: TextAlign.center, style: theme.textTheme.bodySmall),
                      ]),
                    ),
                  ),
                ),
            ],
          ),
        ]),
      ),
    );
  }
}
