# InBill — SaaS Tagihan Internet (Multi-Tenant)

Fondasi backend & Web Admin untuk aplikasi SaaS tagihan internet milik banyak mitra
**ISP / RT-RW Net** (multi-tenant), dengan aplikasi mobile Flutter yang mengonsumsi API.

## Stack

| Bagian | Teknologi |
| --- | --- |
| Backend | Laravel 12, PHP 8.2 |
| Auth API | Laravel Sanctum 4 (Bearer token) |
| Hak akses | Spatie Laravel-Permission 6 (role + permission) |
| Web Admin | Blade + Tailwind CSS v4 (`@tailwindcss/vite`) |
| MikroTik | `evilfreelancer/routeros-api-php` 1.8 (butuh `ext-sockets`) |
| Mobile | Flutter (konsumsi REST API) |

## Status fitur

**Fase 1 — Fondasi multi-tenant**

- Tabel `tenants` + kolom `tenant_id`, `role`, `is_active`, `last_login_at` pada `users`.
- Peran `superadmin` (platform), `admin` (mitra), `petugas` (mitra).
- **Global scope tenant otomatis** — Admin & Petugas hanya bisa membaca data miliknya.
- Middleware `IdentifyTenant` yang berjalan **sebelum route model binding**.
- Pengisian `tenant_id` otomatis saat create + proteksi pemindahan tenant.
- Login Web Admin (session) dan Login API (Sanctum token) + blokir akun/mitra nonaktif.
- Dashboard Web Admin dengan palet warna merah/oranye/putih.
- Halaman daftar pengguna (ter-scope tenant) & daftar mitra (khusus Super Admin).

**Fase 2 — Master data pelanggan & sinkronisasi MikroTik**

- Tabel `routers` (IP/DDNS, port API, username, **password terenkripsi**) + tombol Tes Koneksi.
- Tabel `customers` dengan **nomor internet unik per mitra**, WhatsApp, paket, biaya,
  status, dan `mikrotik_service_type` (`ppp` / `hotspot` / `dhcp`).
- Integrasi RouterOS lewat `evilfreelancer/routeros-api-php`:
  `/ppp/secret/print`, `/ip/hotspot/user/print`, `/ip/dhcp-server/lease/print`.
- **Wizard impor 2 langkah**: form 3 checkbox sumber data → **pratinjau bercawang centang** →
  konfirmasi. Duplikat nomor internet terdeteksi otomatis dan tidak bisa dicentang.
- Filter "hanya lease static" untuk DHCP agar IP pelanggan tidak berubah.
- REST API untuk router, pelanggan, dan impor (dipakai aplikasi Flutter).

**Fase 3 — Engine tagihan & akumulasi tunggakan**

- Tabel `invoices`: `period_month`, `period_year`, `base_amount`, `arrears_amount`,
  `total_amount`, `status` (`unpaid` / `paid` / `overdue`), `paid_amount`, `due_date`.
- **Scheduler otomatis** (`invoices:generate`) berjalan harian dan menerbitkan tagihan
  pada tanggal jatuh tempo mitra (`settings.billing_due_day`, default tanggal 1).
- **Akumulasi tunggakan** dengan mekanisme *carry-forward* + penanda
  `carried_into_invoice_id` agar nominal tidak pernah terhitung dua kali.
- `invoices:mark-overdue` menandai tagihan lewat jatuh tempo secara otomatis.
- Web Admin: daftar tagihan per periode, detail tagihan, pembuatan manual,
  tandai lunas, laporan tunggakan, dan pengaturan tanggal jatuh tempo.
- REST API tagihan + tunggakan untuk aplikasi Flutter.

**Fase 4 — Kas masuk: manual & payment gateway**

- Tabel `payments`: metode (`cash`, `manual_transfer`, `payment_gateway`), nominal,
  **bukti transfer**, `collected_by` (petugas/admin), status, dan data gateway
  (`va_number`, `qr_string`, `payment_url`, `expires_at`).
- **Pembayaran parsial** didukung: tagihan baru lunas setelah total terbayar
  menutup `total_amount`.
- **Midtrans** & **Xendit**: pembuatan QRIS dan Virtual Account otomatis.
- **Webhook** `/api/webhooks/{provider}` mengubah tagihan menjadi `paid` secara
  real-time, dengan verifikasi signature dan sifat **idempoten**.
- Web Admin: daftar kas masuk, detail pembayaran + instruksi VA/QRIS, unduh bukti
  transfer, form bayar manual & gateway pada halaman tagihan.
- REST API pembayaran untuk aplikasi Flutter.

**Fase 6 — Manajemen paket internet & penerapan harga**

- Tabel `packages` per mitra: nama, kode, **profil MikroTik**, kecepatan,
  **harga per bulan**, deskripsi, status aktif.
- Menu **Paket Internet** (Admin): CRUD + datatable + hapus massal.
- Kolom `customers.package_id`: menerapkan paket menyalin **nama & harga** ke
  pelanggan sehingga tagihan bulanan otomatis memakai harga paket.
- **Aksi massal "Terapkan Paket"** di menu Pelanggan: centang pelanggan → pilih
  paket → harga langsung diterapkan (dipakai setelah impor dari MikroTik).
- **Impor MikroTik**: paket dicocokkan otomatis dari profil RouterOS, atau
  memakai satu paket default untuk semua baris yang diimpor.

Belum tersedia (fase berikutnya): isolir otomatis ke MikroTik, reminder WhatsApp,
dan rekonsiliasi mutasi bank.

**Fase 5 — Kredensial gateway platform & klaim mitra**

- Tabel `payment_gateway_settings`: kredensial Midtrans/Xendit **terenkripsi**,
  hanya dapat diubah **Super Admin**; `.env` hanya fallback.
- Seluruh dana gateway masuk ke rekening platform, lalu disalurkan ke mitra lewat
  tabel `settlements` (klaim).
