import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/api/api_client.dart';
import '../core/theme/app_colors.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/models.dart';
import '../providers/auth_provider.dart';
import '../services/api_service.dart';
import '../widgets/app_widgets.dart';
import '../widgets/item_cards.dart';
import 'arrears_screen.dart';
import 'routers_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.onNavigate});

  final ValueChanged<int> onNavigate;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  late Future<DashboardData> _future;

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _future = _api.dashboard();
  }

  Future<void> _reload() async {
    setState(() => _future = _api.dashboard());
    await _future.catchError((_) => const DashboardData(scope: 'tenant'));
  }

  String get _greeting {
    final hour = DateTime.now().hour;
    if (hour < 11) return 'Selamat pagi';
    if (hour < 15) return 'Selamat siang';
    if (hour < 18) return 'Selamat sore';
    return 'Selamat malam';
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final user = auth.user;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            _Header(
              greeting: _greeting,
              userName: user?.name ?? 'Pengguna',
              subtitle: user?.tenant?.name ?? 'Platform InBill',
              onAvatarTap: () => widget.onNavigate(4),
            ),
            Expanded(
              child: RefreshIndicator(
                onRefresh: _reload,
                child: FutureBuilder<DashboardData>(
                  future: _future,
                  builder: (context, snapshot) {
                    if (snapshot.connectionState == ConnectionState.waiting &&
                        !snapshot.hasData) {
                      return const LoadingView(
                        message: 'Menyiapkan ringkasan...',
                      );
                    }
                    if (snapshot.hasError) {
                      final error = snapshot.error;
                      return ListView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        children: [
                          SizedBox(
                            height: MediaQuery.of(context).size.height * 0.6,
                            child: ErrorState(
                              message: error is ApiException
                                  ? error.message
                                  : 'Terjadi kesalahan saat memuat dashboard.',
                              onRetry: _reload,
                            ),
                          ),
                        ],
                      );
                    }

                    final data = snapshot.data;
                    if (data == null) {
                      return const LoadingView();
                    }

                    return ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                      children: data.isPlatform
                          ? _platformContent(data)
                          : _tenantContent(data, auth),
                    );
                  },
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  // ---------------------------------------------------------- Tenant view
  List<Widget> _tenantContent(DashboardData data, AuthProvider auth) {
    final billing = data.billing ?? const BillingSummary();
    final canManageInvoices = auth.can('invoices.manage');
    final canViewRouters = auth.can('routers.view');

    return [
      _RevenueCard(billing: billing),
      const SizedBox(height: 12),
      Row(
        children: [
          Expanded(
            child: _MiniStat(
              icon: Icons.warning_amber_rounded,
              label: 'Total tunggakan',
              value: Fmt.compactRupiah(billing.arrearsTotal),
              tone: _StatTone.danger,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: _MiniStat(
              icon: Icons.hourglass_bottom_rounded,
              label: 'Belum dibayar',
              value: Fmt.compactRupiah(billing.dueThisMonth),
              tone: _StatTone.warning,
            ),
          ),
        ],
      ),
      const SizedBox(height: 10),
      Row(
        children: [
          Expanded(
            child: _MiniStat(
              icon: Icons.people_alt_outlined,
              label: 'Pelanggan aktif',
              value: '${billing.customersActive}',
              hint: 'dari ${billing.customersTotal}',
              tone: _StatTone.info,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: _MiniStat(
              icon: Icons.receipt_outlined,
              label: 'Tagihan periode',
              value: '${billing.invoicesThisMonth}',
              hint: '${billing.paidCustomers} lunas',
              tone: _StatTone.neutral,
            ),
          ),
        ],
      ),
      const SizedBox(height: 16),
      SectionHeader(
        title: 'Aksi cepat',
        trailing: Text(
          billing.periodLabel,
          style: const TextStyle(fontSize: 11, color: AppColors.inkFaint),
        ),
      ),
      AppCard(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 14),
        child: Row(
          children: [
            Expanded(
              child: _QuickAction(
                icon: Icons.add_card_rounded,
                label: 'Buat\nTagihan',
                color: AppColors.red,
                onTap: () => widget.onNavigate(2),
                enabled: canManageInvoices,
              ),
            ),
            Expanded(
              child: _QuickAction(
                icon: Icons.person_add_alt_1_rounded,
                label: 'Pelanggan',
                color: AppColors.orange,
                onTap: () => widget.onNavigate(1),
                enabled: auth.can('customers.view'),
              ),
            ),
            Expanded(
              child: _QuickAction(
                icon: Icons.trending_down_rounded,
                label: 'Tunggakan',
                color: const Color(0xFFB91C1C),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const ArrearsScreen()),
                ),
                enabled: auth.can('invoices.view'),
              ),
            ),
            Expanded(
              child: _QuickAction(
                icon: Icons.router_rounded,
                label: 'Router',
                color: const Color(0xFF2563EB),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const RoutersScreen()),
                ),
                enabled: canViewRouters,
              ),
            ),
          ],
        ),
      ),
      const SizedBox(height: 18),
      SectionHeader(
        title: 'Perlu ditindaklanjuti',
        subtitle: 'Tagihan terbuka dengan jatuh tempo terdekat',
        trailing: TextButton(
          onPressed: () => widget.onNavigate(2),
          style: TextButton.styleFrom(
            padding: EdgeInsets.zero,
            minimumSize: const Size(0, 0),
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          ),
          child: const Text('Lihat semua'),
        ),
      ),
      if (data.urgentInvoices.isEmpty)
        const AppCard(
          child: EmptyState(
            icon: Icons.verified_outlined,
            title: 'Semua tagihan aman',
            message: 'Tidak ada tagihan terbuka saat ini. Kerja bagus!',
          ),
        )
      else
        ...data.urgentInvoices
            .take(3)
            .map(
              (invoice) => Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: InvoiceCard(
                  invoice: invoice,
                  compact: true,
                  onTap: () => widget.onNavigate(2),
                ),
              ),
            ),
      const SizedBox(height: 10),
      SectionHeader(
        title: 'Pembayaran terakhir',
        trailing: TextButton(
          onPressed: () => widget.onNavigate(3),
          style: TextButton.styleFrom(
            padding: EdgeInsets.zero,
            minimumSize: const Size(0, 0),
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          ),
          child: const Text('Lihat semua'),
        ),
      ),
      if (data.recentPayments.isEmpty)
        const AppCard(
          child: EmptyState(
            icon: Icons.payments_outlined,
            title: 'Belum ada pembayaran',
            message: 'Pembayaran yang dicatat akan muncul di sini.',
          ),
        )
      else
        ...data.recentPayments
            .take(3)
            .map(
              (payment) => Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: PaymentCard(
                  payment: payment,
                  onTap: () => widget.onNavigate(3),
                ),
              ),
            ),
    ];
  }

  // -------------------------------------------------------- Platform view
  List<Widget> _platformContent(DashboardData data) {
    final platform = data.platform ?? const PlatformSummary();

    return [
      Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          gradient: AppColors.gradientBrand,
          borderRadius: BorderRadius.circular(AppTheme.radiusLg),
          boxShadow: [
            BoxShadow(
              color: AppColors.red.withValues(alpha: 0.2),
              blurRadius: 22,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 9,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.public_rounded, size: 12, color: Colors.white),
                      SizedBox(width: 5),
                      Text(
                        'Kontrol Platform',
                        style: TextStyle(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w600,
                          color: Colors.white,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            Text(
              '${platform.tenantsTotal}',
              style: const TextStyle(
                fontSize: 38,
                fontWeight: FontWeight.w800,
                color: Colors.white,
                letterSpacing: -1.4,
                height: 1,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              'mitra terdaftar · ${platform.tenantsActive} aktif',
              style: TextStyle(
                fontSize: 12,
                color: Colors.white.withValues(alpha: 0.9),
              ),
            ),
            const SizedBox(height: 16),
            ClipRRect(
              borderRadius: BorderRadius.circular(999),
              child: LinearProgressIndicator(
                value: platform.tenantsTotal == 0
                    ? 0
                    : platform.tenantsActive / platform.tenantsTotal,
                minHeight: 6,
                backgroundColor: Colors.white.withValues(alpha: 0.22),
                valueColor: const AlwaysStoppedAnimation(Colors.white),
              ),
            ),
          ],
        ),
      ),
      const SizedBox(height: 12),
      Row(
        children: [
          Expanded(
            child: _MiniStat(
              icon: Icons.verified_user_outlined,
              label: 'Mitra aktif',
              value: '${platform.tenantsActive}',
              hint: '${platform.tenantsTrial} trial',
              tone: _StatTone.success,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: _MiniStat(
              icon: Icons.people_outline_rounded,
              label: 'Pengguna aktif',
              value: '${platform.usersActive}',
              hint: 'dari ${platform.usersTotal}',
              tone: _StatTone.info,
            ),
          ),
        ],
      ),
      const SizedBox(height: 18),
      const SectionHeader(
        title: 'Mitra terbaru',
        subtitle: '5 mitra yang baru bergabung',
      ),
      if (data.recentTenants.isEmpty)
        const AppCard(
          child: EmptyState(
            icon: Icons.business_outlined,
            title: 'Belum ada mitra',
            message: 'Mitra yang mendaftar akan tampil di sini.',
          ),
        )
      else
        ...data.recentTenants.map(
          (tenant) => Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: AppCard(
              padding: const EdgeInsets.all(13),
              child: Row(
                children: [
                  AppAvatar(name: tenant.name, size: 40),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          tenant.name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          '${tenant.typeLabel ?? 'Mitra'} · ${tenant.usersCount ?? 0} pengguna',
                          style: const TextStyle(
                            fontSize: 11,
                            color: AppColors.inkMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  StatusBadge(
                    label: tenant.isActive ? 'Aktif' : 'Nonaktif',
                    tone: tenant.isActive
                        ? BadgeTone.success
                        : BadgeTone.neutral,
                  ),
                ],
              ),
            ),
          ),
        ),
    ];
  }
}

class _Header extends StatelessWidget {
  const _Header({
    required this.greeting,
    required this.userName,
    required this.subtitle,
    required this.onAvatarTap,
  });

  final String greeting;
  final String userName;
  final String subtitle;
  final VoidCallback onAvatarTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              gradient: AppColors.gradientBrand,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Icon(
              Icons.receipt_long_rounded,
              color: Colors.white,
              size: 20,
            ),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '$greeting, ${userName.split(' ').first}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.2,
                  ),
                ),
                Text(
                  subtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 11,
                    color: AppColors.inkMuted,
                  ),
                ),
              ],
            ),
          ),
          InkWell(
            onTap: onAvatarTap,
            borderRadius: BorderRadius.circular(999),
            child: AppAvatar(name: userName, size: 38),
          ),
        ],
      ),
    );
  }
}

