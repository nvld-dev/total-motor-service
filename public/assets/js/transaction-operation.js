import { showToast } from './app.js';
import { messageFor, request } from './master-data.js';

const api = '/api/transaksi';
const operations = {
    create: { name: 'transaksi.buat', path: api, method: 'POST', label: 'Transaksi berhasil disimpan.' },
    edit: { name: 'transaksi.ubah', path: api + '/rekaman', method: 'PATCH', label: 'Perubahan transaksi berhasil disimpan.' },
    usage: { name: 'transaksi.pemakaian', path: api + '/pemakaian', method: 'POST', label: 'Pemakaian stok berhasil dicatat.' },
    complete: { name: 'transaksi.selesai', path: api + '/selesai', method: 'POST', label: 'Transaksi servis selesai.' },
};

export const transactionDetailUrl = (id) => '/transaksi/detail?id_transaksi=' + id;

export function setupTransactionOperations(panel) {
    const storage = 'tms.transaction.' + panel.dataset.account;
    const feedback = storage + '.receipt';
    const origin = location.pathname + location.search;
    const message = panel.querySelector('[data-recovery-message]');
    const check = panel.querySelector('[data-recovery-check]');
    const retry = panel.querySelector('[data-recovery-retry]');
    const jump = panel.querySelector('[data-recovery-origin]');
    const listeners = new Set();
    const handlers = {};
    let pending = JSON.parse(sessionStorage.getItem(storage) ?? 'null');
    let busy = false;
    let navigating = false;

    function update() {
        panel.hidden = pending === null;
        panel.setAttribute('aria-busy', String(busy));
        check.disabled = retry.disabled = busy;
        retry.hidden = pending?.origin !== origin;
        jump.hidden = pending?.origin === origin;
        if (pending) jump.href = pending.origin;
        for (const listener of listeners) listener(busy || navigating || pending !== null, busy || navigating);
    }

    async function keyedRequest(path, method, payload, key) {
        return request(path, method, payload, AbortSignal.timeout(12000), { 'Idempotency-Key': key });
    }

    function clear() {
        sessionStorage.removeItem(storage);
        pending = null;
    }

    function finish(data) {
        if (!Number.isSafeInteger(data.id_transaksi) || data.id_transaksi < 1 || !data.hasil) {
            throw new Error('Tanda terima operasi tidak lengkap.');
        }
        const { operation, preview } = pending;
        sessionStorage.setItem(feedback, JSON.stringify({
            id: data.id_transaksi, label: operations[operation].label, preview, result: data.hasil,
        }));
        navigating = true;
        clear();
        const target = transactionDetailUrl(data.id_transaksi);
        if (origin === target) {
            if (location.hash) history.replaceState(null, '', target);
            location.reload();
        } else {
            location.assign(target);
        }
    }

    function rejected(error) {
        const { operation, payload } = pending;
        if (pending.origin !== origin) {
            location.assign(pending.origin);
            return;
        }
        clear();
        handlers[operation]?.reject(error, payload);
        if (!handlers[operation]) showToast('error', messageFor(error));
    }

    const keyRequest = (action) => keyedRequest(api + '/kunci/' + action, 'POST',
        { operasi: operations[pending.operation].name }, pending.key);

    async function replay() {
        const { operation, payload, key } = pending;
        const { path, method } = operations[operation];
        try {
            finish(await keyedRequest(path, method, payload, key));
        } catch (error) {
            const definitive = [400, 404, 409, 415, 422].includes(error.status) && !error.fields?.kunci;
            if (!definitive) throw error;
            const state = await keyRequest('tutup');
            if (state.status === 'tersimpan') finish(state);
            else if (state.status === 'ditutup') rejected(error);
            else throw error;
        }
    }

    async function run(action) {
        if (busy || navigating) return;
        busy = true;
        update();
        try {
            await action();
        } catch (error) {
            if (pending) {
                message.textContent = messageFor(error) + ' Periksa hasil operasi atau kirim ulang permintaan yang sama.';
                handlers[pending.operation]?.unknown?.();
            } else {
                showToast('error', messageFor(error));
            }
        } finally {
            busy = false;
            update();
        }
    }

    check.addEventListener('click', () => void run(async () => {
        const state = await keyRequest('status');
        if (state.status === 'tersimpan') finish(state);
        else if (state.status === 'ditutup') {
            rejected(Object.assign(new Error('Operasi sebelumnya telah ditolak. Periksa isian sebelum mengirim ulang.'), { status: 422 }));
        } else {
            message.textContent = 'Server belum mencatat hasil. Permintaan masih mungkin diproses. Gunakan kunci yang sama untuk mencoba lagi.';
        }
    }));
    retry.addEventListener('click', () => void run(replay));
    if (pending) {
        message.textContent = 'Permintaan sebelumnya belum memiliki hasil yang diketahui. Periksa hasil sebelum melakukan tindakan baru.';
    }
    update();

    return {
        pending: () => pending?.origin === origin ? pending : null,
        isNavigating: () => navigating,
        register(operation, handler) {
            handlers[operation] = handler;
        },
        subscribe(listener) {
            listeners.add(listener);
            update();
        },
        send(operation, payload, preview = null) {
            if (pending) return;
            void run(async () => {
                const { kunci } = await request(api + '/kunci', 'POST', { operasi: operations[operation].name },
                    AbortSignal.timeout(12000));
                if (!/^[0-9a-f]{64}$/.test(kunci)) throw new Error('Identitas operasi tidak valid.');
                const operationData = { operation, origin, key: kunci, payload, preview };
                sessionStorage.setItem(storage, JSON.stringify(operationData));
                pending = operationData;
                await replay();
            });
        },
        receipt(id) {
            const saved = JSON.parse(sessionStorage.getItem(feedback) ?? 'null');
            if (saved?.id !== id) return null;
            showToast('success', saved.label);
            if (saved.preview && Object.keys(saved.preview).some((field) => saved.preview[field] !== saved.result[field])) {
                return { totals: saved.result, acknowledge: () => sessionStorage.removeItem(feedback) };
            }
            sessionStorage.removeItem(feedback);
            return null;
        },
    };
}
