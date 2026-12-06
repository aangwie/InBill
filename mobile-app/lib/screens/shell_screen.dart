import 'package:material_ui/material_ui.dart';

import '../core/theme/app_colors.dart';
import 'customers/customers_screen.dart';
import 'dashboard_screen.dart';
import 'invoices/invoices_screen.dart';
import 'more_screen.dart';
import 'payments/payments_screen.dart';

class ShellScreen extends StatefulWidget {
  const ShellScreen({super.key});

  @override
  State<ShellScreen> createState() => _ShellScreenState();
}

class _ShellScreenState extends State<ShellScreen> {
  int _index = 0;

  void _goTo(int index) {
    if (_index == index) return;
    setState(() => _index = index);
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: _index == 0,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop && _index != 0) {
          setState(() => _index = 0);
        }
      },
      child: Scaffold(
        backgroundColor: AppColors.canvas,
        body: IndexedStack(
          index: _index,
          children: [
            DashboardScreen(onNavigate: _goTo),
            const CustomersScreen(),
            const InvoicesScreen(),
            const PaymentsScreen(),
            MoreScreen(onNavigate: _goTo),
          ],
        ),
        bottomNavigationBar: Container(
          decoration: const BoxDecoration(
            color: AppColors.surface,
            border: Border(top: BorderSide(color: AppColors.border)),
          ),
          child: NavigationBar(
            selectedIndex: _index,
            onDestinationSelected: _goTo,
            destinations: const [
              NavigationDestination(
                icon: Icon(Icons.space_dashboard_outlined),
                selectedIcon: Icon(Icons.space_dashboard_rounded),
                label: 'Beranda',
              ),
              NavigationDestination(
                icon: Icon(Icons.people_outline_rounded),
                selectedIcon: Icon(Icons.people_rounded),
                label: 'Pelanggan',
              ),
              NavigationDestination(
                icon: Icon(Icons.receipt_long_outlined),
                selectedIcon: Icon(Icons.receipt_long_rounded),
                label: 'Tagihan',
              ),
              NavigationDestination(
                icon: Icon(Icons.payments_outlined),
                selectedIcon: Icon(Icons.payments_rounded),
                label: 'Kas',
              ),
              NavigationDestination(
                icon: Icon(Icons.apps_rounded),
                selectedIcon: Icon(Icons.grid_view_rounded),
                label: 'Lainnya',
              ),
            ],
          ),
        ),
      ),
    );
  }
}
