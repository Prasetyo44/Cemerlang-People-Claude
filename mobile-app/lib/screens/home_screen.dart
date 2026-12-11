import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/config.dart';
import '../core/format.dart';
import '../core/motion.dart';
import '../core/photo_picker.dart';
import '../core/push.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';
import 'announcements_screen.dart';
import 'approvals_screen.dart';
import 'attendance_screen.dart';
import 'biodata_screen.dart';
import 'inventory_loan_screen.dart';
import 'loan_screen.dart';
import 'notifications_screen.dart';
import 'overtime_screen.dart';
import 'org_chart_screen.dart';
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
import 'safety_screen.dart';
import 'evaluation_screen.dart';
import 'shift_schedule_screen.dart';
import 'training_screen.dart';
import 'stationery_screen.dart';
import 'suggestion_screen.dart';
import 'technician_report_screen.dart';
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
    // Tab Pengajuan hilang bila fitur cuti/izin dimatikan Tim IT; Beranda dan Absensi selalu ada di posisi yang sama.
    final showRequests = SessionScope.of(context).hasFeature('requests');
    final tabs = <(Widget, NavigationDestination)>[
      (
        HomeScreen(onOpenAttendance: () => _open(_attendanceTab)),
        const NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Beranda'),
      ),
      (const AttendanceScreen(), const NavigationDestination(icon: Icon(Icons.fingerprint), label: 'Absensi')),
      if (showRequests)
        (
          const RequestsScreen(),
          const NavigationDestination(icon: Icon(Icons.event_note_outlined), selectedIcon: Icon(Icons.event_note), label: 'Pengajuan'),
        ),
      (
        const AccountScreen(),
        const NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Akun'),
      ),
    ];
    final pages = [for (final tab in tabs) tab.$1];
    final index = _index < pages.length ? _index : _homeTab;

    return PopScope(
      canPop: index == _homeTab,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _open(_homeTab);
        }
      },
      child: Scaffold(
        body: IndexedStack(
          index: index,
          children: [for (var i = 0; i < pages.length; i++) _opened.contains(i) || i == index ? pages[i] : const SizedBox.shrink()],
        ),
        // Menu bawah bersudut membulat dengan bayangan halus, terlihat "mengapung" di atas isi.
        bottomNavigationBar: DecoratedBox(
          decoration: BoxDecoration(
            borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
            boxShadow: [BoxShadow(color: AppTheme.ink.withValues(alpha: 0.08), blurRadius: 24, offset: const Offset(0, -6))],
          ),
          child: ClipRRect(
            borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
            child: NavigationBar(
              selectedIndex: index,
              onDestinationSelected: _open,
              destinations: [for (final tab in tabs) tab.$2],
            ),
          ),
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
  List<Map<String, dynamic>> _monthRows = const [];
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
      final monthRows = rows.cast<Map<String, dynamic>>().toList();
      final today = monthRows.where((row) => row['work_date'] == todayKey).firstOrNull;
      if (mounted) {
        setState(() {
          _today = today ?? const {};
          _monthRows = monthRows;
        });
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

    final biodataBadge = const {'belum_diisi', 'perlu_perbaikan'}.contains(employee['biodata_status']) ? 1 : 0;
    // Layanan dikelompokkan supaya mudah dicari; yang paling sering dipakai ada di kelompok pertama.
    final groups = <(String, _Accent, List<_Menu>)>[
      ('Kerja harian', _Accent.gold, [
        _Menu(Icons.fingerprint, session.isFieldEmployee ? 'Absen GPS' : 'Absensi Saya', widget.onOpenAttendance ?? () => _push(const AttendanceScreen())),
        if (session.hasFeature('requests')) _Menu(Icons.event_note_outlined, 'Cuti / Izin / Sakit', () => _push(const RequestsScreen())),
        if (session.hasFeature('shift_schedules')) _Menu(Icons.calendar_month_outlined, 'Jadwal Shift', () => _push(const ShiftScheduleScreen())),
        _Menu(Icons.task_alt, 'Persetujuan', () => _push(const ApprovalsScreen()), badge: _pendingApprovals),
        if (session.hasFeature('overtime')) _Menu(Icons.more_time, 'Lembur (SPL)', () => _push(const OvertimeScreen())),
        if (session.hasFeature('visits')) _Menu(Icons.storefront_outlined, 'Kunjungan', () => _push(const VisitScreen())),
        if (session.canUseTechnicianReports && session.hasFeature('technician_reports')) _Menu(Icons.engineering_outlined, 'Laporan Teknisi', () => _push(const TechnicianReportScreen())),
        if (session.hasFeature('evaluations') && employee['is_evaluator'] == true)
          _Menu(Icons.fact_check_outlined, 'Evaluasi Bawahan', () => _push(const EvaluationScreen()), badge: (employee['evaluations_to_fill'] as num?)?.toInt() ?? 0),
        if (session.canViewTeam) _Menu(Icons.groups_outlined, 'Ringkasan Tim', () => _push(const TeamOverviewScreen())),
        if (session.canViewSales && session.hasFeature('visits')) _Menu(Icons.map_outlined, 'Pantauan Sales', () => _push(const SalesMonitorScreen())),
      ]),
      ('Gaji & keuangan', _Accent.green, [
        if (session.hasFeature('payslips')) _Menu(Icons.payments_outlined, 'Slip Gaji', () => _push(const PayslipScreen())),
        if (session.hasFeature('reimbursement')) _Menu(Icons.receipt_long_outlined, 'Reimburse', () => _push(const ReimbursementScreen())),
        if (session.hasFeature('loans')) _Menu(Icons.account_balance_wallet_outlined, 'Kasbon', () => _push(const LoanScreen())),
      ]),
      ('Kantor & barang', _Accent.blue, [
        if (session.hasFeature('stationery')) _Menu(Icons.edit_note_outlined, 'Bon ATK', () => _push(const StationeryScreen())),
        if (session.hasFeature('inventory')) _Menu(Icons.inventory_2_outlined, 'Pinjam Inventaris', () => _push(const InventoryLoanScreen())),
        if (session.canUsePurchases && session.hasFeature('purchase')) _Menu(Icons.shopping_cart_outlined, 'Purchase', () => _push(const PurchaseScreen())),
        if (session.canUseRepairs && session.hasFeature('repairs')) _Menu(Icons.build_outlined, 'Tiket Perbaikan', () => _push(const RepairScreen())),
        if (session.hasFeature('safety')) _Menu(Icons.health_and_safety_outlined, 'K3 & APD', () => _push(const SafetyScreen())),
      ]),
      ('Data & dokumen saya', _Accent.rose, [
        _Menu(Icons.badge_outlined, 'Biodata Saya', () => _push(const BiodataScreen()), badge: biodataBadge),
        if (session.hasFeature('contracts')) _Menu(Icons.draw_outlined, 'Kontrak Kerja', () => _push(const ContractScreen()), badge: (employee['contracts_to_sign'] as num?)?.toInt() ?? 0),
        _Menu(Icons.folder_shared_outlined, 'Dokumen & Surat', () => _push(const RecordsScreen())),
        if (session.hasFeature('org_chart')) _Menu(Icons.account_tree_outlined, 'Struktur Organisasi', () => _push(const OrgChartScreen())),
        if (session.hasFeature('performance')) _Menu(Icons.insights_outlined, 'Penilaian Kinerja', () => _push(const ReviewScreen())),
        if (session.hasFeature('review_360')) _Menu(Icons.groups_outlined, 'Penilaian 360', () => _push(const Review360Screen()), badge: (employee['review360_to_fill'] as num?)?.toInt() ?? 0),
        if (session.hasFeature('training')) _Menu(Icons.school_outlined, 'Pelatihan Saya', () => _push(const TrainingScreen())),
        if (session.hasFeature('suggestions') || session.hasFeature('surveys'))
          _Menu(Icons.lightbulb_outline, 'Saran & Survei', () => _push(const SuggestionScreen()), badge: (employee['surveys_to_fill'] as num?)?.toInt() ?? 0),
        if (session.hasFeature('announcements')) _Menu(Icons.campaign_outlined, 'Pengumuman', () => _push(const AnnouncementsScreen())),
        if (session.hasFeature('exits')) _Menu(Icons.logout, 'Pengunduran Diri', () => _push(const ResignationScreen())),
      ]),
    ];
    final onClock = widget.onOpenAttendance ?? () => _push(const AttendanceScreen());

    return RefreshIndicator(
      onRefresh: _refresh,
      color: AppTheme.ink,
      child: ListView(padding: const EdgeInsets.only(bottom: 28), children: [
        // Cahaya emas lembut di pojok atas, seperti latar website, supaya Beranda terasa hangat dan tidak datar.
        DecoratedBox(
          decoration: const BoxDecoration(
            gradient: RadialGradient(center: Alignment(1.1, -1.2), radius: 1.3, colors: [Color(0x40F2C230), Color(0x00F2C230)]),
          ),
          child: FadeSlideIn(child: _Header(employee: employee, unread: _unreadNotifications, onOpenNotifications: () => _push(const NotificationsScreen()))),
        ),
        FadeSlideIn(index: 1, child: _TodayCard(today: _today, isFieldEmployee: session.isFieldEmployee, onClock: onClock)),
        FadeSlideIn(
          index: 2,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
            child: Row(children: [
              Expanded(
                child: _InfoTile(
                  icon: Icons.beach_access_outlined,
                  label: balance == null ? 'Sisa cuti' : 'Sisa cuti ${balance['year']}',
                  value: balance == null ? '-' : '${balance['remaining_days']}',
                  unit: balance == null ? null : 'hari',
                  highlight: true,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _InfoTile(
                  icon: Icons.schedule,
                  label: shift == null ? 'Shift' : shift['name'] as String,
                  value: shift == null ? 'Belum ada' : '${shift['start_time']}',
                  unit: shift == null ? null : '– ${shift['end_time']}',
                ),
              ),
            ]),
          ),
        ),
        if (_monthRows.isNotEmpty) FadeSlideIn(index: 3, child: _MonthSummary(rows: _monthRows)),
        if (_announcements.isNotEmpty && session.hasFeature('announcements'))
          FadeSlideIn(
            index: 3,
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 16, 8, 4),
                child: Row(children: [
                  Expanded(child: Text('Pengumuman terbaru', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600))),
                  TextButton(onPressed: () => _push(const AnnouncementsScreen()), child: const Text('Lihat semua')),
                ]),
              ),
              Card(
                margin: const EdgeInsets.symmetric(horizontal: 16),
                child: Column(children: [
                  for (final (index, item) in _announcements.indexed) ...[
                    if (index > 0) const Divider(height: 1, indent: 16, endIndent: 16),
                    AnnouncementTile(item: item),
                  ],
                ]),
              ),
            ]),
          ),
        for (final (groupIndex, (title, accent, menus)) in groups.indexed)
          if (menus.isNotEmpty)
            FadeSlideIn(
              index: 4 + groupIndex,
              child: _MenuGroup(title: title, accent: accent, menus: menus),
            ),
      ]),
    );
  }
}

