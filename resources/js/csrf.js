/**
 * Penanganan CSRF di sisi klien.
 *
 * Tujuan: menghilangkan error "419 Page Expired" pada halaman yang dibiarkan
 * terbuka lama. Strategi:
 *  1. Simpan token pada <meta name="csrf-token">, seluruh input _token, dan
 *     header default axios — semuanya diperbarui bersama.
 *  2. Saat tab kembali aktif (atau halaman dipulihkan dari back-forward cache),
 *     ambil token baru dari /csrf-token sehingga form siap dikirim lagi.
 *  3. Bila sebuah request axios tetap menerima 419, token diperbarui lalu
 *     request diulang SEKALI secara otomatis.
 */

const TOKEN_URL = '/csrf-token';

// Jangan menembak endpoint token terlalu sering saat pengguna berpindah tab.
const MIN_REFRESH_INTERVAL = 30_000;

let lastRefreshAt = 0;
let inFlight = null;

const metaTag = () => document.querySelector('meta[name="csrf-token"]');

export function currentCsrfToken() {
    return metaTag()?.getAttribute('content') ?? '';
}

export function applyCsrfToken(token) {
    if (!token) {
        return;
    }

    metaTag()?.setAttribute('content', token);

    document.querySelectorAll('input[name="_token"]').forEach((input) => {
        input.value = token;
    });

    if (window.axios) {
        window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
    }
}

export function refreshCsrfToken({ force = false } = {}) {
    const now = Date.now();

    if (!force && now - lastRefreshAt < MIN_REFRESH_INTERVAL) {
        return Promise.resolve(currentCsrfToken());
    }

    if (inFlight) {
        return inFlight;
    }

    inFlight = fetch(TOKEN_URL, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
    })
        .then((response) => (response.ok ? response.json() : null))
        .then((data) => {
            if (data?.token) {
                applyCsrfToken(data.token);
                lastRefreshAt = Date.now();

                return data.token;
            }

            return null;
        })
        .catch(() => null)
        .finally(() => {
            inFlight = null;
        });

    return inFlight;
}

function registerAxiosRetry() {
    if (!window.axios) {
        return;
    }

    applyCsrfToken(currentCsrfToken());

    window.axios.interceptors.response.use(
        (response) => response,
        async (error) => {
            const status = error?.response?.status;
            const config = error?.config;

            if (status === 419 && config && !config.__csrfRetried) {
                const token = await refreshCsrfToken({ force: true });

                if (token) {
                    config.__csrfRetried = true;
                    config.headers = config.headers ?? {};
                    config.headers['X-CSRF-TOKEN'] = token;

                    return window.axios(config);
                }
            }

            return Promise.reject(error);
        },
    );
}

function registerWakeUpRefresh() {
    // Tab kembali aktif setelah lama ditinggal.
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            refreshCsrfToken();
        }
    });

    // Halaman dipulihkan dari back-forward cache (tombol Back browser).
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            refreshCsrfToken({ force: true });
        }
    });
}

registerAxiosRetry();
registerWakeUpRefresh();

// Bantu pemakaian dari script inline bila diperlukan.
window.InBill = {
    ...(window.InBill ?? {}),
    csrf: {
        token: currentCsrfToken,
        apply: applyCsrfToken,
        refresh: refreshCsrfToken,
    },
};
