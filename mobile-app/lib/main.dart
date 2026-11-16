import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'core/config.dart';
import 'core/session.dart';
import 'core/theme.dart';
import 'screens/biodata_screen.dart';
import 'screens/home_screen.dart';
import 'screens/gate_screen.dart';
import 'screens/login_screen.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('id_ID');
  final session = Session();
  runApp(CemerlangPeopleApp(session: session));
  await session.init();
}

/// Memberi akses ke sesi login dari layar mana pun: SessionScope.of(context).
class SessionScope extends InheritedNotifier<Session> {
  const SessionScope({super.key, required Session session, required super.child}) : super(notifier: session);

  static Session of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<SessionScope>()!.notifier!;
}

class CemerlangPeopleApp extends StatelessWidget {
  const CemerlangPeopleApp({super.key, required this.session});

  final Session session;

  @override
  Widget build(BuildContext context) {
    return SessionScope(
      session: session,
      child: MaterialApp(
        title: brandName,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        locale: const Locale('id', 'ID'),
        supportedLocales: const [Locale('id', 'ID')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        home: ListenableBuilder(
          listenable: session,
          builder: (context, _) {
            if (!session.ready) {
              return const Scaffold(body: Center(child: LogoMark(size: 72)));
            }
            if (!session.isLoggedIn) {
              return const LoginScreen();
            }
            if (session.registrationPending) {
              return const BiodataScreen(onboarding: true);
            }
            return session.isSecurity ? const SecurityShell() : const MainShell();
          },
        ),
      ),
    );
  }
}
