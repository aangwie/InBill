import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../models/models.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';
import '../customers/customer_detail_screen.dart';
import '../invoices/invoice_detail_screen.dart';

class PaymentDetailScreen extends StatefulWidget {
  const PaymentDetailScreen({super.key, required this.paymentId, this.initial});

  final int paymentId;
  final Payment? initial;

  @override
  State<PaymentDetailScreen> createState() => _PaymentDetailScreenState();
}

class _PaymentDetailScreenState extends State<PaymentDetailScreen> {
  Payment? _payment;
  bool _loading = true;
  String? _error;

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    _payment = widget.initial;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _payment == null;
      _error = null;
    });
    try {
      final payment = await _api.payment(widget.paymentId);
      if (!mounted) return;
      setState(() {
        _payment = payment;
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

  Future<void> _copy(String value, String label) async {
    await Clipboard.setData(ClipboardData(text: value));
    if (mounted) showToast(context, '$label disalin.');
  }

  Future<void> _openUrl(String? url) async {
    if (url == null || url.isEmpty) return;
    final ok = await launchUrl(
      Uri.parse(url),
      mode: LaunchMode.externalApplication,
    );
    if (!ok && mounted) {
      showToast(context, 'Tautan tidak dapat dibuka.', error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final payment = _payment;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: const Text('Detail Pembayaran'),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded, size: 20),
          ),
        ],
      ),
      body: _loading
          ? const LoadingView()
          : _error != null && payment == null
          ? ErrorState(message: _error!, onRetry: _load)
          : payment == null
          ? const EmptyState(title: 'Pembayaran tidak ditemukan')
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                children: [
                  _summaryCard(payment),
                  const SizedBox(height: 12),
                  if (payment.isPending) ...[
                    _gatewayPanel(payment),
                    const SizedBox(height: 12),
                  ],
                  _infoCard(payment),
                  if (payment.customerId != null) ...[
                    const SizedBox(height: 12),
                    _customerCard(payment),
                  ],
                  if (payment.invoiceId != null) ...[
                    const SizedBox(height: 12),
                    _invoiceCard(payment),
                  ],
                  if ((payment.notes ?? '').trim().isNotEmpty) ...[
                    const SizedBox(height: 12),
                    AppCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Row(
                            children: [
                              Icon(
                                Icons.sticky_note_2_outlined,
                                size: 16,
                                color: AppColors.red,
                              ),
                              SizedBox(width: 7),
                              Text(
                                'Catatan',
                                style: TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 7),
                          Text(
                            payment.notes!,
                            style: const TextStyle(
                              fontSize: 12.5,
                              color: AppColors.inkMuted,
                              height: 1.5,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
              ),
            ),
    );
  }

  Widget _summaryCard(Payment payment) {
    final gradient = switch (payment.status) {
      'paid' => const LinearGradient(
        colors: [Color(0xFF166534), Color(0xFF16A34A)],
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
      ),
      'pending' => const LinearGradient(
        colors: [Color(0xFFC2410C), AppColors.orange],
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
      ),
      _ => const LinearGradient(
        colors: [Color(0xFF3F3F46), Color(0xFF18181B)],
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
      ),
    };

    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: gradient,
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
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      payment.isPaid
                          ? Icons.check_circle_rounded
                          : payment.isPending
                          ? Icons.schedule_rounded
                          : Icons.error_outline_rounded,
                      size: 12,
                      color: Colors.white,
                    ),
                    const SizedBox(width: 4),
                    Text(
                      payment.statusLabel,
                      style: const TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w700,
                        color: Colors.white,
                      ),
                    ),
                  ],
                ),
              ),
              const Spacer(),
              Text(
                payment.paymentNumber,
                style: TextStyle(
                  fontSize: 10.5,
                  color: Colors.white.withValues(alpha: 0.8),
                ),
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            'Nominal pembayaran',
            style: TextStyle(
              fontSize: 11.5,
              color: Colors.white.withValues(alpha: 0.82),
            ),
          ),
          const SizedBox(height: 3),
          Text(
            Fmt.rupiah(payment.amount),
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
              Icon(
                payment.method == 'payment_gateway'
                    ? Icons.qr_code_2_rounded
                    : payment.method == 'cash'
                    ? Icons.payments_outlined
                    : Icons.account_balance_outlined,
                size: 14,
                color: Colors.white,
              ),
              const SizedBox(width: 6),
              Text(
                payment.channelLabel != null
                    ? '${payment.methodLabel} · ${payment.channelLabel}'
                    : payment.methodLabel,
                style: const TextStyle(
                  fontSize: 11.5,
                  fontWeight: FontWeight.w600,
                  color: Colors.white,
                ),
              ),
              const Spacer(),
              Text(
                Fmt.dateTime(payment.paidAt ?? payment.createdAt),
                style: TextStyle(
                  fontSize: 10.5,
                  color: Colors.white.withValues(alpha: 0.82),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _gatewayPanel(Payment payment) {
    final hasQr = (payment.qrString ?? '').isNotEmpty;
    final hasVa = (payment.vaNumber ?? '').isNotEmpty;
    final instruction = (payment.instruction ?? '').trim();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (hasQr)
          AppCard(
            child: Column(
              children: [
                const Row(
                  children: [
                    Icon(
                      Icons.qr_code_2_rounded,
                      size: 16,
                      color: AppColors.red,
                    ),
                    SizedBox(width: 7),
                    Text(
                      'QRIS',
                      style: TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Spacer(),
                    Text(
                      'Menunggu pembayaran',
                      style: TextStyle(
                        fontSize: 10.5,
                        color: AppColors.warning,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.border),
                  ),
                  child: QrImageView(
                    data: payment.qrString!,
                    version: QrVersions.auto,
                    size: 220,
                    backgroundColor: Colors.white,
                    eyeStyle: const QrEyeStyle(
                      eyeShape: QrEyeShape.square,
                      color: AppColors.ink,
                    ),
                    dataModuleStyle: const QrDataModuleStyle(
                      dataModuleShape: QrDataModuleShape.square,
                      color: AppColors.ink,
                    ),
                  ),
                ),
                const SizedBox(height: 10),
                Text(
                  'Minta pelanggan memindai kode ini dengan aplikasi e-wallet atau mobile banking.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    fontSize: 11,
                    color: AppColors.inkMuted,
                    height: 1.45,
                  ),
                ),
              ],
            ),
          ),
        if (hasVa)
          AppCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(
                      Icons.account_balance_outlined,
                      size: 16,
                      color: AppColors.red,
                    ),
                    SizedBox(width: 7),
                    Text(
                      'Virtual Account',
                      style: TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        payment.vaNumber!,
                        style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 1.6,
                        ),
                      ),
                    ),
                    IconButton(
                      onPressed: () => _copy(payment.vaNumber!, 'Nomor VA'),
                      icon: const Icon(Icons.copy_all_outlined, size: 19),
                      color: AppColors.red,
                    ),
                  ],
                ),
                if (payment.channelLabel != null)
                  Text(
                    payment.channelLabel!,
                    style: const TextStyle(
                      fontSize: 11.5,
                      color: AppColors.inkMuted,
                    ),
                  ),
              ],
            ),
          ),
        if (instruction.isNotEmpty) ...[
          const SizedBox(height: 12),
          AppCard(
            color: AppColors.surfaceMuted,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Instruksi pembayaran',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 6),
                Text(
                  instruction,
                  style: const TextStyle(
                    fontSize: 11.5,
                    color: AppColors.inkMuted,
                    height: 1.55,
                  ),
                ),
              ],
            ),
          ),
        ],
        if ((payment.paymentUrl ?? '').isNotEmpty) ...[
          const SizedBox(height: 12),
          AppButton(
            label: 'Buka halaman pembayaran',
            icon: Icons.open_in_new_rounded,
            variant: AppButtonVariant.accent,
            expanded: true,
            onPressed: () => _openUrl(payment.paymentUrl),
          ),
        ],
      ],
    );
  }

  Widget _infoCard(Payment payment) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(Icons.info_outline_rounded, size: 16, color: AppColors.red),
              SizedBox(width: 7),
              Text(
                'Informasi transaksi',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
              ),
            ],
          ),
          const SizedBox(height: 5),
          InfoRow(label: 'Nomor pembayaran', value: payment.paymentNumber),
          InfoRow(label: 'Metode', value: payment.methodLabel),
          if ((payment.channelLabel ?? '').isNotEmpty)
            InfoRow(label: 'Kanal', value: payment.channelLabel!),
          if ((payment.provider ?? '').isNotEmpty)
            InfoRow(label: 'Provider', value: payment.provider!.toUpperCase()),
          if ((payment.collectorName ?? '').isNotEmpty)
            InfoRow(label: 'Dicatat oleh', value: payment.collectorName!),
          InfoRow(label: 'Dibuat', value: Fmt.dateTime(payment.createdAt)),
          if (payment.paidAt != null)
            InfoRow(
              label: 'Dibayar',
              value: Fmt.dateTime(payment.paidAt),
              valueColor: AppColors.success,
            ),
          if (payment.expiresAt != null)
            InfoRow(
              label: 'Kedaluwarsa',
              value: Fmt.dateTime(payment.expiresAt),
            ),
          InfoRow(
            label: 'Bukti transfer',
            value: payment.hasProof ? 'Terlampir' : 'Tidak ada',
          ),
        ],
      ),
    );
  }

  Widget _customerCard(Payment payment) {
    return AppCard(
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => CustomerDetailScreen(customerId: payment.customerId!),
        ),
      ),
      child: Row(
        children: [
          AppAvatar(name: payment.customerName ?? '?', size: 42),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  payment.customerName ?? '-',
                  style: const TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  payment.customerNumber ?? '-',
                  style: const TextStyle(
                    fontSize: 11.5,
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
    );
  }

  Widget _invoiceCard(Payment payment) {
    return AppCard(
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => InvoiceDetailScreen(invoiceId: payment.invoiceId!),
        ),
      ),
      child: Row(
        children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: AppColors.redSoft,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Icon(
              Icons.receipt_long_outlined,
              size: 20,
              color: AppColors.red,
            ),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  payment.invoiceNumber ?? 'Tagihan',
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  '${payment.invoicePeriod ?? '-'} · ${Fmt.rupiah(payment.invoiceTotal)}',
                  style: const TextStyle(
                    fontSize: 11.5,
                    color: AppColors.inkMuted,
                  ),
                ),
              ],
            ),
          ),
          const Text(
            'Lihat tagihan',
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
