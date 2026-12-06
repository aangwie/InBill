# Memperbaiki gateway WhatsApp: QR tidak pernah muncul (kode 405)

Panduan ini untuk **server gateway** (`gateway.billnesia.com/server.js`, Node +
Baileys), bukan untuk aplikasi Laravel. Aplikasi InBill sudah benar memanggil
gateway; masalahnya ada pada handshake WhatsApp.

## Gejala

Panel **Tes Scan QR** (Super Admin) menampilkan:

```
Status mentah: initializing

[1:41:03 PM] Using fetched Baileys version: 2.3000.1023223821
[1:41:03 PM] Connection state: connecting, QR available: false
[1:41:09 PM] Connection state: close, QR available: false
[1:41:09 PM] Connection closed. Status: 405, Reconnecting: false
[1:41:09 PM] Clearing session directory due to status 405...
[1:41:09 PM] Starting new session initialization...
[1:41:03 PM] Connection state: connecting, QR available: false
```

Pola berulang tanpa akhir: `connecting` → `close 405` → hapus folder sesi →
mulai lagi. QR hanya dikirim pada event `qr`; karena event itu tidak pernah
terjadi, **QR tidak akan pernah muncul** — apa pun yang dilakukan di InBill.

## Arti kode 405

`405` adalah status dari server WhatsApp saat **WebSocket upgrade ditolak**.
Artinya WhatsApp menolak percakapan sebelum sesi dimulai, sehingga:

- kredensial (`auth_info`) tidak pernah dipakai — menghapusnya tidak menolong;
- aplikasi InBill tidak dapat memperbaikinya dari sisi klien.

Penyebab paling sering, berurutan:

| # | Penyebab | Ciri |
| --- | --- | --- |
| 1 | Versi WhatsApp pada `makeWASocket` lebih baru daripada yang didukung library Baileys | log memuat `Using fetched Baileys version: 2.3000.xxxxxxxx`, selalu 405 |
| 2 | Browser signature ditolak (`Browsers.ubuntu('Chrome')`) | 405 konsisten walau versi sudah benar |
| 3 | **IP server diblokir WhatsApp** (cPanel/shared hosting, IP datacenter) | 405 konsisten walau kode sudah benar; dari jaringan lain justru berhasil |
| 4 | Kredensial rusak / sesi dipakai di tempat lain | 401 (`loggedOut`) atau 440 (`Connection Replaced`) |

## Perbaikan `server.js`

### 1. Pakai versi yang didukung library (bukan hasil fetch)

`fetchLatestBaileysVersion()` mengambil versi terbaru dari WhatsApp, yang sering
**lebih baru** dari protokol yang dikenal library terpasang → 405. Baileys
mengekspor versi yang aman untuk dipakai.

```diff
 import {
     makeWASocket,
     useMultiFileAuthState,
     DisconnectReason,
     Browsers,
     delay,
-    fetchLatestBaileysVersion
+    version as baileysVersion
 } from '@whiskeysockets/baileys';
```

```diff
-        // Fetch version with timeout fallback
-        let version = [2, 3000, 1015901307]; // Fallback safe version
-        try {
-            const { version: latestVersion } = await Promise.race([
-                fetchLatestBaileysVersion(),
-                new Promise((_, reject) => setTimeout(() => reject(new Error('Timeout')), 5000))
-            ]);
-            version = latestVersion;
-            addLog(deviceId, `Using fetched Baileys version: ${version.join('.')}`);
-        } catch (e) {
-            addLog(deviceId, `Using fallback Baileys version due to fetch timeout/error.`);
-        }
+        // Versi WA HARUS sama dengan yang didukung library. Versi hasil
+        // fetchLatestBaileysVersion() sering lebih baru -> WhatsApp menolak
+        // handshake dengan 405. Override lewat env WA_VERSION bila perlu.
+        const envVersion = (process.env.WA_VERSION || '')
+            .split('.')
+            .map((n) => parseInt(n, 10))
+            .filter((n) => !Number.isNaN(n));
+
+        const version = envVersion.length === 3 ? envVersion : baileysVersion;
+
+        addLog(deviceId, `Using Baileys version: ${version.join('.')}`);
```

### 2. Ganti browser signature

```diff
-            browser: Browsers.ubuntu('Chrome'),
+            // Ubuntu/Chrome sering ditolak WhatsApp; macOS Desktop paling stabil.
+            browser: Browsers.macOS('Desktop'),
+            markOnlineOnConnect: false,
```


### 3. Jangan hapus kredensial saat 405, dan beri jeda (backoff)

Kode lama menghapus folder sesi setiap 405 lalu mengulang tiap 5 detik. Itu
membuat WhatsApp makin sering menolak (rate-limit) **dan** menghapus kredensial
yang sebenarnya masih sah.

Tambahkan peta jeda di dekat peta lain:

```diff
 const sessions = new Map();
 const qrCodes = new Map();
+const retryDelay = new Map();   // deviceId -> jeda berikutnya (ms)
+const cooldowns = new Map();    // deviceId -> waktu boleh init lagi (epoch ms)
```