- Admin mitra mengajukan klaim per bulan; Super Admin menyetujui, menandai
  transfer (+ bukti), atau menolak (pembayaran otomatis dilepas).
- `payments.settlement_id` mencegah satu pembayaran diklaim dua kali.
- Pembayaran **tunai/transfer manual tidak pernah masuk klaim** karena uangnya
  langsung diterima mitra.

## Cara kerja isolasi tenant

```
Request
  → middleware auth (web/sanctum)  ── memuat user
  → IdentifyTenant                 ── set TenantContext (null untuk Super Admin)
  → SubstituteBindings             ── route model binding ikut ter-scope
  → Controller                     ── query otomatis WHERE tenant_id = <aktif>
```

1. `App\Support\TenantContext` adalah singleton per request/job yang menyimpan tenant aktif.
2. `App\Models\Scopes\TenantScope` menambahkan `where tenant_id = ...` pada setiap query
   model yang memakai trait `App\Models\Concerns\BelongsToTenant`.
3. Trait tersebut juga mengisi `tenant_id` saat create dan menolak perubahan `tenant_id`
   ke mitra lain (`TenantIsolationException`).
4. Super Admin tidak punya tenant aktif sehingga melihat seluruh data.

Untuk queue job / console command / unit test, bungkus pekerjaan dengan konteks tenant:

```php
app(\App\Support\TenantContext::class)->run($tenantId, function () {
    // semua query di sini otomatis ter-scope ke tenant tersebut
});

// atau lintas tenant
app(\App\Support\TenantContext::class)->withoutTenant(fn () => Customer::count());
```

## Struktur berkas penting

```
app/
  Models/Tenant.php                       # mitra ISP / RT-RW Net
  Models/User.php                         # peran + sinkronisasi role Spatie
  Models/Router.php                       # perangkat MikroTik (password terenkripsi)
  Models/Customer.php                     # master data pelanggan
  Models/Invoice.php                      # tagihan bulanan + scope outstanding/overdue
  Models/Payment.php                      # kas masuk (tunai/transfer/gateway)
  Models/PaymentGatewaySetting.php        # kredensial gateway platform (terenkripsi)
  Models/Settlement.php                   # klaim dana gateway mitra → Super Admin
  Models/Package.php                      # paket internet + harga per bulan
  Models/Concerns/BelongsToTenant.php     # trait untuk model milik tenant
  Models/Scopes/TenantScope.php           # global scope isolasi data
  Support/TenantContext.php               # konteks tenant per request
  Http/Middleware/IdentifyTenant.php      # penentu tenant aktif
  Http/Middleware/EnsureSuperAdmin.php    # guard area platform
  Http/Controllers/Admin/*                # Web Admin
  Http/Controllers/Api/*                  # REST API (Flutter)
  Services/BillingSummaryService.php      # agregasi kartu dashboard
  Services/Billing/
    InvoiceGenerator.php                  # mesin pembuat tagihan + carry-forward
    GenerationResult.php                  # ringkasan hasil generate
    ArrearsService.php                    # rumus tunggakan & laporan
  Services/Payments/
    PaymentGateway.php                    # kontrak gateway (charge + parse webhook)
    MidtransGateway.php                   # QRIS/VA + verifikasi SHA512
    XenditGateway.php                     # QRIS/VA + verifikasi x-callback-token
    GatewayManager.php                    # pemilihan driver (bisa di-fake saat test)
    PaymentService.php                    # catat manual, charge, terapkan webhook
    SettlementService.php                 # hitung & alur klaim ke Super Admin
    SettlementException.php               # aturan bisnis klaim
    GatewayCharge.php                     # DTO hasil charge
    GatewayNotification.php               # DTO notifikasi webhook
    PaymentException.php                  # pelanggaran aturan bisnis
    PaymentGatewayException.php           # kegagalan komunikasi gateway
  Console/Commands/
    GenerateMonthlyInvoices.php           # invoices:generate
    MarkOverdueInvoices.php               # invoices:mark-overdue
  Services/MikroTik/
    MikroTikGateway.php                   # kontrak pembuat client (bisa di-fake)
    RouterOsGateway.php                   # implementasi produksi
    RouterOsClient.php                    # adapter evilfreelancer/routeros-api-php
    MikroTikClientInterface.php           # kontrak baca PPP/Hotspot/DHCP
    RouterOsDataMapper.php                # normalisasi data mentah RouterOS
    ImportOptions.php                     # 3 checkbox sumber + filter DHCP static
    ImportRow.php                         # satu baris pelanggan hasil normalisasi
    CustomerImportService.php             # preview() + import()
    ImportResult.php                      # ringkasan hasil impor
database/seeders/RolePermissionSeeder.php # role & permission
database/seeders/DemoTenantSeeder.php     # 2 mitra + 4 akun contoh
database/seeders/DemoCustomerSeeder.php   # 1 router demo (nonaktif) + 11 pelanggan
database/seeders/DemoInvoiceSeeder.php    # tagihan demo 2 periode via engine asli
resources/css/app.css                     # design token Tailwind v4
resources/js/csrf.js                      # auto-refresh token + retry 419
resources/js/datatable.js                 # pilih semua, bulk delete, auto-submit
resources/views/components/th-sort.blade.php       # header kolom sortable
resources/views/components/datatable-*.blade.php   # bulkbar & footer tabel
app/Http/Controllers/Admin/Concerns/HandlesDataTable.php  # perPage/sort/ids
resources/views/errors/419.blade.php      # halaman darurat 419 (mandiri)
resources/views/layouts/app.blade.php     # shell Web Admin + banner 419
app/Http/Responses/CsrfTokenMismatchResponse.php  # handler terpusat 419
tests/Support/FakeMikroTikClient.php      # client palsu untuk pengujian
```

