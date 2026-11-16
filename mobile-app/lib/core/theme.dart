import 'package:flutter/material.dart';

/// Warna dan gaya aplikasi: latar krem hangat, kartu putih gading bersudut besar, aksen kuning emas dan arang.
/// Sama dengan tampilan website supaya terasa satu produk.
class AppTheme {
  static const Color ink = Color(0xFF24221F);
  static const Color gold = Color(0xFFF2C230);
  static const Color goldSoft = Color(0xFFFBE7A1);
  static const Color goldDeep = Color(0xFF8A6A00);
  static const Color background = Color(0xFFF7F3EA);
  static const Color card = Color(0xFFFFFDF8);
  static const Color muted = Color(0xFF8A847A);

  /// Warna utama tombol dan penanda aktif (arang). Nama lama dipertahankan agar layar lain tidak perlu diubah.
  static const Color brand = ink;
  static const Color brandDark = Color(0xFF141311);

  /// Merah logo Ichiban.
  static const Color ichibanRed = Color(0xFFAE2A24);

  /// Panel gelap bercahaya emas (layar login, kartu sorotan).
  static const LinearGradient brandGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [Color(0xFF3A352E), ink, brandDark],
  );


  static List<BoxShadow> get softShadow => [
        BoxShadow(color: ink.withValues(alpha: 0.04), blurRadius: 2, offset: const Offset(0, 1)),
        BoxShadow(color: ink.withValues(alpha: 0.08), blurRadius: 28, spreadRadius: -8, offset: const Offset(0, 12)),
      ];

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: gold,
      primary: ink,
      onPrimary: Colors.white,
      secondary: gold,
      onSecondary: ink,
      surface: card,
      onSurface: ink,
    );
    const pill = StadiumBorder();
    final border = OutlineInputBorder(borderRadius: BorderRadius.circular(18), borderSide: BorderSide(color: ink.withValues(alpha: 0.08)));
    final base = ThemeData(useMaterial3: true, colorScheme: scheme, fontFamily: 'Outfit');

    return base.copyWith(
      scaffoldBackgroundColor: background,
      textTheme: base.textTheme.apply(bodyColor: ink, displayColor: ink).copyWith(
            headlineLarge: base.textTheme.headlineLarge?.copyWith(fontWeight: FontWeight.w300, letterSpacing: -1, color: ink),
            headlineMedium: base.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w300, letterSpacing: -0.8, color: ink),
            headlineSmall: base.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w400, letterSpacing: -0.5, color: ink),
            titleLarge: base.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w500, letterSpacing: -0.3, color: ink),
            titleMedium: base.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w500, color: ink),
          ),
      appBarTheme: const AppBarTheme(
        backgroundColor: background,
        foregroundColor: ink,
        surfaceTintColor: Colors.transparent,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(fontFamily: 'Outfit', color: ink, fontSize: 22, fontWeight: FontWeight.w400, letterSpacing: -0.4),
      ),
      cardTheme: CardThemeData(
        color: card,
        elevation: 0,
        margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24), side: BorderSide(color: ink.withValues(alpha: 0.05))),
        clipBehavior: Clip.antiAlias,
      ),
      listTileTheme: const ListTileThemeData(
        contentPadding: EdgeInsets.symmetric(horizontal: 18, vertical: 6),
        titleTextStyle: TextStyle(fontFamily: 'Outfit', color: ink, fontSize: 15.5, fontWeight: FontWeight.w500),
        subtitleTextStyle: TextStyle(fontFamily: 'Outfit', color: muted, fontSize: 13, height: 1.35),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: border,
        enabledBorder: border,
        focusedBorder: border.copyWith(borderSide: const BorderSide(color: ink, width: 1.4)),
        contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 17),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: ink,
          foregroundColor: Colors.white,
          minimumSize: const Size(64, 54),
          shape: pill,
          textStyle: const TextStyle(fontFamily: 'Outfit', fontSize: 15.5, fontWeight: FontWeight.w500),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: ink,
          backgroundColor: Colors.white.withValues(alpha: 0.7),
          minimumSize: const Size(64, 54),
          shape: pill,
          side: BorderSide(color: ink.withValues(alpha: 0.1)),
        ),
      ),
      textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: ink, shape: pill)),
      floatingActionButtonTheme: const FloatingActionButtonThemeData(backgroundColor: ink, foregroundColor: Colors.white, shape: StadiumBorder()),
      chipTheme: base.chipTheme.copyWith(shape: pill, side: BorderSide(color: ink.withValues(alpha: 0.08)), backgroundColor: Colors.white, selectedColor: ink),
      segmentedButtonTheme: SegmentedButtonThemeData(
        style: ButtonStyle(
          shape: const WidgetStatePropertyAll(pill),
          backgroundColor: WidgetStateProperty.resolveWith((states) => states.contains(WidgetState.selected) ? ink : Colors.white),
          foregroundColor: WidgetStateProperty.resolveWith((states) => states.contains(WidgetState.selected) ? Colors.white : ink),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: card,
        surfaceTintColor: Colors.transparent,
        indicatorColor: ink,
        indicatorShape: pill,
        height: 70,
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => TextStyle(fontFamily: 'Outfit', fontSize: 12, color: ink, fontWeight: states.contains(WidgetState.selected) ? FontWeight.w600 : FontWeight.w400),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(color: states.contains(WidgetState.selected) ? Colors.white : muted),
        ),
      ),
      progressIndicatorTheme: const ProgressIndicatorThemeData(color: ink, linearTrackColor: Color(0xFFEDE7DA)),
      badgeTheme: const BadgeThemeData(backgroundColor: gold, textColor: ink),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: ink,
        contentTextStyle: const TextStyle(fontFamily: 'Outfit', color: Colors.white, fontSize: 14.5),
        actionTextColor: gold,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
      ),
      dialogTheme: DialogThemeData(backgroundColor: card, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(28))),
      bottomSheetTheme: const BottomSheetThemeData(backgroundColor: card, showDragHandle: true, shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28)))),
      dividerTheme: DividerThemeData(color: ink.withValues(alpha: 0.06), space: 1),
      pageTransitionsTheme: const PageTransitionsTheme(builders: {
        TargetPlatform.android: FadeForwardsPageTransitionsBuilder(backgroundColor: background),
      }),
      splashFactory: InkSparkle.splashFactory,
    );
  }
}

