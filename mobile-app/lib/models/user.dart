class Tenant {
  const Tenant({
    required this.id,
    required this.name,
    this.code,
    this.slug,
    this.type,
    this.typeLabel,
    this.status,
    this.isActive = true,
    this.usersCount,
    this.createdAt,
  });

  final int id;
  final String name;
  final String? code;
  final String? slug;
  final String? type;
  final String? typeLabel;
  final String? status;
  final bool isActive;
  final int? usersCount;
  final String? createdAt;

  factory Tenant.fromJson(Map<String, dynamic> json) {
    return Tenant(
      id: _int(json['id']),
      name: json['name']?.toString() ?? 'Mitra',
      code: json['code']?.toString(),
      slug: json['slug']?.toString(),
      type: json['type']?.toString(),
      typeLabel: json['type_label']?.toString(),
      status: json['status']?.toString(),
      isActive: json['is_active'] == true,
      usersCount: json['users_count'] == null
          ? null
          : _int(json['users_count']),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class User {
  const User({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    required this.role,
    required this.roleLabel,
    this.isActive = true,
    this.tenant,
    this.roles = const [],
    this.permissions = const [],
    this.lastLoginAt,
  });

  final int id;
  final String name;
  final String email;
  final String? phone;
  final String role;
  final String roleLabel;
  final bool isActive;
  final Tenant? tenant;
  final List<String> roles;
  final List<String> permissions;
  final String? lastLoginAt;

  bool get isSuperAdmin => role == 'superadmin' || roles.contains('superadmin');

  bool can(String permission) {
    if (isSuperAdmin) return true;
    return permissions.contains(permission);
  }

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: _int(json['id']),
      name: json['name']?.toString() ?? 'Pengguna',
      email: json['email']?.toString() ?? '',
      phone: json['phone']?.toString(),
      role: json['role']?.toString() ?? 'petugas',
      roleLabel: json['role_label']?.toString() ?? 'Petugas',
      isActive: json['is_active'] != false,
      tenant: json['tenant'] is Map<String, dynamic>
          ? Tenant.fromJson(json['tenant'] as Map<String, dynamic>)
          : null,
      roles: _stringList(json['roles']),
      permissions: _stringList(json['permissions']),
      lastLoginAt: json['last_login_at']?.toString(),
    );
  }
}

int _int(dynamic value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value?.toString() ?? '') ?? 0;
}

List<String> _stringList(dynamic value) {
  if (value is List) {
    return value.map((e) => e.toString()).toList(growable: false);
  }
  return const [];
}