/// Sapaan besar bergaya tipis di atas latar krem, foto inisial kuning, dan lonceng notifikasi.
class _Header extends StatelessWidget {
  const _Header({required this.employee, required this.unread, required this.onOpenNotifications});

  final Map<String, dynamic> employee;
  final int unread;
  final VoidCallback onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    final name = employee['name'] as String;

    return Padding(
      padding: EdgeInsets.fromLTRB(20, MediaQuery.paddingOf(context).top + 14, 12, 16),
      child: Row(children: [
        ProfileAvatar(name: name),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${greeting(DateTime.now())},', style: const TextStyle(color: AppTheme.muted, fontSize: 14)),
            Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppTheme.ink, fontSize: 26, fontWeight: FontWeight.w300, letterSpacing: -0.8, height: 1.15),
            ),
            Text(
              [employee['position'], employee['department']].whereType<String>().toSet().join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppTheme.muted, fontSize: 12.5),
            ),
          ]),
        ),
        Container(
          decoration: BoxDecoration(color: Colors.white, shape: BoxShape.circle, boxShadow: AppTheme.softShadow),
          child: IconButton(
            tooltip: 'Notifikasi',
            onPressed: onOpenNotifications,
            icon: Badge(
              isLabelVisible: unread > 0,
              label: Text(unread > 99 ? '99+' : '$unread'),
              child: const Icon(Icons.notifications_none_rounded, color: AppTheme.ink, size: 24),
            ),
          ),
        ),
        const SizedBox(width: 8),
      ]),
    );
  }
}

