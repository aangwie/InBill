import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../models/models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../../widgets/item_cards.dart';
import '../customers/customer_detail_screen.dart';
import '../payments/payment_detail_screen.dart';

class InvoiceDetailScreen extends StatefulWidget {
  const InvoiceDetailScreen({super.key, required this.invoiceId, this.initial});

  final int invoiceId;
  final Invoice? initial;

  @override
  State<InvoiceDetailScreen> createState() => _InvoiceDetailScreenState();
}

class _InvoiceDetailScreenState extends State<InvoiceDetailScreen> {
  Invoice? _invoice;
  List<Payment> _payments = const [];
  bool _loading = true;
  bool _paymentsLoading = true;
  String? _error;
  bool _busy = false;

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _invoice = widget.initial;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _invoice == null;
      _error = null;
    });
    try {
      final invoice = await _api.invoice(widget.invoiceId);
      if (!mounted) return;
      setState(() {
        _invoice = invoice;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.message;
      });
    }
    _loadPayments();
  }

  Future<void> _loadPayments() async {
    setState(() => _paymentsLoading = true);
    try {
      final result = await _api.payments(
        invoiceId: widget.invoiceId,
        perPage: 50,
      );
      if (!mounted) return;
      setState(() {
        _payments = result.data;
        _paymentsLoading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _paymentsLoading = false);
    }
  }

  Future<void> _recordPayment() async {
    final invoice = _invoice;
    if (invoice == null) return;
    final payment = await showAppSheet<Payment>(
      context,
      title: 'Catat pembayaran',
      subtitle:
          '${invoice.customerName ?? 'Pelanggan'} · ${invoice.periodLabel}',
      child: _RecordPaymentSheet(invoice: invoice),
    );
    if (payment != null && mounted) {
      showToast(context, 'Pembayaran berhasil dicatat.');
      _load();
    }
  }

  Future<void> _markPaid() async {
    final invoice = _invoice;
    if (invoice == null) return;
    final ok = await confirmDialog(
      context,
      title: 'Tandai lunas?',
      message:
          'Tagihan ${invoice.invoiceNumber} akan ditandai lunas dan tercatat sebagai pembayaran tunai sebesar ${Fmt.rupiah(invoice.outstandingAmount)}.',
      confirmLabel: 'Tandai lunas',
    );
    if (!ok || !mounted) return;

    setState(() => _busy = true);
    try {
      await _api.payInvoice(invoice.id);
      if (!mounted) return;
      showToast(context, 'Tagihan ditandai lunas.');
      _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      showToast(context, error.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _charge() async {
    final invoice = _invoice;
    if (invoice == null) return;
    final payment = await showAppSheet<Payment>(
      context,
      title: 'Buat pembayaran gateway',
      subtitle: 'Pilih QRIS atau Virtual Account untuk pelanggan.',
      child: _ChargeSheet(invoice: invoice),
    );
    if (payment != null && mounted) {
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) =>
              PaymentDetailScreen(paymentId: payment.id, initial: payment),
        ),
      );
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final invoice = _invoice;
    final canRecord = auth.can('payments.manage');
    final canGateway = auth.can('payments.gateway');

    final showBottomBar =
        invoice != null && !invoice.isPaid && (canRecord || canGateway);

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: const Text('Detail Tagihan'),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      bottomNavigationBar: showBottomBar
          ? SafeArea(
              top: false,
              child: Container(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                decoration: const BoxDecoration(
                  color: AppColors.surface,
                  border: Border(top: BorderSide(color: AppColors.border)),
                ),
                child: Row(
                  children: [
                    if (canGateway) ...[
                      Expanded(
                        child: AppButton(
                          label: 'QRIS / VA',
                          icon: Icons.qr_code_2_rounded,
                          variant: AppButtonVariant.outline,
                          onPressed: _busy ? null : _charge,
                        ),
                      ),
                      const SizedBox(width: 9),
                    ],
                    if (canRecord)
                      Expanded(
                        flex: canGateway ? 1 : 2,
                        child: AppButton(
                          label: 'Catat Bayar',
                          icon: Icons.add_card_rounded,
                          loading: _busy,
                          onPressed: _busy ? null : _recordPayment,
                        ),
                      ),
                  ],
                ),
              ),
            )
          : null,
      body: _loading
          ? const LoadingView()
          : _error != null && invoice == null
          ? ErrorState(message: _error!, onRetry: _load)
          : invoice == null
          ? const EmptyState(title: 'Tagihan tidak ditemukan')
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                children: [
                  _summaryCard(invoice),
                  const SizedBox(height: 12),
                  _breakdownCard(invoice),
                  const SizedBox(height: 12),
                  _detailCard(invoice),
                  if (invoice.customerId != null) ...[
                    const SizedBox(height: 12),
                    _customerCard(invoice),
                  ],
                  const SizedBox(height: 18),
                  SectionHeader(
                    title: 'Riwayat pembayaran',
                    subtitle: '${_payments.length} transaksi untuk tagihan ini',
                  ),
                  if (_paymentsLoading)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 22),
                      child: LoadingView(message: 'Memuat pembayaran...'),
                    )
                  else if (_payments.isEmpty)
                    const AppCard(
                      child: EmptyState(
                        icon: Icons.payments_outlined,
                        title: 'Belum ada pembayaran',
                        message: 'Pembayaran yang dicatat akan muncul di sini.',
                      ),
                    )
                  else
                    ..._payments.map(
                      (payment) => Padding(
                        padding: const EdgeInsets.only(bottom: 9),
                        child: PaymentCard(
                          payment: payment,
                          onTap: () async {
                            await Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => PaymentDetailScreen(
                                  paymentId: payment.id,
                                  initial: payment,
                                ),
                              ),
                            );
                            _loadPayments();
                          },
                        ),
                      ),
                    ),
                  if (!invoice.isPaid) ...[
                    const SizedBox(height: 8),
                    if (canRecord)
                      AppButton(
                        label: 'Tandai lunas (tunai)',
                        icon: Icons.check_circle_outline_rounded,
                        variant: AppButtonVariant.outline,
                        expanded: true,
                        loading: _busy,
                        onPressed: _busy ? null : _markPaid,
                      ),
                  ],
                ],
              ),
            ),
    );
  }

  Widget _summaryCard(Invoice invoice) {
    final overdue = invoice.status == 'overdue';
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: invoice.isPaid
            ? const LinearGradient(
                colors: [Color(0xFF166534), Color(0xFF15803D)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              )
            : overdue
            ? AppColors.gradientBrand
            : const LinearGradient(
                colors: [Color(0xFF1F2937), Color(0xFF111827)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
        borderRadius: BorderRadius.circular(AppTheme.radiusLg),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.12),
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
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  invoice.periodLabel,
                  style: const TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w600,
                    color: Colors.white,
                  ),
                ),
              ),
              const Spacer(),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  invoice.statusLabel,
                  style: const TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w700,
                    color: Colors.white,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            invoice.isPaid ? 'Total dibayar' : 'Sisa tagihan',
            style: TextStyle(
              fontSize: 11.5,
              color: Colors.white.withValues(alpha: 0.8),
            ),
          ),
          const SizedBox(height: 3),
          Text(
            Fmt.rupiah(
              invoice.isPaid ? invoice.totalAmount : invoice.outstandingAmount,
            ),
            style: const TextStyle(
              fontSize: 30,
              height: 1.1,
              fontWeight: FontWeight.w800,
              letterSpacing: -1.2,
              color: Colors.white,
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              const Icon(
                Icons.person_outline_rounded,
                size: 14,
                color: Colors.white70,
              ),
              const SizedBox(width: 5),
              Expanded(
                child: Text(
                  invoice.customerName ?? '-',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w600,
                    color: Colors.white,
                  ),
                ),
              ),
              if (!invoice.isPaid)
                Text(
                  Fmt.dueLabel(invoice.dueDate),
                  style: TextStyle(
                    fontSize: 10.5,
                    color: Colors.white.withValues(alpha: 0.82),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 12),
          ClipRRect(
            borderRadius: BorderRadius.circular(999),
            child: LinearProgressIndicator(
              value: invoice.totalAmount <= 0
                  ? 0
                  : (invoice.paidAmount / invoice.totalAmount).clamp(0, 1),
              minHeight: 6,
              backgroundColor: Colors.white.withValues(alpha: 0.2),
              valueColor: const AlwaysStoppedAnimation(Colors.white),
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Text(
                'Dibayar ${Fmt.rupiah(invoice.paidAmount)}',
                style: TextStyle(
                  fontSize: 10.5,
                  color: Colors.white.withValues(alpha: 0.85),
                ),
              ),
              const Spacer(),
              Text(
                'Total ${Fmt.rupiah(invoice.totalAmount)}',
                style: const TextStyle(
                  fontSize: 10.5,
                  fontWeight: FontWeight.w600,
                  color: Colors.white,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _breakdownCard(Invoice invoice) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(Icons.calculate_outlined, size: 16, color: AppColors.red),
              SizedBox(width: 7),
              Text(
                'Rincian tagihan',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
              ),
            ],
          ),
          const SizedBox(height: 8),
          _amountRow('Biaya bulanan', invoice.baseAmount),
          if (invoice.arrearsAmount > 0)
            _amountRow('Tunggakan sebelumnya', invoice.arrearsAmount),
          const Divider(height: 18),
          _amountRow('Total tagihan', invoice.totalAmount, bold: true),
          _amountRow(
            'Sudah dibayar',
            invoice.paidAmount,
            color: AppColors.success,
          ),
          _amountRow(
            'Sisa',
            invoice.outstandingAmount,
            bold: true,
            color: invoice.outstandingAmount > 0
                ? AppColors.red
                : AppColors.success,
          ),
        ],
      ),
    );
  }

  Widget _amountRow(
    String label,
    double amount, {
    bool bold = false,
    Color? color,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: TextStyle(
                fontSize: 12,
                color: bold ? AppColors.ink : AppColors.inkMuted,
                fontWeight: bold ? FontWeight.w700 : FontWeight.w500,
              ),
            ),
          ),
          Text(
            Fmt.rupiah(amount),
            style: TextStyle(
              fontSize: bold ? 13.5 : 12.5,
              fontWeight: bold ? FontWeight.w800 : FontWeight.w600,
              color: color ?? AppColors.ink,
            ),
          ),
        ],
      ),
    );
  }

  Widget _detailCard(Invoice invoice) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(Icons.info_outline_rounded, size: 16, color: AppColors.red),
              SizedBox(width: 7),
              Text(
                'Informasi tagihan',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
              ),
            ],
          ),
          const SizedBox(height: 5),
          InfoRow(label: 'Nomor tagihan', value: invoice.invoiceNumber),
          InfoRow(label: 'Periode', value: invoice.periodLabel),
          InfoRow(label: 'Jatuh tempo', value: Fmt.dateOnly(invoice.dueDate)),
          InfoRow(label: 'Diterbitkan', value: Fmt.date(invoice.issuedAt)),
          if (invoice.paidAt != null)
            InfoRow(
              label: 'Dibayar pada',
              value: Fmt.dateTime(invoice.paidAt),
              valueColor: AppColors.success,
            ),
          if ((invoice.daysLate ?? 0) > 0)
            InfoRow(
              label: 'Keterlambatan',
              value: '${invoice.daysLate} hari',
              valueColor: AppColors.danger,
            ),
        ],
      ),
    );
  }

  Widget _customerCard(Invoice invoice) {
    return AppCard(
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => CustomerDetailScreen(customerId: invoice.customerId!),
        ),
      ),
      child: Row(
        children: [
          AppAvatar(name: invoice.customerName ?? '?', size: 42),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  invoice.customerName ?? '-',
                  style: const TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  invoice.customerNumber ?? '-',
                  style: const TextStyle(
                    fontSize: 11.5,
                    color: AppColors.inkMuted,
                  ),
                ),
              ],
            ),
          ),
          const Text(
            'Lihat pelanggan',
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: AppColors.red,
            ),
          ),
          const Icon(
            Icons.chevron_right_rounded,
            size: 18,
            color: AppColors.inkFaint,
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------ Record sheet
class _RecordPaymentSheet extends StatefulWidget {
  const _RecordPaymentSheet({required this.invoice});

  final Invoice invoice;

  @override
  State<_RecordPaymentSheet> createState() => _RecordPaymentSheetState();
}

class _RecordPaymentSheetState extends State<_RecordPaymentSheet> {
  late final TextEditingController _amount = TextEditingController(
    text: widget.invoice.outstandingAmount.toStringAsFixed(0),
  );
  final _notes = TextEditingController();
  final _picker = ImagePicker();

  String _method = 'cash';
  XFile? _proof;
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _amount.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _pickProof() async {
    try {
      final picked = await _picker.pickImage(
        source: ImageSource.gallery,
        imageQuality: 72,
        maxWidth: 1600,
      );
      if (picked != null && mounted) setState(() => _proof = picked);
    } catch (_) {
      if (mounted) {
        showToast(context, 'Tidak dapat membuka galeri.', error: true);
      }
    }
  }

  Future<void> _submit() async {
    final amount = double.tryParse(_amount.text.trim()) ?? 0;
    if (amount <= 0) {
      setState(() => _error = 'Nominal pembayaran harus lebih dari nol.');
      return;
    }
    if (amount > widget.invoice.outstandingAmount + 0.01) {
      setState(() => _error = 'Nominal melebihi sisa tagihan.');
      return;
    }
    if (_method == 'manual_transfer' && _proof == null) {
      setState(() => _error = 'Bukti transfer wajib diunggah.');
      return;
    }

    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      final payment = await context.read<ApiService>().recordPayment(
        invoiceId: widget.invoice.id,
        method: _method,
        amount: amount,
        notes: _notes.text,
        proofPath: _proof?.path,
      );
      if (!mounted) return;
      Navigator.of(context).pop(payment);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = error.firstError() ?? error.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = 'Gagal mencatat pembayaran.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_error != null) ...[
          _SheetError(message: _error!),
          const SizedBox(height: 12),
        ],
        Row(
          children: [
            Expanded(
              child: _MethodTile(
                label: 'Tunai',
                icon: Icons.payments_outlined,
                selected: _method == 'cash',
                onTap: () => setState(() => _method = 'cash'),
              ),
            ),
            const SizedBox(width: 9),
            Expanded(
              child: _MethodTile(
                label: 'Transfer',
                icon: Icons.account_balance_outlined,
                selected: _method == 'manual_transfer',
                onTap: () => setState(() => _method = 'manual_transfer'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),
        TextField(
          controller: _amount,
          keyboardType: TextInputType.number,
          style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
          decoration: const InputDecoration(
            labelText: 'Nominal pembayaran',
            prefixText: 'Rp ',
            prefixIcon: Icon(Icons.payments_outlined, size: 19),
            helperText: 'Isi sesuai uang yang diterima',
            helperStyle: TextStyle(fontSize: 10.5),
          ),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _notes,
          maxLines: 2,
          style: const TextStyle(fontSize: 13),
          decoration: const InputDecoration(
            labelText: 'Catatan (opsional)',
            hintText: 'Contoh: dibayar tunai di kantor',
            prefixIcon: Icon(Icons.sticky_note_2_outlined, size: 19),
          ),
        ),
        const SizedBox(height: 14),
        _proofPicker(),
        const SizedBox(height: 18),
        AppButton(
          label: 'Simpan pembayaran',
          icon: Icons.check_rounded,
          expanded: true,
          loading: _saving,
          onPressed: _submit,
        ),
        const SizedBox(height: 8),
        AppButton(
          label: 'Batal',
          variant: AppButtonVariant.ghost,
          expanded: true,
          onPressed: _saving ? null : () => Navigator.of(context).pop(),
        ),
      ],
    );
  }

  Widget _proofPicker() {
    final required = _method == 'manual_transfer';
    return AppCard(
      padding: const EdgeInsets.all(12),
      color: AppColors.surfaceMuted,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.attach_file_rounded,
                size: 16,
                color: AppColors.inkMuted,
              ),
              const SizedBox(width: 6),
              Text(
                required
                    ? 'Bukti transfer (wajib)'
                    : 'Bukti pembayaran (opsional)',
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          if (_proof != null)
            Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(8),
                  child: Image.file(
                    File(_proof!.path),
                    width: 52,
                    height: 52,
                    fit: BoxFit.cover,
                    errorBuilder: (_, _, _) => Container(
                      width: 52,
                      height: 52,
                      color: AppColors.border,
                      child: const Icon(Icons.image_outlined, size: 20),
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    _proof!.name,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppColors.inkMuted,
                    ),
                  ),
                ),
                IconButton(
                  onPressed: () => setState(() => _proof = null),
                  icon: const Icon(Icons.close_rounded, size: 18),
                  color: AppColors.danger,
                ),
              ],
            )
          else
            AppButton(
              label: 'Pilih foto bukti',
              icon: Icons.photo_library_outlined,
              variant: AppButtonVariant.outline,
              small: true,
              onPressed: _pickProof,
            ),
        ],
      ),
    );
  }
}

