import { showToast } from './app.js';
import { messageFor, request } from './master-data.js';

const api = '/api/transaksi';
const operations = {
    create: { name: 'transaksi.buat', path: api, method: 'POST', label: 'Transaksi berhasil disimpan.' },
    edit: { name: 'transaksi.ubah', path: api + '/rekaman', method: 'PATCH', label: 'Perubahan transaksi berhasil disimpan.' },
    usage: { name: 'transaksi.pemakaian', path: api + '/pemakaian', method: 'POST', label: 'Pemakaian stok berhasil dicatat.' },
    complete: { name: 'transaksi.selesai', path: api + '/selesai', method: 'POST', label: 'Transaksi selesai.' },
    payment: { name: 'transaksi.pembayaran', path: api + '/pembayaran', method: 'POST', label: 'Pembayaran berhasil dicatat.' },
    cancel: { name: 'transaksi.batal', path: api + '/batal', method: 'POST', label: 'Transaksi berhasil dibatalkan.' },
    refund: { name: 'transaksi.refund', path: api + '/refund', method: 'POST', label: 'Refund berhasil dicatat.' },
    increase: { name: 'transaksi.koreksi_tambah', path: api + '/koreksi/tambah', method: 'POST', label: 'Koreksi pemakaian berhasil dicatat.' },
    return: { name: 'transaksi.koreksi_kembali', path: api + '/koreksi/kembali', method: 'POST', label: 'Retur pemakaian berhasil dicatat.' },
};

const privateFields = { payment: 'keterangan', refund: 'keterangan', cancel: 'alasan', increase: 'alasan', return: 'alasan' };

export const transactionDetailUrl = (id) => '/transaksi/detail?id_transaksi=' + id;
export const transactionPaymentUrl = (id) => operations.payment.path + '?id_transaksi=' + id;
export const transactionRecordUrl = (id) => api + '/rekaman?id_transaksi=' + id + '&tampilan=1';

export function setupTransactionOperations(panel) {
    const storage = 'tms.transaction.' + panel.dataset.account;
    const feedback = storage + '.receipt';
    const origin = location.pathname + location.search;
    const message = panel.querySelector('[data-recovery-message]');
    const check = panel.querySelector('[data-recovery-check]');
    const retry = panel.querySelector('[data-recovery-retry]');
    const jump = panel.querySelector('[data-recovery-origin]');
    const noteField = panel.querySelector('[data-recovery-note-field]');
    const noteInput = noteField.querySelector('textarea');
    const listeners = new Set();
    const handlers = {};
    let pending = JSON.parse(sessionStorage.getItem(storage) ?? 'null');
    let busy = false;
    let navigating = false;
    let privateText = null;

    function update() {
        panel.hidden = pending === null;
        panel.setAttribute('aria-busy', String(busy));
        check.disabled = retry.disabled = busy;
        retry.hidden = pending?.origin !== origin;
        jump.hidden = pending?.origin === origin;
        noteField.hidden = !(pending?.payload.sidik_keterangan && privateText === null && pending.origin === origin);
        noteInput.disabled = busy;
        if (pending) jump.href = pending.origin;
        for (const listener of listeners) listener(busy || navigating || pending !== null, busy || navigating);
    }

    async function keyedRequest(path, method, payload, key) {
        return request(path, method, payload, AbortSignal.timeout(12000), { 'Idempotency-Key': key });
    }

    function clear() {
        sessionStorage.removeItem(storage);
        pending = null;
        privateText = null;
        noteInput.value = '';
    }

    async function finish(data) {
        if (!Number.isSafeInteger(data.id_transaksi) || data.id_transaksi < 1 || !data.hasil) {
            throw new Error('Tanda terima operasi tidak lengkap.');
        }
        const { operation, preview } = pending;
        if (operation !== 'create' && data.id_transaksi !== pending.payload.id_transaksi) {
            throw new Error('Tanda terima transaksi tidak cocok.');
        }
        if (operation === 'payment') {
            if (!Number.isSafeInteger(data.hasil.id_pembayaran)) {
                throw new Error('Tanda terima pembayaran tidak cocok.');
            }
            await request(transactionPaymentUrl(data.id_transaksi), 'GET', undefined, AbortSignal.timeout(12000));
        }
        if (operation === 'refund') {
            if (!Number.isSafeInteger(data.hasil.id_pembayaran)) throw new Error('Tanda terima refund tidak cocok.');
            await request(transactionRecordUrl(data.id_transaksi), 'GET', undefined, AbortSignal.timeout(12000));
        }
        sessionStorage.setItem(feedback, JSON.stringify({
            id: data.id_transaksi, label: operations[operation].label, preview,
            result: preview ? data.hasil : null,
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
        const field = privateFields[operation];
        const formPayload = field ? { ...payload, [field]: privateText ?? noteInput.value } : payload;
        clear();
        handlers[operation]?.reject(error, formPayload);
        if (!handlers[operation]) showToast('error', messageFor(error));
    }

    const keyRequest = (action) => keyedRequest(api + '/kunci/' + action, 'POST',
        { operasi: operations[pending.operation].name }, pending.key);

    async function replay() {
        const { operation, payload, key } = pending;
        const { path, method } = operations[operation];
        let body = payload;
        if (payload.sidik_keterangan) {
            const note = privateText ?? noteInput.value.trim();
            body = { ...payload, [privateFields[operation]]: note };
        }
        let response;
        try {
            response = await keyedRequest(path, method, body, key);
        } catch (error) {
            const definitive = [400, 404, 409, 415, 422].includes(error.status) && !error.fields?.kunci;
            if (!definitive) throw error;
            const state = await keyRequest('tutup');
            if (state.status === 'tersimpan') await finish(state);
            else if (state.status === 'ditutup') rejected(error);
            else throw error;
            return;
        }
        await finish(response);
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
                update();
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
        if (state.status === 'tersimpan') await finish(state);
        else if (state.status === 'ditutup') {
            rejected(Object.assign(new Error('Operasi sebelumnya telah ditolak. Periksa isian sebelum mengirim ulang.'), { status: 422 }));
        } else {
            message.textContent = 'Server belum mencatat hasil. Permintaan masih mungkin diproses. Gunakan kunci yang sama untuk mencoba lagi.';
        }
    }));
    retry.addEventListener('click', () => void run(replay));
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && JSON.parse(sessionStorage.getItem(storage) ?? 'null')?.key !== pending?.key) {
            location.reload();
        }
    });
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
                const issuance = { operasi: operations[operation].name };
                const field = privateFields[operation];
                if (field && payload[field]) issuance.keterangan = payload[field];
                const { kunci, sidik_keterangan } = await request(api + '/kunci', 'POST', issuance, AbortSignal.timeout(12000));
                if (!/^[0-9a-f]{64}$/.test(kunci)) throw new Error('Identitas operasi tidak valid.');
                const operationData = { operation, origin, key: kunci, payload, preview };
                if (field) {
                    const { [field]: note, ...savedPayload } = payload;
                    operationData.payload = savedPayload;
                    if (note) {
                        if (!/^[0-9a-f]{64}$/.test(sidik_keterangan)) throw new Error('Identitas keterangan tidak valid.');
                        operationData.payload.sidik_keterangan = sidik_keterangan;
                    }
                    privateText = note;
                }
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
