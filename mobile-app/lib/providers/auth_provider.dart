import 'package:flutter/foundation.dart';

import '../core/api/api_client.dart';
import '../core/config/app_config.dart';
import '../core/storage/app_storage.dart';
import '../models/user.dart';
import '../services/api_service.dart';

enum AuthStatus { checking, authenticated, unauthenticated }

class AuthProvider extends ChangeNotifier {
  AuthProvider({required this.api, AppStorage? storage})
    : _storage = storage ?? AppStorage();

  final ApiService api;
  final AppStorage _storage;

  AuthStatus _status = AuthStatus.checking;
  User? _user;
  String _baseUrl = AppConfig.defaultBaseUrl;
  bool _busy = false;

  AuthStatus get status => _status;
  User? get user => _user;
  String get baseUrl => _baseUrl;
  bool get busy => _busy;
  bool get isSuperAdmin => _user?.isSuperAdmin ?? false;

  bool can(String permission) => _user?.can(permission) ?? false;

  Future<void> bootstrap() async {
    final savedBaseUrl = await _storage.readBaseUrl();
    if (savedBaseUrl != null && savedBaseUrl.trim().isNotEmpty) {
      _baseUrl = savedBaseUrl;
      api.baseUrl = savedBaseUrl;
    }

    final token = await _storage.readToken();
    if (token == null || token.isEmpty) {
      _status = AuthStatus.unauthenticated;
      notifyListeners();
      return;
    }

    api.token = token;
    api.onUnauthorized(_handleUnauthorized);

    try {
      _user = await api.me();
      _status = AuthStatus.authenticated;
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await _clearSession();
      } else {
        // Server sementara tidak terjangkau: tetap tampilkan login.
        _status = AuthStatus.unauthenticated;
      }
    } catch (_) {
      _status = AuthStatus.unauthenticated;
    }
    notifyListeners();
  }

  Future<void> login({
    required String email,
    required String password,
    required String baseUrl,
  }) async {
    _busy = true;
    notifyListeners();
    try {
      _baseUrl = ApiClient.normalize(baseUrl);
      api.baseUrl = _baseUrl;
      api.onUnauthorized(_handleUnauthorized);

      final result = await api.login(
        email: email,
        password: password,
        deviceName: 'inbill-android',
      );

      await _storage.writeToken(result.token);
      await _storage.writeBaseUrl(_baseUrl);
      _user = result.user;
      _status = AuthStatus.authenticated;
    } finally {
      _busy = false;
      notifyListeners();
    }
  }

  Future<void> logout({bool callServer = true}) async {
    _busy = true;
    notifyListeners();
    try {
      if (callServer) {
        try {
          await api.logout();
        } catch (_) {
          // Token mungkin sudah tidak valid — tetap bersihkan sesi lokal.
        }
      }
      await _clearSession();
    } finally {
      _busy = false;
      notifyListeners();
    }
  }

  Future<void> updateBaseUrl(String value) async {
    _baseUrl = ApiClient.normalize(value);
    api.baseUrl = _baseUrl;
    await _storage.writeBaseUrl(_baseUrl);
    notifyListeners();
  }

  Future<void> refreshUser() async {
    try {
      _user = await api.me();
      notifyListeners();
    } catch (_) {
      // Diamkan; data lama tetap dipakai.
    }
  }

  void _handleUnauthorized() {
    _clearSession();
    notifyListeners();
  }

  Future<void> _clearSession() async {
    api.token = null;
    _user = null;
    _status = AuthStatus.unauthenticated;
    await _storage.clearToken();
  }
}
