import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/config.dart';
import '../core/format.dart';
import '../core/push.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'announcements_screen.dart';
import 'approvals_screen.dart';
import 'attendance_screen.dart';
import 'notifications_screen.dart';
import 'overtime_screen.dart';
import 'payslip_screen.dart';
import 'reimbursement_screen.dart';
import 'requests_screen.dart';
import 'visit_screen.dart';

/// Kerangka setelah login: menu bawah Beranda, Absensi, Pengajuan, Akun. Tab dibuat saat pertama dibuka.
class MainShell extends StatefulWidget {
  const MainShell({super.key});

  @override
  State<MainShell> createState() => _MainShellState();
}

class _MainShellState extends State<MainShell> {
  static const _homeTab = 0;
  static const _attendanceTab = 1;

  int _index = _homeTab;
  final Set<int> _opened = {_homeTab};

  void _open(int index) => setState(() {
        _index = index;
        _opened.add(index);
      });

  bool _pushStarted = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_pushStarted) {
      _pushStarted = true;
      PushNotifications.start(SessionScope.of(context).api, onOpen: _openFromPush, onForeground: _showPush);
    }
  }

  /// Notifikasi di bilah HP diketuk: buka layar terkait, atau daftar notifikasi bila layarnya hanya ada di website.
  void _openFromPush(String? screen) {
    if (mounted) {
      Navigator.push(context, MaterialPageRoute<void>(builder: (_) => notificationTarget(screen) ?? const NotificationsScreen()));
    }
  }

  void _showPush(String title, String? screen) {
    if (!mounted) {
      return;
    }
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(title),
      action: SnackBarAction(label: 'Buka', onPressed: () => _openFromPush(screen)),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final pages = <Widget>[
      HomeScreen(onOpenAttendance: () => _open(_attendanceTab)),
      const AttendanceScreen(),
      const RequestsScreen(),
      const AccountScreen(),
    ];

    return PopScope(
      canPop: _index == _homeTab,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _open(_homeTab);
        }
      },
      child: Scaffold(
        body: IndexedStack(
          index: _index,
          children: [for (var i = 0; i < pages.length; i++) _opened.contains(i) ? pages[i] : const SizedBox.shrink()],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _index,
          onDestinationSelected: _open,
          destinations: const [
            NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Beranda'),
            NavigationDestination(icon: Icon(Icons.fingerprint), label: 'Absensi'),
            NavigationDestination(icon: Icon(Icons.event_note_outlined), selectedIcon: Icon(Icons.event_note), label: 'Pengajuan'),
            NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Akun'),
          ],
        ),
      ),
    );
  }
}

String greeting(DateTime now) => switch (now.hour) {
      < 11 => 'Selamat pagi',
      < 15 => 'Selamat siang',
      < 18 => 'Selamat sore',
      _ => 'Selamat malam',
    };

