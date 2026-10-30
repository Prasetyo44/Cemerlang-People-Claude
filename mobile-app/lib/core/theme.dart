import 'package:flutter/material.dart';

/// Warna dan gaya aplikasi. Merah marun Cemerlang (#8A1538) dengan aksen emas.
class AppTheme {
  static const Color brand = Color(0xFF8A1538);
  static const Color brandDark = Color(0xFF5C0D25);
  static const Color brandLight = Color(0xFFA51D47);
  static const Color gold = Color(0xFFF6C453);
  static const Color background = Color(0xFFF5F6FA);

  static const LinearGradient brandGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [brandLight, brand, brandDark],
  );

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(seedColor: brand, primary: brand, surface: Colors.white);
    final rounded = RoundedRectangleBorder(borderRadius: BorderRadius.circular(14));
    final border = OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: Colors.grey.shade300));

    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: background,
      appBarTheme: const AppBarTheme(
        backgroundColor: background,
        surfaceTintColor: Colors.transparent,
        scrolledUnderElevation: 0.5,
        titleTextStyle: TextStyle(color: Color(0xFF111827), fontSize: 19, fontWeight: FontWeight.w700),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 5),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: BorderSide(color: Colors.grey.shade200)),
        clipBehavior: Clip.antiAlias,
      ),
      listTileTheme: const ListTileThemeData(
        contentPadding: EdgeInsets.symmetric(horizontal: 16, vertical: 4),
        titleTextStyle: TextStyle(color: Color(0xFF111827), fontSize: 15, fontWeight: FontWeight.w600),
        subtitleTextStyle: TextStyle(color: Color(0xFF6B7280), fontSize: 13, height: 1.35),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: border,
        enabledBorder: border,
        focusedBorder: border.copyWith(borderSide: const BorderSide(color: brand, width: 1.6)),
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size(64, 52), shape: rounded, textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(minimumSize: const Size(64, 52), shape: rounded, side: BorderSide(color: Colors.grey.shade300)),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: brand,
        foregroundColor: Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        indicatorColor: brand.withValues(alpha: 0.12),
        height: 68,
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => TextStyle(fontSize: 12, fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w500),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(color: states.contains(WidgetState.selected) ? brand : const Color(0xFF6B7280)),
        ),
      ),
      snackBarTheme: SnackBarThemeData(behavior: SnackBarBehavior.floating, shape: rounded),
      dialogTheme: DialogThemeData(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22))),
      dividerTheme: DividerThemeData(color: Colors.grey.shade200, space: 1),
    );
  }
}

/// Tanda logo: kotak marun dengan huruf C dan bintang emas ("cemerlang" = bersinar).
class LogoMark extends StatelessWidget {
  const LogoMark({super.key, this.size = 56});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        gradient: AppTheme.brandGradient,
        borderRadius: BorderRadius.circular(size * 0.28),
        boxShadow: [BoxShadow(color: AppTheme.brand.withValues(alpha: 0.3), blurRadius: size * 0.3, offset: Offset(0, size * 0.1))],
      ),
      child: Stack(children: [
        Center(
          child: Text('C', style: TextStyle(color: Colors.white, fontSize: size * 0.6, fontWeight: FontWeight.w900, height: 1)),
        ),
        Positioned(
          right: size * 0.12,
          top: size * 0.3,
          child: Icon(Icons.auto_awesome, color: AppTheme.gold, size: size * 0.24),
        ),
      ]),
    );
  }
}