## Alur impor pelanggan dari MikroTik

```
[1] GET  /admin/customers/import
      └─ centang sumber data: ☑ PPP  ☐ Hotspot  ☐ DHCP (+ ☑ hanya lease static)
         pilih router  →  POST /admin/customers/import/preview
[2] PRATINJAU (belum ada yang disimpan)
      └─ baca router → normalisasi → tandai duplikat
         baris duplikat: checkbox disabled + alasan
         baris siap impor: checkbox tercentang (bisa dilepas)
         →  POST /admin/customers/import/confirm  (selected[] = key baris)
[3] SIMPAN
      └─ router dibaca ULANG (data terbaru, tidak percaya data browser)
         hanya baris terpilih yang dibuat; duplikat tetap dilewati
         → redirect ke daftar pelanggan + ringkasan hasil
```

**Nomor internet** diambil dari: `name` (PPP), `name` (Hotspot), `host-name` atau
alamat IP (DHCP). Unik **per mitra** (`unique(tenant_id, internet_number)`), jadi dua
mitra boleh memiliki nomor yang sama.

**Nama & WhatsApp** diambil dari kolom `comment` di RouterOS — pola nomor Indonesia
(`08…`, `+62…`, `62…`) diekstrak lalu dinormalisasi ke `08xxxxxxxxxx`; sisanya
menjadi nama pelanggan. Contoh: `comment = "Budi Santoso 0812-3456-7890"` →
nama `Budi Santoso`, WhatsApp `081234567890`.

**Kunci baris** = `{serviceType}:{mikrotikId}` (mis. `ppp:*1`), dipakai untuk
mencocokkan pratinjau dengan konfirmasi.

## Engine tagihan & akumulasi tunggakan

### Siklus hidup tagihan

```
        invoices:generate (scheduler harian, 01:00)
                    │
                    ▼
   ┌────────────────────────────────────────────┐
   │ Untuk setiap mitra yang jatuh tempo hari ini│
   │  due_date = settings.billing_due_day        │
   └────────────────────────────────────────────┘
                    │
                    ▼
   base_amount    = customers.monthly_fee
   arrears_amount = Σ sisa tagihan periode sebelumnya
   total_amount   = base_amount + arrears_amount
   status         = unpaid
                    │
                    ▼
        invoices:mark-overdue (scheduler harian, 01:15)
                    │
        due_date < hari ini  →  status = overdue
```

Status hanya tiga: `unpaid`, `paid`, `overdue`. Nilai `overdue` juga dihitung
otomatis saat dibaca (`Invoice::effectiveStatus()`) sehingga tampilan tidak
menunggu command berjalan.

### Logika carry-forward (anti hitung ganda)

Contoh pelanggan dengan iuran Rp150.000 yang tidak pernah membayar:

| Periode | base | arrears | total | carried_into |
| --- | --- | --- | --- | --- |
| Juni | 150.000 | 0 | 150.000 | → Juli |
| Juli | 150.000 | 150.000 | 300.000 | → Agustus |
| Agustus | 150.000 | 300.000 | **450.000** | — |

Tanpa penanda `carried_into_invoice_id`, jumlah ketiga baris (900.000) akan
dianggap utang — padahal kewajiban pelanggan hanya **450.000**. Karena itu:

- Saat tagihan baru menyerap tunggakan, invoice lama diberi `carried_into_invoice_id`.
- Scope `Invoice::outstanding()` = `status IN (unpaid, overdue)` **dan**
  `carried_into_invoice_id IS NULL`.
- Saat invoice penyerap dilunasi, invoice yang diserapnya ikut ditandai lunas.

Rumus tunggakan yang dipakai `ArrearsService`:

```
tunggakan = Σ arrears_amount  (invoice terbuka, periode >= acuan)
          + Σ sisa tagihan    (invoice terbuka, periode <  acuan)
```

### Scheduler (cron)

`routes/console.php`:

```php
Schedule::command('invoices:generate')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('invoices:mark-overdue')->dailyAt('01:15')->withoutOverlapping();
```

Tambahkan satu baris cron di server:

```cron
* * * * * cd /path/ke/inbill && php artisan schedule:run >> /dev/null 2>&1
```

Command berjalan **setiap hari**, tetapi hanya memproses mitra yang tanggal
jatuh temponya sama dengan hari itu. Mitra dengan `billing_due_day = 5`
ditagih setiap tanggal 5; default mitra baru adalah tanggal 1.

### Perintah manual

```bash
# Lihat apa yang akan dibuat (tanpa menyimpan)
php artisan invoices:generate --dry-run

# Buat tagihan bulan berjalan untuk mitra yang jatuh tempo hari ini
php artisan invoices:generate

# Paksa semua mitra aktif (mis. setelah impor pelanggan massal)
php artisan invoices:generate --force

# Satu mitra saja, periode tertentu (backfill)
php artisan invoices:generate --tenant=netindo-net --month=7 --year=2026

# Ikut menagih pelanggan nonaktif
php artisan invoices:generate --force --include-inactive

# Tandai tunggakan
php artisan invoices:mark-overdue
```

Siapa yang ditagih: pelanggan berstatus **`active`** dan **`isolated`**
(terisolir tetap menunggak) dengan `monthly_fee > 0`. Status `inactive` dan
`stopped` dilewati kecuali memakai `--include-inactive`.

### Tanggal jatuh tempo

Diatur per mitra pada `tenants.settings.billing_due_day` (1–28) melalui
**Tagihan → Jadwal Jatuh Tempo**. Nilai dibatasi 28 agar aman pada Februari;
tanggal yang tidak ada pada suatu bulan otomatis di-*clamp* ke hari terakhir.

## Kas masuk: manual & payment gateway

### Tiga metode pembayaran