class _RevenueCard extends StatelessWidget {
  const _RevenueCard({required this.billing});

  final BillingSummary billing;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: AppColors.gradientBrand,
        borderRadius: BorderRadius.circular(AppTheme.radiusLg),
        boxShadow: [
          BoxShadow(
            color: AppColors.red.withValues(alpha: 0.2),
            blurRadius: 22,
            offset: const Offset(0, 10),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  billing.periodLabel,
                  style: const TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w600,
                    color: Colors.white,
                  ),
                ),
              ),
              const Spacer(),
              const Icon(
                Icons.account_balance_wallet_outlined,
                size: 18,
                color: Colors.white,
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            'Pendapatan bulan ini',
            style: TextStyle(
              fontSize: 11.5,
              color: Colors.white.withValues(alpha: 0.82),
            ),
          ),
          const SizedBox(height: 3),
          Text(
            Fmt.rupiah(billing.revenueThisMonth),
            style: const TextStyle(
              fontSize: 30,
              fontWeight: FontWeight.w800,
              color: Colors.white,
              letterSpacing: -1.2,
              height: 1.1,
            ),
          ),
          const SizedBox(height: 16),
          ClipRRect(
            borderRadius: BorderRadius.circular(999),
            child: LinearProgressIndicator(
              value: (billing.collectionRate / 100).clamp(0, 1),
              minHeight: 6,
              backgroundColor: Colors.white.withValues(alpha: 0.22),
              valueColor: const AlwaysStoppedAnimation(Colors.white),
            ),
          ),
          const SizedBox(height: 9),
          Row(
            children: [
              Text(
                '${billing.collectionRate.toStringAsFixed(0)}% tertagih',
                style: const TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: Colors.white,
                ),
              ),
              const Spacer(),
              Text(
                '${billing.paidCustomers}/${billing.invoicesThisMonth} lunas',
                style: TextStyle(
                  fontSize: 11,
                  color: Colors.white.withValues(alpha: 0.86),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

enum _StatTone { danger, warning, info, neutral, success }

class _MiniStat extends StatelessWidget {
  const _MiniStat({
    required this.icon,
    required this.label,
    required this.value,
    this.hint,
    this.tone = _StatTone.neutral,
  });

  final IconData icon;
  final String label;
  final String value;
  final String? hint;
  final _StatTone tone;

  @override
  Widget build(BuildContext context) {
    final (fg, bg) = switch (tone) {
      _StatTone.danger => (AppColors.danger, AppColors.dangerSoft),
      _StatTone.warning => (const Color(0xFFB45309), AppColors.warningSoft),
      _StatTone.info => (const Color(0xFF1D4ED8), AppColors.infoSoft),
      _StatTone.success => (AppColors.success, AppColors.successSoft),
      _StatTone.neutral => (AppColors.ink, AppColors.surfaceMuted),
    };

    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 30,
            height: 30,
            decoration: BoxDecoration(
              color: bg,
              borderRadius: BorderRadius.circular(9),
            ),
            child: Icon(icon, size: 16, color: fg),
          ),
          const SizedBox(height: 11),
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(fontSize: 10.5, color: AppColors.inkMuted),
          ),
          const SizedBox(height: 2),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Flexible(
                child: Text(
                  value,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.5,
                    height: 1.2,
                  ),
                ),
              ),
              if (hint != null) ...[
                const SizedBox(width: 4),
                Padding(
                  padding: const EdgeInsets.only(bottom: 2),
                  child: Text(
                    hint!,
                    style: const TextStyle(
                      fontSize: 9.5,
                      color: AppColors.inkFaint,
                    ),
                  ),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

class _QuickAction extends StatelessWidget {
  const _QuickAction({
    required this.icon,
    required this.label,
    required this.color,
    required this.onTap,
    this.enabled = true,
  });

  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return Opacity(
      opacity: enabled ? 1 : 0.35,
      child: InkWell(
        onTap: enabled ? onTap : null,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 2),
          child: Column(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: color.withValues(alpha: 0.14)),
                ),
                child: Icon(icon, size: 19, color: color),
              ),
              const SizedBox(height: 6),
              Text(
                label,
                textAlign: TextAlign.center,
                maxLines: 2,
                style: const TextStyle(
                  fontSize: 10.5,
                  fontWeight: FontWeight.w600,
                  height: 1.25,
                  color: AppColors.ink,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