class _MethodTile extends StatelessWidget {
  const _MethodTile({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 13),
        decoration: BoxDecoration(
          color: selected ? AppColors.redSoft : AppColors.surface,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: selected
                ? AppColors.red.withValues(alpha: 0.4)
                : AppColors.border,
            width: selected ? 1.4 : 1,
          ),
        ),
        child: Column(
          children: [
            Icon(
              icon,
              size: 20,
              color: selected ? AppColors.red : AppColors.inkMuted,
            ),
            const SizedBox(height: 4),
            Text(
              label,
              style: TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: selected ? AppColors.red : AppColors.inkMuted,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _SheetError extends StatelessWidget {
  const _SheetError({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(11),
      decoration: BoxDecoration(
        color: AppColors.dangerSoft,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AppColors.danger.withValues(alpha: 0.2)),
      ),
      child: Text(
        message,
        style: const TextStyle(
          fontSize: 11.5,
          color: Color(0xFF991B1B),
          height: 1.4,
        ),
      ),
    );
  }
}

// ------------------------------------------------------------ Charge sheet
class _ChargeSheet extends StatefulWidget {
  const _ChargeSheet({required this.invoice});

  final Invoice invoice;

  @override
  State<_ChargeSheet> createState() => _ChargeSheetState();
}

class _ChargeSheetState extends State<_ChargeSheet> {
  late Future<ChannelInfo> _future;
  String? _selected;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _future = context.read<ApiService>().paymentChannels();
  }

  Future<void> _submit() async {
    final channel = _selected;
    if (channel == null) {
      setState(() => _error = 'Pilih kanal pembayaran terlebih dahulu.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final payment = await context.read<ApiService>().chargeInvoice(
        invoiceId: widget.invoice.id,
        channel: channel,
      );
      if (!mounted) return;
      Navigator.of(context).pop(payment);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = error.message;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<ChannelInfo>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Padding(
            padding: EdgeInsets.symmetric(vertical: 30),
            child: LoadingView(message: 'Memuat kanal pembayaran...'),
          );
        }
        if (snapshot.hasError) {
          final error = snapshot.error;
          return ErrorState(
            message: error is ApiException
                ? error.message
                : 'Kanal pembayaran tidak dapat dimuat.',
          );
        }
        final info = snapshot.data;
        final channels = info?.channels ?? const <PaymentChannel>[];
        if (channels.isEmpty) {
          return const EmptyState(
            icon: Icons.qr_code_2_rounded,
            title: 'Belum ada kanal aktif',
            message: 'Aktifkan payment gateway pada Web Admin terlebih dahulu.',
          );
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null) ...[
              _SheetError(message: _error!),
              const SizedBox(height: 12),
            ],
            AppCard(
              color: AppColors.surfaceMuted,
              child: Row(
                children: [
                  const Icon(
                    Icons.hub_outlined,
                    size: 17,
                    color: AppColors.inkMuted,
                  ),
                  const SizedBox(width: 9),
                  Expanded(
                    child: Text(
                      'Provider aktif: ${(info?.provider ?? '-').toUpperCase()}',
                      style: const TextStyle(
                        fontSize: 11.5,
                        color: AppColors.inkMuted,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            ...channels.map((channel) {
              final selected = _selected == channel.value;
              return Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: InkWell(
                  onTap: () => setState(() => _selected = channel.value),
                  borderRadius: BorderRadius.circular(12),
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 13,
                    ),
                    decoration: BoxDecoration(
                      color: selected
                          ? AppColors.orangeSoft
                          : AppColors.surface,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(
                        color: selected
                            ? AppColors.orange.withValues(alpha: 0.45)
                            : AppColors.border,
                        width: selected ? 1.4 : 1,
                      ),
                    ),
                    child: Row(
                      children: [
                        Icon(
                          channel.value == 'qris'
                              ? Icons.qr_code_2_rounded
                              : Icons.account_balance_outlined,
                          size: 19,
                          color: selected
                              ? AppColors.orange
                              : AppColors.inkMuted,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            channel.label,
                            style: TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                              color: selected
                                  ? const Color(0xFF9A3412)
                                  : AppColors.ink,
                            ),
                          ),
                        ),
                        Icon(
                          selected
                              ? Icons.radio_button_checked_rounded
                              : Icons.radio_button_off_rounded,
                          size: 18,
                          color: selected
                              ? AppColors.orange
                              : AppColors.inkFaint,
                        ),
                      ],
                    ),
                  ),
                ),
              );
            }),
            const SizedBox(height: 8),
            AppButton(
              label: 'Buat pembayaran',
              icon: Icons.bolt_rounded,
              variant: AppButtonVariant.accent,
              expanded: true,
              loading: _saving,
              onPressed: _submit,
            ),
          ],
        );
      },
    );
  }
}