| Metode | Status awal | Bukti | Pencatat |
| --- | --- | --- | --- |
| `cash` | langsung `paid` | opsional | `collected_by` = admin/petugas |
| `manual_transfer` | langsung `paid` | **wajib** (JPG/PNG/WEBP/PDF ≤ 4 MB) | `collected_by` = admin/petugas |
| `payment_gateway` | `pending` → `paid` via webhook | — | sistem (webhook) |

Bukti transfer disimpan pada disk **privat** (`storage/app/private/payment-proofs/{tenant_id}`)
dan hanya bisa diunduh lewat route ber-otorisasi `admin/payments/{payment}/proof`.

### Pembayaran parsial

`paid_amount` pada invoice dijumlahkan setiap pembayaran masuk. Status baru
menjadi `paid` setelah total terbayar menutup `total_amount`:

```
Invoice Rp150.000
  pembayaran 1: Rp100.000 → status unpaid, sisa Rp50.000
  pembayaran 2: Rp50.000  → status paid,   sisa Rp0
```

Nominal melebihi sisa tagihan ditolak (`PaymentException`), dan pembayaran pada
tagihan yang sudah lunas juga ditolak.

### Konfigurasi gateway (dikelola Super Admin)

Kredensial Midtrans/Xendit **hanya dapat diubah Super Admin** melalui menu
**Payment Gateway** (`admin/settings/payment-gateway`). Nilai disimpan
terenkripsi pada tabel `payment_gateway_settings` dan tidak pernah ditampilkan
kembali (hanya `••••••••abcd`).

`.env` tetap didukung sebagai *fallback* (berguna untuk pengembangan/pengujian):

```dotenv
PAYMENT_GATEWAY=midtrans        # fallback bila belum ada baris aktif di DB
PAYMENT_GATEWAY_TIMEOUT=15

MIDTRANS_SERVER_KEY=SB-Mid-server-xxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxx
MIDTRANS_PRODUCTION=false       # false = sandbox

XENDIT_SECRET_KEY=xnd_development_xxxx
XENDIT_CALLBACK_TOKEN=token-rahasia-dari-dashboard-xendit
XENDIT_PRODUCTION=true
```

Hanya **satu** provider yang boleh aktif. Bila belum ada provider aktif,
tombol pembayaran gateway di halaman tagihan otomatis dinonaktifkan dan admin
diarahkan memakai pencatatan manual.

Kanal yang didukung (`Payment::CHANNELS`): `qris`, `va_bca`, `va_bni`, `va_bri`,
`va_mandiri`, `va_permata`.

### Webhook

| Provider | URL | Verifikasi |
| --- | --- | --- |
| Midtrans | `POST /api/webhooks/midtrans` | `SHA512(order_id + status_code + gross_amount + server_key)` |
| Xendit | `POST /api/webhooks/xendit` | header `x-callback-token` |

Alur:

```
Gateway  ──POST──▶  /api/webhooks/{provider}
                        │
                        ├─ signature valid?  ── tidak ──▶ 403 (tidak ada perubahan data)
                        ├─ pembayaran ditemukan? ── tidak ──▶ 200 "ignored"
                        ├─ status paid  ──▶ payment.status=paid, invoice.applyPayment()
                        ├─ status expire/failed ──▶ payment.status=expired/failed
                        └─ sudah paid sebelumnya ──▶ 200 tanpa menambah paid_amount (idempoten)
```

Pemetaan status Midtrans: `settlement`/`capture(accept)` → paid, `pending` → pending,
`expire` → expired, `cancel`/`deny`/`failure` → failed, `refund` → refunded.
Pemetaan Xendit: `PAID`/`SUCCEEDED`/`SETTLED` → paid, `EXPIRED` → expired, dst.

Endpoint webhook berada **di luar** `auth:sanctum` (dipanggil server gateway),
di-throttle 120 permintaan/menit, dan tidak memakai konteks tenant sehingga
pembayaran lintas mitra tetap dapat ditemukan lewat `external_id`.

### Menandai lunas dari halaman tagihan

Tombol lama "Tandai Lunas" kini **membuat record pembayaran tunai** sebesar sisa
tagihan, sehingga tidak ada lagi tagihan lunas tanpa jejak kas masuk.

## Kepemilikan dana & klaim ke Super Admin

### Ke mana uangnya pergi?

| Metode | Rekening tujuan | Perlu klaim? |
| --- | --- | --- |
| `cash` | Admin/petugas mitra (langsung) | **Tidak** |
| `manual_transfer` | Rekening mitra (bukti diunggah) | **Tidak** |
| `payment_gateway` | **Rekening platform (Super Admin)** | **Ya** |

Karena dana gateway masuk ke rekening platform sementara tagihan pelanggan sudah
lunas, Super Admin berutang kepada mitra sebesar dana tersebut. Utang itu
diselesaikan lewat **klaim** (`settlements`).

### Alur klaim

```
[Admin mitra]                        [Super Admin]
Pilih bulan
   │
   ├─ Pratinjau: daftar pembayaran gateway lunas
   │  yang BELUM pernah diklaim (paid_at di bulan itu)
   │
   ├─ Ajukan klaim  ──▶ status: Diajukan
   │                    pembayaran ditautkan (payments.settlement_id)
   │                    → tidak mungkin diklaim dua kali
   │
   │                                  Tinjau nominal vs mutasi
   │                                     ├─ Setujui ──▶ Disetujui
   │                                     │              └─ Tandai transfer (+ bukti) ──▶ Sudah Ditransfer
   │                                     └─ Tolak (+ alasan) ──▶ Ditolak
   │                                                             payment dilepas (settlement_id = null)
   └─ Dapat mengajukan klaim baru untuk periode yang sama
```

Aturan yang dijaga sistem:

1. **Hanya pembayaran gateway** (`method = payment_gateway`, `status = paid`,
   `settlement_id IS NULL`) yang masuk klaim — tunai & transfer manual selalu
   dikecualikan.
