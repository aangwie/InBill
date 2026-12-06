import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/formatters.dart';
import '../../models/models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../../widgets/item_cards.dart';
import '../invoices/invoice_detail_screen.dart';
import 'customer_form_screen.dart';

class CustomerDetailScreen extends StatefulWidget {
  const CustomerDetailScreen({
    super.key,
    required this.customerId,
    this.initial,
  });

  final int customerId;
  final Customer? initial;

  @override
  State<CustomerDetailScreen> createState() => _CustomerDetailScreenState();
}

class _CustomerDetailScreenState extends State<CustomerDetailScreen> {
  Customer? _customer;
  List<Invoice> _invoices = const [];
  bool _loading = true;
  bool _invoicesLoading = true;
  String? _error;
  bool _deleting = false;

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _customer = widget.initial;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _customer == null;
      _error = null;
    });
    try {
      final customer = await _api.customer(widget.customerId);
      if (!mounted) return;
      setState(() {
        _customer = customer;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.message;
      });
    }
    _loadInvoices();
  }

  Future<void> _loadInvoices() async {
    setState(() => _invoicesLoading = true);
    try {
      final now = DateTime.now();
      final result = await _api.invoices(
        customerId: widget.customerId,
        year: now.year,
        month: now.month,
        perPage: 50,
      );
      if (!mounted) return;
      setState(() {
        _invoices = result.data;
        _invoicesLoading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _invoicesLoading = false);
    }
  }

  Future<void> _edit(Customer customer) async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => CustomerFormScreen(customer: customer)),
    );
    if (saved == true) _load();
  }

  Future<void> _delete(Customer customer) async {
    final confirmed = await confirmDialog(
      context,
      title: 'Hapus pelanggan?',
      message:
          'Pelanggan "${customer.name}" beserta tagihan dan riwayat pembayarannya akan dihapus. Tindakan ini dapat dipulihkan oleh admin web, namun aplikasi tidak menampilkannya lagi.',
      confirmLabel: 'Hapus',
      destructive: true,
    );
    if (!confirmed || !mounted) return;

    setState(() => _deleting = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _api.deleteCustomer(customer.id);
      if (!mounted) return;
      Navigator.of(context).pop(true);
      messenger.showSnackBar(
        const SnackBar(content: Text('Pelanggan berhasil dihapus.')),
      );
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _deleting = false);
      showToast(context, error.message, error: true);
    }
  }

  Future<void> _openWhatsApp(String? raw) async {
    if (raw == null || raw.trim().isEmpty) {
      showToast(context, 'Nomor WhatsApp pelanggan belum diisi.', error: true);
      return;
    }
    var digits = raw.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.startsWith('0')) {
      digits = '62${digits.substring(1)}';
    } else if (digits.startsWith('8')) {
      digits = '62$digits';
    }
    final uri = Uri.parse('https://wa.me/$digits');
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      showToast(context, 'Tidak dapat membuka WhatsApp.', error: true);
    }
  }

  Future<void> _copy(String value, String label) async {
    await Clipboard.setData(ClipboardData(text: value));
    if (mounted) showToast(context, '$label disalin ke clipboard.');
  }

  @override
  Widget build(BuildContext context) {
    final canManage = context.watch<AuthProvider>().can('customers.manage');
    final customer = _customer;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: const Text('Detail Pelanggan'),
        actions: [
          if (customer != null && canManage)
            PopupMenuButton<String>(
              icon: const Icon(Icons.more_horiz_rounded),
              onSelected: (value) {
                if (value == 'edit') _edit(customer);
                if (value == 'delete') _delete(customer);
              },
              itemBuilder: (context) => const [
                PopupMenuItem(
                  value: 'edit',
                  child: Row(
                    children: [
                      Icon(Icons.edit_outlined, size: 18),
                      SizedBox(width: 10),
                      Text('Ubah pelanggan'),
                    ],
                  ),
                ),
                PopupMenuItem(
                  value: 'delete',
                  child: Row(
                    children: [
                      Icon(
                        Icons.delete_outline_rounded,
                        size: 18,
                        color: AppColors.danger,
                      ),
                      SizedBox(width: 10),
                      Text('Hapus', style: TextStyle(color: AppColors.danger)),
                    ],
                  ),
                ),
              ],
            ),
        ],
      ),
      body: _loading
          ? const LoadingView()
          : _error != null && customer == null
          ? ErrorState(message: _error!, onRetry: _load)
          : customer == null
          ? const EmptyState(title: 'Pelanggan tidak ditemukan')
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                children: [
                  _profileCard(customer),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: AppButton(
                          label: 'WhatsApp',
                          icon: Icons.chat_bubble_outline_rounded,
                          variant: AppButtonVariant.accent,
                          onPressed: () => _openWhatsApp(customer.whatsapp),
                        ),
                      ),
                      const SizedBox(width: 9),
                      Expanded(
                        child: AppButton(
                          label: 'Telepon',
                          icon: Icons.call_outlined,
                          variant: AppButtonVariant.outline,
                          onPressed: () {
                            if (customer.whatsapp == null ||
                                customer.whatsapp!.trim().isEmpty) {
                              showToast(
                                context,
                                'Nomor telepon belum diisi.',
                                error: true,
                              );
                              return;
                            }
                            launchUrl(Uri.parse('tel:${customer.whatsapp}'));
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  _section(
                    title: 'Paket & biaya',
                    icon: Icons.wifi_rounded,
                    children: [
                      InfoRow(
                        label: 'Paket internet',
                        value: customer.packageName ?? '-',
                      ),
                      InfoRow(
                        label: 'Biaya bulanan',
                        value: Fmt.rupiah(customer.monthlyFee),
                        valueColor: AppColors.red,
                      ),
                      InfoRow(
                        label: 'Tipe layanan',
                        value:
                            customer.serviceLabel ??
                            customer.serviceType ??
                            '-',
                      ),
                      InfoRow(
                        label: 'Router',
                        value: customer.routerName ?? 'Belum terhubung',
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  _section(
                    title: 'Kontak & alamat',
                    icon: Icons.contact_phone_outlined,
                    children: [
                      InfoRow(
                        label: 'WhatsApp',
                        value: customer.whatsapp ?? '-',
                      ),
                      InfoRow(label: 'Alamat', value: customer.address ?? '-'),
                      InfoRow(
                        label: 'Terdaftar',
                        value: Fmt.date(customer.createdAt),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  _section(
                    title: 'Jaringan MikroTik',
                    icon: Icons.router_outlined,
                    children: [
                      InfoRow(
                        label: 'Username',
                        value: customer.mikrotikUsername ?? '-',
                      ),
                      InfoRow(
                        label: 'Profil',
                        value: customer.mikrotikProfile ?? '-',
                      ),
                      InfoRow(
                        label: 'Alamat IP',
                        value: customer.ipAddress ?? '-',
                      ),
                      InfoRow(label: 'MAC', value: customer.macAddress ?? '-'),
                      InfoRow(
                        label: 'Endpoint router',
                        value: customer.routerEndpoint ?? '-',
                      ),
                    ],
                  ),
                  if ((customer.notes ?? '').trim().isNotEmpty) ...[
                    const SizedBox(height: 12),
                    _section(
                      title: 'Catatan',
                      icon: Icons.sticky_note_2_outlined,
                      children: [
                        Text(
                          customer.notes!,
                          style: const TextStyle(
                            fontSize: 12.5,
                            color: AppColors.inkMuted,
                            height: 1.5,
                          ),
                        ),
                      ],
                    ),
                  ],
                  const SizedBox(height: 18),
                  SectionHeader(
                    title: 'Tagihan periode ini',
                    subtitle: Fmt.period(
                      DateTime.now().month,
                      DateTime.now().year,
                    ),
                  ),
                  if (_invoicesLoading)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 24),
                      child: LoadingView(message: 'Memuat tagihan...'),
                    )
                  else if (_invoices.isEmpty)
                    const AppCard(
                      child: EmptyState(
                        icon: Icons.receipt_long_outlined,
                        title: 'Belum ada tagihan',
                        message: 'Tagihan pelanggan pada periode ini belum diterbitkan.',
                      ),
                    )
                  else
                    ..._invoices.map(
                      (invoice) => Padding(
                        padding: const EdgeInsets.only(bottom: 9),
                        child: InvoiceCard(
                          invoice: invoice,
                          showCustomer: false,
                          onTap: () async {
                            await Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) =>
                                    InvoiceDetailScreen(invoiceId: invoice.id),
                              ),
                            );
                            _loadInvoices();
                          },
                        ),
                      ),
                    ),
                  const SizedBox(height: 10),
                  AppButton(
                    label: 'Salin nomor internet',
                    icon: Icons.copy_all_outlined,
                    variant: AppButtonVariant.ghost,
                    expanded: true,
                    onPressed: customer.internetNumber == null
                        ? null
                        : () =>
                              _copy(customer.internetNumber!, 'Nomor internet'),
                  ),
                  if (canManage) ...[
                    const SizedBox(height: 8),
                    AppButton(
                      label: _deleting ? 'Menghapus...' : 'Hapus pelanggan',
                      icon: Icons.delete_outline_rounded,
                      variant: AppButtonVariant.danger,
                      expanded: true,
                      loading: _deleting,
                      onPressed: () => _delete(customer),
                    ),
                  ],
                ],
              ),
            ),
    );
  }

  Widget _profileCard(Customer customer) {
    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        children: [
          Row(
            children: [
              AppAvatar(name: customer.name, size: 56),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      customer.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.3,
                        height: 1.2,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Row(
                      children: [
                        StatusBadge.customer(customer.status),
                        const SizedBox(width: 6),
                        Flexible(
                          child: Text(
                            customer.internetNumber ?? '-',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 11.5,
                              color: AppColors.inkMuted,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          const Divider(height: 1),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: LabelValue(
                  label: 'Biaya bulanan',
                  value: Fmt.rupiah(customer.monthlyFee),
                  valueColor: AppColors.red,
                ),
              ),
              Container(width: 1, height: 30, color: AppColors.border),
              const SizedBox(width: 14),
              Expanded(
                child: LabelValue(
                  label: 'Layanan',
                  value: customer.serviceLabel ?? '-',
                ),
              ),
              Container(width: 1, height: 30, color: AppColors.border),
              const SizedBox(width: 14),
              Expanded(
                child: LabelValue(
                  label: 'Paket',
                  value: customer.packageName ?? '-',
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _section({
    required String title,
    required IconData icon,
    required List<Widget> children,
  }) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, size: 16, color: AppColors.red),
              const SizedBox(width: 7),
              Text(
                title,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
          const SizedBox(height: 5),
          ...children,
        ],
      ),
    );
  }
}
