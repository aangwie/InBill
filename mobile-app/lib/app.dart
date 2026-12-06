import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'core/theme/app_theme.dart';
import 'providers/auth_provider.dart';
import 'screens/login_screen.dart';
import 'screens/splash_screen.dart';
import 'screens/shell_screen.dart';

class InBillApp extends StatelessWidget {
  const InBillApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'InBill',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      home: const AuthGate(),
    );
  }
}

class AuthGate extends StatelessWidget {
  const AuthGate({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    switch (auth.status) {
      case AuthStatus.checking:
        return const SplashScreen();
      case AuthStatus.authenticated:
        return const ShellScreen();
      case AuthStatus.unauthenticated:
        return const LoginScreen();
    }
  }
}
