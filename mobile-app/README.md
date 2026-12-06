# InBill Mobile (Android)

Aplikasi Android untuk mitra ISP / RT-RW Net yang mengonsumsi REST API Laravel
InBill (Sanctum). Dibangun dengan **Flutter + Material 3**, dipadukan gaya
**shadcn** (kartu putih ber-border tipis, sudut membulat, elevasi datar, dan
tipografi Inter).

Palet: **merah** `#D32F2F`, **putih** `#FFFFFF`, **oranye** `#F57C00`.

## Fitur

| Modul | Kemampuan |
| --- | --- |
| Login | Email + kata sandi, token Sanctum disimpan lokal, alamat server bisa diubah |
| Dashboard | Pendapatan periode, tunggakan, tagihan belum dibayar, pelanggan aktif, collection rate, tagihan mendesak, pembayaran terakhir |
| Pelanggan | Cari/filter, detail, tambah, ubah, hapus (soft delete), panggilan & WhatsApp, salin nomor |
| Tagihan | Filter periode/status, cari, detail rincian, buat tagihan periode, tandai lunas |
| Pembayaran | Catat tunai / transfer (upload bukti), buat QRIS & Virtual Account, tampilkan QR, detail transaksi |
| Tunggakan | Total tunggakan + daftar per pelanggan |
| Router | Daftar router MikroTik dan tes koneksi |
| Paket | Daftar paket internet, harga, profil MikroTik, jumlah pelanggan |
| Akun | Profil & tenant, hak akses, pengaturan server, logout |

Menu mengikuti permission pengguna (`customers.manage`, `payments.gateway`,
`routers.view`, dst). Super Admin mendapat ringkasan platform (mitra & pengguna).

## Struktur

```
mobile-app/
├─ lib/
│  ├─ core/            # tema, warna, API client, storage, formatter
│  ├─ models/          # model JSON (User, Customer, Invoice, Payment, ...)
│  ├─ providers/       # AuthProvider (sesi & permission)
│  ├─ screens/         # login, dashboard, pelanggan, tagihan, pembayaran, ...
│  ├─ services/        # ApiService (pemetaan endpoint)
│  └─ widgets/         # komponen shadcn: AppCard, AppButton, StatusBadge, sheet
├─ assets/fonts/       # Inter Variable
├─ assets/icon/        # ikon launcher InBill
└─ tool/               # generator ikon
```

## Menjalankan

Prasyarat: Flutter 3.50+ dan Android SDK (keduanya sudah terpasang di mesin ini).

```bash
cd mobile-app
flutter pub get
flutter run
```

### Alamat server

- **Emulator Android** (default): `http://10.0.2.2:8000/api`
- **Perangkat fisik**: ganti lewat tautan *Pengaturan server* di layar login
  atau menu **Lainnya → Pengaturan server**, isi IP LAN server Laravel,
  contoh `http://192.168.1.10:8000/api`.

Jalankan backend dengan `php artisan serve --host=0.0.0.0 --port=8000` agar bisa
diakses perangkat lain. Aplikasi mengizinkan HTTP lokal (`usesCleartextTraffic`)
untuk pengembangan; gunakan HTTPS saat produksi.

Contoh akun seeder:

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Super Admin | `superadmin@inbill.test` | `password` |
| Admin Mitra | `admin@netindo.test` | `password` |
| Petugas | `petugas@netindo.test` | `password` |

## Build APK

```bash
flutter build apk --release
```

Hasil: `mobile-app/build/app/outputs/flutter-apk/app-release.apk`.
Build saat ini memakai penandatanganan debug bawaan Flutter (cukup untuk
instalasi internal). Untuk Play Store, buat keystore rilis dan atur
`signingConfigs` di `android/app/build.gradle.kts`.

## Endpoint API yang dipakai

Ditambah dua endpoint mobile pada backend:

| Method | Endpoint | Permission | Keterangan |
| --- | --- | --- | --- |
| GET | `/api/dashboard` | login | Ringkasan tenant / platform + tagihan mendesak + pembayaran terakhir |
| GET | `/api/packages` | `packages.view` | Daftar paket untuk form pelanggan |

Endpoint lain: `auth/login`, `auth/me`, `auth/logout`, `customers`,
`routers`, `invoices`, `invoices/{id}/pay`, `invoices/generate`,
`invoices/{id}/payments`, `invoices/{id}/charge`, `payments`,
`payment-channels`, dan `arrears`. `GET /api/invoices` kini menerima
`customer_id` untuk riwayat tagihan per pelanggan, dan respons login
menyertakan daftar `permissions`.

## Pemeriksaan

```bash
flutter analyze   # tanpa issue
flutter test      # lulus
php artisan test --filter=MobileDashboardApiTest   # dari root proyek
```