/// Kartu gelap absensi hari ini, seperti kartu sorotan di desain referensi: jam besar bergaris tipis dan aksen emas.
class _TodayCard extends StatelessWidget {
  const _TodayCard({required this.today, required this.isFieldEmployee, required this.onClock});

  /// null = masih dimuat, kosong = belum ada absensi hari ini.
  final Map<String, dynamic>? today;
  final bool isFieldEmployee;
  final VoidCallback onClock;

  @override
  Widget build(BuildContext context) {
    final row = today ?? const {};
    final soft = Colors.white.withValues(alpha: 0.6);

    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 16),
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 18),
      decoration: BoxDecoration(
        gradient: AppTheme.brandGradient,
        borderRadius: BorderRadius.circular(28),
        boxShadow: [BoxShadow(color: AppTheme.ink.withValues(alpha: 0.22), blurRadius: 30, spreadRadius: -10, offset: const Offset(0, 16))],
      ),
      // Cahaya emas tipis di pojok kanan atas, sama seperti panel gelap di halaman login website.
      foregroundDecoration: BoxDecoration(
        borderRadius: BorderRadius.circular(28),
        gradient: const RadialGradient(center: Alignment(1, -1), radius: 0.9, colors: [Color(0x2EF2C230), Color(0x00F2C230)]),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Absensi hari ini', style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w500)),
              const SizedBox(height: 2),
              Text(DateFormat('EEEE, d MMMM yyyy', 'id_ID').format(DateTime.now()), style: TextStyle(color: soft, fontSize: 12.5)),
            ]),
          ),
          if (row['status'] != null) StatusChip(row['status'] as String?, row['status_label'] as String?, onDark: true),
        ]),
        const SizedBox(height: 18),
        Row(children: [
          Expanded(child: _ClockValue(label: 'Masuk', time: today == null ? '…' : timeLabel(row['check_in_at'] as String?))),
          Container(width: 1, height: 44, color: Colors.white.withValues(alpha: 0.12)),
          const SizedBox(width: 18),
          Expanded(child: _ClockValue(label: 'Pulang', time: today == null ? '…' : timeLabel(row['check_out_at'] as String?))),
        ]),
        const SizedBox(height: 18),
        if (isFieldEmployee || (row['check_in_at'] != null && row['check_out_at'] == null))
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: onClock,
              style: FilledButton.styleFrom(backgroundColor: AppTheme.gold, foregroundColor: AppTheme.ink),
              icon: const Icon(Icons.my_location),
              label: Text(isFieldEmployee ? 'Absen dengan GPS' : 'Absen pulang dari luar kantor'),
            ),
          )
        else
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.07), borderRadius: BorderRadius.circular(18)),
            child: Row(children: [
              const Icon(Icons.face_retouching_natural, size: 20, color: AppTheme.gold),
              const SizedBox(width: 10),
              Expanded(child: Text('Absen lewat mesin wajah di kantor. Data masuk otomatis.', style: TextStyle(fontSize: 13, color: soft))),
            ]),
          ),
      ]),
    );
  }
}