2. Satu periode hanya boleh punya **satu klaim berjalan**; klaim baru dapat
   diajukan setelah yang lama ditolak atau selesai.
3. Pembayaran dikunci saat klaim diajukan; penolakan melepasnya kembali.
4. Periode klaim memakai **bulan `paid_at`** (bulan uang benar-benar masuk),
   bukan bulan periode tagihan.

### Hak akses

| Aksi | Admin mitra | Petugas | Super Admin |
| --- | --- | --- | --- |
| Atur kredensial gateway | ✗ | ✗ | ✓ |
| Lihat klaim | ✓ (miliknya) | ✗ | ✓ (semua mitra) |
| Ajukan klaim | ✓ | ✗ | ✗ (tanpa tenant) |
| Setujui / tolak / tandai transfer | ✗ | ✗ | ✓ |

Permission: `settings.gateway`, `settlements.view`, `settlements.request`,
`settlements.manage`.

### Ringkasan kewajiban platform

Halaman **Klaim Mitra** (Super Admin) menampilkan:

- **Belum Diklaim** — dana gateway lunas yang belum diajukan mitra.
- **Klaim Berjalan** — total nominal klaim berstatus Diajukan/Disetujui.
- **Sudah Ditransfer** — akumulasi kewajiban yang telah dibayar.
- Tabel **Dana Gateway Belum Diklaim per mitra** untuk memantau saldo utang.

## Persiapan di sisi RouterOS

```routeros
/ip service enable api          # port 8728  (atau: enable api-ssl → 8729)
/user add name=inbill group=read password=KuatSekali address=203.0.113.10/32
```

Beri user hak minimal `api, read, write`, dan batasi akses API hanya dari IP server
InBill. Kredensial diisi pada menu **Router MikroTik → Tambah Router**, lalu tekan
**Tes Koneksi** untuk memastikan `/system/identity/print` dapat dibaca.

## Instalasi

**Prasyarat:** PHP 8.2+ dengan ekstensi **`sockets`** aktif (wajib untuk library
MikroTik). Di XAMPP: buka `php.ini`, hapus `;` pada `extension=sockets`, lalu restart.

```bash
composer install
npm install
copy .env.example .env        # Windows
php artisan key:generate
php artisan migrate --seed
npm run build                 # atau: npm run dev
php artisan serve
```

Buka `http://localhost:8000` → diarahkan ke halaman login.

> **Catatan keamanan:** `APP_KEY` dipakai untuk mengenkripsi password router.
> Jangan pernah mengganti `APP_KEY` pada instalasi berjalan — password router
> yang sudah tersimpan tidak akan bisa didekripsi lagi.

### Akun demo (hasil seeder)

| Email | Peran | Mitra | Sandi |
| --- | --- | --- | --- |
| superadmin@inbill.test | Super Admin | — (lintas mitra) | `password` |
| admin@netindo.test | Admin Mitra | Netindo RT/RW Net | `password` |
| petugas@netindo.test | Petugas | Netindo RT/RW Net | `password` |
| admin@mitrafiber.test | Admin Mitra | Mitra Fiber ISP | `password` |

Seeder juga membuat **Router Demo Netindo** (status *nonaktif* — isi kredensial
asli dulu) beserta 11 pelanggan contoh PPP/Hotspot/DHCP, lalu menerbitkan
tagihan demo **dua periode** lewat engine asli: sebagian dilunasi dan sisanya
menjadi tunggakan yang ikut pada tagihan periode berjalan.
Mitra Netindo memakai jatuh tempo **tanggal 5**, Mitra Fiber **tanggal 1**.

## API Mobile (Sanctum)

Semua request wajib mengirim header `Accept: application/json`.

| Method | Endpoint | Auth | Keterangan |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | — | `email`, `password`, `device_name` → token |
| GET | `/api/auth/me` | Bearer | Profil + tenant + role + permission |
| POST | `/api/auth/logout` | Bearer | Cabut token perangkat aktif |
| GET | `/api/routers` | `routers.view` | Daftar router (password tidak pernah ikut) |
| POST | `/api/routers` | `routers.manage` | Tambah router |
| GET | `/api/routers/{id}` | `routers.manage` | Detail router |
| PUT | `/api/routers/{id}` | `routers.manage` | Ubah router (password kosong = tidak diubah) |
| DELETE | `/api/routers/{id}` | `routers.manage` | Hapus router (pelanggan tetap ada) |
| POST | `/api/routers/{id}/test-connection` | `routers.manage` | 200 + info router / 502 bila gagal |
| GET | `/api/customers` | `customers.view` | Filter: `search`, `service`, `status`, `router_id`, `per_page` |
| POST | `/api/customers` | `customers.manage` | Tambah pelanggan manual |
| GET | `/api/customers/{id}` | `customers.manage` | Detail pelanggan |
| PUT | `/api/customers/{id}` | `customers.manage` | Ubah pelanggan |
| DELETE | `/api/customers/{id}` | `customers.manage` | Hapus pelanggan (soft delete) |
| POST | `/api/customers/import/preview` | `customers.import` | **Pratinjau** + flag duplikat |
| POST | `/api/customers/import` | `customers.import` | **Simpan** baris terpilih |
| GET | `/api/invoices` | `invoices.view` | Filter: `year`, `month`, `status`, `search`, `per_page` |
| GET | `/api/invoices/{id}` | `invoices.view` | Detail tagihan |
| POST | `/api/invoices/generate` | `invoices.manage` | Buat tagihan satu periode |
| POST | `/api/invoices/{id}/pay` | `payments.manage` | Tandai lunas (membuat pembayaran tunai) |
| GET | `/api/payments` | `payments.view` | Filter: `search`, `method`, `status`, `invoice_id` |
| GET | `/api/payments/{id}` | `payments.view` | Detail + data VA/QRIS |
| GET | `/api/payment-channels` | `payments.view` | Kanal tersedia + provider aktif |
| POST | `/api/invoices/{id}/payments` | `payments.manage` | Catat tunai/transfer (+ `proof`) |
| POST | `/api/invoices/{id}/charge` | `payments.gateway` | Buat QRIS / Virtual Account |
| POST | `/api/webhooks/{provider}` | — (signature) | Webhook Midtrans/Xendit |
| GET | `/api/arrears` | `invoices.view` | Tunggakan per pelanggan + total |

