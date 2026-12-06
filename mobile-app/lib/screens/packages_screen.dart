import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/api/api_client.dart';
import '../core/theme/app_colors.dart';
import '../core/utils/formatters.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../widgets/app_widgets.dart';

class PackagesScreen extends StatefulWidget {
  const PackagesScreen({super.key});

  @override
  State<PackagesScreen> createState() => _PackagesScreenState();
}

class _PackagesScreenState extends State<PackagesScreen> {
  List<InternetPackage> _packages = const [];
  bool _loading = true;
  String? _error;
  String _search = '';

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _packages.isEmpty;
      _error = null;
    });
    try {
      final packages = await _api.packages();
      if (!mounted) return;
      setState(() {
        _packages = packages;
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

  List<InternetPackage> get _filtered {
    if (_search.trim().isEmpty) return _packages;
    final query = _search.toLowerCase();
    return _packages
        .where(
          (package) =>
              package.name.toLowerCase().contains(query) ||
              (package.mikrotikProfile ?? '').toLowerCase().contains(query),
        )
        .toList(growable: false);
  }

  @override
  Widget build(BuildContext context) {
    final active = _packages.where((p) => p.isActive).length;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Paket Internet'),
            Text(
              '${_packages.length} paket · $active aktif',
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
          ? const LoadingView(message: 'Memuat paket...')
          : _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                children: [
                  SearchField(
                    hint: 'Cari nama paket atau profil MikroTik...',
                    onChanged: (value) => setState(() => _search = value),
                  ),
                  const SizedBox(height: 14),
                  if (_filtered.isEmpty)
                    const AppCard(
                      child: EmptyState(
                        icon: Icons.local_offer_outlined,
                        title: 'Belum ada paket',
                        message: 'Buat paket internet melalui Web Admin agar bisa diterapkan ke pelanggan.',
                      ),
                    )
                  else
                    ..._filtered.map(
                      (package) => Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: AppCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Container(
                                    width: 42,
                                    height: 42,
                                    decoration: BoxDecoration(
                                      color: AppColors.orangeSoft,
                                      borderRadius: BorderRadius.circular(12),
                                    ),
                                    child: const Icon(
                                      Icons.speed_rounded,
                                      size: 20,
                                      color: AppColors.orange,
                                    ),
                                  ),
                                  const SizedBox(width: 11),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          package.name,
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: const TextStyle(
                                            fontSize: 14,
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          [
                                            if (package.speed != null)
                                              package.speed!,
                                            if (package.mikrotikProfile != null)
                                              'profil ${package.mikrotikProfile}',
                                          ].join(' · '),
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
                                  StatusBadge(
                                    label: package.statusLabel,
                                    tone: package.isActive
                                        ? BadgeTone.success
                                        : BadgeTone.neutral,
                                  ),
                                ],
                              ),
                              const SizedBox(height: 12),
                              Row(
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        const Text(
                                          'Harga per bulan',
                                          style: TextStyle(
                                            fontSize: 10,
                                            color: AppColors.inkFaint,
                                          ),
                                        ),
                                        const SizedBox(height: 1),
                                        Text(
                                          Fmt.rupiah(package.monthlyFee),
                                          style: const TextStyle(
                                            fontSize: 16,
                                            fontWeight: FontWeight.w800,
                                            color: AppColors.red,
                                            letterSpacing: -0.3,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                  Container(
                                    width: 1,
                                    height: 30,
                                    color: AppColors.border,
                                  ),
                                  const SizedBox(width: 14),
                                  Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      const Text(
                                        'Pelanggan',
                                        style: TextStyle(
                                          fontSize: 10,
                                          color: AppColors.inkFaint,
                                        ),
                                      ),
                                      const SizedBox(height: 1),
                                      Text(
                                        '${package.customersCount}',
                                        style: const TextStyle(
                                          fontSize: 15,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                              if ((package.description ?? '')
                                  .trim()
                                  .isNotEmpty) ...[
                                const SizedBox(height: 9),
                                Text(
                                  package.description!,
                                  style: const TextStyle(
                                    fontSize: 11,
                                    color: AppColors.inkMuted,
                                    height: 1.45,
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
