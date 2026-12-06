import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../../core/api/api_client.dart';
import '../../core/theme/app_colors.dart';
import '../../models/models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/app_widgets.dart';

class CustomerFormScreen extends StatefulWidget {
  const CustomerFormScreen({super.key, this.customer});

  final Customer? customer;

  bool get isEdit => customer != null;

  @override
  State<CustomerFormScreen> createState() => _CustomerFormScreenState();
}

class _CustomerFormScreenState extends State<CustomerFormScreen> {
  final _formKey = GlobalKey<FormState>();

  late final TextEditingController _name;
  late final TextEditingController _number;
  late final TextEditingController _whatsapp;
  late final TextEditingController _packageName;
  late final TextEditingController _monthlyFee;
  late final TextEditingController _username;
  late final TextEditingController _profile;
  late final TextEditingController _ip;
  late final TextEditingController _mac;
  late final TextEditingController _address;
  late final TextEditingController _notes;

  String _status = 'active';
  String _service = 'ppp';
  int? _packageId;
  int? _routerId;

  List<InternetPackage> _packages = const [];
  List<RouterDevice> _routers = const [];
  bool _loadingRefs = true;
  String? _refWarning;
  bool _saving = false;
  String? _error;

  static const _statuses = {
    'active': 'Aktif',
    'inactive': 'Nonaktif',
    'isolated': 'Terisolir',
    'stopped': 'Berhenti',
  };

  static const _services = {
    'ppp': 'PPP (PPPoE)',
    'hotspot': 'Hotspot',
    'dhcp': 'DHCP',
  };

  ApiService get _api => context.read<ApiService>();

  @override
  void initState() {
    super.initState();
    final c = widget.customer;

    final rawNumber = c?.internetNumber ?? '';
    final digits = rawNumber.replaceAll(RegExp(r'[^0-9]'), '');
    final orderDigits = digits.length > 8
        ? digits.substring(digits.length - 8)
        : digits;

    _name = TextEditingController(text: c?.name ?? '');
    _number = TextEditingController(text: orderDigits);
    _whatsapp = TextEditingController(text: c?.whatsapp ?? '');
    _packageName = TextEditingController(text: c?.packageName ?? '');
    _monthlyFee = TextEditingController(
      text: c == null || c.monthlyFee == 0
          ? ''
          : c.monthlyFee.toStringAsFixed(0),
    );
    _username = TextEditingController(text: c?.mikrotikUsername ?? '');
    _profile = TextEditingController(text: c?.mikrotikProfile ?? '');
    _ip = TextEditingController(text: c?.ipAddress ?? '');
    _mac = TextEditingController(text: c?.macAddress ?? '');
    _address = TextEditingController(text: c?.address ?? '');
    _notes = TextEditingController(text: c?.notes ?? '');

    _status = c?.status ?? 'active';
    _service = c?.serviceType ?? 'ppp';
    _packageId = c?.packageId;
    _routerId = c?.routerId;

    _loadReferences();
  }

