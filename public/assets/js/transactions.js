import { messageFor, request, setupListing } from './master-data.js';
import { openDialog } from './overlays.js';
import { setupTransactionOperations, transactionDetailUrl } from './transaction-operation.js';
import { setupTransactionPos } from './transaction-pos.js';
import { setupTransactionPayment } from './transaction-payment.js';
import { setupTransactionAdjustments } from './transaction-adjustment.js';
import { rupiah, validQuantity } from './transaction-money.js';

const panel = document.querySelector('[data-transaction-recovery]');
const operations = setupTransactionOperations(panel);
const listing = document.getElementById('transaction-results');
const pos = document.querySelector('[data-transaction-pos]');
const detail = document.querySelector('[data-transaction-detail]');
const jakartaDate = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', day: 'numeric', month: 'numeric', year: 'numeric' });

function schedulePreview(interval) {
    if (!validQuantity(interval)) return null;
    const parts = Object.fromEntries(jakartaDate.formatToParts(new Date()).map(({ type, value }) => [type, Number(value)]));
    const monthIndex = parts.year * 12 + parts.month - 1 + Number(interval);
    const year = Math.floor(monthIndex / 12);
    if (year > 9999) return null;
    const month = monthIndex % 12;
    const day = Math.min(parts.day, new Date(Date.UTC(year, month + 1, 0)).getUTCDate());
    return [day, month + 1, year].map((part) => String(part).padStart(2, '0')).join('/');
}