class _ClockValue extends StatelessWidget {
  const _ClockValue({required this.label, required this.time});

  final String label;
  final String time;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(label, style: TextStyle(color: Colors.white.withValues(alpha: 0.6), fontSize: 13)),
      const SizedBox(height: 2),
      AnimatedSwitcher(
        duration: const Duration(milliseconds: 250),
        child: Text(
          time,
          key: ValueKey(time),
          style: const TextStyle(color: Colors.white, fontSize: 34, fontWeight: FontWeight.w300, letterSpacing: -1, height: 1.15),
        ),
      ),
    ]);
  }
}

class _InfoTile extends StatelessWidget {
  const _InfoTile({required this.icon, required this.label, required this.value, this.unit, this.highlight = false});

  final IconData icon;
  final String label;
  final String value;
  final String? unit;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 14, 14, 14),
      decoration: BoxDecoration(
        color: highlight ? AppTheme.gold : AppTheme.card,
        borderRadius: BorderRadius.circular(24),
        boxShadow: AppTheme.softShadow,
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12.5, color: highlight ? AppTheme.ink.withValues(alpha: 0.7) : AppTheme.muted)),
          ),
          Icon(icon, size: 18, color: AppTheme.ink.withValues(alpha: highlight ? 0.8 : 0.5)),
        ]),
        const SizedBox(height: 6),
        Text.rich(
          TextSpan(children: [
            TextSpan(text: value, style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w300, letterSpacing: -0.8)),
            if (unit != null) TextSpan(text: ' $unit', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w400)),
          ]),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: const TextStyle(color: AppTheme.ink),
        ),
      ]),
    );
  }
}