  @override
  void dispose() {
    _name.dispose();
    _number.dispose();
    _whatsapp.dispose();
    _packageName.dispose();
    _monthlyFee.dispose();
    _username.dispose();
    _profile.dispose();
    _ip.dispose();
    _mac.dispose();
    _address.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _loadReferences() async {
    try {
      final results = await Future.wait([_api.packages(), _api.routers()]);
      if (!mounted) return;
      setState(() {
        _packages = results[0] as List<InternetPackage>;
        _routers = results[1] as List<RouterDevice>;
        _loadingRefs = false;
        _refWarning = null;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loadingRefs = false;
        _refWarning = 'Paket atau router tidak dapat dimuat. Anda tetap bisa menyimpan data pelanggan.';
      });
    }
  }

  void _onPackageChanged(int? id) {
    setState(() {
      _packageId = id;
      if (id == null) return;
      for (final package in _packages) {
        if (package.id == id) {
          _packageName.text = package.name;
          _monthlyFee.text = package.monthlyFee.toStringAsFixed(0);
          break;
        }
      }
    });
  }

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    if (!(_formKey.currentState?.validate() ?? false)) return;

    setState(() {
      _saving = true;
      _error = null;
    });

    final number = _number.text.trim();
    final fee = double.tryParse(_monthlyFee.text.trim()) ?? 0;
    final payload = <String, dynamic>{
      'name': _name.text.trim(),
      if (number.isNotEmpty) 'internet_number': number,
      'whatsapp': _whatsapp.text.trim().isEmpty ? null : _whatsapp.text.trim(),
      'package_name': _packageName.text.trim().isEmpty
          ? null
          : _packageName.text.trim(),
      'monthly_fee': fee,
      'status': _status,
      'mikrotik_service_type': _service,
      'package_id': _packageId,
      'router_id': _routerId,
      'mikrotik_username': _username.text.trim().isEmpty
          ? null
          : _username.text.trim(),
      'mikrotik_profile': _profile.text.trim().isEmpty
          ? null
          : _profile.text.trim(),
      'ip_address': _ip.text.trim().isEmpty ? null : _ip.text.trim(),
      'mac_address': _mac.text.trim().isEmpty ? null : _mac.text.trim(),
      'address': _address.text.trim().isEmpty ? null : _address.text.trim(),
      'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
    };

    try {
      if (widget.customer == null) {
        await _api.createCustomer(payload);
      } else {
        await _api.updateCustomer(widget.customer!.id, payload);
      }
      if (!mounted) return;
      Navigator.of(context).pop(true);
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
        _error = 'Gagal menyimpan pelanggan. Coba lagi.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final tenantCode = context.watch<AuthProvider>().user?.tenant?.code;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        title: Text(widget.isEdit ? 'Ubah Pelanggan' : 'Tambah Pelanggan'),
        actions: [
          if (_saving)
            const Padding(
              padding: EdgeInsets.only(right: 16),
              child: Center(
                child: SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(strokeWidth: 2),
                ),
              ),
            ),
        ],
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
          children: [
            if (_error != null) ...[
              _ErrorBanner(message: _error!),
              const SizedBox(height: 12),
            ],
            if (_refWarning != null) ...[
              _InfoBanner(message: _refWarning!),
              const SizedBox(height: 12),
            ],
            _formCard(
              title: 'Identitas pelanggan',
              icon: Icons.badge_outlined,
              children: [
                _field(
                  controller: _name,
                  label: 'Nama lengkap',
                  hint: 'Contoh: Budi Santoso',
                  icon: Icons.person_outline_rounded,
                  validator: (value) {
                    if (value == null || value.trim().isEmpty) {
                      return 'Nama pelanggan wajib diisi.';
                    }
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _number,
                  keyboardType: TextInputType.number,
                  inputFormatters: [
                    FilteringTextInputFormatter.digitsOnly,
                    LengthLimitingTextInputFormatter(8),
                  ],
                  decoration: InputDecoration(
                    labelText: 'Nomor urut pelanggan',
                    hintText: '8 digit, contoh: 00000042',
                    prefixIcon: const Icon(Icons.tag_rounded, size: 19),
                    helperText: tenantCode == null
                        ? 'Kosongkan untuk dibuat otomatis.'
                        : 'Kode mitra $tenantCode otomatis menjadi awalan nomor.',
                    helperStyle: const TextStyle(fontSize: 10.5),
                  ),
                  validator: (value) {
                    final text = value?.trim() ?? '';
                    if (text.isEmpty) return null;
                    if (text.length > 8) return 'Maksimal 8 digit angka.';
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _whatsapp,
                  label: 'Nomor WhatsApp',
                  hint: '08xxxxxxxxxx',
                  icon: Icons.phone_outlined,
                  keyboardType: TextInputType.phone,
                ),
              ],
            ),
            const SizedBox(height: 12),
            _formCard(
              title: 'Paket & layanan',
              icon: Icons.wifi_rounded,
              children: [
                DropdownButtonFormField<int?>(
                  initialValue: _packageId,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Paket internet',
                    prefixIcon: Icon(Icons.local_offer_outlined, size: 19),
                  ),
                  hint: Text(
                    _loadingRefs ? 'Memuat paket...' : 'Pilih paket (opsional)',
                    style: const TextStyle(
                      fontSize: 13,
                      color: AppColors.inkFaint,
                    ),
                  ),
                  items: [
                    const DropdownMenuItem<int?>(
                      value: null,
                      child: Text(
                        'Tanpa paket',
                        style: TextStyle(fontSize: 13),
                      ),
                    ),
                    ..._packages.map(
                      (package) => DropdownMenuItem<int?>(
                        value: package.id,
                        child: Text(
                          '${package.name} · ${_rupiah(package.monthlyFee)}',
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 13),
                        ),
                      ),
                    ),
                  ],
                  onChanged: _onPackageChanged,
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: _field(
                        controller: _monthlyFee,
                        label: 'Biaya bulanan',
                        hint: '150000',
                        icon: Icons.payments_outlined,
                        keyboardType: TextInputType.number,
                        inputFormatters: [
                          FilteringTextInputFormatter.digitsOnly,
                        ],
                        prefixText: 'Rp ',
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _status,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Status pelanggan',
                    prefixIcon: Icon(Icons.verified_user_outlined, size: 19),
                  ),
                  items: _statuses.entries
                      .map(
                        (entry) => DropdownMenuItem(
                          value: entry.key,
                          child: Text(
                            entry.value,
                            style: const TextStyle(fontSize: 13),
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (value) {
                    if (value != null) setState(() => _status = value);
                  },
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _service,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Tipe layanan MikroTik',
                    prefixIcon: Icon(Icons.settings_ethernet_rounded, size: 19),
                  ),
                  items: _services.entries
                      .map(
                        (entry) => DropdownMenuItem(
                          value: entry.key,
                          child: Text(
                            entry.value,
                            style: const TextStyle(fontSize: 13),
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (value) {
                    if (value != null) setState(() => _service = value);
                  },
                ),
              ],
            ),
            const SizedBox(height: 12),
            _formCard(
              title: 'Jaringan MikroTik',
              icon: Icons.router_outlined,
              children: [
                DropdownButtonFormField<int?>(
                  initialValue: _routerId,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Router',
                    prefixIcon: Icon(Icons.dns_outlined, size: 19),
                  ),
                  hint: Text(
                    _loadingRefs
                        ? 'Memuat router...'
                        : 'Pilih router (opsional)',
                    style: const TextStyle(
                      fontSize: 13,
                      color: AppColors.inkFaint,
                    ),
                  ),
                  items: [
                    const DropdownMenuItem<int?>(
                      value: null,
                      child: Text(
                        'Tanpa router',
                        style: TextStyle(fontSize: 13),
                      ),
                    ),
                    ..._routers.map(
                      (router) => DropdownMenuItem<int?>(
                        value: router.id,
                        child: Text(
                          router.name,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 13),
                        ),
                      ),
                    ),
                  ],
                  onChanged: (value) => setState(() => _routerId = value),
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _username,
                  label: 'Username MikroTik',
                  hint: 'budi01',
                  icon: Icons.account_circle_outlined,
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _profile,
                  label: 'Profil MikroTik',
                  hint: '10M',
                  icon: Icons.layers_outlined,
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _ip,
                  label: 'Alamat IP',
                  hint: '10.10.0.2',
                  icon: Icons.lan_outlined,
                  keyboardType: TextInputType.text,
                  validator: (value) {
                    final text = value?.trim() ?? '';
                    if (text.isEmpty) return null;
                    final ipv4 = RegExp(r'^(\d{1,3}\.){3}\d{1,3}$');
                    if (!ipv4.hasMatch(text)) return 'Format IP tidak valid.';
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _mac,
                  label: 'Alamat MAC',
                  hint: 'AA:BB:CC:DD:EE:FF',
                  icon: Icons.memory_outlined,
                ),
              ],
            ),
            const SizedBox(height: 12),
            _formCard(
              title: 'Alamat & catatan',
              icon: Icons.home_outlined,
              children: [
                _field(
                  controller: _address,
                  label: 'Alamat pemasangan',
                  hint: 'RT/RW, desa, kecamatan',
                  icon: Icons.location_on_outlined,
                  maxLines: 2,
                ),
                const SizedBox(height: 12),
                _field(
                  controller: _notes,
                  label: 'Catatan',
                  hint: 'Catatan internal tentang pelanggan',
                  icon: Icons.sticky_note_2_outlined,
                  maxLines: 3,
                ),
              ],
            ),
            const SizedBox(height: 18),
            AppButton(
              label: widget.isEdit ? 'Simpan perubahan' : 'Tambah pelanggan',
              icon: Icons.check_rounded,
              expanded: true,
              loading: _saving,
              onPressed: _save,
            ),
            const SizedBox(height: 8),
            AppButton(
              label: 'Batal',
              variant: AppButtonVariant.ghost,
              expanded: true,
              onPressed: _saving
                  ? null
                  : () => Navigator.of(context).pop(false),
            ),
          ],
        ),
      ),
    );
  }

  Widget _formCard({
    required String title,
    required IconData icon,
    required List<Widget> children,
  }) {
    return AppCard(
      padding: const EdgeInsets.all(16),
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
          const SizedBox(height: 14),
          ...children,
        ],
      ),
    );
  }

  Widget _field({
    required TextEditingController controller,
    required String label,
    String? hint,
    IconData? icon,
    String? prefixText,
    TextInputType? keyboardType,
    List<TextInputFormatter>? inputFormatters,
    String? Function(String?)? validator,
    int maxLines = 1,
  }) {
    return TextFormField(
      controller: controller,
      keyboardType: keyboardType ?? TextInputType.text,
      inputFormatters: inputFormatters,
      maxLines: maxLines,
      validator: validator,
      style: const TextStyle(fontSize: 13),
      decoration: InputDecoration(
        labelText: label,
        hintText: hint,
        prefixText: prefixText,
        prefixIcon: icon == null ? null : Icon(icon, size: 19),
        alignLabelWithHint: maxLines > 1,
      ),
    );
  }

  String _rupiah(double value) {
    final digits = value.toStringAsFixed(0);
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buffer.write('.');
      buffer.write(digits[i]);
    }
    return 'Rp $buffer';
  }
}

class _ErrorBanner extends StatelessWidget {
  const _ErrorBanner({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.dangerSoft,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.danger.withValues(alpha: 0.2)),
      ),
      child: Row(
        children: [
          const Icon(
            Icons.error_outline_rounded,
            size: 17,
            color: AppColors.danger,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              message,
              style: const TextStyle(
                fontSize: 11.5,
                color: Color(0xFF991B1B),
                height: 1.4,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _InfoBanner extends StatelessWidget {
  const _InfoBanner({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.orangeSoft,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.orange.withValues(alpha: 0.25)),
      ),
      child: Row(
        children: [
          const Icon(
            Icons.info_outline_rounded,
            size: 17,
            color: AppColors.orange,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              message,
              style: const TextStyle(
                fontSize: 11.5,
                color: Color(0xFF9A3412),
                height: 1.4,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