String initials(String name) => name.trim().split(RegExp(r'\s+')).where((part) => part.isNotEmpty).take(2).map((part) => part[0].toUpperCase()).join();

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, this.onOpenAttendance});

  final VoidCallback? onOpenAttendance;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  Map<String, dynamic>? _today;
  int _pendingApprovals = 0;
  int _unreadNotifications = 0;
  List<Map<String, dynamic>> _announcements = const [];
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    // Tanpa layanan push, jumlah notifikasi baru dicek tiap menit selama aplikasi terbuka.
    _poll = Timer.periodic(const Duration(minutes: 1), (_) => _loadUnread());
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _loadUnread() async {
    try {
      final body = await SessionScope.of(context).api.get('notifications') as Map<String, dynamic>;
      final count = (body['meta'] as Map<String, dynamic>?)?['unread_count'] as int? ?? 0;
      if (mounted) {
        setState(() => _unreadNotifications = count);
      }
    } on Object {
      // Lonceng cukup tidak menampilkan angka.
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_today == null) {
      _load();
    }
  }

  /// Absensi hari ini dan jumlah yang menunggu persetujuan. Gagal dimuat tidak menghalangi beranda.
  Future<void> _load() async {
    final api = SessionScope.of(context).api;
    final todayKey = apiDate(DateTime.now());
    try {
      final rows = dataOf(await api.get('attendances', query: {'month': DateFormat('yyyy-MM').format(DateTime.now())}));
      final today = rows.cast<Map<String, dynamic>>().where((row) => row['work_date'] == todayKey).firstOrNull;
      if (mounted) {
        setState(() => _today = today ?? const {});
      }
    } on Object {
      if (mounted) {
        setState(() => _today = const {});
      }
    }
    try {
      final approvals = dataOf(await api.get('approvals'));
      if (mounted) {
        setState(() => _pendingApprovals = approvals.length);
      }
    } on Object {
      // Badge persetujuan cukup tidak ditampilkan.
    }
    await _loadUnread();
    try {
      final announcements = dataOf(await api.get('announcements'));
      if (mounted) {
        setState(() => _announcements = announcements.cast<Map<String, dynamic>>().take(2).toList());
      }
    } on Object {
      // Kartu pengumuman cukup tidak ditampilkan.
    }
  }

  Future<void> _refresh() async {
    await SessionScope.of(context).refreshProfile();
    await _load();
  }

  void _push(Widget screen) async {
    await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => screen));
    if (mounted) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final employee = session.employee!;
    final shift = employee['shift'] as Map<String, dynamic>?;
    final balance = employee['leave_balance'] as Map<String, dynamic>?;

    final menus = <_Menu>[
      _Menu(Icons.fingerprint, session.isFieldEmployee ? 'Absen GPS' : 'Absensi Saya', const Color(0xFF8A1538), widget.onOpenAttendance ?? () => _push(const AttendanceScreen())),
      _Menu(Icons.event_note, 'Cuti / Izin / Sakit', const Color(0xFF2563EB), () => _push(const RequestsScreen())),
      _Menu(Icons.task_alt, 'Persetujuan', const Color(0xFF059669), () => _push(const ApprovalsScreen()), badge: _pendingApprovals),
      _Menu(Icons.more_time, 'Lembur (SPL)', const Color(0xFF7C3AED), () => _push(const OvertimeScreen())),
      _Menu(Icons.receipt_long, 'Reimburse', const Color(0xFFD97706), () => _push(const ReimbursementScreen())),
      _Menu(Icons.storefront, 'Kunjungan', const Color(0xFF0891B2), () => _push(const VisitScreen())),
      _Menu(Icons.payments_outlined, 'Slip Gaji', const Color(0xFF16A34A), () => _push(const PayslipScreen())),
      _Menu(Icons.campaign_outlined, 'Pengumuman', const Color(0xFFDB2777), () => _push(const AnnouncementsScreen())),
    ];

    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView(padding: EdgeInsets.zero, children: [
        _Header(employee: employee, unread: _unreadNotifications, onOpenNotifications: () => _push(const NotificationsScreen())),
        Transform.translate(
          offset: const Offset(0, -44),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            _TodayCard(today: _today, isFieldEmployee: session.isFieldEmployee, onClock: widget.onOpenAttendance ?? () => _push(const AttendanceScreen())),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 0),
              child: Row(children: [
                Expanded(
                  child: _InfoTile(
                    icon: Icons.beach_access_outlined,
                    label: balance == null ? 'Sisa cuti' : 'Sisa cuti ${balance['year']}',
                    value: balance == null ? '-' : '${balance['remaining_days']} hari',
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _InfoTile(
                    icon: Icons.schedule,
                    label: shift == null ? 'Shift' : shift['name'] as String,
                    value: shift == null ? 'Belum ada' : '${shift['start_time']}–${shift['end_time']}',
                  ),
                ),
              ]),
            ),
            if (_announcements.isNotEmpty) ...[
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 20, 8, 4),
                child: Row(children: [
                  Expanded(child: Text('Pengumuman terbaru', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
                  TextButton(onPressed: () => _push(const AnnouncementsScreen()), child: const Text('Lihat semua')),
                ]),
              ),
              Card(
                margin: const EdgeInsets.symmetric(horizontal: 16),
                clipBehavior: Clip.antiAlias,
                child: Column(children: [
                  for (final (index, item) in _announcements.indexed) ...[
                    if (index > 0) const Divider(height: 1, indent: 16, endIndent: 16),
                    AnnouncementTile(item: item),
                  ],
                ]),
              ),
            ],
            const SectionTitle('Layanan'),
            GridView.count(
              crossAxisCount: 4,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              padding: const EdgeInsets.symmetric(horizontal: 12),
              childAspectRatio: 0.78,
              children: [for (final menu in menus) _MenuButton(menu)],
            ),
          ]),
        ),
      ]),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.employee, required this.unread, required this.onOpenNotifications});

  final Map<String, dynamic> employee;
  final int unread;
  final VoidCallback onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    final name = employee['name'] as String;

    return Container(
      padding: EdgeInsets.fromLTRB(20, MediaQuery.paddingOf(context).top + 18, 20, 64),
      decoration: const BoxDecoration(
        gradient: AppTheme.brandGradient,
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(28)),
      ),
      child: Row(children: [
        CircleAvatar(
          radius: 26,
          backgroundColor: Colors.white.withValues(alpha: 0.18),
          child: Text(initials(name), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 17)),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${greeting(DateTime.now())},', style: TextStyle(color: Colors.white.withValues(alpha: 0.8), fontSize: 13)),
            const SizedBox(height: 2),
            Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w700)),
            const SizedBox(height: 2),
            Text(
              [employee['position'], employee['department']].whereType<String>().toSet().join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: Colors.white.withValues(alpha: 0.8), fontSize: 13),
            ),
          ]),
        ),
        IconButton(
          tooltip: 'Notifikasi',
          onPressed: onOpenNotifications,
          icon: Badge(
            isLabelVisible: unread > 0,
            label: Text(unread > 99 ? '99+' : '$unread'),
            child: const Icon(Icons.notifications_outlined, color: Colors.white, size: 28),
          ),
        ),
      ]),
    );
  }
}

