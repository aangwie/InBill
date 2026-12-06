import 'package:material_ui/material_ui.dart';

import '../core/theme/app_colors.dart';
import '../core/utils/formatters.dart';
import '../models/models.dart';
import 'app_widgets.dart';

class InvoiceCard extends StatelessWidget {
  const InvoiceCard({
    super.key,
    required this.invoice,
    this.onTap,
    this.compact = false,
    this.showCustomer = true,
  });

  final Invoice invoice;
  final VoidCallback? onTap;
  final bool compact;
  final bool showCustomer;

  @override
  Widget build(BuildContext context) {
    final unpaid = !invoice.isPaid;
    final late = invoice.status == 'overdue';

    return AppCard(
      onTap: onTap,
      padding: EdgeInsets.all(compact ? 13 : 15),
      borderColor: late ? const Color(0xFFFECACA) : AppColors.border,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              StatusBadge.invoice(invoice.status),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  invoice.invoiceNumber,
                  textAlign: TextAlign.right,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 10.5,
                    color: AppColors.inkFaint,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 9),
          if (showCustomer)
            Text(
              invoice.customerName ?? 'Pelanggan',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: compact ? 13.5 : 14.5,
                fontWeight: FontWeight.w700,
                color: AppColors.ink,
                letterSpacing: -0.1,
              ),
            ),
          if (showCustomer) const SizedBox(height: 2),
          Row(
            children: [
              Text(
                invoice.periodLabel,
                style: const TextStyle(
                  fontSize: 11.5,
                  color: AppColors.inkMuted,
                  fontWeight: FontWeight.w500,
                ),
              ),
              if (invoice.customerNumber != null && showCustomer) ...[
                const Text(
                  '  ·  ',
                  style: TextStyle(fontSize: 11, color: AppColors.inkFaint),
                ),
                Flexible(
                  child: Text(
                    invoice.customerNumber!,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 11.5,
                      color: AppColors.inkMuted,
                    ),
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      unpaid ? 'Sisa tagihan' : 'Total tagihan',
                      style: const TextStyle(
                        fontSize: 10,
                        color: AppColors.inkFaint,
                      ),
                    ),
                    const SizedBox(height: 1),
                    Text(
                      Fmt.rupiah(
                        unpaid
                            ? invoice.outstandingAmount
                            : invoice.totalAmount,
                      ),
                      style: TextStyle(
                        fontSize: compact ? 15 : 16.5,
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.3,
                        color: unpaid ? AppColors.ink : AppColors.success,
                      ),
                    ),
                  ],
                ),
              ),
              if (invoice.daysLate != null && invoice.daysLate! > 0)
                StatusBadge(
                  label: Fmt.relativeDays(invoice.daysLate),
                  tone: BadgeTone.danger,
                )
              else
                Text(
                  Fmt.dueLabel(invoice.dueDate),
                  style: const TextStyle(
                    fontSize: 10.5,
                    color: AppColors.inkMuted,
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class PaymentCard extends StatelessWidget {
  const PaymentCard({super.key, required this.payment, this.onTap});

  final Payment payment;
  final VoidCallback? onTap;

  IconData get _icon {
    switch (payment.method) {
      case 'cash':
        return Icons.payments_outlined;
      case 'payment_gateway':
        return Icons.qr_code_2_rounded;
      default:
        return Icons.account_balance_outlined;
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.all(13),
      child: Row(
        children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: payment.isPaid
                  ? AppColors.successSoft
                  : AppColors.warningSoft,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Icon(
              _icon,
              size: 20,
              color: payment.isPaid ? AppColors.success : AppColors.warning,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  payment.customerName ?? payment.invoiceNumber ?? 'Pembayaran',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  '${payment.methodLabel} · ${Fmt.dateTime(payment.createdAt)}',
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
          const SizedBox(width: 8),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(
                Fmt.rupiah(payment.amount),
                style: const TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.2,
                ),
              ),
              const SizedBox(height: 4),
              StatusBadge.payment(payment.status),
            ],
          ),
        ],
      ),
    );
  }
}

class CustomerCard extends StatelessWidget {
  const CustomerCard({super.key, required this.customer, this.onTap});

  final Customer customer;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.all(13),
      child: Row(
        children: [
          AppAvatar(name: customer.name, size: 44),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        customer.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w700,
                          letterSpacing: -0.1,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    StatusBadge.customer(customer.status),
                  ],
                ),
                const SizedBox(height: 3),
                Text(
                  customer.internetNumber ?? 'Tanpa nomor',
                  style: const TextStyle(
                    fontSize: 11.5,
                    color: AppColors.inkMuted,
                    fontWeight: FontWeight.w500,
                  ),
                ),
                const SizedBox(height: 4),
                Row(
                  children: [
                    Flexible(
                      child: Text(
                        customer.packageName?.isNotEmpty == true
                            ? customer.packageName!
                            : (customer.serviceLabel ?? 'Tanpa paket'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 11,
                          color: AppColors.inkMuted,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      Fmt.rupiah(customer.monthlyFee),
                      style: const TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w700,
                        color: AppColors.ink,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(width: 4),
          const Icon(
            Icons.chevron_right_rounded,
            color: AppColors.inkFaint,
            size: 20,
          ),
        ],
      ),
    );
  }
}
