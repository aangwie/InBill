import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/formatters.dart';
import '../../models/models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../../widgets/item_cards.dart';
import 'invoice_detail_screen.dart';

class InvoicesScreen extends StatefulWidget {
  const InvoicesScreen({super.key});

  @override
  State<InvoicesScreen> createState() => _InvoicesScreenState();
}

class _InvoicesScreenState extends State<InvoicesScreen> {
  final List<Invoice> _items = [];
  final _searchController = TextEditingController();
  Timer? _debounce;

  late int _year;
  late int _month;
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
    ('unpaid', 'Belum Bayar'),
    ('overdue', 'Tunggakan'),
    ('paid', 'Lunas'),
  ];

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _year = now.year;
    _month = now.month;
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
      final result = await _api.invoices(
        year: _year,
        month: _month,
        status: _status,
        search: _search,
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

  void _changePeriod(int delta) {
    var month = _month + delta;
    var year = _year;
    if (month < 1) {
      month = 12;
      year--;
    } else if (month > 12) {
      month = 1;
      year++;
    }
    setState(() {
      _month = month;
      _year = year;
    });
    _load(reset: true);
  }

  void _setStatus(String value) {
    if (_status == value) return;
    setState(() => _status = value);
    _load(reset: true);
  }

  Future<void> _openDetail(Invoice invoice) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) =>
            InvoiceDetailScreen(invoiceId: invoice.id, initial: invoice),
      ),
    );
    if (changed == true) _load(reset: true);
  }

  Future<void> _generate() async {
    final result =
        await showAppSheet<({int month, int year, bool includeInactive})>(
          context,
          title: 'Buat tagihan periode',
          subtitle: 'Tagihan diterbitkan untuk pelanggan mitra Anda.',
          child: _GenerateForm(initialMonth: _month, initialYear: _year),
        );
    if (result == null || !mounted) return;

    try {
      final message = await _api.generateInvoices(
        year: result.year,
        month: result.month,
        includeInactive: result.includeInactive,
      );
      if (!mounted) return;
      setState(() {
        _month = result.month;
        _year = result.year;
      });
      _load(reset: true);
      showToast(context, message);
    } on ApiException catch (error) {
      if (!mounted) return;
      showToast(context, error.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final canManage = context.watch<AuthProvider>().can('invoices.manage');

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Tagihan'),
            Text(
              '${Fmt.period(_month, _year)} · $_total tagihan',
              style: const TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w400,
                color: AppColors.inkMuted,
              ),
            ),
          ],
        ),
        actions: [
          if (canManage)
            IconButton(
              tooltip: 'Buat tagihan',
              onPressed: _generate,
              icon: const Icon(Icons.add_card_rounded, size: 21),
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
            child: _PeriodBar(
              month: _month,
              year: _year,
              onPrev: () => _changePeriod(-1),
              onNext: () => _changePeriod(1),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: SearchField(
              hint: 'Cari nomor tagihan atau pelanggan...',
              controller: _searchController,
              onChanged: _onSearchChanged,
              onSubmitted: (value) {
                _search = value.trim();
                _load(reset: true);
              },
            ),
          ),
          const SizedBox(height: 10),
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
          Expanded(child: _buildList()),
        ],
      ),
    );
  }

  Widget _buildList() {
    if (_loading) return const LoadingView(message: 'Memuat tagihan...');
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
                  icon: Icons.receipt_long_outlined,
                  title: 'Tidak ada tagihan',
                  message: 'Belum ada tagihan pada periode dan filter ini.',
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
                  return _ListFooter(
                    hasMore: _page < _lastPage,
                    loading: _loadingMore,
                    onMore: _load,
                  );
                }
                final invoice = _items[index];
                return InvoiceCard(
                  invoice: invoice,
                  onTap: () => _openDetail(invoice),
                );
              },
            ),
    );
  }
}

class _PeriodBar extends StatelessWidget {
  const _PeriodBar({
    required this.month,
    required this.year,
    required this.onPrev,
    required this.onNext,
  });

