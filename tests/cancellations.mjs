import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';

const api = '/api/transaksi';
const operations = { cancel: 'batal', refund: 'refund', payment: 'pembayaran', usage: 'pemakaian',
    complete: 'selesai', increase: 'koreksi_tambah', return: 'koreksi_kembali' };
const routes = { ...operations, increase: 'koreksi/tambah', return: 'koreksi/kembali' };

export async function cancellationTests({ base, client, login, server, php, root, tag, password }) {
    function fixture(action, args = [], input = '') {
        const result = spawnSync(php, ['tests/transaction-fixture.php', action, tag, ...args.map(String)], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, input: input + '\n', encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    }
    async function session(url, credentials) {
        const agent = client(url);
        assert.equal((await login(agent, credentials)).status, 303);
        const dashboard = await agent.request('/dashboard');
        const csrf = dashboard.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return (route, body, key, method = body === undefined ? 'GET' : 'POST', csrfToken = csrf) => agent.request(api + route, {
            method, body: JSON.stringify(body), headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken, ...(key ? { 'Idempotency-Key': key } : {}) },
        });
    }
    async function expect(request, status) {
        const response = await request;
        assert.equal(response.status, status, response.body.slice(0, 600));
        return JSON.parse(response.body);
    }
    const baseline = fixture('pos-counts');
    const audit = () => fixture('payment', ['audit'], 'null');
    const beforeAudit = audit();
    try {
        const data = fixture('setup');
        const a = await session(base);
        const b = await session(await server());
        const other = await session(base, { username: 'auth-' + tag + '-revoke', password });
        const issue = async (name, send = a) => (await expect(send('/kunci', { operasi: 'transaksi.' + name }), 201)).kunci;
        const mutate = async (op, input, status = 200) => expect(a('/' + routes[op], input, await issue(operations[op])), status);
        const detail = (id) => expect(a('/rekaman?id_transaksi=' + id + '&tampilan=1'), 200);
        const snapshot = (record) => ({ id_transaksi: record.transaksi.id_transaksi, versi: record.versi, konfirmasi: true });
        const cancelInput = (record, extra = {}) => ({ ...snapshot(record), alasan: 'Fixture pembatalan', refund_disepakati: '0.00', ...extra });
        const origin = (line, jumlah) => ({ id_alokasi_asal: line.id_alokasi, jumlah });
        const stock = (part) => fixture('stock', [part]);
        const pay = (id, jumlah) => mutate('payment', { id_transaksi: id, jumlah, metode: 'transfer' }, 201);
        const refund = (id, jumlah, metode = 'transfer') => ({ id_transaksi: id, jumlah, metode, konfirmasi: true });
        const create = async ({ part, qty = 3, kind = 'servis', price = 50000, labor = data.labor } = {}) => {
            const identity = kind === 'servis' ? { id_pelanggan: data.customer, id_kendaraan: data.vehicle } : {};
            const items = part ? [{ tipe: 'sparepart', id_sparepart: part, qty, harga_dilihat: 80000 }]
                : [{ tipe: 'jasa', id_jasa: labor, qty, harga_dilihat: price }];
            return (await expect(a('', { jenis: kind, ...identity, items }, await issue('buat')), 201)).id_transaksi;
        };
        const use = async (id, quantity = 3) => {
            const record = await detail(id);
            await mutate('usage', { ...snapshot(record), pemakaian: [{ id_detail: record.items[0].id_detail, jumlah: quantity }] });
            return detail(id);
        };
        const metrics = (record) => ['total_pembayaran', 'refund_disepakati', 'refund_aktual', 'sisa_refund', 'dana_ditahan', 'kas_bersih']
            .map((field) => record.ringkasan_refund[field]);
        const onAccount = (id, expected) => detail(id).then((record) => assert.deepEqual(metrics(record), expected));
        const zeros = ['0.00', '0.00', '0.00', '0.00', '0.00', '0.00'];

        const empty = await create();
        const emptyRecord = await detail(empty);
        const emptyStock = stock(data.oil);
        for (const route of ['/batal', '/refund', '/koreksi/tambah', '/koreksi/kembali']) {
            assert.equal((await client(base).request(api + route, { method: 'POST', headers: { Accept: 'application/json' } })).status, 401);
            assert.equal((await a(route, {}, null, 'POST', 'invalid')).status, 403);
        }
        await mutate('refund', refund(empty, 1), 409);
        for (const invalid of [{ alasan: ' ' }, { konfirmasi: false }, { refund_disepakati: -1 }, { refund_disepakati: 1 }]) {
            await mutate('cancel', cancelInput(emptyRecord, invalid), 422);
        }
        const emptyKey = await issue('batal');
        await expect(other('/batal', cancelInput(emptyRecord), emptyKey), 409);
        await expect(a('/batal', cancelInput(emptyRecord), emptyKey), 200);
        const locked = await detail(empty);
        assert.equal(locked.transaksi.status_transaksi, 'batal');
        assert.equal(locked.transaksi.status_pembayaran, 'belum_bayar');
        assert.equal(locked.transaksi.alasan_batal, 'Fixture pembatalan');
        assert.match(locked.transaksi.tanggal_batal, /^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/);
        assert.ok(locked.transaksi.tanggal_batal >= locked.transaksi.tanggal);
        assert.deepEqual(metrics(locked), zeros);
        assert.equal(locked.pembayaran.length, 0);
        assert.deepEqual(stock(data.oil), emptyStock);
        await expect(a('/rekaman', { ...snapshot(locked), items: [{ id_detail: locked.items[0].id_detail, qty: 4 }] }, await issue('ubah'), 'PATCH'), 409);
        await mutate('payment', { id_transaksi: empty, jumlah: 1, metode: 'transfer' }, 409);
        await mutate('usage', { ...snapshot(locked), pemakaian: [{ id_detail: locked.items[0].id_detail, jumlah: 1 }] }, 409);
        await mutate('complete', snapshot(locked), 409);
        await mutate('cancel', cancelInput(locked), 409);
        await mutate('increase', { ...snapshot(locked), id_detail: locked.items[0].id_detail, alasan: 'Fixture', jumlah: 1 }, 409);
        await mutate('refund', refund(empty, 1), 409);
        console.log('[PASS] Pembatalan tanpa dana/stok, hak akses, CSRF, validasi, waktu, tanpa refund fiktif, dan operasi terkunci');

        const sale = await create({ part: data.oil });
        const used = await use(sale);
        const [batchA, batchB] = used.asal_retur;
        assert.deepEqual(stock(data.oil), { stok: 4, nilai: '240000.00', keluar: 1 });
        assert.equal(used.items[0].total_hpp, '160000.00');
        await mutate('cancel', cancelInput(used, { alokasi_asal: [{ id_alokasi_asal: 2147483647, jumlah: 1 }] }), 422);
        await mutate('cancel', cancelInput(used, { alokasi_asal: [origin(batchA, 3)] }), 422);
        await pay(sale, 200000);
        await mutate('cancel', cancelInput(used), 409);
        const paid = await detail(sale);
        await mutate('cancel', cancelInput(paid, { refund_disepakati: 200001 }), 422);
        const payload = cancelInput(paid, { alokasi_asal: [origin(batchA, 1)], refund_disepakati: 150000 });
        const key = await issue('batal');
        const results = await Promise.all([expect(a('/batal', payload, key), 200), expect(b('/batal', payload, key), 200)]);
        assert.deepEqual(results.map((result) => result.diulang).sort(), [false, true]);
        assert.deepEqual(results[0].hasil, results[1].hasil);
        await expect(b('/batal', { ...payload, alokasi_asal: [origin(batchB, 1)] }, key), 409);
        assert.deepEqual(await expect(b('/batal', payload, key), 200), { ...results[0], diulang: true });
        let cancelled = await detail(sale);
        assert.deepEqual(stock(data.oil), { stok: 5, nilai: '290000.00', keluar: 1 });
        assert.deepEqual(cancelled.items[0], { ...paid.items[0], total_hpp: '110000.00', qty_kembali: 1, qty_digunakan: 2 });
        assert.deepEqual(cancelled.alokasi.slice(0, 2), paid.alokasi);
        assert.equal(cancelled.alokasi.at(-1).id_alokasi_asal, batchA.id_alokasi);
        assert.equal(cancelled.alokasi.at(-1).id_batch, batchA.id_batch);
        assert.equal(cancelled.alokasi.at(-1).harga_modal, '50000.00');
        assert.deepEqual(cancelled.pembayaran, paid.pembayaran);
        assert.deepEqual(metrics(cancelled), ['200000.00', '150000.00', '0.00', '150000.00', '50000.00', '200000.00']);
        for (const [kind, qty] of [['full', 3], ['none', 0]]) {
            const part = fixture('cancellation-part', [kind]);
            const id = await create({ part });
            let before = await use(id);
            if (qty) {
                await mutate('return', { ...snapshot(before), id_detail: before.items[0].id_detail, alasan: 'Retur sebelum batal',
                    alokasi_asal: [origin(before.asal_retur[0], 1)] });
                before = await detail(id);
                assert.equal(before.asal_retur[0].qty_kembali, 1);
                await mutate('cancel', cancelInput(before, { alokasi_asal: [origin(before.asal_retur[0], 2)] }), 422);
            }
            const alokasi_asal = qty ? before.asal_retur.map((allocation) => origin(allocation, allocation.dapat_kembali)) : [];
            await mutate('cancel', cancelInput(before, { alokasi_asal }));
            assert.equal((await detail(id)).items[0].total_hpp, qty ? '0.00' : '160000.00');
            assert.equal(stock(part).nilai, qty ? '400000.00' : '240000.00');
        }
        console.log('[PASS] FIFO 4 unit/Rp240.000 → 5 unit/Rp290.000, HPP Rp160.000 → Rp110.000, retur lintas batch, penuh dan tanpa retur, replay aman');

        for (const invalid of [{ jumlah: 0 }, { metode: 'kartu' }, { konfirmasi: false }, { uang_diterima: null }, { jumlah: 150001 }]) {
            await mutate('refund', { ...refund(sale, 100000), ...invalid }, 422);
        }
        const first = { ...refund(sale, 100000, 'tunai'), keterangan: 'Refund tunai fixture' };
        const firstKey = await issue('refund');
        const firstRow = await expect(a('/refund', first, firstKey), 201);
        assert.equal(firstRow.hasil.uang_diterima, null);
        assert.equal(firstRow.hasil.kembalian, '0.00');
        await onAccount(sale, ['200000.00', '150000.00', '100000.00', '50000.00', '50000.00', '100000.00']);
        await mutate('refund', { ...refund(sale, 50000), sisa_refund_dilihat: '150000.00' }, 409);
        const competing = await Promise.all([a, b].map(async (send) => send('/refund', refund(sale, 50000), await issue('refund', send))));
        assert.deepEqual(competing.map((response) => response.status).sort(), [201, 409]);
        await onAccount(sale, ['200000.00', '150000.00', '150000.00', '0.00', '50000.00', '50000.00']);
        assert.deepEqual(await expect(b('/refund', first, firstKey), 200), { ...firstRow, diulang: true });
        await expect(b('/refund', { ...first, keterangan: 'Berbeda' }, firstKey), 409);
        await mutate('refund', refund(sale, 1), 409);
        cancelled = await detail(sale);
        assert.equal(cancelled.transaksi.status_pembayaran, 'sebagian');
        assert.equal(cancelled.pembayaran.length, 3);
        assert.deepEqual(stock(data.oil), { stok: 5, nilai: '290000.00', keluar: 1 });
        console.log('[PASS] Pembayaran Rp200.000, kesepakatan Rp150.000, realisasi Rp100.000 + Rp50.000, dana ditahan Rp50.000, ledger dan replay terpisah');

        for (const paidAmount of [0, 20000]) {
            const beforeAnonymousStock = stock(data.oil);
            const anon = await create({ part: data.oil, kind: 'retail' });
            if (paidAmount) await pay(anon, paidAmount);
            const saved = await detail(anon);
            await mutate('cancel', cancelInput(saved, { refund_disepakati: paidAmount }));
            if (paidAmount) await mutate('refund', refund(anon, paidAmount), 201);
            const after = await detail(anon);
            assert.equal(after.transaksi.status_transaksi, 'batal');
            assert.equal(after.transaksi.status_pembayaran, paidAmount ? 'sebagian' : 'belum_bayar');
            assert.equal(after.ringkasan_refund.sisa_refund, '0.00');
            assert.equal(after.transaksi.nama_pelanggan, null);
            assert.equal(after.alokasi.length, 0);
            assert.equal(after.pembayaran.length, paidAmount ? 2 : 0);
            assert.deepEqual(stock(data.oil), beforeAnonymousStock);
        }
        const odd = await create({ labor: data.odd, price: '105.51', qty: 1 });
        fixture('pay', [odd, '105.51']);
        await mutate('cancel', cancelInput(await detail(odd), { refund_disepakati: '105.51' }));
        await mutate('refund', refund(odd, 105), 201);
        await onAccount(odd, ['105.51', '105.51', '105.00', '0.51', '0.00', '0.51']);
        await mutate('refund', refund(odd, '0.51'), 409);
        assert.equal((await detail(odd)).ringkasan_refund.boleh_refund, false);
        console.log('[PASS] Retail anonim Belum Bayar/Sebagian, kesepakatan nol/penuh, dan saldo historis Rp0,51 tetap tercatat');

        const correctionPart = fixture('cancellation-part', ['correction']);
        const correctionId = await create({ part: correctionPart, qty: 2 });
        await use(correctionId, 2);
        await pay(correctionId, 100000);
        const correction = (record, extra) => ({ ...snapshot(record), id_detail: record.items[0].id_detail, alasan: 'Fixture koreksi fisik', ...extra });
        let current = await detail(correctionId);
        const correctionKey = await issue('koreksi_tambah');
        const increase = correction(current, { jumlah: 1, sesuaikan_tagihan: true });
        await expect(a('/koreksi/tambah', increase, correctionKey), 200);
        assert.equal((await expect(b('/koreksi/tambah', increase, correctionKey), 200)).diulang, true);
        await expect(b('/koreksi/tambah', { ...increase, jumlah: 2 }, correctionKey), 409);
        current = await detail(correctionId);
        assert.equal(current.items[0].total_hpp, '160000.00');
        assert.equal(current.transaksi.total, '240000.00');
        const fromSecondBatch = current.asal_retur.at(-1);
        const correctionReturn = correction(current, { alokasi_asal: [origin(fromSecondBatch, 1)], sesuaikan_tagihan: true });
        const returnKey = await issue('koreksi_kembali');
        const returned = await expect(a('/koreksi/kembali', correctionReturn, returnKey), 200);
        assert.deepEqual(await expect(b('/koreksi/kembali', correctionReturn, returnKey), 200), { ...returned, diulang: true });
        await expect(b('/koreksi/kembali', { ...correctionReturn, alasan: 'Alasan berbeda' }, returnKey), 409);
        current = await detail(correctionId);
        assert.equal(current.items[0].harga, '80000.00');
        assert.equal(current.items[0].total_hpp, '100000.00');
        assert.deepEqual(current.koreksi_tagihan.map((row) => [row.sebelum.total, row.sesudah.total, row.keterangan]), [
            ['160000.00', '240000.00', 'Fixture koreksi fisik'], ['240000.00', '160000.00', 'Fixture koreksi fisik'],
        ]);
        const fromFirstBatch = current.asal_retur[0];
        await mutate('return', correction(current, { alokasi_asal: [origin(fromFirstBatch, 1)], sesuaikan_tagihan: true }), 409);
        await mutate('return', correction(current, { alokasi_asal: [origin(fromFirstBatch, 2)], sesuaikan_tagihan: true }), 422);
        assert.deepEqual(await detail(correctionId), current);
        await mutate('return', correction(current, { alokasi_asal: [origin(fromFirstBatch, 2)] }));
        current = await detail(correctionId);
        assert.equal(current.items[0].qty, 2);
        assert.equal(current.items[0].qty_digunakan, 0);
        assert.equal(current.items[0].total_hpp, '0.00');
        assert.equal(current.transaksi.total, '160000.00');
        await mutate('increase', correction(current, { jumlah: 1 }));
        current = await detail(correctionId);
        assert.equal(current.items[0].qty_digunakan, 1);
        assert.equal(current.items[0].total_hpp, '50000.00');
        assert.equal(current.transaksi.total, '160000.00');
        const done = await create();
        await mutate('complete', snapshot(await detail(done)));
        await mutate('cancel', cancelInput(await detail(done)), 409);
        await mutate('increase', correction(await detail(done), { jumlah: 1 }), 409);
        console.log('[PASS] Koreksi FIFO dan tagihan sesudah DP, histori alasan/snapshot, rollback lebih bayar, retur neto nol mempertahankan tagihan');

        const rollbackPart = fixture('cancellation-part', ['rollback']);
        const rollbackId = await create({ part: rollbackPart });
        await use(rollbackId);
        await pay(rollbackId, 50000);
        const original = await detail(rollbackId);
        const previousStock = stock(rollbackPart);
        const pending = cancelInput(original, { refund_disepakati: 50000, alokasi_asal: original.asal_retur.map((row) => origin(row, 1)) });
        const rollbackKey = await issue('batal');
        for (const failure of ['stok', 'batal', 'kunci_batal']) {
            assert.equal(fixture('cancellation', [failure], JSON.stringify({ key: rollbackKey, payload: pending })), true);
            assert.deepEqual(await detail(rollbackId), original);
            assert.deepEqual(stock(rollbackPart), previousStock);
        }
        await expect(a('/batal', pending, rollbackKey), 200);
        const afterCancel = await detail(rollbackId);
        const refundInput = refund(rollbackId, 30000);
        const refundA = await issue('refund');
        for (const failure of ['refund', 'kunci_refund']) {
            assert.equal(fixture('cancellation', [failure], JSON.stringify({ key: refundA, payload: refundInput })), true);
            assert.deepEqual(await detail(rollbackId), afterCancel);
        }
        const refundB = await issue('refund');
        const parallelRefund = await Promise.all([a('/refund', refundInput, refundA), b('/refund', refundInput, refundB)]);
        assert.deepEqual(parallelRefund.map((response) => response.status).sort(), [201, 422]);
        assert.equal((await detail(rollbackId)).ringkasan_refund.sisa_refund, '20000.00');

        for (const op of ['cancel', 'payment', 'complete', 'usage']) {
            const id = await create({ part: data.oil, qty: 1 });
            const record = await detail(id);
            const request = { cancel: cancelInput(record), payment: { id_transaksi: id, jumlah: 1, metode: 'transfer' },
                complete: snapshot(record), usage: { ...snapshot(record), pemakaian: [{ id_detail: record.items[0].id_detail, jumlah: 1 }] } }[op];
            const keyA = await issue('batal');
            const keyB = await issue(operations[op], b);
            const [first, second] = await Promise.all([a('/batal', cancelInput(record), keyA), b('/' + routes[op], request, keyB)]);
            assert.deepEqual([first.status, second.status].sort(), [first.status === 409 && op === 'payment' ? 201 : 200, 409]);
            const saved = await detail(id);
            assert.equal(saved.transaksi.status_transaksi, first.status === 200 || op === 'cancel' ? 'batal' : op === 'complete' ? 'selesai' : 'proses');
            if (saved.transaksi.status_transaksi === 'batal') assert.equal(saved.alokasi.length + saved.pembayaran.length, 0);
        }
        assert.deepEqual(audit(), beforeAudit);
        console.log('[PASS] Konkurensi lintas proses PHP, pengembalian kedua/header/ledger/tanda terima gagal secara atomik, audit ledger tanpa selisih');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}
