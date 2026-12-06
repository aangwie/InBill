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
| PDF | `dompdf/dompdf` 3.1 (kwitansi siap cetak, tanpa akses jaringan) |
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
- Tabel `customers` dengan **nomor internet = kode mitra 3 digit + 8 digit angka**
  (unik global & tidak pernah dipakai ulang — lihat
  [Penomoran pelanggan](#penomoran-pelanggan)), WhatsApp, paket, biaya,
  status, dan `mikrotik_service_type` (`ppp` / `hotspot` / `dhcp`).
- Integrasi RouterOS lewat `evilfreelancer/routeros-api-php`:
  `/ppp/secret/print`, `/ip/hotspot/user/print`, `/ip/dhcp-server/lease/print`.
- **Wizard impor 2 langkah**: form 3 checkbox sumber data → **pratinjau bercawang centang** →
  konfirmasi. Duplikat **username MikroTik** terdeteksi otomatis dan tidak bisa dicentang.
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

Belum tersedia (fase berikutnya): isolir otomatis ke MikroTik dan rekonsiliasi
mutasi bank.

**Fase 7 — Notifikasi WhatsApp (satu sesi per mitra)**

- Tabel `whatsapp_platform_settings` (khusus Super Admin): base URL gateway,
  API key & webhook token **terenkripsi**, kode negara default, timeout, status
  aktif. Satu gateway melayani semua mitra.
- Tabel `whatsapp_sessions`: **satu perangkat per mitra** dengan `device_id`
  sendiri (`mitra-{id}`), sehingga pesan pelanggan mitra A terkirim dari nomor
  mitra A.
- Gateway: `https://gateway.billnesia.com` (Baileys). Base URL sudah terisi
  otomatis di halaman Super Admin, lengkap dengan tombol **Tes Koneksi** dan
  kartu **Tes Scan QR** (uji perangkat + diagnostik log gateway).
- Menu **WhatsApp** (Admin mitra): tombol hubungkan → QR dari gateway (data URL
  PNG) tampil sebagai gambar, polling status tiap 5 detik, putuskan perangkat,
  atur template, dan kirim pesan uji.
- Notifikasi otomatis **"sudah bayar"** setelah pembayaran tunai/transfer/gateway
  tercatat, serta pengingat **"belum bayar"** dari halaman tagihan.
- Halaman tagihan mendapat aksi **Kirim Pengingat WhatsApp** dan
  **Batalkan Status Lunas** (salah klik) yang mengarsipkan pembayaran terkait.

**Fase 8 — Halaman publik cek pembayaran & kwitansi PDF**

- Halaman depan `/` (tanpa login): pelanggan memasukkan **nomor internet** lalu
  memilih **bulan** dan **tahun** pembayaran.
- Status yang ditampilkan: **Lunas**, **Belum Dibayar/Tunggakan**, belum ada
  tagihan untuk periode itu, nomor tidak terdaftar, atau nomor dipakai beberapa
  mitra (ambigu).
- Bila **lunas**: rincian tagihan + riwayat pembayaran + tombol **kwitansi PDF
  siap cetak** (A4, dompdf) yang dapat dibuka/diunduh dan langsung dicetak.
- Navbar halaman publik memuat tombol **Masuk** menuju halaman login.
- Keamanan: pencarian lintas tenant tanpa membocorkan mitra lain, tautan PDF
  memakai **URL bertanda tangan** (berlaku 24 jam) dan hanya untuk tagihan
  lunas, serta pembatasan 15 permintaan/menit per IP.

**Fase 9 — Penomoran pelanggan: kode mitra 3 digit + 8 digit angka**

- `tenants.code` kini **selalu 3 digit** (`001`, `002`, …) dan menjadi prefiks
  nomor internet pelanggan.
- Nomor internet pelanggan **11 digit**: `kode mitra` + `8 digit` **acak**.
  Dibangkitkan otomatis atau diisi manual lewat form (tombol **Generate**).
- **Ledger `internet_numbers`** menjamin kode & angka yang sudah terpakai tidak
  pernah dipakai ulang — termasuk setelah pelanggan dihapus permanen.
- Nomor unik **global** (bukan hanya per mitra), sehingga tidak ada tabrakan
  antar mitra maupun antar pelanggan.
- Username RouterOS tetap tersimpan di `mikrotik_username`, jadi impor &
  sinkronisasi MikroTik tidak terpengaruh.
- Migrasi otomatis merapikan kode mitra lama (`MTR-001` → `001`) dan menomori
  ulang seluruh pelanggan yang sudah ada.

**Fase 10 — Menu Pemeliharaan platform (Super Admin)**

- Halaman **Platform → Pemeliharaan** berisi input **token GitHub**
  (`github_pat_...`), repositori, dan branch untuk menarik kode ke hosting.
- Tombol **Pull**, **Migrasi** (`php artisan migrate --force`),
  **Bersihkan Cache** (`optimize:clear` + `config:clear` + `cache:clear`), dan
  **Buat Symlink** (`storage:link`).
- Seluruh keluaran perintah tampil pada **panel terminal** berwarna dan
  tersimpan sebagai riwayat (`maintenance_logs`).
- Aset `public/build` ikut di repositori agar hosting cukup `git pull`.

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
  Models/WhatsAppSession.php              # sesi WhatsApp per mitra (QR, template)
  Models/InternetNumberRecord.php         # ledger nomor internet yang pernah terbit
  Support/InternetNumber.php              # aturan format kode mitra + 8 digit
  Services/Customers/InternetNumberGenerator.php  # next/resolve/register nomor
  Exceptions/InternetNumberException.php  # pelanggaran aturan penomoran
  Models/WhatsAppPlatformSetting.php      # base URL & API key gateway (terenkripsi)
  Models/Concerns/BelongsToTenant.php     # trait untuk model milik tenant
  Models/Scopes/TenantScope.php           # global scope isolasi data
  Support/TenantContext.php               # konteks tenant per request
  Http/Middleware/IdentifyTenant.php      # penentu tenant aktif
  Http/Middleware/EnsureSuperAdmin.php    # guard area platform
  Http/Controllers/Admin/*                # Web Admin
  Http/Controllers/Api/*                  # REST API (Flutter)
  Http/Controllers/PublicPaymentStatusController.php  # halaman publik + kwitansi PDF
  Http/Requests/PublicStatusLookupRequest.php         # validasi nomor/bulan/tahun
  Services/Pdf/InvoicePdfRenderer.php     # dompdf: kwitansi A4 siap cetak
  Services/Maintenance/
    ArtisanRunner.php                     # pembungkus Artisan::call() + keluaran
    ProcessRunner.php                     # Symfony Process + sensor token
    GitHubPuller.php                      # fetch + merge --ff-only
    CommandResult.php                     # DTO hasil perintah
  Models/GitHubSetting.php                # token GitHub terenkripsi (platform)
  Models/MaintenanceLog.php               # riwayat perintah + pewarnaan terminal
  Services/PublicStatus/
    PaymentStatusLookup.php               # pencarian lintas tenant (tanpa login)
    PaymentStatusResult.php               # DTO status: lunas/belum/ambigu/dst.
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
  Services/WhatsApp/
    WhatsAppGateway.php                   # kontrak gateway multi-sesi (bisa di-fake)
    HttpWhatsAppGateway.php               # adapter HTTP ke gateway WhatsApp
    WhatsAppGatewayManager.php            # pembuat driver + pengaturan platform
    WhatsAppNotifier.php                  # QR, template, kirim notifikasi
    SessionState.php                      # DTO status sesi
    WhatsAppException.php                 # pesan pengguna tanpa detail teknis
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
resources/js/whatsapp.js                  # QR (data URL) + polling status perangkat
resources/views/admin/whatsapp/index.blade.php       # sesi WhatsApp mitra (QR, template)
resources/views/admin/settings/whatsapp.blade.php    # gateway WhatsApp (Super Admin)
resources/views/layouts/public.blade.php             # shell halaman publik + tombol Masuk
resources/views/public/status.blade.php              # form cek pembayaran + hasil
resources/views/pdf/invoice-receipt.blade.php        # template kwitansi A4 (CSS inline)
resources/views/admin/settings/maintenance.blade.php # menu Pemeliharaan + terminal
resources/views/components/th-sort.blade.php       # header kolom sortable
resources/views/components/datatable-*.blade.php   # bulkbar & footer tabel
app/Http/Controllers/Admin/Concerns/HandlesDataTable.php  # perPage/sort/ids
resources/views/errors/419.blade.php      # halaman darurat 419 (mandiri)
resources/views/layouts/app.blade.php     # shell Web Admin + banner 419
app/Http/Responses/CsrfTokenMismatchResponse.php  # handler terpusat 419
tests/Support/FakeMikroTikClient.php      # client palsu untuk pengujian
```
## Penomoran pelanggan

### Format

```
001 58465882
└┬┘ └──┬───┘
 │     └── 8 digit angka acak (tidak berurutan, tidak mudah ditebak)
 └──────── kode mitra (3 digit, otomatis & unik)
```

Nomor internet selalu **11 digit** = `kode mitra` + `8 digit angka`.
Kode mitra menjadi prefiks sehingga nomor antar mitra tidak mungkin bertabrakan,
dan `tenants.code` kini selalu 3 digit (`001`, `002`, …).

| Aturan | Perilaku |
| --- | --- |
| Nomor kosong di form | dibangkitkan otomatis (angka **acak** yang belum terpakai) |
| Input form | **hanya 8 digit** (`maxlength=8`); kode mitra tampil terpisah di kiri |
| Isi 1–8 digit | dianggap angka pilihan admin, otomatis dipadkan (`42` → `00000042`) |
| Tempel 11 digit di form | prefiks dibuang, 8 digit terakhir yang dipakai |
| Kirim 11 digit lewat API | dipakai apa adanya, **wajib** diawali kode mitra sendiri |
| Isi 9–10 digit | ditolak (ambigu) |
| Nomor sudah pernah terbit | **ditolak**, termasuk nomor milik mitra lain |
| Nomor pelanggan yang dihapus | tetap terpakai (tidak dapat dipakai ulang) |

### Tombol Generate

Form pelanggan menampilkan prefiks kode mitra (tidak dapat diubah), input 8 digit,
dan tombol **Generate** yang memanggil
`GET /admin/customers/number-suggestion` (`admin.customers.number-suggestion`)
untuk meminta **8 digit angka acak** yang belum terpakai (mis. `58465882`,
bukan berurutan `00000001`).

Tombol ini mengisi **8 digit penuh sekaligus** (`58465882`, bukan `82`), dan
input dijaga tetap 8 karakter saat mengetik maupun menempel — nomor lengkap
11 digit otomatis dipotong menjadi 8 digit terakhir. Pratinjau di bawah input
menampilkan nomor lengkap (`001` + 8 digit) yang akan disimpan.

Angka acak dipilih lewat `InternetNumberGenerator::random()`, yang memeriksa
`isAvailable()` sebelum dipakai sehingga nomor **tidak akan sama** dengan:

- pelanggan mana pun milik mitra yang sama (termasuk yang sudah soft-delete),
- pelanggan mitra lain (prefiks kode mitra berbeda),
- nomor yang pernah terbit dan tercatat di ledger `internet_numbers`.

Bila angka acak yang terpilih ternyata terpakai, generator mencoba angka lain
(maksimal `RANDOM_ATTEMPTS = 50` kali) sampai mendapat nomor bebas. Nomor juga
dibangkitkan acak saat kolom dikosongkan dan disimpan.

### Ledger `internet_numbers`

Tabel ini mencatat **setiap nomor yang pernah diterbitkan** (`number` unik,
`tenant_id`, `digits`) dan tidak pernah dihapus walaupun pelanggannya dihapus
permanen. Inilah yang menjamin "kode dan angka yang sudah dipakai tidak boleh
dipakai lagi".

| Berkas | Peran |
| --- | --- |
| `App\Support\InternetNumber` | aturan format murni (format, compose, validasi, pretty) |
| `App\Services\Customers\InternetNumberGenerator` | `next()`, `resolve()`, `isAvailable()`, `register()` |
| `App\Models\InternetNumberRecord` | model ledger `internet_numbers` |
| `App\Exceptions\InternetNumberException` | pesan kesalahan ramah pengguna |

Penerbitan dilakukan otomatis di model `Customer` (`creating`) sehingga berlaku
untuk form web, API, impor MikroTik, seeder, dan factory.

### Hubungan dengan MikroTik

`mikrotik_username` tetap menyimpan username asli RouterOS (PPPoE/Hotspot/hostname
DHCP). Saat impor, nomor internet **dibangkitkan** dan username RouterOS disimpan
apa adanya, sehingga sinkronisasi perangkat tidak berubah. Deteksi duplikat impor
memakai `mikrotik_username`, bukan nomor internet.

### Migrasi data lama

Migrasi `2026_12_12_000001_create_internet_numbers_table`:

1. membuat tabel `internet_numbers`;
2. merapikan kode mitra lama (`MTR-001` → `001`) dan menjamin keunikannya;
3. menomori ulang seluruh pelanggan (termasuk yang soft-delete) sesuai urutan `id`
   per mitra, lalu mencatat setiap nomor ke ledger;
4. **tidak** mengubah `mikrotik_username` (itu username RouterOS sebenarnya).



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

Aplikasi Android (Flutter) tersedia di folder [`mobile-app/`](mobile-app/README.md).

Semua request wajib mengirim header `Accept: application/json`.

| Method | Endpoint | Auth | Keterangan |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | — | `email`, `password`, `device_name` → token + profil + permission |
| GET | `/api/auth/me` | Bearer | Profil + tenant + role + permission |
| POST | `/api/auth/logout` | Bearer | Cabut token perangkat aktif |
| GET | `/api/dashboard` | Bearer | Ringkasan dashboard mobile (tenant / platform) |
| GET | `/api/packages` | `packages.view` | Daftar paket internet untuk form pelanggan |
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
| GET | `/api/invoices` | `invoices.view` | Filter: `year`, `month`, `status`, `search`, `customer_id`, `per_page` |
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

### Hapus satuan vs hapus massal

| Aksi | Sifat | Dapat dipulihkan? |
| --- | --- | --- |
| Hapus satuan (tombol "Hapus" per baris) | **soft delete** (`deleted_at` diisi) | ✓ |
| **Hapus massal** (checkbox + tombol hapus) | **hard delete** (`DELETE` permanen) | ✗ |

Hapus massal sengaja memakai `forceDelete()` (lihat
`App\Http\Controllers\Admin\Concerns\PurgesRecords`) agar data yang memang
dibuang massal tidak menumpuk sebagai baris `deleted_at`. Konsekuensinya data
hilang dari database dan tidak dapat dikembalikan.

### Perilaku hapus massal per modul

| Modul | Efek samping (semua permanen) |
| --- | --- |
| Pelanggan | **Seluruh tagihan (termasuk tunggakan) + riwayat pembayaran ikut terhapus** |
| Paket Internet | Pelanggan dilepas (`package_id = null`), harga terakhir tetap tersimpan |
| Tagihan | Pembayaran yang menempel ikut terhapus |
| Pembayaran | Nominal tagihan dikembalikan (`paid_amount` dikurangi, status dihitung ulang) |
| Tunggakan | Invoice terbuka pelanggan terpilih terhapus (invoice lunas tidak disentuh) |
| Router | Pelanggan tetap ada, hanya `router_id` dilepas |
| Mitra | Dilewati bila masih memiliki pengguna |
| Klaim | Pembayaran dilepas (`settlement_id = null`); klaim "Sudah Ditransfer" dilindungi |

### Hapus berantai pelanggan

Diterapkan di level model (`Customer::booted()` → event `deleting`) sehingga
berlaku untuk hapus tunggal, hapus massal, maupun pemanggilan dari kode lain:

```php
$customer->delete();        // soft delete: pelanggan + tagihan + pembayaran
$customer->forceDelete();   // hard delete: seluruh turunannya terhapus permanen
```

Urutannya: pembayaran dihapus lebih dulu, lalu tagihan, agar tidak ada referensi
ke invoice yang sudah hilang. Karena hapus massal bersifat permanen, nomor
internet pelanggan yang dihapus langsung bebas dipakai kembali.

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

## Notifikasi WhatsApp (satu perangkat per mitra)

Gateway yang dipakai: **`https://gateway.billnesia.com`** — server Node.js
berbasis **Baileys** (multi-perangkat). Satu `device_id` = satu nomor WhatsApp,
sehingga setiap mitra memakai ponselnya sendiri dan pesan pelanggan mitra A
terkirim dari nomor mitra A.

### Pembagian peran

| Pengaturan | Siapa | Di mana |
| --- | --- | --- |
| Base URL gateway, API key, kode negara, timeout, status aktif, tes koneksi | Super Admin | Platform → WhatsApp Gateway |
| Scan QR, template pesan, notifikasi otomatis, pesan uji | Admin mitra | Menu WhatsApp |

Admin mitra **tidak** dapat mengubah base URL: satu gateway dipakai bersama,
tetapi setiap mitra memakai `device_id` sendiri (`mitra-{tenant_id}`).

### Alur menghubungkan

1. **Super Admin** membuka *Platform → WhatsApp Gateway*. Base URL sudah terisi
   otomatis dari `config('services.whatsapp.base_url')`
   (default `https://gateway.billnesia.com`, dapat ditimpa lewat `.env`), dan
   gateway langsung berstatus **Aktif** — tidak ada langkah tambahan. Gunakan
   **Tes Koneksi** (`GET /health`) untuk memastikan gateway merespons; kosongkan
   `WHATSAPP_GATEWAY_URL` di `.env` bila gateway ingin dimatikan.
2. **Admin mitra** membuka menu **WhatsApp** → **Hubungkan WhatsApp**.
3. Aplikasi memanggil `GET /qr/mitra-{id}`. Pada panggilan pertama gateway
   membalas `initializing` (sesi dibuat di latar belakang), lalu `pending` +
   `qr` berupa **data URL PNG**.
4. QR disimpan di `whatsapp_sessions.qr_string` (masa berlaku
   `WhatsAppNotifier::QR_TTL` = 60 detik) dan ditampilkan sebagai `<img>`.
5. Halaman mem-polling `admin/whatsapp/status` tiap 5 detik. Polling memanggil
   `GET /status/{device}`; **untuk semua status selain `connected`** aplikasi juga
   memanggil `GET /qr/{device}` karena hanya endpoint itu yang mengembalikan
   gambar QR (dan sekaligus memulai sesi di gateway). Begitu `connected`,
   halaman dimuat ulang.
6. **Muat Ulang QR** mengirim `force=1` → `GET /qr/{device}?force=true`
   (sesi di gateway dihapus, QR benar-benar baru).
7. **Putuskan Sesi** memanggil `POST /disconnect/{device}`.

> Catatan penting: `GET /status/{device}` **tidak** memuat gambar QR dan untuk
> perangkat baru hanya membalas `disconnected`/`connecting` — bukan `pending`.
> Karena itu QR wajib diambil dari `/qr/{device}`; tanpa ini QR tidak akan
> pernah tampil walaupun gateway sehat.

### Tes Scan QR (Super Admin)

Halaman *Platform → WhatsApp Gateway* memiliki kartu **Tes Scan QR** untuk
memverifikasi gateway end-to-end sebelum dipakai mitra:

1. Isi **Device ID Uji** (bawaan `inbill-test`, hanya huruf/angka/`-`/`_`).
2. **Minta QR** → `GET /qr/inbill-test`; panel menampilkan QR dan mem-polling
   status tiap 5 detik (`data-whatsapp-always-poll`), tanpa reload halaman.
3. Scan dengan WhatsApp Anda → status berubah menjadi **Terhubung** beserta
   nomor yang tertaut.
4. **Minta QR Baru** mengirim `force=1`; **Putuskan** memanggil
   `POST /disconnect/inbill-test`.

Selama QR belum muncul, panel menampilkan **Diagnostik gateway**: status mentah
(`initializing`, dst.) dan 8 baris terakhir `GET /logs/{device}`. Ini memisahkan
masalah aplikasi dari masalah server gateway.

| Gejala di log gateway | Arti |
| --- | --- |
| `Connection closed. Status: 405` berulang | WhatsApp menolak handshake (WebSocket upgrade) dari server gateway. QR **tidak akan pernah** muncul sampai ini diperbaiki di sisi gateway — lihat [`docs/whatsapp-gateway-troubleshooting.md`](docs/whatsapp-gateway-troubleshooting.md). |
| `Connection closed. Status: 401` | Sesi sudah logout dari ponsel; minta QR baru. |
| `Connection closed. Status: 440` | Sesi diambil alih perangkat lain. |
| `Init Error: ...` | Gateway gagal menyiapkan sesi (mis. folder `.baileys_auth` tidak dapat ditulis). |
| `QR Generated successfully.` tetapi QR tidak tampil | Bila gateway berjalan multi-proses (cluster/Passenger), peta sesi in-memory tidak dibagi antar worker sehingga status berganti-ganti. Jalankan gateway sebagai satu proses. |
| Log kosong `{"logs":[]}` | Permintaan menyentuh proses lain (multi-worker) atau sesi belum pernah dimulai. |

Diagnosis di atas dilakukan otomatis oleh `App\Services\WhatsApp\GatewayDiagnosis`:
bila gateway terbukti macet, sesi ditandai **Gangguan** dengan `last_error`
berisi penyebab + saran, polling dihentikan, halaman mitra menampilkan
“Gateway WhatsApp sedang bermasalah”, dan tombol hubungkan melaporkan kesalahan
alih-alih menyuruh memindai QR yang tidak ada. Halaman mitra juga menampilkan
peringatan setelah ±40 detik tanpa QR dengan saran menekan **Muat Ulang QR**.

> **QR tetap tidak muncul?** Ikuti panduan perbaikan gateway:
> [`docs/whatsapp-gateway-troubleshooting.md`](docs/whatsapp-gateway-troubleshooting.md)
> (versi Baileys, browser signature, backoff, dan cara memastikan IP diblokir).

### Kontrak gateway (sesuai `server.js`)

| Metode | Endpoint | Keterangan |
| --- | --- | --- |
| `GET` | `{base}/health` | `{"status":"ok","engine":"Baileys","activeSessions":0,"dns":"Connected"}` |
| `GET` | `{base}/qr/{deviceId}?force=true` | `{"status":"connected","phone_number"}` / `{"status":"pending","qr":"data:image/png;base64,…"}` / `{"status":"initializing"}` |
| `GET` | `{base}/status/{deviceId}` | `connected` \| `pending` \| `connecting` \| `disconnected` |
| `GET` | `{base}/logs/{deviceId}` | `{"logs":["..."]}` — dipakai panel diagnostik Super Admin |
| `POST` | `{base}/send` | body `{"device_id","nomor_penerima","pesan","api_key"}` → `{"success":true,"messageId"}` |
| `POST` | `{base}/disconnect/{deviceId}` | `{"success":true,"message":"Disconnected"}` |

Pemetaan status gateway → status aplikasi:

| Gateway | Aplikasi | Catatan |
| --- | --- | --- |
| `connected` | `connected` | nomor diambil dari `phone_number` |
| `pending`, `qr`, `initializing`, `connecting` | `waiting_qr` | QR bisa belum tersedia saat `initializing` |
| `disconnected` | `disconnected` | perangkat belum pernah/menolak scan |
| `error` / HTTP gagal | `error` | pesan `error` gateway disimpan di `last_error` |

Base URL ditulis **tanpa** `/server.js` dan tanpa garis miring di akhir.
Bila gateway diganti, cukup sesuaikan `App\Services\WhatsApp\HttpWhatsAppGateway`
— antarmuka `WhatsAppGateway` (termasuk `health()`) tetap.

### Template pesan

Placeholder: `{nama}`, `{nomor}`, `{periode}`, `{nominal}`, `{mitra}`,
`{jatuh_tempo}`, `{status}`. Template disimpan per mitra sehingga nada pesan
boleh berbeda antar mitra.

| Kejadian | Template | Prasyarat |
| --- | --- | --- |
| Pembayaran tercatat (tunai/transfer/gateway) | `paid_template` | perangkat terhubung + `notify_on_paid` |
| Pengingat manual dari halaman tagihan | `unpaid_template` | perangkat terhubung |
| Status lunas dibatalkan | `unpaid_template` | perangkat terhubung + `notify_on_unpaid` |

### Keamanan & ketahanan

- `api_key` dan `webhook_token` memakai cast `encrypted` dan disembunyikan dari
  serialisasi; UI hanya menampilkan versi tersamar.
- Gateway Baileys **tidak** memakai header `Authorization`; kunci (bila diisi)
  dikirim sebagai `api_key` di body `/send`. Karena endpoint gateway bersifat
  publik, batasi akses jaringan ke gateway dan gunakan `device_id` yang tidak
  mudah ditebak bila perlu.
- Notifikasi **tidak pernah menggagalkan** pencatatan pembayaran: kegagalan
  gateway hanya dicatat di log (`Log::warning`), pembayaran tetap tersimpan.
- Nomor pelanggan dinormalisasi ke format internasional tanpa `+` mengikuti
  `default_country_code` (`0812...` → `62812...`).
- Seluruh query sesi tunduk pada global scope tenant, sehingga mitra tidak dapat
  melihat atau memakai perangkat mitra lain.
- QR dari gateway berupa gambar (data URL) dan hanya disimpan di server sendiri;
  tidak ada permintaan ke layanan QR pihak ketiga.

Permission: `settings.whatsapp` (platform), `whatsapp.view`, `whatsapp.manage`
(mitra).

## Halaman publik: cek pembayaran & kwitansi PDF

Halaman ini menjadi **beranda aplikasi** (`/`) dan dapat diakses tanpa login.
Area Web Admin tetap di `/admin/*`; navbar halaman publik memuat tombol
**Masuk** yang mengarah ke `/login`.

### Rute

| Metode | URL | Nama rute | Middleware |
| --- | --- | --- | --- |
| `GET` | `/` | `home` | — (publik) |
| `POST` | `/cek-pembayaran` | `public.check` | `throttle:public-lookup` |
| `GET` | `/kwitansi/{invoice}` | `public.receipt` | `throttle:public-lookup`, `signed` |

### Alur

1. Pelanggan mengisi **nomor internet** (boleh berbeda huruf besar/kecil) lalu
   memilih **bulan** dan **tahun** pembayaran.
2. `PaymentStatusLookup` mencari pelanggan **lintas tenant**
   (`withoutTenantScope()`), karena halaman publik tidak memiliki konteks mitra.
3. Hasil yang mungkin:

| Status | Tampilan |
| --- | --- |
| `paid` | Kartu hijau "Tagihan Sudah Lunas" + rincian + riwayat pembayaran + tombol **Buka/Unduh Kwitansi PDF** |
| `unpaid` | Kartu merah "Tagihan Belum Dibayar" + sisa tagihan, jatuh tempo, keterlambatan (tanpa PDF) |
| `missing` | Pelanggan ada, tetapi tagihan periode itu belum diterbitkan |
| `not_found` | Nomor internet tidak terdaftar |
| `ambiguous` | Nomor dipakai lebih dari satu mitra → diminta menghubungi admin |

4. Kwitansi PDF dibuat oleh `InvoicePdfRenderer` (dompdf, A4 potret) memakai
   template `resources/views/pdf/invoice-receipt.blade.php`. Template memakai
   **CSS inline** karena dompdf hanya mendukung CSS2 terbatas (tanpa
   flexbox/grid/variabel CSS).

### Keamanan

- **Tanpa kebocoran antar mitra**: hasil `ambiguous` tidak menampilkan data
  pelanggan mana pun.
- **Kwitansi hanya untuk tagihan lunas**; tagihan belum bayar menghasilkan 404
  walaupun URL-nya benar.
- **URL bertanda tangan** (`URL::temporarySignedRoute`, berlaku 24 jam) sehingga
  nomor urut tagihan tidak dapat ditebak; permintaan tanpa tanda tangan → 403.
- **Rate limit** `public-lookup` = 15 permintaan/menit per IP agar nomor
  internet tidak dapat dienumerasi.
- dompdf dijalankan dengan `isRemoteEnabled=false` dan `chroot` ke
  `storage/`, sehingga template tidak dapat memuat berkas/jaringan luar.

### Menyesuaikan tampilan kwitansi

- Data yang dipakai: `tenant` (nama, tipe, telepon, email, alamat),
  `customer` (nama, nomor internet, paket, alamat, WhatsApp), `invoice`
  (nomor, periode, jatuh tempo, nominal, status), dan `payments` (riwayat lunas).
- Ukuran kertas & margin diatur di `InvoicePdfRenderer::render()`
  (`setPaper('A4', 'portrait')`) dan blok `@page` pada template.
- Font default **DejaVu Sans** (bawaan dompdf) agar karakter `Rp`, `&middot;`,
  dan aksen Indonesia tampil benar.


## Pemeliharaan platform (Super Admin)

Menu **Platform → Pemeliharaan** (`/admin/settings/maintenance`) menjalankan
perintah deploy langsung dari Web Admin dan menampilkan **seluruh keluarannya
pada panel terminal**. Hanya Super Admin yang dapat membuka halaman ini.

### Isi halaman

| Bagian | Fungsi |
| --- | --- |
| Lingkungan server | PHP/Laravel, environment, ketersediaan `git`, status symlink, `base_path()` |
| Token GitHub | simpan/hapus Personal Access Token + repositori + branch |
| Jalankan perintah | tombol Pull, Migrasi, Bersihkan Cache, Buat Symlink |
| Terminal | keluaran berwarna: perintah (kuning), berhasil (hijau), gagal (merah) |
| Riwayat perintah | 12 eksekusi terakhir; klik untuk melihat keluarannya |

### Token GitHub

Format yang diterima: **`github_pat_xxxxxxxxxxxxxxxxxxxxxx`**
(`github_pat_` + minimal 20 karakter `[A-Za-z0-9_]`).

- Disimpan **terenkripsi** pada tabel `github_settings` (cast `encrypted`) dan
  tidak pernah ikut terserialisasi; UI hanya menampilkan versi tersamar
  (`github_pat_••••••••wxyz`).
- Token butuh izin **Contents: Read** pada repositori tujuan.
- Kosongkan kolom token saat menyimpan ulang bila hanya ingin mengubah
  repositori/branch.

### Tombol perintah

| Tombol | Perintah | Catatan |
| --- | --- | --- |
| Pull Sekarang | `git fetch --prune <url-ber-token> <branch>` lalu `git merge --ff-only FETCH_HEAD` | **tidak** memakai `reset --hard`; bila ada perubahan lokal yang bertabrakan, proses berhenti dan pesannya tampil di terminal |
| Jalankan Migrasi | `php artisan migrate --force` | mengeksekusi migrasi yang belum dijalankan |
| Bersihkan Cache | `php artisan optimize:clear` + `config:clear` + `cache:clear` | wajib setelah mengubah `.env` atau menarik kode baru |
| Buat Symlink | `php artisan storage:link` (otomatis `--force` bila tautan sudah ada) | `public/storage` → `storage/app/public` |

### Cara kerja & keamanan

- Perintah artisan dijalankan **in-process** lewat `Artisan::call()` dan proses
  eksternal lewat **Symfony Process** dengan argumen array (tanpa shell),
  sehingga aman pada hosting yang mematikan `exec()`/`shell_exec()`.
- Repositori divalidasi `owner/repo` dan branch hanya boleh `[A-Za-z0-9._/-]`,
  sehingga tidak ada input pengguna yang masuk ke baris perintah.
- Token **tidak ditulis ke `.git/config`** — hanya dipakai pada satu perintah
  `fetch`, dan seluruh keluaran disensor (`ProcessRunner::redact()`).
- Setiap eksekusi dicatat pada tabel `maintenance_logs`
  (`action`, `command`, `status`, `output`, `duration_ms`, `user_id`).
- Rate limit `maintenance` = 10 permintaan/menit per pengguna.
- Route berada di grup `superadmin`; Admin mitra & Petugas menerima **403**.

### Berkas

| Berkas | Peran |
| --- | --- |
| `App\Http\Controllers\Admin\PlatformMaintenanceController` | halaman + aksi tombol |
| `App\Http\Requests\Admin\GitHubTokenRequest` | validasi token/repositori/branch |
| `App\Models\GitHubSetting` | token terenkripsi (singleton) |
| `App\Models\MaintenanceLog` | riwayat + pewarnaan baris terminal |
| `App\Services\Maintenance\ArtisanRunner` | pembungkus `Artisan::call()` |
| `App\Services\Maintenance\ProcessRunner` | pembungkus Symfony Process + sensor token |
| `App\Services\Maintenance\GitHubPuller` | alur fetch + merge fast-forward |
| `App\Services\Maintenance\CommandResult` | DTO hasil perintah |

### Aset `public/` ikut di repositori

`public/build` (hasil `npm run build`) **tidak lagi** diabaikan `.gitignore`,
sehingga aset Web Admin ikut ter-commit. Di hosting cukup `git pull` (tombol
Pull) tanpa perlu meng-upload isi folder `public` secara terpisah.



## Pengujian

```bash
php artisan test          # 365 test, 1389 assertion (SQLite in-memory)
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
| `CustomerImportTest` | pratinjau menandai duplikat username, filter 3 sumber, filter DHCP static, impor hanya baris terpilih (nomor internet dibangkitkan), idempoten, isolasi tenant, nomor unik global berprefiks kode mitra |
| `CustomerNumberingTest` | kode mitra 3 digit & unik, nomor otomatis **acak** & unik per mitra, isi manual 8/11 digit, prefiks mitra lain ditolak, panjang ambigu ditolak, nomor terpakai/terhapus tidak dapat dipakai ulang, generator mengulang saat angka acak bentrok (pelanggan & ledger), nomor dipertahankan saat edit, nomor lama tetap terpesan, endpoint Generate (acak, 8 digit, selalu berbeda), form create/edit, **input form hanya 8 digit** (termasuk `old()` 11 digit) |
| `Unit\InternetNumberTest` | `format`/`compose`/`isValid`/`codeOf`/`digitsOf`/`pretty`/`digitsOnly`/`inputDigits`, validasi kode mitra |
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
| `BulkDeletePermanentTest` | bulk delete = hard delete di semua modul (baris hilang dari tabel), hapus satuan tetap soft delete, reversal nominal tetap jalan, nomor internet bisa dipakai ulang |
| `CsrfExpiredHandlingTest` | redirect balik + pesan, input lama tanpa password, 419 JSON, referer eksternal ditolak, token segar berfungsi, `abort(419)`, halaman 419 mandiri |
| `PublicPaymentStatusTest` | beranda publik + tombol Masuk, pencarian lunas/belum/`missing`/`not_found`/ambigu, pencocokan nomor tanpa beda huruf besar-kecil, validasi input, akses tanpa login, **PDF asli** (`%PDF-`) dengan header & nama berkas, 403 tanpa tanda tangan, 404 untuk tagihan belum lunas |
| `WhatsApp\WhatsAppSessionTest` | halaman sesi per mitra, 403 petugas & Super Admin, simpan QR, QR kedaluwarsa, status JSON, gateway macet (405) → status gangguan, putuskan sesi, template & flag notifikasi, pesan uji, isolasi sesi antar mitra |
| `WhatsApp\WhatsAppNotificationTest` | ucapan lunas setelah pembayaran, dilewati bila sesi mati / flag off / nomor kosong, pengingat manual, revert lunas + arsip pembayaran, render placeholder |
| `WhatsApp\WhatsAppPlatformSettingTest` | hanya Super Admin, API key terenkripsi & tidak tertimpa saat kosong, peringatan aktivasi tanpa base URL, daftar perangkat semua mitra, base URL dari config, tes koneksi berhasil/gagal, panel Tes Scan QR (minta QR, sanitasi device id, status/QR, diagnostik log, putuskan) |
| `WhatsApp\HttpWhatsAppGatewayTest` | kontrak Baileys: `GET /qr` (data URL), `?force=true`, QR diambil untuk semua status selain `connected` (regresi QR tak tampil), payload `POST /send`, `POST /disconnect`, `GET /health`, `GET /logs`, pesan error gateway, gateway belum dikonfigurasi |
| `Unit\WhatsAppPhoneTest` | normalisasi `08xx` / `8xxx` / `+62` ke format internasional tanpa `+`, kode negara kustom, nomor kosong |
| `Unit\GatewayDiagnosisTest` | klasifikasi log gateway: tanpa sinyal gagal = menunggu, `405` = ditolak WhatsApp, `401` logout, `440` diambil alih, `Init Error`, log kosong |
| `PlatformMaintenanceTest` | 403 untuk Admin/Petugas, simpan token (terenkripsi, tersamar, tidak bocor), validasi format token & `owner/repo` & branch, token wajib saat pertama & opsional setelahnya, hapus token, tombol migrasi/cache/symlink mencatat keluaran terminal, Pull: gagal tanpa token, sukses (fetch+merge+ringkasan commit), berhenti bila git tidak ada, gagal saat merge tidak fast-forward |
| `Unit\MaintenanceTerminalTest` | pewarnaan baris terminal (perintah/berhasil/gagal), penggabungan `CommandResult`, penyensoran `github_pat_...` pada keluaran proses, binary tidak ditemukan tidak melempar exception |

Pengujian pemeliharaan memakai `Tests\Support\FakeProcessRunner` — **tidak**
memanggil `git` sungguhan.

Pengujian WhatsApp memakai `Tests\Support\FakeWhatsAppGateway` — **tidak** ada
panggilan HTTP ke gateway sungguhan.

Pengujian MikroTik memakai `Tests\Support\FakeMikroTikClient` — **tidak** membuka
koneksi TCP, sehingga aman dijalankan di CI tanpa perangkat.

## Langkah berikutnya

1. **Isolir otomatis**: job harian yang menonaktifkan `/ppp/secret` untuk pelanggan
   `overdue` lebih dari N hari, lalu memulihkannya otomatis setelah lunas.
2. **Reminder WhatsApp otomatis** H-3 jatuh tempo lewat scheduler (pengiriman
   manual dan notifikasi setelah pembayaran sudah tersedia di Fase 7).
3. **Cetak massal kwitansi** per periode (template PDF per pelanggan sudah
   tersedia di Fase 8) dan kirim kwitansi PDF lewat WhatsApp.
4. **Rekonsiliasi mutasi bank** untuk mencocokkan transfer manual.
5. **API klaim untuk Flutter**: saat ini klaim hanya tersedia di Web Admin;
   endpoint `/api/claims` dapat ditambahkan mengikuti pola `SettlementService`.
6. Aplikasi Flutter: layar tagihan, pembayaran QRIS/VA, dan riwayat kas masuk
   memakai endpoint `invoices`, `payments`, dan `payment-channels`.


