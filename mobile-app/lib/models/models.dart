import 'user.dart';

double _double(dynamic value) {
  if (value is num) return value.toDouble();
  return double.tryParse(value?.toString() ?? '') ?? 0;
}

int _int(dynamic value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value?.toString() ?? '') ?? 0;
}

bool _bool(dynamic value) => value == true || value == 1 || value == '1';

class Paginated<T> {
  const Paginated({
    required this.data,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  final List<T> data;
  final int currentPage;
  final int lastPage;
  final int total;

  bool get hasMore => currentPage < lastPage;

  static Paginated<T> fromJson<T>(
    Map<String, dynamic> json,
    T Function(Map<String, dynamic>) parser,
  ) {
    final raw = json['data'];
    final list = raw is List ? raw : const [];
    final meta = json['meta'] is Map<String, dynamic>
        ? json['meta'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return Paginated<T>(
      data: list
          .whereType<Map<String, dynamic>>()
          .map(parser)
          .toList(growable: false),
      currentPage: _int(meta['current_page']),
      lastPage: _int(meta['last_page']),
      total: _int(meta['total']),
    );
  }
}

class Customer {
  const Customer({
    required this.id,
    this.internetNumber,
    required this.name,
    this.whatsapp,
    this.packageName,
    this.packageId,
    this.monthlyFee = 0,
    required this.status,
    required this.statusLabel,
    this.serviceType,
    this.serviceLabel,
    this.mikrotikUsername,
    this.mikrotikProfile,
    this.ipAddress,
    this.macAddress,
    this.address,
    this.notes,
    this.installedAt,
    this.routerId,
    this.routerName,
    this.routerEndpoint,
    this.createdAt,
  });

  final int id;
  final String? internetNumber;
  final String name;
  final String? whatsapp;
  final String? packageName;
  final int? packageId;
  final double monthlyFee;
  final String status;
  final String statusLabel;
  final String? serviceType;
  final String? serviceLabel;
  final String? mikrotikUsername;
  final String? mikrotikProfile;
  final String? ipAddress;
  final String? macAddress;
  final String? address;
  final String? notes;
  final String? installedAt;
  final int? routerId;
  final String? routerName;
  final String? routerEndpoint;
  final String? createdAt;

  factory Customer.fromJson(Map<String, dynamic> json) {
    final router = json['router'];
    return Customer(
      id: _int(json['id']),
      internetNumber: json['internet_number']?.toString(),
      name: json['name']?.toString() ?? 'Pelanggan',
      whatsapp: json['whatsapp']?.toString(),
      packageName: json['package_name']?.toString(),
      monthlyFee: _double(json['monthly_fee']),
      status: json['status']?.toString() ?? 'active',
      statusLabel: json['status_label']?.toString() ?? 'Aktif',
      serviceType: json['mikrotik_service_type']?.toString(),
      serviceLabel: json['mikrotik_service_label']?.toString(),
      mikrotikUsername: json['mikrotik_username']?.toString(),
      mikrotikProfile: json['mikrotik_profile']?.toString(),
      ipAddress: json['ip_address']?.toString(),
      macAddress: json['mac_address']?.toString(),
      address: json['address']?.toString(),
      notes: json['notes']?.toString(),
      installedAt: json['installed_at']?.toString(),
      routerId: router is Map<String, dynamic> && router['id'] != null
          ? _int(router['id'])
          : null,
      routerName: router is Map<String, dynamic>
          ? router['name']?.toString()
          : null,
      routerEndpoint: router is Map<String, dynamic>
          ? router['endpoint']?.toString()
          : null,
      createdAt: json['created_at']?.toString(),
    );
  }
}

class Invoice {
  const Invoice({
    required this.id,
    required this.invoiceNumber,
    required this.periodLabel,
    required this.periodKey,
    this.periodMonth,
    this.periodYear,
    this.baseAmount = 0,
    this.arrearsAmount = 0,
    this.totalAmount = 0,
    this.paidAmount = 0,
    this.outstandingAmount = 0,
    required this.status,
    required this.statusLabel,
    this.isPaid = false,
    this.daysLate,
    this.dueDate,
    this.issuedAt,
    this.paidAt,
    this.customerId,
    this.customerName,
    this.customerNumber,
    this.customerWhatsapp,
  });

  final int id;
  final String invoiceNumber;
  final String periodLabel;
  final String periodKey;
  final int? periodMonth;
  final int? periodYear;
  final double baseAmount;
  final double arrearsAmount;
  final double totalAmount;
  final double paidAmount;
  final double outstandingAmount;
  final String status;
  final String statusLabel;
  final bool isPaid;
  final int? daysLate;
  final String? dueDate;
  final String? issuedAt;
  final String? paidAt;
  final int? customerId;
  final String? customerName;
  final String? customerNumber;
  final String? customerWhatsapp;

  factory Invoice.fromJson(Map<String, dynamic> json) {
    final period = json['period'];
    final customer = json['customer'];
    return Invoice(
      id: _int(json['id']),
      invoiceNumber: json['invoice_number']?.toString() ?? '-',
      periodLabel: period is Map ? period['label']?.toString() ?? '-' : '-',
      periodKey: period is Map ? period['key']?.toString() ?? '' : '',
      periodMonth: period is Map ? _int(period['month']) : null,
      periodYear: period is Map ? _int(period['year']) : null,
      baseAmount: _double(json['base_amount']),
      arrearsAmount: _double(json['arrears_amount']),
      totalAmount: _double(json['total_amount']),
      paidAmount: _double(json['paid_amount']),
      outstandingAmount: _double(json['outstanding_amount']),
      status: json['status']?.toString() ?? 'unpaid',
      statusLabel: json['status_label']?.toString() ?? 'Belum Bayar',
      isPaid: _bool(json['is_paid']),
      daysLate: json['days_late'] == null ? null : _int(json['days_late']),
      dueDate: json['due_date']?.toString(),
      issuedAt: json['issued_at']?.toString(),
      paidAt: json['paid_at']?.toString(),
      customerId: customer is Map && customer['id'] != null
          ? _int(customer['id'])
          : null,
      customerName: customer is Map ? customer['name']?.toString() : null,
      customerNumber: customer is Map
          ? customer['internet_number']?.toString()
          : null,
      customerWhatsapp: customer is Map
          ? customer['whatsapp']?.toString()
          : null,
    );
  }
}

class Payment {
  const Payment({
    required this.id,
    required this.paymentNumber,
    required this.method,
    required this.methodLabel,
    this.channel,
    this.channelLabel,
    this.provider,
    this.amount = 0,
    required this.status,
    required this.statusLabel,
    this.isPaid = false,
    this.isPending = false,
    this.hasProof = false,
    this.instruction,
    this.vaNumber,
    this.qrString,
    this.paymentUrl,
    this.expiresAt,
    this.paidAt,
    this.collectedAt,
    this.collectorName,
    this.invoiceId,
    this.invoiceNumber,
    this.invoicePeriod,
    this.invoiceTotal,
    this.customerId,
    this.customerName,
    this.customerNumber,
    this.customerWhatsapp,
    this.notes,
    this.createdAt,
  });

  final int id;
  final String paymentNumber;
  final String method;
  final String methodLabel;
  final String? channel;
  final String? channelLabel;
  final String? provider;
  final double amount;
  final String status;
  final String statusLabel;
  final bool isPaid;
  final bool isPending;
  final bool hasProof;
  final String? instruction;
  final String? vaNumber;
  final String? qrString;
  final String? paymentUrl;
  final String? expiresAt;
  final String? paidAt;
  final String? collectedAt;
  final String? collectorName;
  final int? invoiceId;
  final String? invoiceNumber;
  final String? invoicePeriod;
  final double? invoiceTotal;
  final int? customerId;
  final String? customerName;
  final String? customerNumber;
  final String? customerWhatsapp;
  final String? notes;
  final String? createdAt;

  factory Payment.fromJson(Map<String, dynamic> json) {
    final invoice = json['invoice'];
    final customer = json['customer'];
    final collector = json['collector'];
    return Payment(
      id: _int(json['id']),
      paymentNumber: json['payment_number']?.toString() ?? '-',
      method: json['method']?.toString() ?? 'cash',
      methodLabel: json['method_label']?.toString() ?? 'Tunai',
      channel: json['channel']?.toString(),
      channelLabel: json['channel_label']?.toString(),
      provider: json['provider']?.toString(),
      amount: _double(json['amount']),
      status: json['status']?.toString() ?? 'paid',
      statusLabel: json['status_label']?.toString() ?? 'Berhasil',
      isPaid: _bool(json['is_paid']),
      isPending: _bool(json['is_pending']),
      hasProof: _bool(json['has_proof']),
      instruction: json['instruction']?.toString(),
      vaNumber: json['va_number']?.toString(),
      qrString: json['qr_string']?.toString(),
      paymentUrl: json['payment_url']?.toString(),
      expiresAt: json['expires_at']?.toString(),
      paidAt: json['paid_at']?.toString(),
      collectedAt: json['collected_at']?.toString(),
      collectorName: collector is Map ? collector['name']?.toString() : null,
      invoiceId: invoice is Map && invoice['id'] != null
          ? _int(invoice['id'])
          : null,
      invoiceNumber: invoice is Map
          ? invoice['invoice_number']?.toString()
          : null,
      invoicePeriod: invoice is Map
          ? invoice['period_label']?.toString()
          : null,
      invoiceTotal: invoice is Map ? _double(invoice['total_amount']) : null,
      customerId: customer is Map && customer['id'] != null
          ? _int(customer['id'])
          : null,
      customerName: customer is Map ? customer['name']?.toString() : null,
      customerNumber: customer is Map
          ? customer['internet_number']?.toString()
          : null,
      customerWhatsapp: customer is Map
          ? customer['whatsapp']?.toString()
          : null,
      notes: json['notes']?.toString(),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class RouterDevice {
  const RouterDevice({
    required this.id,
    required this.name,
    required this.host,
    this.apiPort,
    this.useSsl = false,
    this.isActive = true,
    this.endpoint,
    this.lastSyncedAt,
    this.lastSyncStatus,
    this.lastSyncMessage,
    this.customersCount = 0,
  });

  final int id;
  final String name;
  final String host;
  final int? apiPort;
  final bool useSsl;
  final bool isActive;
  final String? endpoint;
  final String? lastSyncedAt;
  final String? lastSyncStatus;
  final String? lastSyncMessage;
  final int customersCount;

  factory RouterDevice.fromJson(Map<String, dynamic> json) {
    return RouterDevice(
      id: _int(json['id']),
      name: json['name']?.toString() ?? 'Router',
      host: json['host']?.toString() ?? '-',
      apiPort: json['api_port'] == null ? null : _int(json['api_port']),
      useSsl: _bool(json['use_ssl']),
      isActive: json['is_active'] != false,
      endpoint: json['endpoint']?.toString(),
      lastSyncedAt: json['last_synced_at']?.toString(),
      lastSyncStatus: json['last_sync_status']?.toString(),
      lastSyncMessage: json['last_sync_message']?.toString(),
      customersCount: _int(json['customers_count']),
    );
  }
}

class InternetPackage {
  const InternetPackage({
    required this.id,
    required this.name,
    this.code,
    this.mikrotikProfile,
    this.speed,
    this.monthlyFee = 0,
    this.description,
    this.isActive = true,
    this.statusLabel = 'Aktif',
    this.customersCount = 0,
  });

  final int id;
  final String name;
  final String? code;
  final String? mikrotikProfile;
  final String? speed;
  final double monthlyFee;
  final String? description;
  final bool isActive;
  final String statusLabel;
  final int customersCount;

  factory InternetPackage.fromJson(Map<String, dynamic> json) {
    return InternetPackage(
      id: _int(json['id']),
      name: json['name']?.toString() ?? 'Paket',
      code: json['code']?.toString(),
      mikrotikProfile: json['mikrotik_profile']?.toString(),
      speed: json['speed']?.toString(),
      monthlyFee: _double(json['monthly_fee']),
      description: json['description']?.toString(),
      isActive: json['is_active'] != false,
      statusLabel: json['status_label']?.toString() ?? 'Aktif',
      customersCount: _int(json['customers_count']),
    );
  }
}

class ArrearsRow {
  const ArrearsRow({
    required this.customerId,
    this.internetNumber,
    required this.name,
    this.whatsapp,
    this.amount = 0,
  });

  final int customerId;
  final String? internetNumber;
  final String name;
  final String? whatsapp;
  final double amount;

  factory ArrearsRow.fromJson(Map<String, dynamic> json) {
    return ArrearsRow(
      customerId: _int(json['customer_id']),
      internetNumber: json['internet_number']?.toString(),
      name: json['name']?.toString() ?? 'Pelanggan',
      whatsapp: json['whatsapp']?.toString(),
      amount: _double(json['amount']),
    );
  }
}

class ArrearsReport {
  const ArrearsReport({
    required this.rows,
    required this.customerCount,
    required this.totalAmount,
  });

  final List<ArrearsRow> rows;
  final int customerCount;
  final double totalAmount;

  factory ArrearsReport.fromJson(Map<String, dynamic> json) {
    final rawRows = json['data'];
    final summary = json['summary'];
    return ArrearsReport(
      rows: rawRows is List
          ? rawRows
                .whereType<Map<String, dynamic>>()
                .map(ArrearsRow.fromJson)
                .toList(growable: false)
          : const [],
      customerCount: summary is Map ? _int(summary['customers']) : 0,
      totalAmount: summary is Map ? _double(summary['total_amount']) : 0,
    );
  }
}

class BillingSummary {
  const BillingSummary({
    this.periodLabel = '-',
    this.revenueThisMonth = 0,
    this.dueThisMonth = 0,
    this.arrearsTotal = 0,
    this.paidCustomers = 0,
    this.unpaidCustomers = 0,
    this.overdueCustomers = 0,
    this.invoicesThisMonth = 0,
    this.collectionRate = 0,
    this.customersTotal = 0,
    this.customersActive = 0,
    this.isolatedCustomers = 0,
  });

  final String periodLabel;
  final double revenueThisMonth;
  final double dueThisMonth;
  final double arrearsTotal;
  final int paidCustomers;
  final int unpaidCustomers;
  final int overdueCustomers;
  final int invoicesThisMonth;
  final double collectionRate;
  final int customersTotal;
  final int customersActive;
  final int isolatedCustomers;

  factory BillingSummary.fromJson(Map<String, dynamic> json) {
    return BillingSummary(
      periodLabel: json['period_label']?.toString() ?? '-',
      revenueThisMonth: _double(json['revenue_this_month']),
      dueThisMonth: _double(json['due_this_month']),
      arrearsTotal: _double(json['arrears_total']),
      paidCustomers: _int(json['paid_customers']),
      unpaidCustomers: _int(json['unpaid_customers']),
      overdueCustomers: _int(json['overdue_customers']),
      invoicesThisMonth: _int(json['invoices_this_month']),
      collectionRate: _double(json['collection_rate']),
      customersTotal: _int(json['customers_total']),
      customersActive: _int(json['customers_active']),
      isolatedCustomers: _int(json['isolated_customers']),
    );
  }
}

class PlatformSummary {
  const PlatformSummary({
    this.tenantsTotal = 0,
    this.tenantsActive = 0,
    this.usersTotal = 0,
    this.usersActive = 0,
    this.tenantsTrial = 0,
  });

  final int tenantsTotal;
  final int tenantsActive;
  final int usersTotal;
  final int usersActive;
  final int tenantsTrial;

  factory PlatformSummary.fromJson(Map<String, dynamic> json) {
    return PlatformSummary(
      tenantsTotal: _int(json['tenants_total']),
      tenantsActive: _int(json['tenants_active']),
      usersTotal: _int(json['users_total']),
      usersActive: _int(json['users_active']),
      tenantsTrial: _int(json['tenants_trial']),
    );
  }
}

class TeamSummary {
  const TeamSummary({
    this.usersTotal = 0,
    this.usersActive = 0,
    this.admins = 0,
    this.petugas = 0,
  });

  final int usersTotal;
  final int usersActive;
  final int admins;
  final int petugas;

  factory TeamSummary.fromJson(Map<String, dynamic> json) {
    return TeamSummary(
      usersTotal: _int(json['users_total']),
      usersActive: _int(json['users_active']),
      admins: _int(json['admins']),
      petugas: _int(json['petugas']),
    );
  }
}

class DashboardData {
  const DashboardData({
    required this.scope,
    this.tenant,
    this.billing,
    this.team,
    this.platform,
    this.recentInvoices = const [],
    this.urgentInvoices = const [],
    this.recentPayments = const [],
    this.recentTenants = const [],
  });

  final String scope;
  final Tenant? tenant;
  final BillingSummary? billing;
  final TeamSummary? team;
  final PlatformSummary? platform;
  final List<Invoice> recentInvoices;
  final List<Invoice> urgentInvoices;
  final List<Payment> recentPayments;
  final List<Tenant> recentTenants;

  bool get isPlatform => scope == 'platform';

  factory DashboardData.fromJson(Map<String, dynamic> json) {
    List<T> parseList<T>(dynamic raw, T Function(Map<String, dynamic>) parser) {
      if (raw is! List) return const [];
      return raw
          .whereType<Map<String, dynamic>>()
          .map(parser)
          .toList(growable: false);
    }

    return DashboardData(
      scope: json['scope']?.toString() ?? 'tenant',
      tenant: json['tenant'] is Map<String, dynamic>
          ? Tenant.fromJson(json['tenant'] as Map<String, dynamic>)
          : null,
      billing: json['billing'] is Map<String, dynamic>
          ? BillingSummary.fromJson(json['billing'] as Map<String, dynamic>)
          : null,
      team: json['team'] is Map<String, dynamic>
          ? TeamSummary.fromJson(json['team'] as Map<String, dynamic>)
          : null,
      platform: json['platform'] is Map<String, dynamic>
          ? PlatformSummary.fromJson(json['platform'] as Map<String, dynamic>)
          : null,
      recentInvoices: parseList(json['recent_invoices'], Invoice.fromJson),
      urgentInvoices: parseList(json['urgent_invoices'], Invoice.fromJson),
      recentPayments: parseList(json['recent_payments'], Payment.fromJson),
      recentTenants: parseList(json['recent_tenants'], Tenant.fromJson),
    );
  }
}

class PaymentChannel {
  const PaymentChannel({required this.value, required this.label});

  final String value;
  final String label;

  factory PaymentChannel.fromJson(Map<String, dynamic> json) {
    return PaymentChannel(
      value: json['value']?.toString() ?? '',
      label: json['label']?.toString() ?? '',
    );
  }
}

class ChannelInfo {
  const ChannelInfo({required this.channels, this.provider});

  final List<PaymentChannel> channels;
  final String? provider;

  factory ChannelInfo.fromJson(Map<String, dynamic> json) {
    final raw = json['data'];
    return ChannelInfo(
      channels: raw is List
          ? raw
                .whereType<Map<String, dynamic>>()
                .map(PaymentChannel.fromJson)
                .toList(growable: false)
          : const [],
      provider: json['provider']?.toString(),
    );
  }
}
