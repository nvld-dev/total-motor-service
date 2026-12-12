import { messageFor, request } from './master-data.js';
import { openDialog } from './overlays.js';
import { setupCustomerSelector } from './customer-selector.js';
import { setupSearchableSelector } from './searchable-selector.js';
import { discountInput, minorUnits, previewTotals, rupiah, validQuantity } from './transaction-money.js';

const options = (tipe, q, signal, other = {}) => request('/api/transaksi/pilihan', 'POST', { tipe, q, ...other }, signal);
const fields = { id_pelanggan: '#pos-customer', id_kendaraan: '#pos-vehicle' };

export function setupTransactionPos(form, operations) {
    const kind = form.dataset.transactionPos;
    const retail = kind === 'retail';
    const initial = JSON.parse(form.dataset.initial);
    const operation = initial ? 'edit' : 'create';
    const fieldset = form.querySelector('[data-operation-fields]');
    const cart = form.querySelector('[data-cart]');
    const empty = form.querySelector('[data-cart-empty]');
    const template = form.querySelector('[data-cart-line]');
    const save = form.querySelector('[data-pos-save]');
    const type = form.elements.item_type;
    const discountType = form.elements.tipe_diskon;
    const discount = form.elements.nilai_diskon;
    const priceDialog = document.getElementById('transaction-price-conflict');
    const errorBox = form.querySelector('[data-pos-error]');
    const stale = form.querySelector('[data-pos-stale]');
    const lines = [];
    let customer;
    let vehicle;
    let dirty = false;
    let quoteConflict;
    let locked = false;
    let staleVersion = false;
    let version = initial?.versi;
    let pendingScans = 0;

    function fieldError(input, message) {
        if (!input) return;
        const detail = document.getElementById(input.id + '-error');
        if (message) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
        if (message) input.setAttribute('aria-describedby', detail.id);
        else input.removeAttribute('aria-describedby');
        detail.textContent = message;
        detail.hidden = !message;
    }

    function addLine(item, focus = false) {
        const row = template.content.firstElementChild.cloneNode(true);
        const line = { ...item, row, quantity: row.querySelector('[data-quantity]') };
        const increment = row.querySelector('[data-quantity-step="1"]');
        const decrement = row.querySelector('[data-quantity-step="-1"]');
        const remove = row.querySelector('[data-remove-line]');
        line.quantity.value = item.qty ?? '1';
        line.quantity.setAttribute('aria-label', 'Kuantitas ' + item.nama_item);
        increment.setAttribute('aria-label', 'Tambah kuantitas ' + item.nama_item);
        decrement.setAttribute('aria-label', 'Kurangi kuantitas ' + item.nama_item);
        remove.setAttribute('aria-label', 'Hapus ' + item.nama_item);
        paintLine(line);
        lines.push(line);
        cart.append(row);
        if (focus) line.quantity.focus();
    }

    function paintLine(line) {
        line.row.querySelector('[data-line-name]').textContent = line.nama_item;
        const detail = line.tipe === 'jasa' ? 'Jasa' : 'Suku cadang';
        line.row.querySelector('[data-line-description]').textContent = detail + ' · ' + rupiah(line.harga)
            + (line.satuan ? ' / ' + line.satuan : ' / unit');
    }

    function setDiscount(type, value) {
        discountType.value = type ?? '';
        discount.value = type === 'nominal' ? rupiah(value).slice(2) : (value ?? '').replace('.', ',').replace(/,00$/, '');
        updateDiscountControl();
    }

    function updateDiscountControl() {
        const kind = discountType.value;
        form.querySelector('[data-discount-value]').hidden = !kind;
        form.querySelector('[data-discount-label]').textContent = kind === 'nominal' ? 'Nominal Diskon' : 'Persentase Diskon';
        form.querySelector('[data-discount-prefix]').textContent = kind === 'nominal' ? 'Rp' : '%';
    }

    function summarize(showErrors = false) {
        let subtotal = 0n;
        let invalidLine;
        const planned = new Map();
        const shortages = new Set();
        for (const line of lines) {
            const valid = validQuantity(line.quantity.value);
            if (valid) line.quantity.removeAttribute('aria-invalid');
            else line.quantity.setAttribute('aria-invalid', 'true');
            if (!valid) invalidLine ??= line.quantity;
            const total = valid ? minorUnits(line.harga) * BigInt(line.quantity.value) : 0n;
            line.row.querySelector('[data-line-total]').textContent = valid ? rupiah(total) : '—';
            subtotal += total;
            if (retail && valid && line.stok != null) {
                const units = (planned.get(line.id_sparepart) ?? 0n) + BigInt(line.quantity.value);
                planned.set(line.id_sparepart, units);
                if (units > BigInt(line.stok)) shortages.add(line.nama_item);
            }
        }
        if (retail) form.querySelector('[data-stock-shortage]').textContent = shortages.size
            ? 'Jumlah melebihi stok saat ini untuk ' + [...shortages].join(', ') + '.' : '';
        const value = discountInput(discountType.value, discount.value.trim());
        const amounts = previewTotals(subtotal, discountType.value, value);
        const cartError = form.querySelector('[data-cart-error]');
        const invalidCart = invalidLine ? 'Gunakan kuantitas berupa bilangan bulat positif.' : (amounts.field === 'items' ? amounts.error : '');
        cartError.textContent = invalidCart || 'Tambahkan minimal satu item.';
        cartError.hidden = !invalidCart && (!showErrors || lines.length > 0);
        fieldError(discount, amounts.field === 'discount' ? amounts.error : '');
        form.querySelector('[data-summary-items]').textContent = String(lines.length);
        form.querySelector('[data-summary-subtotal]').textContent = invalidLine ? '—' : rupiah(subtotal);
        form.querySelector('[data-summary-discount]').textContent = invalidLine || amounts.error ? '—' : rupiah(amounts.diskon);
        form.querySelector('[data-summary-total]').textContent = invalidLine || amounts.error ? '—' : rupiah(amounts.total);
        empty.hidden = lines.length > 0;
        return { invalidLine, amounts, value };
    }

    if (!initial) {
        const customerValue = form.elements.id_pelanggan;
        if (!retail) vehicle = setupSearchableSelector(form.querySelector('#pos-vehicle').closest('.field'), {
            delay: 350, loading: 'Memuat kendaraan aktif…', more: 'Persempit pencarian kendaraan.',
            empty: (q) => q ? 'Kendaraan aktif tidak ditemukan.' : 'Pelanggan ini belum memiliki kendaraan aktif.',
            load: (q, signal) => options('kendaraan', q, signal, { id_pelanggan: customerValue.value }),
            describe: (item) => ({ id: item.id_kendaraan, name: item.no_polisi,
                description: [item.merek, item.model, item.tahun].filter(Boolean).join(' ') }),
            onSelection: () => fieldError(vehicle.input, ''),
        });
        customer = setupCustomerSelector(form.querySelector('[data-customer-selector]'), {
            delay: 350, showId: true,
            onSelection(owner) {
                fieldError(customer.input, '');
                if (!vehicle) return;
                vehicle.reset();
                vehicle.input.disabled = !owner;
                vehicle.input.placeholder = owner ? 'Cari nomor polisi, merek, atau model' : 'Pilih pelanggan terlebih dahulu';
            },
        });
        if (vehicle) vehicle.input.placeholder = 'Pilih pelanggan terlebih dahulu';
        form.querySelector('[data-clear-customer]')?.addEventListener('click', () => {
            customer.reset();
            dirty = true;
        });
    }

    function newItem(item) {
        if ('id_jasa' in item) return { ...item, tipe: 'jasa', nama_item: item.nama_jasa };
        return { ...item, tipe: 'sparepart', nama_item: item.nama_sparepart, harga: item.harga_jual };
    }
    const itemSelector = setupSearchableSelector(form.querySelector('#pos-item').closest('.field'), {
        delay: 350, loading: 'Memuat item aktif…', more: 'Persempit pencarian item.',
        empty: (q) => q ? 'Item aktif tidak ditemukan.' : 'Belum ada item aktif.',
        load: (q, signal) => options(retail ? 'sparepart' : type.value, q, signal),
        describe(item) {
            const line = newItem(item);
            const price = rupiah(line.harga);
            const detail = [line.kode_sparepart, line.kategori, price,
                Number(line.stok) === 0 ? 'Stok habis' : 'Stok ' + line.stok + ' ' + line.satuan].filter(Boolean).join(' · ');
            return { id: line.id_jasa ?? line.id_sparepart, name: line.nama_item, description: line.tipe === 'jasa' ? price : detail };
        },
        onSelection(item) {
            if (!item) return;
            addLine(newItem(item), true);
            itemSelector.reset();
            dirty = true;
            summarize();
        },
    });
    form.querySelector('#pos-item-type')?.addEventListener('change', () => {
        itemSelector.reset();
        itemSelector.input.placeholder = type.value === 'jasa' ? 'Cari nama jasa' : 'Cari kode atau nama suku cadang';
        form.querySelector('[data-stock-note]').hidden = type.value === 'jasa';
    });
    if (retail) {
        const input = form.querySelector('#pos-barcode');
        const button = form.querySelector('[data-scan]');
        const status = form.querySelector('[data-scan-status]');
        const errors = form.querySelector('[data-scan-errors]');
        let queue = Promise.resolve();

        function scan() {
            const code = input.value;
            if (locked || !code.trim()) return;
            input.value = '';
            if (document.activeElement === button) input.focus();
            if (!pendingScans) errors.replaceChildren();
            pendingScans++;
            save.disabled = true;
            status.textContent = 'Mencari kode SKU…';
            queue = queue.then(async () => {
                try {
                    const { item } = await request('/api/transaksi/pilihan', 'POST', { kode_sparepart: code }, AbortSignal.timeout(12000));
                    const match = lines.find((line) => !line.id_detail && line.id_sparepart === item.id_sparepart
                        && line.harga === item.harga_jual && validQuantity(line.quantity.value));
                    if (match) {
                        const next = String(BigInt(match.quantity.value) + 1n);
                        if (!validQuantity(next)) throw new RangeError('Kuantitas melebihi batas.');
                        match.quantity.value = next;
                    } else addLine(newItem(item));
                    dirty = true;
                    summarize();
                    status.textContent = item.nama_sparepart + ' ditambahkan.';
                } catch (error) {
                    const entry = document.createElement('li');
                    entry.textContent = code + ' — ' + (error instanceof RangeError ? error.message : messageFor(error));
                    errors.append(entry);
                    status.textContent = '';
                    if (pendingScans === 1 && !input.value && document.activeElement === input) {
                        input.value = code;
                        input.select();
                    }
                } finally {
                    pendingScans--;
                    save.disabled = locked || pendingScans > 0;
                    if (pendingScans) status.textContent = 'Mencari kode SKU…';
                }
            });
        }
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                scan();
            }
        });
        button.addEventListener('click', scan);
    }
    cart.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const index = lines.findIndex((line) => line.row.contains(button));
        const line = lines[index];
        if (button.hasAttribute('data-remove-line')) {
            line.row.remove();
            lines.splice(index, 1);
            (lines[index]?.quantity ?? lines.at(-1)?.quantity ?? itemSelector.input).focus();
        } else {
            const next = validQuantity(line.quantity.value) ? BigInt(line.quantity.value) + BigInt(button.dataset.quantityStep) : 1n;
            if (validQuantity(String(next))) line.quantity.value = String(next);
        }
        dirty = true;
        summarize();
    });
    form.addEventListener('input', () => {
        dirty = true;
        summarize();
    });
    discountType.addEventListener('change', () => {
        discount.value = '';
        updateDiscountControl();
        summarize();
    });
    discount.addEventListener('blur', () => {
        const value = discountInput(discountType.value, discount.value.trim());
        if (value !== null && discountType.value === 'nominal') discount.value = rupiah(value).slice(2);
    });

    const initialLines = initial?.items.map((line) => ({ ...line, satuan: initial.stok[line.id_sparepart]?.satuan,
        stok: initial.stok[line.id_sparepart]?.stok })) ?? [];
    const recovered = operations.pending()?.operation === operation ? operations.pending().payload : null;
    if (recovered) {
        if (initial) version = recovered.versi;
        for (const item of recovered.items) {
            const saved = initialLines.find((line) => line.id_detail === item.id_detail && item.id_detail);
            if (saved) {
                addLine({ ...saved, qty: item.qty });
                continue;
            }
            const itemId = item.id_jasa ?? item.id_sparepart ?? item.id_detail;
            const itemForm = item.tipe === 'jasa' ? 'id_jasa' : 'id_sparepart';
            addLine({ ...item, nama_item: 'Item #' + itemId, harga: item.harga_dilihat ?? '0.00' });
            const line = lines.at(-1);
            if (item.tipe) {
                void request('/api/transaksi/harga?tipe=' + item.tipe + '&' + itemForm + '=' + itemId)
                    .then((data) => { line.nama_item = data.nama_item; paintLine(line); }).catch(() => {});
            }
        }
        if (customer && recovered.id_pelanggan) {
            customer.restore(recovered.id_pelanggan, 'Pelanggan #' + recovered.id_pelanggan);
            void request('/pelanggan/rekaman?id=' + recovered.id_pelanggan).then((data) => {
                if (form.elements.id_pelanggan.value === String(recovered.id_pelanggan)) customer.restore(recovered.id_pelanggan, data.nama_pelanggan);
            }).catch(() => {});
            if (vehicle) {
                vehicle.restore(recovered.id_kendaraan, 'Kendaraan #' + recovered.id_kendaraan);
                vehicle.input.disabled = false;
                void request('/kendaraan/rekaman?id=' + recovered.id_kendaraan).then((data) => {
                    if (form.elements.id_kendaraan.value === String(recovered.id_kendaraan)) vehicle.restore(recovered.id_kendaraan, data.no_polisi);
                }).catch(() => {});
            }
        }
        setDiscount(recovered.tipe_diskon, recovered.nilai_diskon);
        dirty = true;
    } else {
        initialLines.forEach((line) => addLine(line));
        setDiscount(initial?.diskon, initial?.nilai ?? '0.00');
    }
    summarize();

    const showError = (message) => {
        errorBox.textContent = message;
        errorBox.hidden = false;
    };

    operations.register(operation, {
        reject(error) {
            const conflict = error.fields?.item_berubah;
            if (conflict && lines[conflict.indeks]) {
                quoteConflict = conflict;
                const line = lines[conflict.indeks];
                const { amounts, value } = summarize();
                const subtotal = minorUnits(amounts.subtotal) + BigInt(line.quantity.value)
                    * (minorUnits(conflict.harga) - minorUnits(line.harga));
                const next = previewTotals(subtotal, discountType.value, value);
                priceDialog.querySelector('[data-price-comparison]').textContent =
                    line.nama_item + ' · Harga dilihat ' + rupiah(conflict.harga_dilihat) + ' · Harga terbaru ' + rupiah(conflict.harga)
                    + '. Subtotal ' + rupiah(amounts.subtotal) + ' → ' + rupiah(subtotal)
                    + '. Total ' + rupiah(amounts.total) + ' → ' + (next.error ?? rupiah(next.total));
                openDialog(priceDialog, save);
            } else {
                showError(error.message);
                for (const [field, selector] of Object.entries(fields)) fieldError(form.querySelector(selector), error.fields?.[field] ?? '');
                if (error.fields?.nilai_diskon) fieldError(discount, error.fields.nilai_diskon);
                if (stale && error.status === 409) {
                    stale.hidden = false;
                    staleVersion = true;
                }
            }
        },
    });
    priceDialog.querySelector('[data-accept-transaction-price]').addEventListener('click', () => {
        if (!quoteConflict) return;
        const line = lines[quoteConflict.indeks];
        line.harga = quoteConflict.harga;
        line.nama_item = quoteConflict.nama_item;
        paintLine(line);
        quoteConflict = null;
        priceDialog.close();
        dirty = true;
        summarize();
    });

    operations.subscribe((blocked, busy) => {
        locked = blocked || staleVersion;
        fieldset.disabled = blocked;
        save.disabled = locked || pendingScans > 0;
        save.setAttribute('aria-busy', String(busy));
        save.querySelector('[data-button-label]').hidden = busy;
        save.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = !busy; });
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (locked || pendingScans) return;
        errorBox.hidden = true;
        const { invalidLine, amounts, value } = summarize(true);
        const missing = Object.entries(fields).filter(([field]) => !initial && !retail && !form.elements[field].value);
        if (retail && customer?.input.value && !form.elements.id_pelanggan.value) {
            fieldError(customer.input, 'Pilih pelanggan dari hasil pencarian atau tekan Tanpa Pelanggan.');
            customer.input.focus();
            return;
        }
        for (const [field, selector] of missing) {
            fieldError(form.querySelector(selector), field === 'id_pelanggan' ? 'Pilih pelanggan aktif.' : 'Pilih kendaraan aktif milik pelanggan.');
        }
        if (missing.length || invalidLine || amounts.error || !lines.length) {
            showError(retail ? 'Periksa item dan diskon sebelum menyimpan.' : 'Periksa pelanggan, kendaraan, item, dan diskon sebelum menyimpan.');
            (missing.map(([, selector]) => form.querySelector(selector)).find((input) => !input.disabled)
                ?? invalidLine ?? (amounts.field === 'discount' ? discount : lines.length ? errorBox : itemSelector.input)).focus();
            return;
        }
        const identity = initial ? { id_transaksi: initial.id, versi: version } : {
            jenis: kind, id_pelanggan: Number(form.elements.id_pelanggan.value) || null,
            ...(retail ? {} : { id_kendaraan: Number(form.elements.id_kendaraan.value) }),
        };
        const items = lines.map((line) => {
            const qty = Number(line.quantity.value);
            if (line.id_detail) return { id_detail: line.id_detail, qty };
            const key = line.tipe === 'jasa' ? 'id_jasa' : 'id_sparepart';
            return { tipe: line.tipe, [key]: line[key], qty, harga_dilihat: line.harga };
        });
        operations.send(operation, { ...identity, items, tipe_diskon: discountType.value || null, nilai_diskon: value }, amounts);
    });

    window.addEventListener('beforeunload', (event) => {
        if (!dirty || operations.pending() || operations.isNavigating()) return;
        event.preventDefault();
        event.returnValue = '';
    });
}
