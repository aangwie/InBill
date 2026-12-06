/// Format angka & tanggal ala Indonesia tanpa dependensi locale tambahan.
class Fmt {
  Fmt._();

  static const _monthsShort = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
  ];

  static const monthsLong = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
  ];

  /// 150000 -> "150.000"
  static String number(num? value) {
    final v = (value ?? 0).round();
    final negative = v < 0;
    final digits = v.abs().toString();
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buffer.write('.');
      buffer.write(digits[i]);
    }
    return '${negative ? '-' : ''}$buffer';
  }

  /// 150000 -> "Rp 150.000"
  static String rupiah(num? value) => 'Rp ${number(value)}';

  /// 1250000 -> "Rp 1,3 jt"
  static String compactRupiah(num? value) {
    final v = (value ?? 0).toDouble();
    if (v.abs() >= 1000000000) {
      return 'Rp ${_trim(v / 1000000000)} M';
    }
    if (v.abs() >= 1000000) {
      return 'Rp ${_trim(v / 1000000)} jt';
    }
    if (v.abs() >= 1000) {
      return 'Rp ${_trim(v / 1000)} rb';
    }
    return rupiah(v);
  }

  static String _trim(double value) {
    final text = value.toStringAsFixed(1);
    return text.endsWith('.0') ? text.substring(0, text.length - 2) : text;
  }

  static DateTime? _parse(String? iso) {
    if (iso == null || iso.isEmpty) return null;
    return DateTime.tryParse(iso)?.toLocal();
  }

  /// "2026-12-06T..." -> "6 Des 2026"
  static String date(String? iso) {
    final dt = _parse(iso);
    if (dt == null) return '-';
    return '${dt.day} ${_monthsShort[dt.month - 1]} ${dt.year}';
  }

  /// "2026-12-06T..." -> "6 Des 2026, 14.05"
  static String dateTime(String? iso) {
    final dt = _parse(iso);
    if (dt == null) return '-';
    final hh = dt.hour.toString().padLeft(2, '0');
    final mm = dt.minute.toString().padLeft(2, '0');
    return '${date(iso)}, $hh.$mm';
  }

  /// "2026-12-06" -> "6 Des 2026" (date only string)
  static String dateOnly(String? value) {
    if (value == null || value.isEmpty) return '-';
    return date(value);
  }

  /// (12, 2026) -> "Desember 2026"
  static String period(int? month, int? year) {
    if (month == null || year == null) return '-';
    if (month < 1 || month > 12) return '$month/$year';
    return '${monthsLong[month - 1]} $year';
  }

  static String monthShort(int month) =>
      month >= 1 && month <= 12 ? _monthsShort[month - 1] : '-';

  /// "Rp 150.000 / bulan"
  static String perMonth(num? value) => '${rupiah(value)} / bulan';

  static String initials(String? name) {
    final words = (name ?? '')
        .trim()
        .split(RegExp(r'\s+'))
        .where((w) => w.isNotEmpty)
        .toList();
    if (words.isEmpty) return '?';
    if (words.length == 1) {
      final word = words.first;
      return word.substring(0, word.length >= 2 ? 2 : 1).toUpperCase();
    }
    return '${words.first.substring(0, 1)}${words.last.substring(0, 1)}'
        .toUpperCase();
  }

  static String relativeDays(int? days) {
    if (days == null || days <= 0) return 'Jatuh tempo';
    if (days == 1) return 'Lewat 1 hari';
    return 'Lewat $days hari';
  }

  static String dueLabel(String? dueDate) {
    final dt = DateTime.tryParse(dueDate ?? '');
    if (dt == null) return 'Tanpa jatuh tempo';
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final due = DateTime(dt.year, dt.month, dt.day);
    final diff = due.difference(today).inDays;
    if (diff == 0) return 'Jatuh tempo hari ini';
    if (diff > 0) return 'Jatuh tempo $diff hari lagi';
    return 'Terlambat ${diff.abs()} hari';
  }
}