Contoh:

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@netindo.test","password":"password","device_name":"flutter"}'

curl http://localhost:8000/api/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

### Pratinjau impor (dipakai aplikasi Flutter)

```bash
curl -X POST http://localhost:8000/api/customers/import/preview \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"router_id":1,"sources":["ppp","dhcp"],"dhcp_static_only":true}'
```

Respons:

```json
{
  "router": { "id": 1, "name": "Router Pusat", "endpoint": "10.10.10.1:8728" },
  "options": { "ppp": true, "hotspot": false, "dhcp": true, "dhcp_static_only": true },
  "summary": { "total": 42, "selectable": 39, "duplicates": 3 },
  "data": [
    {
      "key": "ppp:*1",
      "service_type": "ppp",
      "service_label": "PPP (PPPoE)",
      "internet_number": "budi01",
      "name": "Budi Santoso",
      "whatsapp": "081234567890",
      "package_name": "10M",
      "status": "active",
      "status_label": "Aktif",
      "ip_address": "10.10.0.2",
      "is_duplicate": false,
      "duplicate_reason": null,
      "is_selectable": true
    }
  ]
}
```

Konfirmasi (kirim `key` baris yang dicentang):

```bash
curl -X POST http://localhost:8000/api/customers/import \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"router_id":1,"sources":["ppp"],"selected":["ppp:*1","ppp:*2"]}'
```

### Membuat pembayaran QRIS (Flutter)

```bash
curl -X POST http://localhost:8000/api/invoices/12/charge \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"channel":"qris"}'
```

Respons berisi `qr_string`, `payment_url`, `expires_at`, dan `status: "pending"`.
Setelah pelanggan membayar, webhook gateway mengubah `status` menjadi `paid`
dan tagihan ikut lunas.

### Mencatat pembayaran tunai (Flutter, multipart)

```bash
curl -X POST http://localhost:8000/api/invoices/12/payments \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -F "method=manual_transfer" \
  -F "amount=150000" \
  -F "proof=@bukti-transfer.jpg"
```

Login ditolak (422) bila akun nonaktif atau mitra dalam status nonaktif.
Router yang tidak terjangkau mengembalikan **502** dengan `code: "mikrotik_unreachable"`
dan pesan ramah tanpa membocorkan kredensial.

## Palet warna (Web Admin & Mobile)

Token Tailwind v4 didefinisikan di `resources/css/app.css`:

| Token | Hex | Pemakaian |
| --- | --- | --- |
| `surface` | `#FFFFFF` | latar kartu |
| `canvas` | `#F8F9FA` | latar halaman / daftar tagihan |
| `primary` | `#D32F2F` | AppBar, badge tunggakan/isolir |
| `primary-strong` | `#C62828` | tombol payment gateway |
| `accent` | `#F57C00` | tombol aksi utama (Sinkronisasi MikroTik, Buat Tagihan) |
| `accent-strong` | `#FF6D00` | sorotan / hover |
| `success` | `#2E7D32` | kartu lunas / pemasukan |

Kelas siap pakai: `.card`, `.card-overdue` (gradasi merah→oranye), `.btn-accent`,
`.btn-primary`, `.btn-outline-primary`, `.badge-danger`, `.badge-warning`,
`.badge-success`, `.badge-neutral`.

## Penanganan error 419 (Page Expired)

Error 419 terjadi ketika token CSRF tidak lagi cocok dengan sesi — biasanya
karena halaman dibiarkan terbuka melewati `SESSION_LIFETIME`, cookie terhapus,
atau sesi di-regenerate. Ditangani di tiga lapisan:

### 1. Server: satu handler terpusat

`App\Http\Responses\CsrfTokenMismatchResponse` (didaftarkan pada
`bootstrap/app.php` untuk `TokenMismatchException` **dan** `abort(419)`):

| Jenis permintaan | Perilaku |
| --- | --- |
| Web (form biasa) | **Redirect kembali** ke halaman asal + flash `csrf_expired` + input lama dikembalikan (password & `_token` tidak) |
| Tanpa referer | Diarahkan ke `login` (guest) atau `dashboard` (sudah login) |
| JSON / AJAX / `api/*` | `419` + `{"code":"csrf_token_mismatch","refresh":true}` |

Proteksi redirect: hanya URL **same-host** atau relatif yang dipakai, skema
selain `http/https` ditolak (mencegah open redirect lewat header `Referer`),
dan referer menuju `/logout` diabaikan.

### 2. Klien: token diperbarui otomatis

`resources/js/csrf.js` (di-import `app.js`):

- Menyimpan token pada `<meta name="csrf-token">`, seluruh `input[name="_token"]`,
  dan header default axios sekaligus.
- Saat tab kembali aktif (`visibilitychange`) atau halaman dipulihkan dari
  back-forward cache (`pageshow`), token diambil ulang dari `GET /csrf-token`
  (dibatasi sekali per 30 detik).
- Bila request axios tetap menerima **419**, token diperbarui lalu request
  **diulang sekali** secara otomatis.

Endpoint pendukung: `GET /csrf-token` → `{"token":"..."}` (throttle 60/menit,
`Cache-Control: no-store`).

### 3. Tampilan: pesan selalu terlihat

- Banner **"Sesi berakhir (419)"** otomatis muncul di semua halaman karena
  dipasang pada `layouts/app.blade.php` dan `layouts/guest.blade.php`.