/// Tanda logo Ichiban: pita merah dengan huruf 番 di kotak putih membulat (sama dengan ikon aplikasi).
class LogoMark extends StatelessWidget {
  const LogoMark({super.key, this.size = 56});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      padding: EdgeInsets.all(size * 0.14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(size * 0.28),
        boxShadow: [BoxShadow(color: AppTheme.ink.withValues(alpha: 0.25), blurRadius: size * 0.3, offset: Offset(0, size * 0.1))],
      ),
      child: Image.asset('assets/images/ichiban-mark.png', fit: BoxFit.contain),
    );
  }
}

/// Logo lengkap "ICHIBAN" dengan label HRIS. [onDark] memakai versi putih untuk latar gelap.
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, this.height = 40, this.onDark = false});

  final double height;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: 'Ichiban HRIS',
      child: Row(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.center, children: [
        Image.asset(onDark ? 'assets/images/ichiban-logo-white.png' : 'assets/images/ichiban-logo.png', height: height, excludeFromSemantics: true),
        SizedBox(width: height * 0.3),
        Container(
          padding: EdgeInsets.symmetric(horizontal: height * 0.22, vertical: height * 0.08),
          decoration: BoxDecoration(color: AppTheme.ichibanRed, borderRadius: BorderRadius.circular(999)),
          child: Text('HRIS', style: TextStyle(color: Colors.white, fontSize: height * 0.32, fontWeight: FontWeight.w600, letterSpacing: 1.2)),
        ),
      ]),
    );
  }
}