Lalu pada handler `connection === 'close'`:

```diff
-                const shouldReconnect = statusCode !== DisconnectReason.loggedOut && statusCode !== 405;
+                // 405 = ditolak WhatsApp, bukan sesi rusak -> tetap dicoba ulang,
+                // tetapi dengan jeda yang makin panjang.
+                const shouldReconnect = statusCode !== DisconnectReason.loggedOut;
@@
-                if (statusCode === 405 || statusCode === DisconnectReason.loggedOut) {
-                    initializingSessions.delete(deviceId); // Allow re-init after hard failure
-                    addLog(deviceId, `Clearing session directory due to status ${statusCode}...`);
+                // Kredensial HANYA dihapus bila benar-benar logout (401).
+                if (statusCode === DisconnectReason.loggedOut) {
+                    addLog(deviceId, 'Clearing session directory (logged out)...');
                     try {
                         if (fs.existsSync(sessionDir)) {
                             fs.rmSync(sessionDir, { recursive: true, force: true });
                         }
                     } catch (e) {
                         addLog(deviceId, `Failed to delete session directory: ${e.message}`);
                     }
+                    retryDelay.delete(deviceId);
                 }
 
+                initializingSessions.delete(deviceId);
+
                 if (shouldReconnect) {
+                    const next = Math.min((retryDelay.get(deviceId) ?? 5000) * 2, 120000);
+                    retryDelay.set(deviceId, next);
+                    cooldowns.set(deviceId, Date.now() + next);
+                    addLog(deviceId, `Reconnect in ${Math.round(next / 1000)}s`);
                     setTimeout(() => {
                         initializingSessions.delete(deviceId);
                         getOrCreateSession(deviceId);
-                    }, 5000);
+                    }, next);
                 }
```

### 4. Hormati jeda pada endpoint `/qr` dan timer 30 detik

Tanpa ini, polling InBill (tiap 5 detik) terus memicu inisialisasi baru.

```diff
     // di dalam app.get('/qr/:deviceId', ...) setelah blok `force`
+        // Hormati backoff: jangan mulai inisialisasi baru selama masa jeda.
+        if (cooldowns.has(deviceId) && Date.now() < cooldowns.get(deviceId)) {
+            const sisa = Math.ceil((cooldowns.get(deviceId) - Date.now()) / 1000);
+            return res.json({
+                status: 'initializing',
+                message: `Menunggu ${sisa} detik sebelum mencoba lagi.`
+            });
+        }
```

```diff
         setTimeout(() => {
             const currentSock = sessions.get(deviceId);
             if (currentSock === sock && !sock.user && !qrCodes.has(deviceId)) {
+                if (cooldowns.has(deviceId) && Date.now() < cooldowns.get(deviceId)) {
+                    addLog(deviceId, 'Connection timeout: menunggu backoff, tidak restart.');
+                    return;
+                }
                 addLog(deviceId, 'Connection timeout: Stuck in connecting for >30s. Restarting...');
```


### 5. Jalankan gateway sebagai satu proses

Peta `sessions`/`qrCodes` disimpan **di memori**. Bila hosting menjalankan
beberapa worker (Passenger/cluster/PM2 mode cluster), permintaan `/qr` dan
`/status` bisa mendarat di proses berbeda sehingga status tampak acak dan
`/logs` tampak kosong. Jalankan satu proses (`pm2 start server.js -i 1`, atau
Passenger dengan 1 worker), atau pindahkan state ke Redis.

## Kalau 405 tetap muncul setelah patch

Berarti penyebabnya **IP server diblokir WhatsApp** (penyebab #3). Cara
memastikan:

1. Jalankan gateway yang sama di komputer/VPS lain (IP berbeda).
2. Minta QR untuk device yang sama.
3. Bila QR muncul di tempat lain tetapi tidak di server produksi → IP hosting
   yang diblokir.

Solusinya: pindahkan gateway ke VPS dengan IP lain, atau keluar lewat proxy
ISP/residential — bukan perubahan kode.

## Setelah gateway sehat

1. Buka **Platform → WhatsApp Gateway**, tekan **Tes Koneksi** → harus
   `Baileys · DNS Connected`.
2. Buka **Tes Scan QR**, tekan **Minta QR** → QR muncul → pindai.
3. Status berubah **Terhubung** beserta nomor yang tertaut.
4. Baru setelah itu admin mitra memakai menu **WhatsApp** untuk menautkan
   nomornya masing-masing.

## Bagaimana InBill melaporkan masalah ini

Aplikasi tidak lagi menggantung pada status "Menunggu scan QR":

- `App\Services\WhatsApp\GatewayDiagnosis` membaca `GET /logs/{device}` dan
  mengenali `405`, `401`, `440`, serta `Init Error`.
- Sesi ditandai **Gangguan** (`error`) dengan `last_error` berisi penyebab dan
  saran perbaikan; polling dihentikan agar gateway tidak dibanjiri permintaan.
- Halaman mitra menampilkan “Gateway WhatsApp sedang bermasalah … hubungi Super
  Admin”, dan panel Super Admin menampilkan diagnosis + 8 baris log terakhir.