class _TodayCard extends StatelessWidget {
  const _TodayCard({required this.today, required this.isFieldEmployee, required this.onClock});

  /// null = masih dimuat, kosong = belum ada absensi hari ini.
  final Map<String, dynamic>? today;
  final bool isFieldEmployee;
  final VoidCallback onClock;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final row = today ?? const {};

    return Card(
      elevation: 6,
      shadowColor: Colors.black.withValues(alpha: 0.12),
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('Absensi hari ini', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                Text(DateFormat('EEEE, d MMMM yyyy', 'id_ID').format(DateTime.now()), style: theme.textTheme.bodySmall?.copyWith(color: Colors.grey.shade600)),
              ]),
            ),
            if (row['status'] != null) StatusChip(row['status'] as String?, row['status_label'] as String?),
          ]),
          const SizedBox(height: 14),
          Row(children: [
            Expanded(child: _ClockValue(label: 'Masuk', time: today == null ? '…' : timeLabel(row['check_in_at'] as String?), icon: Icons.login_rounded)),
            Container(width: 1, height: 40, color: Colors.grey.shade200),
            Expanded(child: _ClockValue(label: 'Pulang', time: today == null ? '…' : timeLabel(row['check_out_at'] as String?), icon: Icons.logout_rounded)),
          ]),
          const SizedBox(height: 14),
          if (isFieldEmployee)
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(onPressed: onClock, icon: const Icon(Icons.my_location), label: const Text('Absen dengan GPS')),
            )
          else
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(color: AppTheme.background, borderRadius: BorderRadius.circular(12)),
              child: Row(children: [
                Icon(Icons.face_retouching_natural, size: 20, color: theme.colorScheme.primary),
                const SizedBox(width: 10),
                const Expanded(child: Text('Absen lewat mesin wajah di kantor. Data masuk otomatis.', style: TextStyle(fontSize: 13))),
              ]),
            ),
        ]),
      ),
    );
  }
}

class _ClockValue extends StatelessWidget {
  const _ClockValue({required this.label, required this.time, required this.icon});

