import 'dart:convert';

import 'package:http/http.dart' as http;

class ApiException implements Exception {
  ApiException({
    required this.message,
    this.statusCode,
    this.code,
    this.errors = const {},
  });

  final String message;
  final int? statusCode;
  final String? code;
  final Map<String, List<String>> errors;

  bool get isUnauthorized => statusCode == 401;
  bool get isForbidden => statusCode == 403;
  bool get isValidation => statusCode == 422 && errors.isNotEmpty;
  bool get isNetwork => statusCode == null;

  String? firstError([String? field]) {
    if (field != null && errors[field] != null && errors[field]!.isNotEmpty) {
      return errors[field]!.first;
    }
    for (final entry in errors.entries) {
      if (entry.value.isNotEmpty) return entry.value.first;
    }
    return null;
  }

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({required String baseUrl}) : _baseUrl = normalize(baseUrl);

  String _baseUrl;
  String? token;
  void Function()? onUnauthorized;

  static const _timeout = Duration(seconds: 25);

  String get baseUrl => _baseUrl;

  set baseUrl(String value) => _baseUrl = normalize(value);

  static String normalize(String value) {
    var url = value.trim();
    if (url.isEmpty) url = 'http://10.0.2.2:8000/api';
    if (!url.startsWith('http://') && !url.startsWith('https://')) {
      url = 'http://$url';
    }
    while (url.endsWith('/')) {
      url = url.substring(0, url.length - 1);
    }
    if (!url.endsWith('/api') && !url.contains('/api/')) {
      url = '$url/api';
    }
    return url;
  }

  Map<String, String> get _headers => {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    if (token != null) 'Authorization': 'Bearer $token',
  };

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final normalizedPath = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('$_baseUrl$normalizedPath');
    if (query == null) return uri;
    final params = <String, String>{};
    query.forEach((key, value) {
      if (value == null) return;
      final text = value.toString().trim();
      if (text.isEmpty) return;
      params[key] = text;
    });
    if (params.isEmpty) return uri;
    return uri.replace(queryParameters: {...uri.queryParameters, ...params});
  }

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    return _send(() => http.get(_uri(path, query), headers: _headers));
  }

  Future<dynamic> post(String path, {Object? body}) async {
    return _send(
      () => http.post(
        _uri(path),
        headers: _headers,
        body: jsonEncode(body ?? {}),
      ),
    );
  }

  Future<dynamic> put(String path, {Object? body}) async {
    return _send(
      () =>
          http.put(_uri(path), headers: _headers, body: jsonEncode(body ?? {})),
    );
  }

  Future<dynamic> delete(String path) async {
    return _send(() => http.delete(_uri(path), headers: _headers));
  }

  /// Mengirim multipart (dipakai saat mencatat pembayaran + bukti transfer).
  Future<dynamic> multipart(
    String path, {
    Map<String, String> fields = const {},
    String? fileField,
    String? filePath,
  }) async {
    return _send(() async {
      final request = http.MultipartRequest('POST', _uri(path));
      request.headers.addAll({
        'Accept': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      });
      request.fields.addAll(fields);
      if (fileField != null && filePath != null && filePath.isNotEmpty) {
        request.files.add(
          await http.MultipartFile.fromPath(fileField, filePath),
        );
      }
      final streamed = await request.send().timeout(_timeout);
      return http.Response.fromStream(streamed);
    });
  }

  Future<dynamic> _send(Future<http.Response> Function() request) async {
    late http.Response response;
    try {
      response = await request().timeout(_timeout);
    } on Exception catch (error) {
      throw ApiException(
        message:
            'Tidak dapat terhubung ke server. Periksa koneksi internet dan alamat server.\n($error)',
      );
    }

    dynamic decoded;
    final body = response.body;
    if (body.isNotEmpty) {
      try {
        decoded = jsonDecode(body);
      } catch (_) {
        decoded = null;
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    if (response.statusCode == 401 && onUnauthorized != null) {
      onUnauthorized!();
    }

    throw _exceptionFrom(response.statusCode, decoded);
  }

  ApiException _exceptionFrom(int status, dynamic decoded) {
    var message = 'Terjadi kesalahan. Silakan coba lagi.';
    String? code;
    final errors = <String, List<String>>{};

    if (decoded is Map<String, dynamic>) {
      if (decoded['message'] is String &&
          (decoded['message'] as String).isNotEmpty) {
        message = decoded['message'] as String;
      }
      if (decoded['code'] is String) code = decoded['code'] as String;
      final rawErrors = decoded['errors'];
      if (rawErrors is Map) {
        rawErrors.forEach((key, value) {
          if (value is List) {
            errors[key.toString()] = value.map((e) => e.toString()).toList();
          } else if (value != null) {
            errors[key.toString()] = [value.toString()];
          }
        });
      }
    }

    if (status == 403 && code == null) {
      message = message == 'Terjadi kesalahan. Silakan coba lagi.'
          ? 'Anda tidak memiliki akses untuk aksi ini.'
          : message;
    }

    return ApiException(
      message: message,
      statusCode: status,
      code: code,
      errors: errors,
    );
  }
}