/// Warna lembut per kelompok layanan, selaras dengan krem & emas: memudahkan mata menemukan menu.
class _Accent {
  const _Accent(this.soft, this.softer, this.icon);

  final Color soft;
  final Color softer;
  final Color icon;

  static const gold = _Accent(Color(0xFFFBEBB5), Color(0xFFFDF5DA), Color(0xFF8A6A00));
  static const green = _Accent(Color(0xFFDDEFD9), Color(0xFFEEF7EC), Color(0xFF2F6B2A));
  static const blue = _Accent(Color(0xFFDCE6F5), Color(0xFFEEF3FA), Color(0xFF2D4E86));
  static const rose = _Accent(Color(0xFFF6DED6), Color(0xFFFBEFEB), Color(0xFF9B3B22));
}

/// Ringkasan absensi bulan berjalan: hadir, terlambat, dan tidak masuk, dengan bilah tipis berwarna.
class _MonthSummary extends StatelessWidget {
  const _MonthSummary({required this.rows});

  final List<Map<String, dynamic>> rows;

  @override
  Widget build(BuildContext context) {
    int count(Set<String> statuses) => rows.where((row) => statuses.contains(row['status'])).length;
    final present = count({'hadir', 'terlambat', 'dinas_luar'});
    final late = count({'terlambat'});
    final away = count({'alpa', 'cuti', 'izin', 'sakit'});
    final total = present + away;

    return Container(
      margin: const EdgeInsets.fromLTRB(16, 10, 16, 0),
      padding: const EdgeInsets.fromLTRB(18, 16, 18, 16),
      decoration: BoxDecoration(color: AppTheme.card, borderRadius: BorderRadius.circular(24), boxShadow: AppTheme.softShadow),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Icon(Icons.insights_rounded, size: 18, color: AppTheme.muted),
          const SizedBox(width: 8),
          Text('Absensi ${DateFormat('MMMM', 'id_ID').format(DateTime.now())}', style: const TextStyle(fontSize: 13, color: AppTheme.muted)),
        ]),
        const SizedBox(height: 10),
        Row(children: [
          Expanded(child: _SummaryNumber(value: present, label: 'hari hadir', color: const Color(0xFF2F6B2A))),
          Expanded(child: _SummaryNumber(value: late, label: 'terlambat', color: AppTheme.goldDeep)),
          Expanded(child: _SummaryNumber(value: away, label: 'tidak masuk', color: const Color(0xFF9B3B22))),
        ]),
        if (total > 0) ...[
          const SizedBox(height: 12),
          ClipRRect(
            borderRadius: BorderRadius.circular(99),
            child: SizedBox(
              height: 8,
              child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (present - late > 0) Expanded(flex: present - late, child: const ColoredBox(color: Color(0xFF7BB672))),
                if (late > 0) Expanded(flex: late, child: const ColoredBox(color: AppTheme.gold)),
                if (away > 0) Expanded(flex: away, child: const ColoredBox(color: Color(0xFFE59A84))),
              ]),
            ),
          ),
        ],
      ]),
    );
  }
}

class _SummaryNumber extends StatelessWidget {
  const _SummaryNumber({required this.value, required this.label, required this.color});

  final int value;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text('$value', style: TextStyle(fontSize: 28, fontWeight: FontWeight.w300, letterSpacing: -0.8, color: color, height: 1.1)),
      Text(label, style: const TextStyle(fontSize: 12, color: AppTheme.muted)),
    ]);
  }
}

class _Menu {
  const _Menu(this.icon, this.label, this.onTap, {this.badge = 0});

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final int badge;
}

/// Satu kelompok layanan: judul kecil lalu kotak ikon empat kolom di dalam kartu.
class _MenuGroup extends StatelessWidget {
  const _MenuGroup({required this.title, required this.accent, required this.menus});