if (listing) {
    const refresh = setupListing(listing.id);
    window.addEventListener('pageshow', (event) => { if (event.persisted) void refresh(); });
}
if (pos) setupTransactionPos(pos, operations);
if (detail) {
    const id = Number(detail.dataset.id);
    const receipt = operations.receipt(id);
    if (receipt) {
        const review = detail.querySelector('[data-server-review]');
        review.hidden = false;
        const { subtotal, diskon, total } = receipt.totals;
        review.querySelector('[data-server-review-message]').textContent = 'Perhitungan server yang tersimpan berbeda dari ringkasan. '
            + 'Subtotal ' + rupiah(subtotal) + ', diskon ' + rupiah(diskon) + ', total ' + rupiah(total) + '.';
        review.querySelector('[data-server-review-confirm]').addEventListener('click', () => {
            receipt.acknowledge();
            review.hidden = true;
        });
    }
    setupTransactionPayment(detail, operations);
    setupTransactionAdjustments(detail, operations);

    for (const form of document.querySelectorAll('[data-stock-operation]')) {
        const operation = form.dataset.stockOperation;
        const completing = operation === 'complete';
        const dialog = form.closest('dialog');
        const trigger = document.querySelector('[data-open-dialog="' + dialog.id + '"]');
        const submit = dialog.querySelector('[data-stock-submit]');
        const alert = form.querySelector('[data-stock-error]');
        const stale = form.querySelector('[data-stock-stale]');
        const inputs = [...form.querySelectorAll('[data-detail-id]')];
        const loading = form.querySelector('[data-stock-loading]');
        const interval = form.querySelector('[data-schedule-interval]');
        const preview = form.querySelector('[data-schedule-preview]');
        let needsRefresh = false;
        let blocked = false;
        let refreshing = false;
        let stockRead;

        function updateSchedulePreview() {
            const value = interval.value.trim();
            const target = schedulePreview(value);
            preview.textContent = value === '' ? 'Opsional. Kosongkan jika tidak membuat jadwal baru.'
                : (target === null ? 'Masukkan bilangan bulat positif yang menghasilkan tanggal valid.'
                    : 'Perkiraan tanggal servis berikutnya: ' + target + ' (WIB).');
        }

        if (interval) {
            interval.addEventListener('input', () => {
                if (interval.hasAttribute('aria-invalid')) {
                    interval.removeAttribute('aria-invalid');
                    alert.hidden = true;
                }
                updateSchedulePreview();
            });
            trigger.addEventListener('click', updateSchedulePreview);
        }

        function showError(message, input = alert) {
            alert.textContent = message;
            alert.hidden = false;
            input.focus();
        }

        const refresh = form.querySelector('[data-stock-refresh]');
        refresh.href = transactionDetailUrl(id);
        refresh.addEventListener('click', (event) => {
            event.preventDefault();
            history.replaceState(null, '', refresh.href);
            location.reload();
        });
        operations.register(operation, {
            reject(error, payload) {
                needsRefresh = error.status === 409 && !error.fields?.estimasi;
                const intervalProblem = interval && error.fields?.interval_bulan;
                stale.hidden = Boolean(intervalProblem) || (error.status !== 409 && error.status !== 422);
                if (!dialog.open) {
                    const quantities = new Map(payload[completing ? 'pemakaian_akhir' : 'pemakaian']
                        .map(({ id_detail, jumlah }) => [String(id_detail), String(jumlah)]));
                    for (const input of inputs) {
                        input.value = quantities.get(input.dataset.detailId) ?? '';
                    }
                    if (interval) {
                        interval.value = payload.interval_bulan ?? '';
                        updateSchedulePreview();
                    }
                    form.elements.confirmed.checked = false;
                    openDialog(dialog, trigger);
                }
                if (intervalProblem) {
                    interval.setAttribute('aria-invalid', 'true');
                    requestAnimationFrame(() => {
                        if (dialog.open) showError(intervalProblem, interval);
                    });
                } else {
                    showError(error.message + ' ' + Object.values(error.fields ?? {}).filter((value) => typeof value === 'string').join(' '));
                }
            },
            unknown() {
                if (dialog.open) dialog.close();
            },
        });
        operations.subscribe((isBlocked, busy) => {
            blocked = isBlocked;
            form.querySelector('[data-operation-fields]').disabled = blocked;
            submit.disabled = blocked || needsRefresh || refreshing;
            submit.setAttribute('aria-busy', String(busy));
            submit.querySelector('[data-button-label]').hidden = busy;
            submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = !busy; });
            dialog.toggleAttribute('data-overlay-static', busy);
        });
        dialog.addEventListener('cancel', (event) => {
            if (dialog.hasAttribute('data-overlay-static')) event.preventDefault();
        });
        dialog.addEventListener('close', () => stockRead?.abort());
        trigger.addEventListener('click', async () => {
            if (blocked || needsRefresh || !form.querySelector('[data-stock-balance]')) return;
            stockRead?.abort();
            const controller = new AbortController();
            stockRead = controller;
            refreshing = true;
            submit.disabled = true;
            loading.hidden = false;
            try {
                const data = await request('/api/transaksi/rekaman?id_transaksi=' + id + '&tampilan=1', 'GET', undefined, controller.signal);
                if (stockRead !== controller || controller.signal.aborted) return;
                if (data.versi !== detail.dataset.version) {
                    needsRefresh = true;
                    stale.hidden = false;
                    showError('Transaksi telah berubah. Muat detail terbaru sebelum melanjutkan.');
                } else {
                    for (const balance of form.querySelectorAll('[data-stock-balance]')) {
                        balance.textContent = data.stok[balance.dataset.stockBalance]?.stok ?? '—';
                    }
                }
            } catch (error) {
                if (stockRead === controller && !controller.signal.aborted) showError(messageFor(error));
            } finally {
                if (stockRead === controller) {
                    refreshing = false;
                    submit.disabled = blocked || needsRefresh;
                    loading.hidden = true;
                }
            }
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            alert.hidden = true;
            const quantities = [];
            for (const input of inputs) {
                const value = input.value.trim();
                input.removeAttribute('aria-invalid');
                if (!completing && (value === '' || value === '0')) continue;
                const quantity = Number(value);
                const remaining = Number(input.dataset.remaining);
                if (!validQuantity(value) || quantity > remaining || (completing && quantity !== remaining)) {
                    input.setAttribute('aria-invalid', 'true');
                    showError(completing ? 'Jumlah aktual harus sama dengan sisa rencana. Jika berbeda, sesuaikan transaksi selama masih dapat diedit.'
                        : 'Isi bilangan bulat positif hingga batas sisa rencana.', input);
                    return;
                }
                quantities.push({ id_detail: Number(input.dataset.detailId), jumlah: quantity });
            }
            if (!completing && quantities.length === 0) {
                showError('Isi minimal satu jumlah pemakaian tambahan.', inputs[0]);
                return;
            }
            const months = interval?.value.trim();
            if (months && schedulePreview(months) === null) {
                interval.setAttribute('aria-invalid', 'true');
                showError('Masukkan bilangan bulat positif yang menghasilkan tanggal valid.', interval);
                return;
            }
            if (!form.elements.confirmed.checked) {
                showError(form.hasAttribute('data-retail') ? 'Konfirmasi bahwa barang benar-benar diserahkan.'
                    : 'Centang konfirmasi pemakaian aktual sebelum melanjutkan.', form.elements.confirmed);
                return;
            }
            operations.send(operation, {
                id_transaksi: id, versi: detail.dataset.version, konfirmasi: true,
                [completing ? 'pemakaian_akhir' : 'pemakaian']: quantities,
                ...(months ? { interval_bulan: Number(months) } : {}),
            });
        });
    }
    const targeted = { '#pemakaian': 'transaction-usage-dialog', '#selesai': 'transaction-complete-dialog' }[location.hash];
    if (targeted && panel.hidden) document.querySelector('[data-open-dialog="' + targeted + '"]')?.click();
}
