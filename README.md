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

Belum tersedia (fase berikutnya): tagihan, akumulasi tunggakan, isolir otomatis,
payment gateway.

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
  Models/Concerns/BelongsToTenant.php     # trait untuk model milik tenant
  Models/Scopes/TenantScope.php           # global scope isolasi data
  Support/TenantContext.php               # konteks tenant per request
  Http/Middleware/IdentifyTenant.php      # penentu tenant aktif
  Http/Middleware/EnsureSuperAdmin.php    # guard area platform
  Http/Controllers/Admin/*                # Web Admin
  Http/Controllers/Api/*                  # REST API (Flutter)
  Services/BillingSummaryService.php      # seam untuk modul tagihan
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
resources/css/app.css                     # design token Tailwind v4
resources/views/layouts/app.blade.php     # shell Web Admin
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
asli dulu) beserta 11 pelanggan contoh PPP/Hotspot/DHCP di mitra Netindo.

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

## Pengujian

```bash
php artisan test          # 62 test, 203 assertion (SQLite in-memory)
vendor/bin/pint           # format kode
npm run build             # aset Web Admin
```

Cakupan:

| Berkas | Fokus |
| --- | --- |
| `TenantIsolationTest` | global scope, auto-fill `tenant_id`, proteksi pindah tenant, bypass Super Admin, urutan middleware vs route model binding |
| `AuthenticationTest` | login web & API, akun/mitra nonaktif, token Sanctum, logout |
| `DashboardTest` | render dashboard per peran, permission Spatie |
| `RouterManagementTest` | password terenkripsi & tidak bocor, nama unik per mitra, isolasi router, tes koneksi sukses/gagal, hapus router tidak menghapus pelanggan |
| `CustomerImportTest` | pratinjau menandai duplikat, filter 3 sumber, filter DHCP static, impor hanya baris terpilih, idempoten, isolasi pelanggan |
| `Api\CustomerApiTest` | endpoint Flutter: daftar, pratinjau, impor, 502 saat router mati, 403 untuk petugas |

Pengujian MikroTik memakai `Tests\Support\FakeMikroTikClient` — **tidak** membuka
koneksi TCP, sehingga aman dijalankan di CI tanpa perangkat.

## Langkah berikutnya

1. Modul tagihan (invoice) per pelanggan + siklus bulanan otomatis.
2. Akumulasi tunggakan & isolir otomatis (push ke MikroTik `/ppp/secret/set disabled`).
3. Integrasi payment gateway + webhook (idempoten per `tenant_id`).
4. Job antrean untuk sinkronisasi massal: bungkus dengan `TenantContext::run()`.
5. Aplikasi Flutter: layar pratinjau impor memakai endpoint `import/preview`.


