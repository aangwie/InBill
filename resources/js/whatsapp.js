/**
 * Halaman perangkat WhatsApp mitra.
 *
 *  1. Gateway Baileys mengirim QR sebagai **data URL PNG**, sehingga cukup
 *     dipasang pada <img>. Payload teks (gateway lain) tetap didukung dengan
 *     menggambarnya ke <canvas> lewat pustaka `qrcode`.
 *  2. Status perangkat dipolling agar halaman berganti sendiri begitu QR discan.
 *  3. Polling berhenti saat tab tidak aktif atau perangkat sudah terhubung.
 */

import QRCode from 'qrcode';

const POLL_INTERVAL = 5_000;

const STATUS_CLASS = {
    connected: 'badge-success',
    waiting_qr: 'badge-warning',
    error: 'badge-danger',
};

function isImagePayload(payload) {
    return typeof payload === 'string' && payload.startsWith('data:image');
}

function paintQr(box, payload) {
    if (!box) {
        return;
    }

    const img = box.querySelector('[data-whatsapp-qr-img]');
    const canvas = box.querySelector('[data-whatsapp-qr-canvas]');

    // Kotak QR ikut disembunyikan selama gateway belum mengirim gambar.
    box.classList.toggle('hidden', !payload);

    if (!payload) {
        if (img) {
            img.hidden = true;
            img.removeAttribute('src');
            delete img.dataset.qrPayload;
        }

        if (canvas) {
            canvas.hidden = true;
            delete canvas.dataset.qrPayload;
        }

        return;
    }

    // Payload sama → tidak perlu digambar ulang (menghindari kedip).
    const active = isImagePayload(payload) ? img : canvas;

    if (!active) {
        return;
    }

    if (active.dataset.qrPayload === payload) {
        return;
    }

    active.dataset.qrPayload = payload;

    if (isImagePayload(payload)) {
        img.src = payload;
        img.hidden = false;

        if (canvas) {
            canvas.hidden = true;
        }

        return;
    }

    img?.removeAttribute('src');

    if (img) {
        img.hidden = true;
    }

    canvas.hidden = false;

    QRCode.toCanvas(canvas, payload, {
        width: 224,
        margin: 1,
        color: { dark: '#1f2933', light: '#ffffff' },
    }).catch(() => {
        // Payload tidak dapat dirender sebagai QR; biarkan panel apa adanya.
        delete canvas.dataset.qrPayload;
    });
}


