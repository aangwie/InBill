import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/config/app_config.dart';
import '../core/theme/app_colors.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/app_widgets.dart';
import 'arrears_screen.dart';
import 'packages_screen.dart';
import 'routers_screen.dart';

class MoreScreen extends StatelessWidget {
  const MoreScreen({super.key, required this.onNavigate});

  final ValueChanged<int> onNavigate;

  static const _permissionLabels = {
    'users.view': 'Melihat pengguna',
    'users.manage': 'Mengelola pengguna',
    'customers.view': 'Melihat pelanggan',
    'customers.manage': 'Mengelola pelanggan',
    'customers.import': 'Mengimpor pelanggan dari MikroTik',
    'packages.view': 'Melihat paket internet',
    'packages.manage': 'Mengelola paket internet',
    'routers.view': 'Melihat router MikroTik',
    'routers.manage': 'Mengelola router MikroTik',
    'invoices.view': 'Melihat tagihan',
    'invoices.manage': 'Membuat / mengubah tagihan',
    'payments.view': 'Melihat riwayat pembayaran',
    'payments.manage': 'Mencatat pembayaran manual',
    'payments.gateway': 'Memproses payment gateway',
    'settlements.view': 'Melihat klaim dana',
    'settlements.request': 'Mengajukan klaim dana',
    'whatsapp.view': 'Melihat sesi WhatsApp',
    'whatsapp.manage': 'Mengatur WhatsApp mitra',
    'mikrotik.sync': 'Sinkronisasi MikroTik',
  };

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final user = auth.user;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(title: const Text('Lainnya')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: AppColors.gradientBrand,
              borderRadius: BorderRadius.circular(AppTheme.radiusLg),
              boxShadow: [
                BoxShadow(
                  color: AppColors.red.withValues(alpha: 0.18),
                  blurRadius: 20,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(2),
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(color: Colors.white, width: 2),
                  ),
                  child: AppAvatar(
                    name: user?.name ?? '?',
                    size: 52,
                    background: Colors.white,
                    foreground: AppColors.redStrong,
                  ),
                ),
                const SizedBox(width: 13),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        user?.name ?? 'Pengguna',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: Colors.white,
                          letterSpacing: -0.3,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        user?.email ?? '-',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 11.5,
                          color: Colors.white.withValues(alpha: 0.86),
                        ),
                      ),
                      const SizedBox(height: 7),
                      Row(
                        children: [
                          _Pill(label: user?.roleLabel ?? 'Pengguna'),
                          if (user?.tenant != null) ...[
                            const SizedBox(width: 6),
                            Flexible(
                              child: _Pill(
                                label: user!.tenant!.name,
                                soft: true,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (user?.lastLoginAt != null) ...[
            const SizedBox(height: 10),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(
                  Icons.access_time_rounded,
                  size: 12,
                  color: AppColors.inkFaint,
                ),
                const SizedBox(width: 5),
                Text(
                  'Login terakhir ${Fmt.dateTime(user!.lastLoginAt)}',
                  style: const TextStyle(
                    fontSize: 10.5,
                    color: AppColors.inkFaint,
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 18),
          const SectionHeader(title: 'Operasional'),
          AppCard(
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                if (user?.can('invoices.view') ?? false) ...[
                  _MenuRow(
                    icon: Icons.trending_down_rounded,
                    color: AppColors.danger,
                    title: 'Tunggakan',
                    subtitle: 'Pelanggan dengan tagihan terbuka',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const ArrearsScreen()),
                    ),
                  ),
                  const Divider(height: 1, indent: 54),
                ],
                if (user?.can('routers.view') ?? false) ...[
                  _MenuRow(
                    icon: Icons.router_rounded,
                    color: const Color(0xFF2563EB),
                    title: 'Router MikroTik',
                    subtitle: 'Daftar perangkat & tes koneksi',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const RoutersScreen()),
                    ),
                  ),
                  const Divider(height: 1, indent: 54),
                ],
                if (user?.can('packages.view') ?? false) ...[
                  _MenuRow(
                    icon: Icons.local_offer_rounded,
                    color: AppColors.orange,
                    title: 'Paket Internet',
                    subtitle: 'Daftar harga & profil MikroTik',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const PackagesScreen()),
                    ),
                  ),
                  const Divider(height: 1, indent: 54),
                ],
                _MenuRow(
                  icon: Icons.people_alt_rounded,
                  color: AppColors.red,
                  title: 'Pelanggan',
                  subtitle: 'Kelola data pelanggan mitra',
                  onTap: () => onNavigate(1),
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          const SectionHeader(title: 'Akun & aplikasi'),
          AppCard(
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                _MenuRow(
                  icon: Icons.dns_outlined,
                  color: const Color(0xFF52525B),
                  title: 'Pengaturan server',
                  subtitle: auth.baseUrl,
                  onTap: () => _editServer(context, auth),
                ),
                const Divider(height: 1, indent: 54),
                _MenuRow(
                  icon: Icons.shield_outlined,
                  color: const Color(0xFF15803D),
                  title: 'Hak akses',
                  subtitle: user?.isSuperAdmin ?? false
                      ? 'Akses penuh Super Admin'
                      : '${user?.permissions.length ?? 0} izin aktif',
                  onTap: () => _showPermissions(context, auth),
                ),
                const Divider(height: 1, indent: 54),
                _MenuRow(
                  icon: Icons.info_outline_rounded,
                  color: AppColors.inkMuted,
                  title: 'Tentang InBill',
                  subtitle: 'Versi ${AppConfig.appVersion}',
                  onTap: () => _showAbout(context),
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          AppButton(
            label: auth.busy ? 'Keluar...' : 'Keluar dari akun',
            icon: Icons.logout_rounded,
            variant: AppButtonVariant.outline,
            expanded: true,
            loading: auth.busy,
            onPressed: auth.busy ? null : () => _logout(context, auth),
          ),
          const SizedBox(height: 16),
          Center(
            child: Column(
              children: [
                const Text(
                  'InBill Mobile',
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w600,
                    color: AppColors.inkMuted,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  AppConfig.appTagline,
                  style: const TextStyle(
                    fontSize: 10,
                    color: AppColors.inkFaint,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _logout(BuildContext context, AuthProvider auth) async {
    final ok = await confirmDialog(
      context,
      title: 'Keluar dari akun?',
      message: 'Token perangkat ini akan dicabut. Anda perlu masuk kembali untuk mengakses data mitra.',
      confirmLabel: 'Keluar',
      destructive: true,
    );
    if (!ok) return;
    await auth.logout();
  }

  Future<void> _editServer(BuildContext context, AuthProvider auth) async {
    final controller = TextEditingController(text: auth.baseUrl);
    final saved = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: const Text('Pengaturan server'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Alamat API Laravel yang dipakai aplikasi ini.',
                style: TextStyle(fontSize: 12),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: controller,
                keyboardType: TextInputType.url,
                autocorrect: false,
                style: const TextStyle(fontSize: 12.5),
                decoration: const InputDecoration(
                  labelText: 'Base URL API',
                  hintText: 'http://192.168.1.10:8000/api',
                  prefixIcon: Icon(Icons.link_rounded, size: 18),
                ),
              ),
              const SizedBox(height: 8),
              const Text(
                'Emulator Android: http://10.0.2.2:8000/api\nPerangkat fisik: gunakan IP LAN server.',
                style: TextStyle(
                  fontSize: 10.5,
                  color: AppColors.inkMuted,
                  height: 1.45,
                ),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              style: TextButton.styleFrom(foregroundColor: AppColors.inkMuted),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              style: FilledButton.styleFrom(minimumSize: const Size(0, 40)),
              child: const Text('Simpan'),
            ),
          ],
        );
      },
    );

    if (saved == true && context.mounted) {
      final value = controller.text.trim();
      if (value.isEmpty) {
        showToast(context, 'Alamat server tidak boleh kosong.', error: true);
        return;
      }
      await auth.updateBaseUrl(value);
      if (context.mounted) {
        showToast(context, 'Alamat server diperbarui.');
      }
    }
    controller.dispose();
  }

  void _showPermissions(BuildContext context, AuthProvider auth) {
    final user = auth.user;
    final permissions = [...?user?.permissions]..sort();

    showAppSheet(
      context,
      title: 'Hak akses',
      subtitle: user?.isSuperAdmin ?? false
          ? 'Super Admin memiliki akses penuh ke seluruh fitur.'
          : 'Izin yang melekat pada peran ${user?.roleLabel ?? '-'}.',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (permissions.isEmpty)
            const EmptyState(
              icon: Icons.shield_outlined,
              title: 'Tidak ada izin khusus',
              message: 'Hubungi admin mitra untuk mengatur hak akses.',
            )
          else
            ...permissions.map(
              (permission) => Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Row(
                  children: [
                    Container(
                      width: 26,
                      height: 26,
                      decoration: const BoxDecoration(
                        color: AppColors.successSoft,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(
                        Icons.check_rounded,
                        size: 14,
                        color: AppColors.success,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        _permissionLabels[permission] ?? permission,
                        style: const TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }

  void _showAbout(BuildContext context) {
    showDialog(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  gradient: AppColors.gradientBrand,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Icon(
                  Icons.receipt_long_rounded,
                  color: Colors.white,
                  size: 18,
                ),
              ),
              const SizedBox(width: 10),
              const Expanded(child: Text('Tentang InBill')),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Aplikasi mobile untuk mengelola tagihan internet mitra ISP dan RT/RW Net: pelanggan, tagihan, kas masuk, router MikroTik, dan tunggakan.',
                style: TextStyle(fontSize: 12, height: 1.55),
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  const Text(
                    'Versi ${AppConfig.appVersion}',
                    style: TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const Spacer(),
                  _Dot(color: AppColors.red),
                  const SizedBox(width: 4),
                  _Dot(color: Colors.white, border: true),
                  const SizedBox(width: 4),
                  _Dot(color: AppColors.orange),
                ],
              ),
              const SizedBox(height: 8),
              const Text(
                'Material 3 · gaya shadcn · palet merah, putih, oranye',
                style: TextStyle(fontSize: 10.5, color: AppColors.inkMuted),
              ),
            ],
          ),
          actions: [
            FilledButton(
              onPressed: () => Navigator.of(context).pop(),
              style: FilledButton.styleFrom(minimumSize: const Size(0, 40)),
              child: const Text('Tutup'),
            ),
          ],
        );
      },
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.color,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final Color color;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        child: Row(
          children: [
            Container(
              width: 34,
              height: 34,
              decoration: BoxDecoration(
                color: color.withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Icon(icon, size: 17, color: color),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 1),
                  Text(
                    subtitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 10.5,
                      color: AppColors.inkMuted,
                    ),
                  ),
                ],
              ),
            ),
            const Icon(
              Icons.chevron_right_rounded,
              size: 19,
              color: AppColors.inkFaint,
            ),
          ],
        ),
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label, this.soft = false});

  final String label;
  final bool soft;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: soft ? 0.12 : 0.22),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: Colors.white.withValues(alpha: 0.25)),
      ),
      child: Text(
        label,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(
          fontSize: 9.5,
          fontWeight: FontWeight.w600,
          color: Colors.white.withValues(alpha: soft ? 0.85 : 1),
        ),
      ),
    );
  }
}

class _Dot extends StatelessWidget {
  const _Dot({required this.color, this.border = false});

  final Color color;
  final bool border;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 12,
      height: 12,
      decoration: BoxDecoration(
        color: color,
        shape: BoxShape.circle,
        border: border ? Border.all(color: AppColors.borderStrong) : null,
      ),
    );
  }
}