  final String label;
  final String time;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        Icon(icon, size: 16, color: Colors.grey.shade500),
        const SizedBox(width: 4),
        Text(label, style: TextStyle(color: Colors.grey.shade600, fontSize: 13)),
      ]),
      const SizedBox(height: 4),
      Text(time, style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
    ]);
  }
}

class _InfoTile extends StatelessWidget {
  const _InfoTile({required this.icon, required this.label, required this.value});

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: Colors.grey.shade200)),
      child: Row(children: [
        Container(
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(color: primary.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(10)),
          child: Icon(icon, size: 20, color: primary),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
            Text(value, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
          ]),
        ),
      ]),
    );
  }
}

class _Menu {
  const _Menu(this.icon, this.label, this.color, this.onTap, {this.badge = 0});

  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;
  final int badge;
}

class _MenuButton extends StatelessWidget {
  const _MenuButton(this.menu);

  final _Menu menu;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: menu.onTap,
      borderRadius: BorderRadius.circular(16),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 2),
        child: Column(children: [
          Badge(
            isLabelVisible: menu.badge > 0,
            label: Text('${menu.badge}'),
            child: Container(
              width: 56,
              height: 56,
              decoration: BoxDecoration(color: menu.color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(18)),
              child: Icon(menu.icon, color: menu.color, size: 27),
            ),
          ),
          const SizedBox(height: 8),
          Text(menu.label, textAlign: TextAlign.center, maxLines: 2, style: const TextStyle(fontSize: 12, height: 1.2, fontWeight: FontWeight.w500)),
        ]),
      ),
    );
  }
}

/// Profil singkat, info aplikasi, dan tombol keluar.
class AccountScreen extends StatelessWidget {
  const AccountScreen({super.key});

  Future<void> _logout(BuildContext context) async {
    final session = SessionScope.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari aplikasi?'),
        content: const Text('Anda perlu login lagi dengan NIK dan kata sandi.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Keluar')),
        ],
      ),
    );
    if (confirmed == true) {
      await session.logout();
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final employee = session.employee!;
    final shift = employee['shift'] as Map<String, dynamic>?;
    final name = employee['name'] as String;
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Akun'), automaticallyImplyLeading: false),
      body: ListView(padding: const EdgeInsets.only(bottom: 24), children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Row(children: [
              CircleAvatar(
                radius: 30,
                backgroundColor: theme.colorScheme.primary,
                child: Text(initials(name), style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w700)),
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(name, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                  Text('NIK ${employee['nik']}', style: TextStyle(color: Colors.grey.shade600)),
                ]),
              ),
            ]),
          ),
        ),
        const SectionTitle('Data karyawan'),
        Card(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Column(children: [
              InfoRow('Jabatan', employee['position'] as String? ?? '-'),
              InfoRow('Departemen', employee['department'] as String? ?? '-'),
              InfoRow('Cabang', employee['branch'] as String? ?? '-'),
              InfoRow('Atasan', employee['supervisor'] as String? ?? '-'),
              InfoRow('Shift', shift == null ? '-' : '${shift['name']} ${shift['start_time']}–${shift['end_time']}'),
              InfoRow('Cara absen', employee['attendance_mode_label'] as String? ?? '-'),
            ]),
          ),
        ),
        const SectionTitle('Aplikasi'),
        Card(
          child: Column(children: [
            ListTile(leading: const Icon(Icons.info_outline), title: const Text('Versi aplikasi'), trailing: Text(appVersion)),
            if (session.canChangeServer)
              ListTile(leading: const Icon(Icons.dns_outlined), title: const Text('Server'), subtitle: Text(Uri.parse(session.api.baseUrl).host)),
            const ListTile(
              leading: Icon(Icons.phonelink_lock_outlined),
              title: Text('Akun terkunci di HP ini'),
              subtitle: Text('Bila ganti HP, minta HRD/IT mereset perangkat.'),
            ),
          ]),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: OutlinedButton.icon(
            onPressed: () => _logout(context),
            style: OutlinedButton.styleFrom(foregroundColor: theme.colorScheme.error),
            icon: const Icon(Icons.logout),
            label: const Text('Keluar'),
          ),
        ),
      ]),
    );
  }
}
