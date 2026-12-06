import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/api/api_client.dart';
import '../core/theme/app_colors.dart';
import '../core/utils/formatters.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../widgets/app_widgets.dart';

class RoutersScreen extends StatefulWidget {
  const RoutersScreen({super.key});

  @override
  State<RoutersScreen> createState() => _RoutersScreenState();
}

class _RoutersScreenState extends State<RoutersScreen> {
  List<RouterDevice> _routers = const [];
  bool _loading = true;
  String? _error;
  final Set<int> _testing = {};

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _routers.isEmpty;
      _error = null;
    });
    try {
      final routers = await _api.routers();
      if (!mounted) return;
      setState(() {
        _routers = routers;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.message;
      });
    }
  }

  Future<void> _test(RouterDevice router) async {
    setState(() => _testing.add(router.id));
    try {
      final message = await _api.testRouter(router.id);
      if (!mounted) return;
      showToast(context, message);
    } on ApiException catch (error) {
      if (!mounted) return;
      showToast(context, error.message, error: true);
    } finally {
      if (mounted) setState(() => _testing.remove(router.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Router MikroTik'),
            Text(
              '${_routers.length} perangkat terdaftar',
              style: const TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w400,
                color: AppColors.inkMuted,
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      body: _loading
          ? const LoadingView(message: 'Memuat router...')
          : _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : RefreshIndicator(
              onRefresh: _load,
              child: _routers.isEmpty
                  ? ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      children: const [
                        SizedBox(height: 60),
                        EmptyState(
                          icon: Icons.router_outlined,
                          title: 'Belum ada router',
                          message: 'Tambahkan router MikroTik melalui Web Admin untuk mulai sinkronisasi.',
                        ),
                      ],
                    )
                  : ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                      children: [
                        AppCard(
                          color: AppColors.orangeSoft,
                          borderColor: AppColors.orange.withValues(alpha: 0.25),
                          padding: const EdgeInsets.all(12),
                          child: const Row(
                            children: [
                              Icon(
                                Icons.info_outline_rounded,
                                size: 17,
                                color: AppColors.orange,
                              ),
                              SizedBox(width: 9),
                              Expanded(
                                child: Text(
                                  'Tes koneksi menghubungi perangkat langsung. Pastikan server API terjangkau dari jaringan router.',
                                  style: TextStyle(
                                    fontSize: 11,
                                    color: Color(0xFF9A3412),
                                    height: 1.45,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                        ..._routers.map(
                          (router) => Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: _RouterCard(
                              router: router,
                              testing: _testing.contains(router.id),
                              onTest: () => _test(router),
                            ),
                          ),
                        ),
                      ],
                    ),
            ),
    );
  }
}

class _RouterCard extends StatelessWidget {
  const _RouterCard({
    required this.router,
    required this.testing,
    required this.onTest,
  });

  final RouterDevice router;
  final bool testing;
  final VoidCallback onTest;

  @override
  Widget build(BuildContext context) {
    final syncMessage = (router.lastSyncMessage ?? '').trim();

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: router.isActive
                      ? AppColors.redSoft
                      : AppColors.surfaceMuted,
                  borderRadius: BorderRadius.circular(13),
                ),
                child: Icon(
                  Icons.router_rounded,
                  size: 21,
                  color: router.isActive ? AppColors.red : AppColors.inkMuted,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      router.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                        letterSpacing: -0.1,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      router.endpoint ??
                          '${router.host}:${router.apiPort ?? 8728}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 11.5,
                        color: AppColors.inkMuted,
                      ),
                    ),
                  ],
                ),
              ),
              StatusBadge(
                label: router.isActive ? 'Aktif' : 'Nonaktif',
                tone: router.isActive ? BadgeTone.success : BadgeTone.neutral,
              ),
            ],
          ),
          const SizedBox(height: 12),
          const Divider(height: 1),
          const SizedBox(height: 11),
          Row(
            children: [
              Expanded(
                child: LabelValue(
                  label: 'Pelanggan',
                  value: '${router.customersCount}',
                ),
              ),
              Container(width: 1, height: 26, color: AppColors.border),
              const SizedBox(width: 12),
              Expanded(
                child: LabelValue(
                  label: 'Protokol',
                  value: router.useSsl ? 'API SSL' : 'API',
                ),
              ),
              Container(width: 1, height: 26, color: AppColors.border),
              const SizedBox(width: 12),
              Expanded(
                child: LabelValue(
                  label: 'Sinkron terakhir',
                  value: router.lastSyncedAt == null
                      ? 'Belum pernah'
                      : Fmt.date(router.lastSyncedAt),
                ),
              ),
            ],
          ),
          if (syncMessage.isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(9),
              decoration: BoxDecoration(
                color: router.lastSyncStatus == 'failed'
                    ? AppColors.dangerSoft
                    : AppColors.surfaceMuted,
                borderRadius: BorderRadius.circular(9),
              ),
              child: Text(
                syncMessage,
                style: TextStyle(
                  fontSize: 10.5,
                  height: 1.4,
                  color: router.lastSyncStatus == 'failed'
                      ? const Color(0xFF991B1B)
                      : AppColors.inkMuted,
                ),
              ),
            ),
          ],
          const SizedBox(height: 12),
          AppButton(
            label: testing ? 'Menghubungkan...' : 'Tes Koneksi',
            icon: Icons.wifi_tethering_rounded,
            variant: AppButtonVariant.outline,
            expanded: true,
            small: true,
            loading: testing,
            onPressed: testing ? null : onTest,
          ),
        ],
      ),
    );
  }
}