- `resources/views/errors/419.blade.php` — halaman darurat **mandiri tanpa
  `@vite`** (CSS inline, memakai palet yang sama) sehingga tetap tampil walau
  aset gagal dimuat.

### Bila 419 masih sering muncul

1. Naikkan `SESSION_LIFETIME` (menit) pada `.env`, misal `480` untuk 8 jam kerja.
2. Pastikan `SESSION_DRIVER=database` (bukan `array`) dan tabel `sessions` ada.
3. Pastikan `APP_URL` serta `SESSION_DOMAIN` sesuai domain yang diakses agar
   cookie sesi tidak ditolak browser.
4. Jangan mengganti `APP_KEY` pada instalasi berjalan (semua cookie sesi lama
   menjadi tidak valid).

## Tabel gaya datatable, aksi massal & hapus berantai

Seluruh halaman daftar memakai pola tampilan datatable yang sama.

### Komponen bersama

| Berkas | Fungsi |
| --- | --- |
| `resources/views/components/th-sort.blade.php` | Header kolom yang dapat diurutkan (klik untuk asc/desc) |
| `resources/views/components/datatable-bulkbar.blade.php` | Bar "N dipilih" + tombol hapus massal |
| `resources/views/components/datatable-footer.blade.php` | "Menampilkan X–Y dari Z" + pemilih jumlah baris + paginasi |
| `resources/js/datatable.js` | Pilih semua, hitung terpilih, kirim bulk delete, auto-submit filter |
| `App\Http\Controllers\Admin\Concerns\HandlesDataTable` | `perPage()` (whitelist 10/15/25/50/100), `sortParams()` (whitelist kolom), `selectedIds()` |

Query string yang didukung semua tabel: `search`, `sort`, `dir`, `per_page`, `page`.

### Cakupan per halaman

| Halaman | Cari | Urutkan | Slice (per page) | Bulk delete |
| --- | --- | --- | --- | --- |
| Pengguna | ✓ | ✓ | ✓ | **✗ (sengaja dikecualikan)** |
| Mitra / Tenant | ✓ | ✓ | ✓ | ✓ |
| Router MikroTik | ✓ | ✓ | ✓ | ✓ |
| Pelanggan | ✓ | ✓ | ✓ | ✓ |
| **Paket Internet** | ✓ | ✓ | ✓ | ✓ |
| Tagihan | ✓ | ✓ | ✓ | ✓ |
| Tunggakan | ✓ | ✓ | ✓ | ✓ |
| Pembayaran | ✓ | ✓ | ✓ | ✓ |
| Klaim (admin) | ✓ | ✓ | ✓ | ✓ |
| Klaim Mitra (superadmin) | ✓ | ✓ | ✓ | ✓ |

Bulk delete hanya muncul untuk pengguna yang berhak menulis (Super Admin yang
hanya membaca tidak melihat tombolnya).

### Mengapa bulk delete dikirim lewat JS

Baris tabel dapat memuat `<form>` sendiri (tombol Lunas / Tes Koneksi / Hapus
per baris). Membungkus tabel dengan `<form>` akan menghasilkan form bersarang
yang tidak valid, sehingga `datatable.js` membuat form tersembunyi
(`_method=DELETE` + `ids[]`) saat tombol ditekan.

### Perilaku hapus per modul

| Modul | Efek samping |
| --- | --- |
| Pelanggan | **Seluruh tagihan (termasuk tunggakan) + riwayat pembayaran ikut dihapus** |
| Paket Internet | Pelanggan dilepas (`package_id = null`), harga terakhir tetap tersimpan |
| Tagihan | Pembayaran yang menempel ikut dihapus |
| Pembayaran | Nominal tagihan dikembalikan (`paid_amount` dikurangi, status dihitung ulang) |
| Tunggakan | Invoice terbuka pelanggan terpilih dihapus (invoice lunas tidak disentuh) |
| Router | Pelanggan tetap ada, hanya `router_id` dilepas |
| Mitra | Dilewati bila masih memiliki pengguna |
| Klaim | Pembayaran dilepas (`settlement_id = null`); klaim "Sudah Ditransfer" dilindungi |

### Hapus berantai pelanggan

Diterapkan di level model (`Customer::booted()` → event `deleting`) sehingga
berlaku untuk hapus tunggal, hapus massal, maupun pemanggilan dari kode lain:

```php
$customer->delete();        // pelanggan + tagihan + pembayaran di-soft delete
$customer->forceDelete();   // seluruh turunannya terhapus permanen
```

Urutannya: pembayaran dihapus lebih dulu, lalu tagihan, agar tidak ada referensi
ke invoice yang sudah hilang.

## Paket internet & penerapan harga

### Alur singkat

```
[Paket Internet]  →  [Pelanggan]  →  [Tagihan]
   nama + harga        package_id        monthly_fee
```

1. Admin membuat paket di menu **Paket Internet** (nama, harga per bulan,
   profil MikroTik opsional, kecepatan).
2. Paket diterapkan ke pelanggan lewat salah satu jalur:
   - **Form pelanggan** — pilih paket, nama & biaya terisi otomatis.
   - **Aksi massal** di menu Pelanggan — centang beberapa pelanggan, pilih paket,
     tekan **Terapkan Paket**.
   - **Impor MikroTik** — paket dicocokkan otomatis dari profil RouterOS, atau
     memakai satu paket default untuk semua baris.
3. Generator tagihan memakai `customers.monthly_fee` sebagai `base_amount`,
   sehingga harga paket langsung menjadi nominal tagihan bulan berikutnya.

### Pencocokan otomatis saat impor

Paket dicocokkan memakai `packages.mikrotik_profile` terhadap profile RouterOS
(`/ppp/secret profile` atau `/ip/hotspot/user profile`), tanpa membedakan huruf
besar/kecil. Contoh: profile `10M` → paket dengan profil MikroTik `10M`.

