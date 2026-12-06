import '../core/api/api_client.dart';
import '../core/config/app_config.dart';
import '../models/models.dart';
import '../models/user.dart';

class LoginResult {
  const LoginResult({required this.token, required this.user});

  final String token;
  final User user;
}

class ApiService {
  ApiService({ApiClient? client})
    : _client = client ?? ApiClient(baseUrl: AppConfig.defaultBaseUrl);

  final ApiClient _client;

  ApiClient get client => _client;

  set token(String? value) => _client.token = value;
  String get baseUrl => _client.baseUrl;
  set baseUrl(String value) => _client.baseUrl = value;
  void onUnauthorized(void Function()? callback) =>
      _client.onUnauthorized = callback;

  Map<String, dynamic> _map(dynamic raw) {
    if (raw is Map<String, dynamic>) return raw;
    return const {};
  }

  Map<String, dynamic> _dataMap(dynamic raw) {
    final map = _map(raw);
    final data = map['data'];
    return data is Map<String, dynamic> ? data : map;
  }

  // ---------------------------------------------------------------- Auth
  Future<LoginResult> login({
    required String email,
    required String password,
    required String deviceName,
  }) async {
    final raw = await _client.post(
      '/auth/login',
      body: {'email': email, 'password': password, 'device_name': deviceName},
    );
    final map = _map(raw);
    final user = map['user'] is Map<String, dynamic>
        ? User.fromJson(map['user'] as Map<String, dynamic>)
        : null;
    final token = map['token']?.toString();
    if (token == null || user == null) {
      throw ApiException(message: 'Respons login tidak valid.');
    }
    _client.token = token;
    return LoginResult(token: token, user: user);
  }

  Future<User> me() async {
    final raw = await _client.get('/auth/me');
    return User.fromJson(_dataMap(raw));
  }

  Future<void> logout() async {
    await _client.post('/auth/logout');
  }

  // ----------------------------------------------------------- Dashboard
  Future<DashboardData> dashboard() async {
    final raw = await _client.get('/dashboard');
    return DashboardData.fromJson(_map(raw));
  }

  // ----------------------------------------------------------- Customers
  Future<Paginated<Customer>> customers({
    String? search,
    String? status,
    String? service,
    int? routerId,
    int page = 1,
    int perPage = 20,
  }) async {
    final raw = await _client.get(
      '/customers',
      query: {
        'search': search,
        'status': status,
        'service': service,
        'router_id': routerId,
        'page': page,
        'per_page': perPage,
      },
    );
    return Paginated.fromJson(_map(raw), Customer.fromJson);
  }

  Future<Customer> customer(int id) async {
    final raw = await _client.get('/customers/$id');
    return Customer.fromJson(_dataMap(raw));
  }

  Future<Customer> createCustomer(Map<String, dynamic> payload) async {
    final raw = await _client.post('/customers', body: payload);
    return Customer.fromJson(_dataMap(raw));
  }

  Future<Customer> updateCustomer(int id, Map<String, dynamic> payload) async {
    final raw = await _client.put('/customers/$id', body: payload);
    return Customer.fromJson(_dataMap(raw));
  }

  Future<void> deleteCustomer(int id) async {
    await _client.delete('/customers/$id');
  }

  // ------------------------------------------------------------ Packages
  Future<List<InternetPackage>> packages({String? search}) async {
    final raw = await _client.get('/packages', query: {'search': search});
    final list = _map(raw)['data'];
    if (list is! List) return const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(InternetPackage.fromJson)
        .toList(growable: false);
  }

  // ------------------------------------------------------------- Routers
  Future<List<RouterDevice>> routers() async {
    final raw = await _client.get('/routers');
    final list = _map(raw)['data'];
    if (list is! List) return const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(RouterDevice.fromJson)
        .toList(growable: false);
  }

  Future<String> testRouter(int id) async {
    final raw = await _client.post('/routers/$id/test-connection');
    return _map(raw)['message']?.toString() ?? 'Koneksi berhasil.';
  }

  // ------------------------------------------------------------ Invoices
  Future<Paginated<Invoice>> invoices({
    int? year,
    int? month,
    String? status,
    String? search,
    int? customerId,
    int page = 1,
    int perPage = 20,
  }) async {
    final raw = await _client.get(
      '/invoices',
      query: {
        'year': year,
        'month': month,
        'status': status,
        'search': search,
        'customer_id': customerId,
        'page': page,
        'per_page': perPage,
      },
    );
    return Paginated.fromJson(_map(raw), Invoice.fromJson);
  }

  Future<Invoice> invoice(int id) async {
    final raw = await _client.get('/invoices/$id');
    return Invoice.fromJson(_dataMap(raw));
  }

  Future<String> generateInvoices({
    required int year,
    required int month,
    bool includeInactive = false,
  }) async {
    final raw = await _client.post(
      '/invoices/generate',
      body: {
        'period_year': year,
        'period_month': month,
        'include_inactive': includeInactive,
      },
    );
    return _map(raw)['message']?.toString() ?? 'Tagihan berhasil dibuat.';
  }

  Future<Invoice> payInvoice(int id) async {
    final raw = await _client.post('/invoices/$id/pay');
    return Invoice.fromJson(_dataMap(raw));
  }

  Future<ArrearsReport> arrears() async {
    final raw = await _client.get('/arrears');
    return ArrearsReport.fromJson(_map(raw));
  }

  // ------------------------------------------------------------ Payments
  Future<Paginated<Payment>> payments({
    String? search,
    String? method,
    String? status,
    int? invoiceId,
    int page = 1,
    int perPage = 20,
  }) async {
    final raw = await _client.get(
      '/payments',
      query: {
        'search': search,
        'method': method,
        'status': status,
        'invoice_id': invoiceId,
        'page': page,
        'per_page': perPage,
      },
    );
    return Paginated.fromJson(_map(raw), Payment.fromJson);
  }

  Future<Payment> payment(int id) async {
    final raw = await _client.get('/payments/$id');
    return Payment.fromJson(_dataMap(raw));
  }

  Future<ChannelInfo> paymentChannels() async {
    final raw = await _client.get('/payment-channels');
    return ChannelInfo.fromJson(_map(raw));
  }

  Future<Payment> recordPayment({
    required int invoiceId,
    required String method,
    required double amount,
    String? notes,
    String? proofPath,
  }) async {
    final raw = await _client.multipart(
      '/invoices/$invoiceId/payments',
      fields: {
        'method': method,
        'amount': amount.toStringAsFixed(0),
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      },
      fileField: 'proof',
      filePath: proofPath,
    );
    return Payment.fromJson(_dataMap(raw));
  }

  Future<Payment> chargeInvoice({
    required int invoiceId,
    required String channel,
  }) async {
    final raw = await _client.post(
      '/invoices/$invoiceId/charge',
      body: {'channel': channel},
    );
    return Payment.fromJson(_dataMap(raw));
  }
}
