import { messageFor, request } from './master-data.js';
import { openDialog } from './overlays.js';
import { discountInput, minorUnits, rupiah, toDecimal, validQuantity, wholeAmount } from './transaction-money.js';
import { transactionRecordUrl } from './transaction-operation.js';

function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
}

export function setupTransactionAdjustments(detail, operations) {
    const id = Number(detail.dataset.id);
    for (const form of document.querySelectorAll('[data-adjustment]')) {
        const operation = form.dataset.adjustment;
        const cancel = operation === 'cancel';
        const refund = operation === 'refund';
        const increase = operation === 'increase';
        const correction = !cancel && !refund;
        const dialog = form.closest('dialog');
        const trigger = detail.querySelector('[data-adjustment-open="' + operation + '"]');
        const submit = dialog.querySelector('[data-adjustment-submit]');
        const fields = form.querySelector('fieldset');
        const error = form.querySelector('[data-adjustment-error]');
        const loading = form.querySelector('[data-adjustment-loading]');
        const refresh = form.querySelector('[data-adjustment-refresh]');
        const full = form.querySelector('[data-adjustment-full]');
        const originPanel = form.querySelector('[data-adjustment-origins]');
        const item = form.elements.id_detail;
        const note = refund ? form.elements.keterangan : form.elements.alasan;
        const confirmation = form.elements.konfirmasi;
        const quantities = new Map();
        let record;
        let reading;
        let blocked = false;
        let busy = false;
        let unavailable = true;
        let selectedItem;

        function controls() {
            trigger.disabled = blocked;
            fields.disabled = blocked || !!reading || unavailable;
            submit.disabled = fields.disabled;
            refresh.disabled = blocked || !!reading;
            loading.hidden = !reading;
            submit.setAttribute('aria-busy', String(busy));
            submit.querySelector('[data-button-label]').hidden = busy;
            submit.querySelectorAll('[data-loading]').forEach((node) => { node.hidden = !busy; });
            dialog.toggleAttribute('data-overlay-static', busy);
        }

        function showError(message = '') {
            error.textContent = message;
            error.hidden = message === '';
            if (message) error.focus();
        }

        function renderOrigins() {
            if (!originPanel) return;
            originPanel.replaceChildren();
            const lines = record.items.filter((line) => line.tipe === 'sparepart' && (cancel || line.id_detail === Number(item.value)));
            if (!lines.length) originPanel.append(element('p', 'Tidak ada suku cadang pada transaksi ini.', 'caption'));
            for (const line of lines) {
                const group = element('div', '', 'transaction-adjustment-item');
                group.append(element('strong', line.nama_item), element('p', 'Rencana ' + line.qty + ' · Dialokasikan ' + line.qty_keluar
                    + ' · Sudah kembali ' + line.qty_kembali + ' · Neto ' + line.qty_digunakan, 'caption'));
                const retained = element('p', '', 'caption');
                retained.dataset.retainedDetail = line.id_detail;
                group.append(retained);
                const origins = record.asal_retur.filter((origin) => origin.id_detail === line.id_detail);
                if (!origins.length) group.append(element('p', 'Belum ada alokasi.', 'caption'));
                for (const origin of origins) {
                    const row = element('div', '', 'field transaction-adjustment-origin');
                    const label = element('label', 'Alokasi #' + origin.id_alokasi + ' · Batch #' + origin.id_batch);
                    label.htmlFor = operation + '-origin-' + origin.id_alokasi;
                    const [day, month, year] = origin.tanggal_masuk.slice(0, 10).split('-').reverse();
                    const info = element('small', day + '/' + month + '/' + year + ' · ' + rupiah(origin.harga_modal) + ' per unit'
                        + ' · Awal ' + origin.jumlah + ' · Kembali ' + origin.qty_kembali + ' · Bisa kembali ' + origin.dapat_kembali, 'caption');
                    const input = element('input');
                    input.id = label.htmlFor;
                    input.inputMode = 'numeric';
                    input.autocomplete = 'off';
                    input.dataset.origin = origin.id_alokasi;
                    input.dataset.maximum = origin.dapat_kembali;
                    input.dataset.detail = line.id_detail;
                    input.dataset.cost = origin.harga_modal;
                    input.setAttribute('aria-label', 'Jumlah retur alokasi #' + origin.id_alokasi);
                    info.id = input.id + '-info';
                    input.setAttribute('aria-describedby', info.id);
                    input.value = quantities.get(origin.id_alokasi) ?? '';
                    input.placeholder = '0';
                    input.readOnly = origin.dapat_kembali === 0 && input.value === '';
                    label.append(info);
                    row.append(label, input);
                    group.append(row);
                }
                originPanel.append(group);
            }
        }

        function selectedReturns() {
            return [...form.querySelectorAll('[data-origin]')].flatMap((input) => {
                const value = input.value.trim();
                if (!value || /^0+$/.test(value)) return [];
                const quantity = Number(value);
                if (!validQuantity(value) || quantity > Number(input.dataset.maximum)) {
                    throw new Error('Periksa jumlah pengembalian untuk alokasi #' + input.dataset.origin + '.');
                }
                return [{ id_alokasi_asal: Number(input.dataset.origin), jumlah: quantity,
                    detail: Number(input.dataset.detail), cost: minorUnits(input.dataset.cost) }];
            });
        }

        function preview() {
            if (!record || unavailable) return;
            const output = (name, amount) => {
                form.querySelector('[data-adjustment-' + name + ']').textContent = amount === null ? '—' : rupiah(amount);
            };
            if (refund) {
                const remaining = minorUnits(record.ringkasan_refund.sisa_refund);
                const amount = wholeAmount(form.elements.jumlah.value);
                full.disabled = remaining % 100n !== 0n;
                form.querySelector('[data-adjustment-fractional]').hidden = !full.disabled;
                output('remaining', amount > 0n && amount <= remaining ? remaining - amount : null);
                return;
            }
            let returns;
            try { returns = selectedReturns(); } catch { returns = null; }
            for (const retained of form.querySelectorAll('[data-retained-detail]')) {
                const line = record.items.find(({ id_detail }) => id_detail === Number(retained.dataset.retainedDetail));
                const returning = returns?.filter(({ detail }) => detail === line.id_detail).reduce((sum, { jumlah }) => sum + jumlah, 0);
                retained.textContent = returning === undefined ? '' : 'Barang yang tetap tercatat ' + (line.qty_digunakan - returning) + ' unit';
            }
            if (!cancel) return;
            const cost = record.items.reduce((sum, line) => sum + minorUnits(line.total_hpp), 0n);
            output('cost', returns && cost - returns.reduce((sum, line) => sum + BigInt(line.jumlah) * line.cost, 0n));
            const agreement = discountInput('nominal', form.elements.refund_disepakati.value.trim());
            const paid = minorUnits(record.informasi_pembayaran.ringkasan.total_pembayaran);
            const amount = agreement === null ? null : minorUnits(agreement);
            const valid = amount !== null && amount <= paid;
            output('retained', valid ? paid - amount : null);
            output('remaining', valid ? amount : null);
        }

        async function load(message = '') {
            reading?.abort();
            const controller = new AbortController();
            reading = controller;
            unavailable = true;
            refresh.hidden = true;
            controls();
            showError(message);
            try {
                record = await request(transactionRecordUrl(id), 'GET', undefined,
                    AbortSignal.any([controller.signal, AbortSignal.timeout(12000)]));
                if (controller.signal.aborted) return;
                const balance = record.ringkasan_refund;
                const problem = refund ? (balance?.boleh_refund ? null : balance?.alasan ?? 'Tidak ada kewajiban refund tersisa.')
                    : record.alasan_tidak_bisa_batal ?? (correction ? record.alasan_penyerahan : null);
                const values = { ...record.transaksi, ...record.informasi_pembayaran.ringkasan, ...balance };
                for (const node of form.querySelectorAll('[data-adjustment-value]')) {
                    const field = node.dataset.adjustmentValue;
                    const value = values[field];
                    node.textContent = value == null ? '—' : ['total', 'total_pembayaran', 'sisa_refund'].includes(field) ? rupiah(value)
                        : field === 'jenis' ? value[0].toUpperCase() + value.slice(1) : value;
                }
                if (item) {
                    const selected = selectedItem ?? item.value;
                    const allowed = new Set(record.asal_retur.filter((origin) => increase || origin.dapat_kembali > 0).map((origin) => origin.id_detail));
                    item.replaceChildren(...record.items.filter((line) => allowed.has(line.id_detail)).map((line) =>
                        new Option(line.nama_item + ' · Rencana ' + line.qty + ' · Neto ' + line.qty_digunakan, line.id_detail)));
                    if (allowed.has(Number(selected))) item.value = selected;
                    selectedItem = undefined;
                }
                renderOrigins();
                unavailable = !!problem || (correction && !item.value);
                if (unavailable) showError(problem ?? 'Tidak ada alokasi yang dapat dikoreksi.');
                preview();
            } catch (failure) {
                if (controller.signal.aborted) return;
                showError(messageFor(failure));
                refresh.hidden = false;
            } finally {
                if (reading === controller) {
                    reading = null;
                    controls();
                }
            }
        }

        operations.register(operation, {
            reject(failure, payload) {
                const restore = !record;
                note.value = payload[note.name] ?? '';
                if (restore) {
                    for (const name of ['jumlah', 'refund_disepakati', 'metode']) {
                        if (form.elements[name] && payload[name] !== undefined) {
                            const value = (refund && name === 'jumlah') || name === 'refund_disepakati'
                                ? rupiah(payload[name]).slice(2) : payload[name];
                            form.elements[name].value = value;
                        }
                    }
                    selectedItem = payload.id_detail;
                }
                for (const line of payload.alokasi_asal ?? []) quantities.set(line.id_alokasi_asal, String(line.jumlah));
                if (correction) form.elements.sesuaikan_tagihan.checked = payload.sesuaikan_tagihan;
                confirmation.checked = false;
                if (!dialog.open) openDialog(dialog, trigger);
                const message = failure.status === 422 ? Object.values(failure.fields ?? {})[0] ?? messageFor(failure) : messageFor(failure);
                if (failure.status === 409 || !record) void load(message);
                else showError(message);
            },
            unknown() {
                dialog.close();
                document.querySelector('[data-recovery-title]').focus();
            },
        });
        operations.subscribe((isBlocked, isBusy) => {
            blocked = isBlocked;
            busy = isBusy;
            controls();
        });
        trigger.addEventListener('click', () => {
            openDialog(dialog, trigger);
            fitViewport();
            void load();
        });
        dialog.addEventListener('cancel', (event) => {
            if (busy) event.preventDefault();
        });
        dialog.addEventListener('close', () => reading?.abort());
        const viewport = window.visualViewport;
        function fitViewport() {
            if (!dialog.open || !viewport || viewport.scale !== 1) return;
            dialog.style.setProperty('--payment-viewport-height', viewport.height + 'px');
            dialog.style.setProperty('--payment-viewport-top', viewport.offsetTop + 'px');
        }
        viewport?.addEventListener('resize', fitViewport);
        viewport?.addEventListener('scroll', fitViewport);
        item?.addEventListener('change', () => { renderOrigins(); preview(); });
        refresh.addEventListener('click', () => void load());
        full?.addEventListener('click', () => {
            form.elements.jumlah.value = rupiah(record.ringkasan_refund.sisa_refund).slice(2);
            form.elements.jumlah.focus();
            preview();
        });
        form.addEventListener('input', (event) => {
            if (event.target.dataset.origin) quantities.set(Number(event.target.dataset.origin), event.target.value);
            preview();
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            const payload = { id_transaksi: id, konfirmasi: confirmation.checked, [note.name]: note.value.trim() };
            try {
                if (!refund && !payload[note.name]) throw new Error('Isi alasan sebelum melanjutkan.');
                if (!payload.konfirmasi) throw new Error('Centang konfirmasi sebelum menyimpan.');
                if (refund) {
                    const balance = record.ringkasan_refund.sisa_refund;
                    const amount = wholeAmount(form.elements.jumlah.value);
                    if (!amount || amount > minorUnits(balance)) throw new Error('Masukkan nominal refund positif dalam batas sisa kewajiban.');
                    Object.assign(payload, { jumlah: toDecimal(amount), metode: form.elements.metode.value, sisa_refund_dilihat: balance });
                } else {
                    payload.versi = record.versi;
                    if (!increase) payload.alokasi_asal = selectedReturns().map(({ id_alokasi_asal, jumlah }) => ({ id_alokasi_asal, jumlah }));
                    if (cancel) {
                        const agreement = discountInput('nominal', form.elements.refund_disepakati.value.trim());
                        if (agreement === null || minorUnits(agreement) > minorUnits(record.informasi_pembayaran.ringkasan.total_pembayaran)) {
                            throw new Error('Masukkan refund disepakati antara Rp0 dan pembayaran aktual.');
                        }
                        payload.refund_disepakati = agreement;
                    } else {
                        payload.id_detail = Number(item.value);
                        payload.sesuaikan_tagihan = form.elements.sesuaikan_tagihan.checked;
                        if (increase) {
                            const value = form.elements.jumlah.value.trim();
                            if (!validQuantity(value)) throw new Error('Masukkan jumlah pemakaian tambahan yang valid.');
                            payload.jumlah = Number(value);
                        } else if (!payload.alokasi_asal.length) throw new Error('Isi jumlah retur pada minimal satu alokasi asal.');
                    }
                }
                showError();
                operations.send(operation, payload);
            } catch (failure) {
                showError(failure.message);
            }
        });
        if (cancel && location.hash === '#batal' && !trigger.disabled && !operations.isNavigating()) trigger.click();
    }
}