  final int month;
  final int year;
  final VoidCallback onPrev;
  final VoidCallback onNext;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 5),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          IconButton(
            onPressed: onPrev,
            icon: const Icon(Icons.chevron_left_rounded, size: 20),
            color: AppColors.inkMuted,
            visualDensity: VisualDensity.compact,
          ),
          Expanded(
            child: Center(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(
                    Icons.calendar_month_outlined,
                    size: 16,
                    color: AppColors.red,
                  ),
                  const SizedBox(width: 7),
                  Text(
                    Fmt.period(month, year),
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
          ),
          IconButton(
            onPressed: onNext,
            icon: const Icon(Icons.chevron_right_rounded, size: 20),
            color: AppColors.inkMuted,
            visualDensity: VisualDensity.compact,
          ),
        ],
      ),
    );
  }
}

class _ListFooter extends StatelessWidget {
  const _ListFooter({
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
            'Semua tagihan sudah tampil',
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

class _GenerateForm extends StatefulWidget {
  const _GenerateForm({required this.initialMonth, required this.initialYear});

  final int initialMonth;
  final int initialYear;

  @override
  State<_GenerateForm> createState() => _GenerateFormState();
}

class _GenerateFormState extends State<_GenerateForm> {
  late int _month = widget.initialMonth;
  late int _year = widget.initialYear;
  bool _includeInactive = false;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppCard(
          color: AppColors.surfaceMuted,
          borderColor: AppColors.border,
          child: Row(
            children: [
              const Icon(
                Icons.info_outline_rounded,
                size: 17,
                color: AppColors.inkMuted,
              ),
              const SizedBox(width: 9),
              const Expanded(
                child: Text(
                  'Tagihan yang sudah ada pada periode tersebut tidak akan dibuat ganda.',
                  style: TextStyle(
                    fontSize: 11.5,
                    color: AppColors.inkMuted,
                    height: 1.4,
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        DropdownButtonFormField<int>(
          initialValue: _month,
          decoration: const InputDecoration(
            labelText: 'Bulan periode',
            prefixIcon: Icon(Icons.calendar_month_outlined, size: 19),
          ),
          items: List.generate(
            12,
            (index) => DropdownMenuItem(
              value: index + 1,
              child: Text(
                Fmt.monthsLong[index],
                style: const TextStyle(fontSize: 13),
              ),
            ),
          ),
          onChanged: (value) {
            if (value != null) setState(() => _month = value);
          },
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<int>(
          initialValue: _year,
          decoration: const InputDecoration(
            labelText: 'Tahun periode',
            prefixIcon: Icon(Icons.event_outlined, size: 19),
          ),
          items: List.generate(7, (index) {
            final year = DateTime.now().year - 3 + index;
            return DropdownMenuItem(
              value: year,
              child: Text('$year', style: const TextStyle(fontSize: 13)),
            );
          }),
          onChanged: (value) {
            if (value != null) setState(() => _year = value);
          },
        ),
        const SizedBox(height: 10),
        SwitchListTile.adaptive(
          contentPadding: EdgeInsets.zero,
          activeThumbColor: AppColors.red,
          value: _includeInactive,
          onChanged: (value) => setState(() => _includeInactive = value),
          title: const Text(
            'Sertakan pelanggan nonaktif',
            style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
          ),
          subtitle: const Text(
            'Biasanya tidak perlu. Aktifkan hanya untuk penagihan khusus.',
            style: TextStyle(fontSize: 11, color: AppColors.inkMuted),
          ),
        ),
        const SizedBox(height: 18),
        AppButton(
          label: 'Buat tagihan ${Fmt.period(_month, _year)}',
          icon: Icons.add_card_rounded,
          expanded: true,
          onPressed: () => Navigator.of(context).pop((
            month: _month,
            year: _year,
            includeInactive: _includeInactive,
          )),
        ),
        const SizedBox(height: 8),
        AppButton(
          label: 'Batal',
          variant: AppButtonVariant.ghost,
          expanded: true,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}
