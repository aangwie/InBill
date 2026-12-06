import 'package:material_ui/material_ui.dart';

/// Palet InBill: merah sebagai warna utama, oranye sebagai aksen, dan
/// putih/abu netral sebagai kanvas — dipadukan dengan gaya shadcn.
class AppColors {
  AppColors._();

  static const red = Color(0xFFD32F2F);
  static const redStrong = Color(0xFFC62828);
  static const redSoft = Color(0xFFFDECEC);
  static const orange = Color(0xFFF57C00);
  static const orangeStrong = Color(0xFFFF6D00);
  static const orangeSoft = Color(0xFFFFF3E0);

  static const canvas = Color(0xFFF7F7F8);
  static const surface = Color(0xFFFFFFFF);
  static const surfaceMuted = Color(0xFFF4F4F5);
  static const border = Color(0xFFE4E4E7);
  static const borderStrong = Color(0xFFD4D4D8);

  static const ink = Color(0xFF18181B);
  static const inkMuted = Color(0xFF71717A);
  static const inkFaint = Color(0xFFA1A1AA);

  static const success = Color(0xFF16A34A);
  static const successSoft = Color(0xFFDCFCE7);
  static const warning = Color(0xFFD97706);
  static const warningSoft = Color(0xFFFEF3C7);
  static const danger = Color(0xFFDC2626);
  static const dangerSoft = Color(0xFFFEE2E2);
  static const info = Color(0xFF2563EB);
  static const infoSoft = Color(0xFFDBEAFE);

  static const gradientBrand = LinearGradient(
    colors: [redStrong, Color(0xFFE53935), orange],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static const gradientWarm = LinearGradient(
    colors: [redSoft, orangeSoft],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );
}
