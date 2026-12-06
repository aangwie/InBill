class AppConfig {
  AppConfig._();

  /// Android emulator memetakan host ke 10.0.2.2. Untuk perangkat fisik,
  /// ganti lewat layar login / pengaturan server dengan IP LAN server Laravel.
  static const defaultBaseUrl = 'http://10.0.2.2:8000/api';

  static const appName = 'InBill';
  static const appTagline = 'Tagihan internet, rapi dalam genggaman.';
  static const appVersion = '1.0.0';
}
