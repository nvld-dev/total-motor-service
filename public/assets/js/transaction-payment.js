import { messageFor, request } from './master-data.js';
import { openDialog } from './overlays.js';
import { discountInput, minorUnits, rupiah, toDecimal } from './transaction-money.js';
import { transactionPaymentUrl } from './transaction-operation.js';

const wholeAmount = (value) => {
    const decimal = discountInput('nominal', value.trim());
    if (decimal === null) return null;
    const whole = (minorUnits(decimal) + 50n) / 100n * 100n;
    return whole < 1000000000000000n ? whole : null;
};
const formatInput = (amount) => rupiah(amount).slice(2);

export function setupTransactionPayment(detail, operations) {
    const trigger = detail.querySelector('[data-payment-open]');
    const dialog = document.getElementById('transaction-payment-dialog');
    if (!dialog) return;

    const id = Number(detail.dataset.id);
    const form = dialog.querySelector('form');
    const fields = form.querySelector('fieldset');
    const submit = dialog.querySelector('[data-payment-submit]');
    const loading = form.querySelector('[data-payment-loading]');
    const full = form.querySelector('[data-payment-full]');
    const refresh = form.querySelector('[data-payment-refresh]');
    const alert = form.querySelector('[data-payment-error]');
    const method = form.elements.metode;
    const amount = form.elements.jumlah;
    const received = form.elements.uang_diterima;
    const note = form.elements.keterangan;
    const summaryValues = [...form.querySelectorAll('[data-payment-value]')];
    const fractionalHint = form.querySelector('#payment-fractional');
    const errors = [...form.querySelectorAll('[data-payment-field-error]')];
    let balance = null;
    let blocked = false;
    let busy = false;
    let read;

    function updateControls() {
        const locked = blocked || !!read;
        trigger.disabled = blocked;
        fields.disabled = locked || !balance?.boleh_bayar;
        submit.disabled = fields.disabled;
        refresh.disabled = locked;
        submit.setAttribute('aria-busy', String(busy));
        submit.querySelector('[data-button-label]').hidden = busy;
        submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = !busy; });
        dialog.toggleAttribute('data-overlay-static', busy);
        loading.hidden = !read;
    }

    function showError(message) {
        alert.textContent = message;
        alert.hidden = !message;
    }

    function fieldError(field, message = '') {
        const output = errors.find((element) => element.dataset.paymentFieldError === field.name);
        output.textContent = message;
        output.hidden = !message;
        if (message) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
    }

    function preview() {
        const cash = method.value === 'tunai';
        form.querySelector('[data-payment-cash]').hidden = !cash;
        received.disabled = !cash;
        form.querySelector('[data-payment-transfer]').hidden = cash;
        form.querySelector('[data-payment-change-row]').hidden = !cash;
        const nominal = wholeAmount(amount.value);
        const tendered = wholeAmount(received.value);
        const outstanding = balance?.sisa_tagihan == null ? null : minorUnits(balance.sisa_tagihan);
        const fractional = outstanding !== null && outstanding % 100n !== 0n;
        fractionalHint.hidden = !fractional;
        full.disabled = fractional;
        const remaining = balance?.boleh_bayar && nominal > 0n && nominal <= outstanding ? outstanding - nominal : null;
        form.querySelector('[data-payment-remaining]').textContent = remaining === null ? '—' : rupiah(remaining);
        form.querySelector('[data-payment-status]').textContent = remaining === null ? '—' : remaining === 0n ? 'Lunas' : 'Sebagian';
        form.querySelector('[data-payment-change]').textContent = cash && remaining !== null && tendered >= nominal
            ? rupiah(tendered - nominal) : '—';
    }

    async function loadBalance(message = '') {
        read?.abort();
        const controller = new AbortController();
        read = controller;
        balance = null;
        for (const output of summaryValues) output.textContent = '—';
        refresh.hidden = true;
        showError(message);
        updateControls();
        preview();
        try {
            const data = await request(transactionPaymentUrl(id), 'GET', undefined,
                AbortSignal.any([controller.signal, AbortSignal.timeout(12000)]));
            if (read !== controller || controller.signal.aborted) return;
            balance = data.ringkasan;
            for (const output of summaryValues) {
                const key = output.dataset.paymentValue;
                output.textContent = key === 'no_nota' ? balance[key] : balance[key] === null ? '—' : rupiah(balance[key]);
            }
            if (!balance.boleh_bayar) showError([message, balance.alasan].filter(Boolean).join(' '));
            if (!alert.hidden) alert.focus();
        } catch (error) {
            if (read !== controller || controller.signal.aborted) return;
            showError([message, messageFor(error)].filter(Boolean).join(' '));
            refresh.hidden = false;
            alert.focus();
        } finally {
            if (read === controller) {
                read = null;
                updateControls();
                preview();
            }
        }
    }

    operations.register('payment', {
        reject(error, payload) {
            if (!dialog.open) {
                method.value = payload.metode;
                amount.value = formatInput(minorUnits(payload.jumlah));
                received.value = payload.uang_diterima ? formatInput(minorUnits(payload.uang_diterima)) : '';
                note.value = payload.keterangan;
                openDialog(dialog, trigger);
            }
            for (const [name, message] of Object.entries(error.fields ?? {})) {
                if (errors.some((output) => output.dataset.paymentFieldError === name)) fieldError(form.elements[name], message);
            }
            void loadBalance(error.message);
        },
        unknown() {
            if (dialog.open) {
                dialog.close();
                document.querySelector('[data-recovery-title]').focus();
            }
        },
    });
    operations.subscribe((isBlocked, isBusy) => {
        blocked = isBlocked;
        busy = isBusy;
        updateControls();
    });

    trigger.addEventListener('click', () => {
        openDialog(dialog, trigger);
        void loadBalance();
    });
    refresh.addEventListener('click', () => void loadBalance());
    dialog.addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => read?.abort());
    method.addEventListener('change', () => {
        fieldError(received);
        preview();
    });
    for (const input of [amount, received, note]) {
        input.addEventListener('input', () => {
            fieldError(input);
            preview();
        });
    }
    full.addEventListener('click', () => {
        amount.value = formatInput(minorUnits(balance.sisa_tagihan));
        amount.dispatchEvent(new Event('input'));
        amount.focus();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (submit.disabled) return;
        showError('');
        const nominal = wholeAmount(amount.value);
        const cash = method.value === 'tunai';
        const tendered = wholeAmount(received.value);
        const amountError = !nominal ? 'Masukkan nominal pembayaran positif dalam batas Rupiah, misalnya 200.000.'
            : nominal > minorUnits(balance.sisa_tagihan) ? 'Nominal pembayaran melebihi sisa tagihan.' : '';
        const cashError = cash && !amountError && (tendered === null || tendered < nominal)
            ? 'Uang diterima harus minimal sebesar nominal pembayaran dan dalam batas Rupiah.' : '';
        fieldError(amount, amountError);
        fieldError(received, cashError);
        if (amountError || cashError) {
            (amountError ? amount : received).focus();
            return;
        }
        operations.send('payment', {
            id_transaksi: id,
            metode: method.value,
            jumlah: toDecimal(nominal),
            ...(cash ? { uang_diterima: toDecimal(tendered) } : {}),
            sisa_tagihan_dilihat: balance.sisa_tagihan,
            keterangan: note.value.trim(),
        });
    });

    // Keep the scrollable dialog within the visible area when a mobile keyboard opens.
    const viewport = window.visualViewport;
    viewport?.addEventListener('resize', fitViewport);
    viewport?.addEventListener('scroll', fitViewport);
    function fitViewport() {
        if (!dialog.open || viewport.scale !== 1) return;
        dialog.style.setProperty('--payment-viewport-height', viewport.height + 'px');
        dialog.style.setProperty('--payment-viewport-top', viewport.offsetTop + 'px');
    }
    trigger.addEventListener('click', () => { if (viewport) fitViewport(); });
    if (location.hash === '#pembayaran' && !trigger.disabled && !operations.isNavigating()) trigger.click();
}
