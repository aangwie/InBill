import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../models/models.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../../widgets/item_cards.dart';
import 'payment_detail_screen.dart';

class PaymentsScreen extends StatefulWidget {
  const PaymentsScreen({super.key});

  @override
  State<PaymentsScreen> createState() => _PaymentsScreenState();
}

class _PaymentsScreenState extends State<PaymentsScreen> {
  final List<Payment> _items = [];
  final _searchController = TextEditingController();
  Timer? _debounce;

  String _status = '';
  String _method = '';
  String _search = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;

  static const _statusFilters = [
    ('', 'Semua'),
    ('paid', 'Berhasil'),
    ('pending', 'Menunggu'),
    ('expired', 'Kedaluwarsa'),
    ('failed', 'Gagal'),
  ];

  static const _methods = [
    ('', 'Semua metode'),
    ('cash', 'Tunai'),
    ('manual_transfer', 'Transfer'),
    ('payment_gateway', 'Gateway'),
  ];

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _load(reset: true);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _load({bool reset = false}) async {
    if (reset) {
      setState(() {
        _loading = true;
        _error = null;
        _page = 1;
      });
    } else {
      if (_loadingMore || _page >= _lastPage) return;
      setState(() => _loadingMore = true);
    }

    try {
      final result = await _api.payments(
        search: _search,
        status: _status,
        method: _method,
        page: reset ? 1 : _page + 1,
      );
      if (!mounted) return;
      setState(() {
        if (reset) _items.clear();
        _items.addAll(result.data);
        _page = result.currentPage;
        _lastPage = result.lastPage;
        _total = result.total;
        _loading = false;
        _loadingMore = false;
        _error = null;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadingMore = false;
        _error = error.message;
      });
    }
  }

  void _onSearchChanged(String value) {
    _search = value.trim();
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      _load(reset: true);
    });
  }

  Future<void> _openDetail(Payment payment) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) =>
            PaymentDetailScreen(paymentId: payment.id, initial: payment),
      ),
    );
    _load(reset: true);
  }

  Future<void> _openMethodFilter() async {
    final selected = await showAppSheet<String>(
      context,
      title: 'Filter metode',
      subtitle: 'Pilih metode pembayaran yang ingin ditampilkan.',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: _methods
            .map(
              (item) => Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: InkWell(
                  onTap: () => Navigator.of(context).pop(item.$1),
                  borderRadius: BorderRadius.circular(12),
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 14,
                    ),
                    decoration: BoxDecoration(
                      color: _method == item.$1
                          ? AppColors.redSoft
                          : AppColors.surface,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(
                        color: _method == item.$1
                            ? AppColors.red.withValues(alpha: 0.35)
                            : AppColors.border,
                      ),
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            item.$2,
                            style: TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: _method == item.$1
                                  ? AppColors.red
                                  : AppColors.ink,
                            ),
                          ),
                        ),
                        if (_method == item.$1)
                          const Icon(
                            Icons.check_circle_rounded,
                            size: 18,
                            color: AppColors.red,
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            )
            .toList(),
      ),
    );
    if (selected != null) {
      setState(() => _method = selected);
      _load(reset: true);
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
            const Text('Kas Masuk'),
            Text(
              '$_total transaksi tercatat',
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
            tooltip: 'Filter metode',
            onPressed: _openMethodFilter,
            icon: Icon(
              _method.isEmpty
                  ? Icons.filter_list_rounded
                  : Icons.filter_list_off_rounded,
              size: 21,
            ),
          ),
          IconButton(
            tooltip: 'Muat ulang',
            onPressed: () => _load(reset: true),
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 2, 16, 10),
            child: SearchField(
              hint: 'Cari nomor pembayaran atau pelanggan...',
              controller: _searchController,
              onChanged: _onSearchChanged,
              onSubmitted: (value) {
                _search = value.trim();
                _load(reset: true);
              },
            ),
          ),
          SizedBox(
            height: 38,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              itemCount: _statusFilters.length,
              separatorBuilder: (_, _) => const SizedBox(width: 7),
              itemBuilder: (context, index) {
                final item = _statusFilters[index];
                final selected = _status == item.$1;
                return ChoiceChip(
                  label: Text(item.$2),
                  selected: selected,
                  onSelected: (_) {
                    setState(() => _status = item.$1);
                    _load(reset: true);
                  },
                  labelStyle: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: selected ? AppColors.red : AppColors.inkMuted,
                  ),
                  side: BorderSide(
                    color: selected
                        ? AppColors.red.withValues(alpha: 0.3)
                        : AppColors.border,
                  ),
                  backgroundColor: AppColors.surface,
                  selectedColor: AppColors.redSoft,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(999),
                  ),
                  showCheckmark: false,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 13,
                    vertical: 6,
                  ),
                );
              },
            ),
          ),
          const SizedBox(height: 6),
          Expanded(child: _buildList()),
        ],
      ),
    );
  }

  Widget _buildList() {
    if (_loading) return const LoadingView(message: 'Memuat pembayaran...');
    if (_error != null) {
      return ErrorState(message: _error!, onRetry: () => _load(reset: true));
    }

    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: _items.isEmpty
          ? ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: const [
                SizedBox(height: 60),
                EmptyState(
                  icon: Icons.payments_outlined,
                  title: 'Belum ada pembayaran',
                  message: 'Pembayaran tunai, transfer, dan gateway akan tampil di sini.',
                ),
              ],
            )
          : ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 28),
              itemCount: _items.length + 1,
              separatorBuilder: (_, _) => const SizedBox(height: 9),
              itemBuilder: (context, index) {
                if (index == _items.length) {
                  return _Footer(
                    hasMore: _page < _lastPage,
                    loading: _loadingMore,
                    onMore: _load,
                  );
                }
                final payment = _items[index];
                return PaymentCard(
                  payment: payment,
                  onTap: () => _openDetail(payment),
                );
              },
            ),
    );
  }
}

class _Footer extends StatelessWidget {
  const _Footer({
    required this.hasMore,
    required this.loading,
    required this.onMore,
  });

  final bool hasMore;
  final bool loading;
  final VoidCallback onMore;

  @override
  Widget build(BuildContext context) {
    if (!hasMore) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 14),
        child: Center(
          child: Text(
            'Semua transaksi sudah tampil',
            style: TextStyle(fontSize: 10.5, color: AppColors.inkFaint),
          ),
        ),
      );
    }
    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: AppButton(
        label: loading ? 'Memuat...' : 'Muat lebih banyak',
        variant: AppButtonVariant.outline,
        expanded: true,
        loading: loading,
        onPressed: onMore,
      ),
    );
  }
}
