import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/api/api_client.dart';
import '../core/theme/app_colors.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../widgets/app_widgets.dart';
import 'customers/customer_detail_screen.dart';

class ArrearsScreen extends StatefulWidget {
  const ArrearsScreen({super.key});

  @override
  State<ArrearsScreen> createState() => _ArrearsScreenState();
}

class _ArrearsScreenState extends State<ArrearsScreen> {
  ArrearsReport? _report;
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
      _loading = _report == null;
      _error = null;
    });
    try {
      final report = await _api.arrears();
      if (!mounted) return;
      setState(() {
        _report = report;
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

  List<ArrearsRow> get _filtered {
    final rows = _report?.rows ?? const <ArrearsRow>[];
    if (_search.trim().isEmpty) return rows;
    final query = _search.toLowerCase();
    return rows
        .where(
          (row) =>
              row.name.toLowerCase().contains(query) ||
              (row.internetNumber ?? '').contains(query),
        )
        .toList(growable: false);
  }

  @override
  Widget build(BuildContext context) {
    final report = _report;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: const Text('Tunggakan'),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      body: _loading
          ? const LoadingView(message: 'Menghitung tunggakan...')
          : _error != null && report == null
          ? ErrorState(message: _error!, onRetry: _load)
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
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
                              child: const Text(
                                'Total Tunggakan',
                                style: TextStyle(
                                  fontSize: 10.5,
                                  fontWeight: FontWeight.w600,
                                  color: Colors.white,
                                ),
                              ),
                            ),
                            const Spacer(),
                            const Icon(
                              Icons.trending_down_rounded,
                              size: 18,
                              color: Colors.white,
                            ),
                          ],
                        ),
                        const SizedBox(height: 14),
                        Text(
                          Fmt.rupiah(report?.totalAmount ?? 0),
                          style: const TextStyle(
                            fontSize: 29,
                            height: 1.1,
                            fontWeight: FontWeight.w800,
                            letterSpacing: -1.1,
                            color: Colors.white,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '${report?.customerCount ?? 0} pelanggan memiliki tunggakan',
                          style: TextStyle(
                            fontSize: 11.5,
                            color: Colors.white.withValues(alpha: 0.86),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  SearchField(
                    hint: 'Cari pelanggan atau nomor internet...',
                    onChanged: (value) => setState(() => _search = value),
                  ),
                  const SizedBox(height: 14),
                  if (_filtered.isEmpty)
                    const AppCard(
                      child: EmptyState(
                        icon: Icons.verified_outlined,
                        title: 'Tidak ada tunggakan',
                        message: 'Semua tagihan pelanggan sudah lunas.',
                      ),
                    )
                  else
                    ..._filtered.map(
                      (row) => Padding(
                        padding: const EdgeInsets.only(bottom: 9),
                        child: AppCard(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => CustomerDetailScreen(
                                customerId: row.customerId,
                              ),
                            ),
                          ),
                          padding: const EdgeInsets.all(13),
                          child: Row(
                            children: [
                              AppAvatar(name: row.name, size: 42),
                              const SizedBox(width: 11),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      row.name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                        fontSize: 13.5,
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                                    const SizedBox(height: 2),
                                    Text(
                                      row.internetNumber ?? '-',
                                      style: const TextStyle(
                                        fontSize: 11.5,
                                        color: AppColors.inkMuted,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 8),
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.end,
                                children: [
                                  Text(
                                    Fmt.rupiah(row.amount),
                                    style: const TextStyle(
                                      fontSize: 13.5,
                                      fontWeight: FontWeight.w800,
                                      color: AppColors.red,
                                    ),
                                  ),
                                  const SizedBox(height: 3),
                                  const Text(
                                    'Tunggakan',
                                    style: TextStyle(
                                      fontSize: 10,
                                      color: AppColors.inkFaint,
                                    ),
                                  ),
                                ],
                              ),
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