function initPanel(panel) {
    const statusUrl = panel.dataset.statusUrl;

    if (!statusUrl) {
        return;
    }

    const badge = panel.querySelector('[data-whatsapp-status]');
    const phone = panel.querySelector('[data-whatsapp-phone]');
    const connectedAt = panel.querySelector('[data-whatsapp-connected]');
    const qrWrapper = panel.querySelector('[data-whatsapp-qr-wrapper]');
    const qrBox = panel.querySelector('[data-whatsapp-qr-box]');
    const qrHint = panel.querySelector('[data-whatsapp-qr-hint]');
    const stall = panel.querySelector('[data-whatsapp-stall]');
    const blocked = panel.querySelector('[data-whatsapp-blocked]');
    const blockedText = panel.querySelector('[data-whatsapp-blocked-text]');
    const rawNode = panel.querySelector('[data-whatsapp-raw]');
    const logsWrapper = panel.querySelector('[data-whatsapp-logs-wrapper]');
    const logsNode = panel.querySelector('[data-whatsapp-logs]');
    const initialStatus = panel.dataset.status ?? '';
    const alwaysPoll = panel.hasAttribute('data-whatsapp-always-poll');

    // Setelah ±40 detik tanpa QR, tampilkan saran "Minta QR Baru".
    const STALL_POLLS = 8;

    let timer = null;
    let stopped = false;
    let qrlessPolls = 0;

    const setText = (node, value) => {
        if (node && typeof value === 'string' && value !== '') {
            node.textContent = value;
        }
    };

    const apply = (data) => {
        if (badge) {
            badge.textContent = data.status_label ?? data.status ?? '';
            badge.className = STATUS_CLASS[data.status] ?? 'badge-neutral';
        }

        setText(phone, data.phone_number ?? '—');
        setText(connectedAt, data.connected_at ?? '—');

        const hasQr = Boolean(data.qr);

        // QR bisa muncul tanpa gambar (gateway masih menyiapkan sesi), jadi
        // panel ditampilkan selama status masih menunggu scan.
        const waiting = data.status === 'waiting_qr';

        if (qrWrapper) {
            qrWrapper.classList.toggle('hidden', !hasQr && !waiting);
        }

        paintQr(qrBox, data.qr);

        if (qrHint) {
            // Tampilkan pesan mentah gateway (mis. "Generating QR code...")
            // agar admin tahu apa yang sedang terjadi.
            if (!hasQr && waiting && typeof data.gateway_message === 'string' && data.gateway_message !== '') {
                qrHint.textContent = data.gateway_message;
            }

            qrHint.classList.toggle('hidden', hasQr || !waiting);
        }

        // Diagnostik khusus panel uji Super Admin.
        if (rawNode && typeof data.raw_status === 'string') {
            rawNode.textContent = data.raw_status;
        }

        if (logsNode && Array.isArray(data.gateway_logs)) {
            logsNode.textContent = data.gateway_logs.length > 0
                ? data.gateway_logs.join('\n')
                : 'Belum ada log dari gateway untuk perangkat ini.';
        }

        if (logsWrapper) {
            logsWrapper.classList.toggle(
                'hidden',
                !(Array.isArray(data.gateway_logs) && data.gateway_logs.length > 0)
            );
        }

        if (hasQr) {
            qrlessPolls = 0;
        } else if (waiting) {
            qrlessPolls += 1;
        }

        if (stall) {
            stall.classList.toggle('hidden', hasQr || !waiting || qrlessPolls < STALL_POLLS);
        }

        // Gangguan gateway (mis. WhatsApp menolak koneksi 405): tampilkan
        // penyebabnya dan hentikan polling agar gateway tidak dibanjiri
        // permintaan yang sama-sama gagal.
        const blockedMessage = typeof data.blocked_message === 'string' && data.blocked_message !== ''
            ? data.blocked_message
            : (data.diagnosis && data.diagnosis.blocked ? data.diagnosis.message : null);

        if (blocked) {
            blocked.classList.toggle('hidden', ! blockedMessage);
        }

        if (blockedMessage) {
            if (blockedText) {
                blockedText.textContent = blockedMessage;
            }

            if (qrHint) {
                qrHint.classList.add('hidden');
            }

            if (stall) {
                stall.classList.add('hidden');
            }

            stopped = true;
            window.clearTimeout(timer);
        }

        // Perangkat berubah menjadi terhubung:
        //  - halaman mitra: muat ulang agar tombol & form menyesuaikan status;
        //  - panel uji Super Admin (always-poll): cukup hentikan polling agar
        //    halaman tidak reload berulang.
        if (data.status === 'connected') {
            stopped = true;
            window.clearTimeout(timer);

            if (! alwaysPoll && initialStatus === 'waiting_qr') {
                window.location.reload();
            }
        }
    };

    const poll = () => {
        if (stopped) {
            return;
        }

        fetch(statusUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                if (data) {
                    apply(data);
                }
            })
            .catch(() => {
                // Gangguan jaringan sesaat: coba lagi pada interval berikutnya.
            })
            .finally(() => {
                if (!stopped) {
                    timer = window.setTimeout(poll, POLL_INTERVAL);
                }
            });
    };

    // Gambar QR yang sudah dikirim server tanpa menunggu polling pertama.
    // Payload kosong sengaja dilewati agar <img> hasil render server tetap utuh.
    const initialQr = panel.querySelector('[data-whatsapp-qr-canvas]')?.dataset.qr ?? '';

    if (qrBox && initialQr) {
        paintQr(qrBox, initialQr);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && !stopped) {
            window.clearTimeout(timer);
            poll();
        }
    });

    // Hanya polling saat perangkat memang sedang menunggu scan (atau bila panel
    // memintanya secara eksplisit). Ini mencegah halaman yang baru dibuka
    // memulai sesi baru di gateway tanpa admin menekan tombol hubungkan.
    const shouldPoll = alwaysPoll || initialStatus === 'waiting_qr';

    if (shouldPoll) {
        // Panel uji langsung memeriksa status agar QR tidak menunggu 5 detik;
        // halaman mitra menunggu satu interval supaya tidak menembak gateway
        // tepat saat halaman baru selesai dimuat.
        timer = window.setTimeout(poll, alwaysPoll ? 0 : POLL_INTERVAL);
    }
}

document.querySelectorAll('[data-whatsapp-panel]').forEach(initPanel);
