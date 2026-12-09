import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'announcements_screen.dart';
import 'approvals_screen.dart';
import 'attendance_screen.dart';
import 'inventory_loan_screen.dart';
import 'loan_screen.dart';
import 'overtime_screen.dart';
import 'overview_screen.dart';
import 'payslip_screen.dart';
import 'purchase_screen.dart';
import 'contract_screen.dart';
import 'records_screen.dart';
import 'resignation_screen.dart';
import 'reimbursement_screen.dart';
import 'repair_screen.dart';
import 'requests_screen.dart';
import 'review360_screen.dart';
import 'review_screen.dart';
import 'stationery_screen.dart';
import 'visit_screen.dart';

/// Layar tujuan untuk setiap jenis pemberitahuan (dikirim server sebagai "screen"). null = hanya ada di website.
Widget? notificationTarget(String? screen) => switch (screen) {
      'approvals' => const ApprovalsScreen(),
      'requests' => const RequestsScreen(),
      'overtime' => const OvertimeScreen(),
      'reimbursements' => const ReimbursementScreen(),
      'payslips' => const PayslipScreen(),
      'announcements' => const AnnouncementsScreen(),
      'visits' => const VisitScreen(),
      'attendance' => const AttendanceScreen(),
      'repairs' => const RepairScreen(),
      'loans' => const LoanScreen(),
      'purchases' => const PurchaseScreen(),
      'reviews' => const ReviewScreen(),
      'review360' => const Review360Screen(),
      'sales' => const SalesMonitorScreen(),
      'records' => const RecordsScreen(initialTab: 1),
      'contracts' => const ContractScreen(),
      'resignation' => const ResignationScreen(),
      'stationery' => const StationeryScreen(),
      'inventory-loans' => const InventoryLoanScreen(),
      _ => null,
    };

/// Pemberitahuan yang sama dengan lonceng di web: minta persetujuan, pengajuan disetujui/ditolak, slip gaji, dan lainnya.
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final _list = GlobalKey<RemoteListState>();

  Future<void> _open(Map<String, dynamic> item) async {
    final api = SessionScope.of(context).api;
    if (item['is_read'] != true) {
      try {
        await api.post('notifications/${item['id']}/read');
      } on Object {
        // Tetap dibuka walau status baca gagal disimpan.
      }
    }
    final screen = notificationTarget(item['screen'] as String?);
    if (!mounted) {
      return;
    }
    if (screen != null) {
      await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => screen));
    } else {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Detailnya bisa dilihat di website HRIS.')));
    }
    await _list.currentState?.reload();
  }

  Future<void> _readAll() async {
    try {
      await SessionScope.of(context).api.post('notifications/read-all');
    } on Object {
      return;
    }
    await _list.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) {
    final api = SessionScope.of(context).api;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifikasi'),
        actions: [IconButton(tooltip: 'Tandai semua dibaca', onPressed: _readAll, icon: const Icon(Icons.done_all))],
      ),
      body: RemoteList(
        key: _list,
        load: () async => dataOf(await api.get('notifications')),
        emptyMessage: 'Belum ada notifikasi.',
        itemBuilder: (context, item) => _NotificationTile(item: item, onTap: () => _open(item)),
      ),
    );
  }
}

class _NotificationTile extends StatelessWidget {
  const _NotificationTile({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final unread = item['is_read'] != true;
    final (icon, color) = switch (item['status']) {
      'success' => (Icons.check_circle_outline, const Color(0xFF2F6B2A)),
      'danger' => (Icons.cancel_outlined, const Color(0xFF9B2C1E)),
      'warning' => (Icons.warning_amber_rounded, AppTheme.goldDeep),
      _ => (item['screen'] == 'approvals' ? Icons.task_alt : Icons.notifications_none, AppTheme.brand),
    };
    final body = item['body'] as String?;

    return ListTile(
      onTap: onTap,
      leading: CircleAvatar(backgroundColor: color.withValues(alpha: 0.12), child: Icon(icon, color: color, size: 22)),
      title: Text(item['title'] as String, style: TextStyle(fontWeight: unread ? FontWeight.w700 : FontWeight.w500)),
      subtitle: Text(
        [if (body != null && body.isNotEmpty) body.replaceAll('\n', ' '), dateTimeLabel(item['created_at'] as String?)].join('\n'),
        maxLines: 3,
        overflow: TextOverflow.ellipsis,
      ),
      trailing: unread ? Container(width: 10, height: 10, decoration: const BoxDecoration(color: AppTheme.gold, shape: BoxShape.circle)) : null,
    );
  }
}