  final String title;
  final _Accent accent;
  final List<_Menu> menus;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 8),
        child: Row(children: [
          Container(width: 8, height: 8, decoration: BoxDecoration(color: accent.icon, shape: BoxShape.circle)),
          const SizedBox(width: 8),
          Flexible(
            child: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
          ),
        ]),
      ),
      Container(
        margin: const EdgeInsets.symmetric(horizontal: 16),
        padding: const EdgeInsets.fromLTRB(4, 10, 4, 6),
        decoration: BoxDecoration(color: AppTheme.card, borderRadius: BorderRadius.circular(24), boxShadow: AppTheme.softShadow),
        // Lebar tiap ikon = seperempat kartu; tinggi mengikuti isi, jadi label dua baris atau huruf besar tidak terpotong.
        child: LayoutBuilder(
          builder: (context, constraints) => Wrap(children: [
            for (final menu in menus) SizedBox(width: constraints.maxWidth / 4, child: _MenuButton(menu, accent: accent)),
          ]),
        ),
      ),
    ]);
  }
}

class _MenuButton extends StatelessWidget {
  const _MenuButton(this.menu, {required this.accent});

  final _Menu menu;
  final _Accent accent;

  @override
  Widget build(BuildContext context) {
    return PressableScale(
      onTap: menu.onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 2),
        child: Column(children: [
          Badge(
            isLabelVisible: menu.badge > 0,
            label: Text('${menu.badge}'),
            child: Container(
              width: 54,
              height: 54,
              decoration: BoxDecoration(
                gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [accent.soft, accent.softer]),
                borderRadius: BorderRadius.circular(18),
              ),
              child: Icon(menu.icon, color: accent.icon, size: 25),
            ),
          ),
          const SizedBox(height: 8),
          Text(menu.label, textAlign: TextAlign.center, maxLines: 2, style: const TextStyle(fontSize: 12, height: 1.2, fontWeight: FontWeight.w400)),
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

  Future<void> _changePhoto(BuildContext context) async {
    final session = SessionScope.of(context);
    final choice = await showModalBottomSheet<String>(
      context: context,
      builder: (context) => SafeArea(
        child: Wrap(children: [
          ListTile(leading: const Icon(Icons.photo_camera), title: const Text('Ambil foto'), onTap: () => Navigator.pop(context, 'camera')),
          ListTile(leading: const Icon(Icons.photo_library), title: const Text('Pilih dari galeri'), onTap: () => Navigator.pop(context, 'gallery')),
          if (session.photoVersion != null)
            ListTile(
              leading: Icon(Icons.delete_outline, color: Theme.of(context).colorScheme.error),
              title: Text('Hapus foto', style: TextStyle(color: Theme.of(context).colorScheme.error)),
              onTap: () => Navigator.pop(context, 'remove'),
            ),
        ]),
      ),
    );
    if (choice == null || !context.mounted) {
      return;
    }
    try {
      if (choice == 'remove') {
        await session.removePhoto();
        if (context.mounted) showMessage(context, 'Foto profil dihapus.');
        return;
      }
      final file = choice == 'camera' ? await PhotoPicker.camera(front: true) : await PhotoPicker.gallery();
      if (file == null) {
        return;
      }
      await session.uploadPhoto(file.path);
      if (context.mounted) showMessage(context, 'Foto profil diperbarui.');
    } catch (error) {
      if (context.mounted) showError(context, error);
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
              Semantics(
                button: true,
                label: 'Ganti foto profil',
                child: InkWell(
                  customBorder: const CircleBorder(),
                  onTap: () => _changePhoto(context),
                  child: Stack(clipBehavior: Clip.none, children: [
                    ProfileAvatar(name: name, size: 64),
                    Positioned(
                      right: -2,
                      bottom: -2,
                      child: Container(
                        padding: const EdgeInsets.all(5),
                        decoration: BoxDecoration(color: AppTheme.ink, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 2)),
                        child: const Icon(Icons.photo_camera, size: 13, color: Colors.white),
                      ),
                    ),
                  ]),
                ),
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(name, style: theme.textTheme.titleLarge),
                  Text('NIK ${employee['nik']}', style: TextStyle(color: Colors.grey.shade600)),
                  TextButton(
                    onPressed: () => _changePhoto(context),
                    style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 32), tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                    child: Text(session.photoVersion == null ? 'Pasang foto profil' : 'Ganti foto profil'),
                  ),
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
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 20, 16, 0),
          child: Text(
            '© ${DateTime.now().year} $copyrightHolder. $brandName. Hak cipta dilindungi.',
            textAlign: TextAlign.center,
            style: const TextStyle(color: AppTheme.muted, fontSize: 12),
          ),
        ),
      ]),
    );
  }
}
