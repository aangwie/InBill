import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../models/models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../../widgets/item_cards.dart';
import 'customer_detail_screen.dart';
import 'customer_form_screen.dart';

class CustomersScreen extends StatefulWidget {
  const CustomersScreen({super.key});

  @override
  State<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends State<CustomersScreen> {
  final _searchController = TextEditingController();
  Timer? _debounce;

  final List<Customer> _items = [];
  String _status = '';
  String _search = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;

  static const _statusFilters = [
    ('', 'Semua'),
    ('active', 'Aktif'),
    ('isolated', 'Terisolir'),
    ('inactive', 'Nonaktif'),
    ('stopped', 'Berhenti'),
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
      final result = await _api.customers(
        search: _search,
        status: _status,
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
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadingMore = false;
        _error = 'Gagal memuat pelanggan.';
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

  void _setStatus(String value) {
    if (_status == value) return;
    setState(() => _status = value);
    _load(reset: true);
  }

  Future<void> _openDetail(Customer customer) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) =>
            CustomerDetailScreen(customerId: customer.id, initial: customer),
      ),
    );
    if (changed == true) _load(reset: true);
  }

  Future<void> _openForm([Customer? customer]) async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => CustomerFormScreen(customer: customer)),
    );
    if (saved == true) {
      _load(reset: true);
      if (mounted) {
        showToast(
          context,
          customer == null
              ? 'Pelanggan berhasil ditambahkan.'
              : 'Pelanggan diperbarui.',
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final canManage = context.watch<AuthProvider>().can('customers.manage');

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Pelanggan'),
            Text(
              _total == 0 ? 'Daftar pelanggan mitra' : '$_total pelanggan',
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
            tooltip: 'Muat ulang',
            onPressed: () => _load(reset: true),
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      floatingActionButton: canManage
          ? FloatingActionButton.extended(
              onPressed: () => _openForm(),
              backgroundColor: AppColors.red,
              foregroundColor: Colors.white,
              elevation: 2,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(14),
              ),
              icon: const Icon(Icons.person_add_alt_1_rounded, size: 19),
              label: const Text(
                'Tambah',
                style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
              ),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 2, 16, 10),
            child: SearchField(
              hint: 'Cari nama, nomor, WhatsApp, IP...',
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
                  onSelected: (_) => _setStatus(item.$1),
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
          Expanded(child: _buildList(canManage)),
        ],
      ),
    );
  }

  Widget _buildList(bool canManage) {
    if (_loading) return const LoadingView(message: 'Memuat pelanggan...');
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
                  icon: Icons.people_outline_rounded,
                  title: 'Pelanggan tidak ditemukan',
                  message: 'Ubah kata kunci pencarian atau tambahkan pelanggan baru.',
                ),
              ],
            )
          : ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 100),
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
                final customer = _items[index];
                return CustomerCard(
                  customer: customer,
                  onTap: () => _openDetail(customer),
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
            'Semua pelanggan sudah tampil',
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
