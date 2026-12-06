/**
 * Perilaku tabel gaya datatable.
 *
 *  1. Checkbox "pilih semua" + hitungan baris terpilih.
 *  2. Tombol aksi massal nonaktif selama tidak ada baris yang dicentang.
 *  3. Bulk delete dikirim lewat form yang dibuat saat runtime.
 *
 *     Pendekatan ini dipilih karena baris tabel dapat memuat <form> sendiri
 *     (tombol hapus/tes koneksi per baris), sehingga membungkus tabel dengan
 *     <form> akan menghasilkan form bersarang yang tidak valid.
 *  4. Select filter (mis. jumlah baris per halaman) langsung submit.
 */

const CONFIRM_DEFAULT = 'Hapus permanen semua data yang dipilih? Data akan hilang dari database dan tidak dapat dibatalkan.';

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function setupBulk(container) {
    const checkAll = container.querySelector('[data-check-all]');
    const rows = Array.from(container.querySelectorAll('[data-row-check]'));
    const submit = container.querySelector('[data-bulk-submit]');
    const counter = container.querySelector('[data-bulk-count]');
    const clear = container.querySelector('[data-bulk-clear]');

    const selectedIds = () => rows.filter((row) => row.checked).map((row) => row.value);

    const refresh = () => {
        const selected = rows.filter((row) => row.checked).length;

        if (counter) {
            counter.textContent = String(selected);
        }

        if (submit) {
            submit.disabled = selected === 0;
        }

        if (checkAll) {
            checkAll.checked = rows.length > 0 && selected === rows.length;
            checkAll.indeterminate = selected > 0 && selected < rows.length;
        }
    };

    if (checkAll) {
        checkAll.addEventListener('change', () => {
            rows.forEach((row) => {
                row.checked = checkAll.checked;
            });

            refresh();
        });
    }

    rows.forEach((row) => row.addEventListener('change', refresh));

    if (clear) {
        clear.addEventListener('click', () => {
            rows.forEach((row) => {
                row.checked = false;
            });

            refresh();
        });
    }

    if (submit) {
        submit.addEventListener('click', () => {
            const ids = selectedIds();

            if (ids.length === 0) {
                return;
            }

            const action = container.dataset.action;

            if (! action) {
                return;
            }

            if (! window.confirm(container.dataset.confirm || CONFIRM_DEFAULT)) {
                return;
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = action;
            form.style.display = 'none';

            const append = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            };

            append('_token', csrfToken());
            append('_method', 'DELETE');
            ids.forEach((id) => append('ids[]', id));

            document.body.appendChild(form);
            form.submit();
        });
    }

    /*
     * Form aksi massal lain (mis. "Terapkan Paket"): form sudah ada di HTML,
     * JS hanya menyisipkan id baris yang dicentang sebelum dikirim.
     */
    container.querySelectorAll('[data-bulk-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const ids = selectedIds();

            if (ids.length === 0) {
                event.preventDefault();
                window.alert('Centang minimal satu baris terlebih dahulu.');

                return;
            }

            // Bersihkan input ids lama agar tidak menumpuk saat submit berulang.
            form.querySelectorAll('input[data-bulk-ids]').forEach((input) => input.remove());

            ids.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                input.dataset.bulkIds = '1';
                form.appendChild(input);
            });
        });
    });

    refresh();
}

function setupAutoSubmit() {
    document.querySelectorAll('[data-auto-submit]').forEach((field) => {
        field.addEventListener('change', () => {
            field.closest('form')?.submit();
        });
    });
}

function init() {
    document.querySelectorAll('[data-datatable-bulk]').forEach(setupBulk);
    setupAutoSubmit();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