Halaman pratinjau impor menampilkan paket & harga hasil pencocokan per baris,
serta jumlah baris yang berhasil dicocokkan (`matchedCount`). Bila sebuah baris
tidak menemukan paket, pelanggan tetap tersimpan (harga 0) dan dapat diberi
harga belakangan lewat aksi massal.

### Perilaku harga

| Kejadian | Dampak pada pelanggan |
| --- | --- |
| Paket diterapkan | `package_id`, `package_name`, `monthly_fee` disalin dari paket |
| Harga paket diubah | Pelanggan **tidak** ikut berubah sampai paket diterapkan ulang (mencegah tagihan berubah diam-diam) |
| Paket dihapus | `package_id` pelanggan menjadi `null`, `package_name` & `monthly_fee` tetap |

### Hak akses

| Aksi | Admin | Petugas | Super Admin |
| --- | --- | --- | --- |
| Lihat paket | ✓ | ✓ | ✓ (lintas mitra, hanya baca) |
| Buat / ubah / hapus paket | ✓ | ✗ | ✗ |
| Terapkan paket ke pelanggan | ✓ | ✗ | ✗ |

Permission: `packages.view`, `packages.manage`.

## Pengujian

```bash
php artisan test          # 201 test, 758 assertion (SQLite in-memory)
vendor/bin/pint           # format kode
npm run build             # aset Web Admin
```

Cakupan:

| Berkas | Fokus |
| --- | --- |
| `TenantIsolationTest` | global scope, auto-fill `tenant_id`, proteksi pindah tenant, bypass Super Admin, urutan middleware vs route model binding |
| `AuthenticationTest` | login web & API, akun/mitra nonaktif, token Sanctum, logout |
| `DashboardTest` | render dashboard per peran, permission Spatie |
| `RouterManagementTest` | password terenkripsi & tidak bocor, nama unik per mitra, isolasi router, tes koneksi sukses/gagal |
| `CustomerImportTest` | pratinjau menandai duplikat, filter 3 sumber, filter DHCP static, impor hanya baris terpilih, idempoten |
| `Billing\InvoiceGenerationTest` | pelanggan mana yang ditagih, nominal, nomor invoice, idempotensi periode |
| `Billing\InvoiceArrearsTest` | akumulasi tunggakan lintas bulan, **anti hitung ganda**, laporan tunggakan |
| `Billing\InvoiceScheduleTest` | `due_date` per mitra, clamp akhir bulan, scheduler hanya mitra jatuh tempo, `--force`, `--tenant`, `--dry-run`, overdue, lunas menyeret invoice terserap |
| `Billing\InvoiceManagementTest` | halaman tagihan, generate manual, tandai lunas, pengaturan jatuh tempo, isolasi tenant |
| `Api\InvoiceApiTest` | endpoint Flutter: daftar, generate, pay, tunggakan, 403 petugas |
| `Payments\PaymentRecordingTest` | tunai/transfer, bukti transfer wajib & tersimpan privat, pembayaran parsial, tolak lebih bayar, `collected_by`, isolasi tenant |
| `Payments\PaymentGatewayTest` | charge VA & QRIS jadi pending, gateway gagal → payment failed, 403 petugas |
| `Payments\PaymentWebhookTest` | signature Midtrans valid/invalid, token Xendit, idempoten, expire, order tak dikenal, command expire |
| `Api\PaymentApiTest` | catat bayar via API, tolak lebih bayar, charge gateway, kanal, isolasi tenant |
| `Payments\GatewaySettingTest` | hanya Super Admin, kredensial terenkripsi & tersamar, satu provider aktif, charge diblokir bila belum diatur |
| `Payments\SettlementClaimTest` | hanya gateway lunas, tunai/transfer dikecualikan, klaim mengunci pembayaran, anti klaim ganda, setujui/tolak/transfer, isolasi tenant |
| `CustomerCascadeDeleteTest` | hapus pelanggan membersihkan tagihan + pembayaran, tidak menyentuh pelanggan lain, force delete permanen, cascade pada hapus massal |
| `DataTableTest` | slicing per_page, whitelist kolom sort, bulk delete per modul, reversal nominal pembayaran, proteksi klaim ditransfer, menu Pengguna tanpa bulk |
| `PackageManagementTest` | CRUD paket + harga, unik per mitra, isolasi tenant, hapus massal melepas pelanggan, aksi massal Terapkan Paket, penerapan via form, pencocokan paket saat impor, paket default impor, snapshot harga |
| `CsrfExpiredHandlingTest` | redirect balik + pesan, input lama tanpa password, 419 JSON, referer eksternal ditolak, token segar berfungsi, `abort(419)`, halaman 419 mandiri |

Pengujian MikroTik memakai `Tests\Support\FakeMikroTikClient` — **tidak** membuka
koneksi TCP, sehingga aman dijalankan di CI tanpa perangkat.

## Langkah berikutnya

1. **Isolir otomatis**: job harian yang menonaktifkan `/ppp/secret` untuk pelanggan
   `overdue` lebih dari N hari, lalu memulihkannya otomatis setelah lunas.
2. **Reminder WhatsApp** H-3 jatuh tempo dan konfirmasi pembayaran memakai
   `customers.whatsapp`.
3. **Kwitansi PDF** dan cetak massal per periode.
4. **Rekonsiliasi mutasi bank** untuk mencocokkan transfer manual.
5. **API klaim untuk Flutter**: saat ini klaim hanya tersedia di Web Admin;
   endpoint `/api/claims` dapat ditambahkan mengikuti pola `SettlementService`.
6. Aplikasi Flutter: layar tagihan, pembayaran QRIS/VA, dan riwayat kas masuk
   memakai endpoint `invoices`, `payments`, dan `payment-channels`.


