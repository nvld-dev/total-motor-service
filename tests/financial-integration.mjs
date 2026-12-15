import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';

const routes = { sale: '/api/transaksi', inventory: '/persediaan', expense: '/pengeluaran', report: '/api/laporan', dashboard: '/api/dashboard' };
const primaryPeriod = ['2022-01-01', '2022-01-31'];
const date = (day, hour = '10:00:00') => `${day} ${hour}`;

// Independent expectations, all in IDR. Purchasing 10 × 50,000 yields costs of 4 × 50,000 for service
// and 2 × 50,000 for retail, with four units remaining. The cash receipts are 250,000 + 500,000 + 300,000.
const primary = ['750000.00', '300000.00', '1050000.00', '300000.00', '750000.00', '150000.00', '600000.00',
    '1050000.00', '650000.00', '400000.00', '0.00', '0.00', '4', '200000.00'];
const crosses = [
    // Opening 2 × 50,000. January adds 5 × 60,000, receives two DPs and recognizes neither sale.
    [['2020-12-01', '2020-12-31'], ['0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '2', '100000.00']],
    [['2021-01-01', '2021-01-31'], ['0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '280000.00', '300000.00', '0.00', '0.00', '7', '400000.00']],
    // February: 255,000 − 50,000 HPP − 60,000 manual + (180,000 − 120,000) retained − 110,000 HPP cancelled.
    [['2021-02-01', '2021-02-28'], ['255000.00', '50000.00', '60000.00', '110000.00', '60000.00', '95000.00',
        '0.00', '50000.00', '155000.00', '70000.00', '3', '180000.00']],
    // March settles the outstanding 155,000 and 70,000, with an additional 20,000 operating expense.
    [['2021-03-01', '2021-03-31'], ['0.00', '0.00', '0.00', '0.00', '0.00', '-20000.00', '155000.00', '90000.00', '0.00', '0.00', '3', '180000.00']],
    // April buys 2 × 90,000. It increases stock value and does not revalue the earlier sale or cancellation.
    [['2021-04-01', '2021-04-30'], ['0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '180000.00', '0.00', '0.00', '5', '360000.00']],
];

const metrics = ({ pendapatan, laba_rugi, pengeluaran, arus_kas, piutang, persediaan }) => [
    pendapatan.per_jenis.servis.total, pendapatan.per_jenis.retail.total, pendapatan.total, laba_rugi.hpp_selesai,
    laba_rugi.laba_kotor, pengeluaran.nominal, laba_rugi.laba_bersih, arus_kas.kas_masuk, arus_kas.kas_keluar,
    arus_kas.arus_kas_bersih, piutang.piutang.saldo, piutang.refund.kewajiban, persediaan.stok.jumlah_unit, persediaan.stok.nilai,
];

export async function financialTestContext({ base, client, login, php, root, tag, password }) {
    function fixture(operation, input = null) {
        const result = spawnSync(php, ['tests/financial-integration-fixture.php', operation, tag], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true, input: JSON.stringify(input) + '\n',
        });
        assert.equal(result.status, 0, [result.error, result.stderr, result.stdout].filter(Boolean).join('\n'));
        return JSON.parse(result.stdout);
    }

    async function open(credentials) {
        const agent = client(base);
        assert.equal((await login(agent, credentials)).status, 303);
        const csrf = (await agent.request('/dashboard')).body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return { agent, async request(route, status, body, method = body === undefined ? 'GET' : 'POST', key) {
            const response = await agent.request(route, { method, body: JSON.stringify(body), headers: {
                Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf,
                ...(key ? { 'Idempotency-Key': key } : {}),
            } });
            assert.equal(response.status, status, `${method} ${route} ${response.body.slice(0, 400)}`);
            return JSON.parse(response.body);
        } };
    }

    const admin = await open();
    const editor = await open({ username: `auth-${tag}-revoke`, password });
    const request = admin.request;
    const report = ([awal, akhir], options = {}) => request(routes.report + '?' + new URLSearchParams({ awal, akhir, ...options }), 200);
    async function compareDashboard([awal, akhir], { pendapatan, laba_rugi, arus_kas, pengeluaran, piutang, persediaan }) {
        const { periode, ringkasan_keuangan: finance, kpi, grafik } = await request(
            routes.dashboard + '?' + new URLSearchParams({ periode: 'kustom', awal, akhir }), 200);
        assert.deepEqual([periode.awal, periode.akhir, periode.cutoff], [awal, akhir, akhir]);
        assert.deepEqual({ ...finance, kewajiban_refund: finance.kewajiban_refund.saldo }, {
            pendapatan: pendapatan.total, hpp_selesai: laba_rugi.hpp_selesai,
            laba_kotor: laba_rugi.laba_kotor, laba_bersih: laba_rugi.laba_bersih,
            kas_masuk: arus_kas.kas_masuk, pengeluaran_operasional: pengeluaran.nominal,
            kas_keluar: arus_kas.kas_keluar, arus_kas_bersih: arus_kas.arus_kas_bersih,
            piutang: piutang.piutang, kewajiban_refund: piutang.refund.kewajiban,
            persediaan: persediaan.stok,
        }, `${awal}–${akhir}`);
        assert.deepEqual([kpi.pendapatan, kpi.laba_bersih, kpi.kas_masuk, kpi.piutang, kpi.transaksi_selesai],
            [pendapatan.total, laba_rugi.laba_bersih, arus_kas.kas_masuk, piutang.piutang.saldo, pendapatan.jumlah_transaksi]);
        assert.deepEqual(grafik.komposisi_selesai, {
            servis: pendapatan.per_jenis.servis.jumlah_transaksi, retail: pendapatan.per_jenis.retail.jumlah_transaksi,
        });
    }
    const stockReceipt = async (part, source, quantity, cost, day) => {
        const keys = await request(routes.inventory + '/formulir', 200, {});
        return request(routes.inventory, 201, { ...keys, id_sparepart: part, sumber_mutasi: source, jumlah: quantity,
            harga_beli: cost, tanggal: day + 'T08:00', metode_pembayaran: source === 'pembelian' ? 'transfer' : '' });
    };
    async function transaction(operation, input, status = 200) {
        const { kunci } = await request(routes.sale + '/kunci', 201, { operasi: 'transaksi.' + operation });
        const route = operation === 'buat' ? routes.sale : routes.sale + '/' + operation;
        return request(route, status, input, 'POST', kunci);
    }

    const record = (id) => request(routes.sale + '/rekaman?id_transaksi=' + id + '&tampilan=1', 200);
    const confirmed = (row) => ({ id_transaksi: row.transaksi.id_transaksi, versi: row.versi, konfirmasi: true });
    const complete = async (id) => (await transaction('selesai', confirmed(await record(id)))).hasil.id_mutasi;
    const pay = async (id, amount) => (await transaction('pembayaran', { id_transaksi: id, jumlah: amount, metode: 'transfer' }, 201)).hasil.id_pembayaran;
    const refund = async (id, amount) => (await transaction('refund', { id_transaksi: id, jumlah: amount, metode: 'tunai', konfirmasi: true }, 201)).hasil.id_pembayaran;
    const expenseForm = (user, id) => user.request(routes.expense + '/formulir' + (id ? '?id=' + id : ''), 200, {});
    return { admin, editor, request, fixture, report, compareDashboard, stockReceipt, transaction, record,
        confirmed, complete, pay, refund, expenseForm };
}

export async function financialIntegrationTests(options) {
    const { base } = options;
    const { admin, editor, request, fixture, report, compareDashboard, stockReceipt, transaction, record,
        confirmed, complete, pay, refund, expenseForm } = await financialTestContext(options);
    const expense = (day, amount) => ({ tanggal: day, kategori: 'Utilitas', nama_pengeluaran: 'Listrik <b>Dummy</b>', metode: 'tunai', jumlah: amount });
    const fixtureBaseline = fixture('checksum');

    try {
        const { customer, vehicle, labor, main, cross, user } = fixture('setup');
        const part = (id, qty, price) => ({ tipe: 'sparepart', id_sparepart: id, qty, harga_dilihat: price });
        const laborLine = { tipe: 'jasa', id_jasa: labor, qty: 1, harga_dilihat: '175000.00' };
        const service = { jenis: 'servis', id_pelanggan: customer, id_kendaraan: vehicle };
        const create = async (header, items, discount = {}) => (await transaction('buat', { ...header, items, ...discount }, 201)).id_transaksi;
        const movementsAt = (ids, day) => ids.map((id) => [id, date(day)]);

        await stockReceipt(main, 'pembelian', 10, 50000, '2022-01-01');
        const serviceId = await create(service, [part(main, 4, '150000.00'), laborLine], { tipe_diskon: 'nominal', nilai_diskon: '25000' });
        const downPayment = await pay(serviceId, 250000);
        const serviceMovements = await complete(serviceId);
        const settlement = await pay(serviceId, 500000);
        const retailId = await create({ jenis: 'retail' }, [part(main, 2, '150000.00')]);
        const retailPayment = await pay(retailId, 300000);
        const retailMovements = await complete(retailId);
        fixture('clock', {
            transactions: [[serviceId, date('2022-01-02'), date('2022-01-05'), null], [retailId, date('2022-01-07'), date('2022-01-07'), null]],
            payments: [[downPayment, date('2022-01-02')], [settlement, date('2022-01-06')], [retailPayment, date('2022-01-07')]],
            movements: [...movementsAt(serviceMovements, '2022-01-05'), ...movementsAt(retailMovements, '2022-01-07')],
        });
        const form = await expenseForm(admin);
        const expenseInput = { ...expense('2022-01-08', '149999.50'), request_key: form.request_key };
        const { id: expenseId } = await request(routes.expense, 201, expenseInput);
        assert.equal((await request(routes.expense, 200, expenseInput)).id, expenseId);
        await editor.request(routes.expense, 409, expenseInput);

        const before = fixture('checksum');
        const { ringkasan: summary } = await report(primaryPeriod);
        assert.deepEqual(metrics(summary), primary);
        await compareDashboard(primaryPeriod, summary);
        assert.deepEqual([summary.pendapatan.subtotal_jasa, summary.pendapatan.subtotal_sparepart, summary.pendapatan.diskon],
            ['175000.00', '900000.00', '25000.00']);
        assert.deepEqual([summary.arus_kas.pembelian, summary.arus_kas.refund, summary.arus_kas.per_metode.tunai.pengeluaran],
            ['500000.00', '0.00', '150000.00']);
        for (const type of ['persediaan', 'pendapatan', 'pengeluaran', 'arus_kas', 'piutang', 'laba_rugi']) {
            assert.deepEqual((await report(primaryPeriod, { jenis: type })).ringkasan[type], summary[type], type);
        }
        const { detail } = await report(primaryPeriod, { jenis: 'transaksi' });
        assert.equal(detail.per_page, 20);
        assert.deepEqual(detail.rekaman.map((row) => [row.id_transaksi, row.total, row.pembayaran, row.status_transaksi]),
            [[retailId, '300000.00', '300000.00', 'selesai'], [serviceId, '750000.00', '750000.00', 'selesai']]);
        const recognized = await report(primaryPeriod, { detail: 'pendapatan' });
        assert.deepEqual(recognized.detail.rekaman.map((row) => row.hpp), ['100000.00', '200000.00']);
        assert.deepEqual(fixture('batches', [main]), [[10, 4, '50000.00']]);
        const primaryAudit = fixture('reconcile', primaryPeriod);
        assert.deepEqual(primaryAudit.differences, []);
        assert.ok(Object.values(primaryAudit.checks).every((count) => count === 0), JSON.stringify(primaryAudit.checks));
        if (process.argv.includes('--browser')) {
            const { financialIntegrationBrowserTest } = await import('./financial-reports-browser.mjs');
            await financialIntegrationBrowserTest({ base, cookie: admin.agent.cookie(), period: primaryPeriod });
        }
        assert.deepEqual(fixture('checksum'), before, 'API, audit, dan browser bersifat baca-saja');
        console.log('[PASS] Skenario Rp1.050.000 via endpoint, nol selisih API/sumber, FIFO 4 unit Rp200.000');

        const firstEdit = await expenseForm(editor, expenseId);
        const stale = await expenseForm(admin, expenseId);
        const editRoute = `${routes.expense}/rekaman?id=${expenseId}`;
        await editor.request(editRoute, 200, { ...expense('2022-02-01', '160000'), metode: 'transfer',
            request_key: firstEdit.request_key, version: firstEdit.record.version }, 'PATCH');
        await admin.request(editRoute, 409, { ...expense('2022-01-08', '170000'), request_key: stale.request_key,
            version: stale.record.version }, 'PATCH');
        const edited = (await expenseForm(admin, expenseId)).record;
        assert.deepEqual([edited.id_user, edited.tanggal, edited.jumlah, edited.metode], [user, date('2022-02-01', '00:00:00'), '160000.00', 'transfer']);
        const januaryEdited = (await report(primaryPeriod)).ringkasan;
        assert.deepEqual([januaryEdited.pendapatan.total, januaryEdited.pengeluaran.nominal, januaryEdited.laba_rugi.laba_bersih,
            januaryEdited.arus_kas.arus_kas_bersih], ['1050000.00', '0.00', '750000.00', '550000.00']);
        const moved = (await report(['2022-02-01', '2022-02-01'])).ringkasan;
        assert.deepEqual([moved.pengeluaran.nominal, moved.arus_kas.per_metode.transfer.pengeluaran, moved.arus_kas.per_metode.tunai.pengeluaran,
            moved.laba_rugi.laba_bersih, moved.arus_kas.arus_kas_bersih], ['160000.00', '160000.00', '0.00', '-160000.00', '-160000.00']);
        console.log('[PASS] Edit pengeluaran memindahkan periode/metode, menjaga pencatat dan omzet, serta menolak replay lintas sesi dan versi usang');

        await stockReceipt(cross, 'stok_awal', 2, 50000, '2020-12-05');
        await stockReceipt(cross, 'pembelian', 5, 60000, '2021-01-05');
        const crossService = await create(service, [part(cross, 1, '80000.00'), laborLine]);
        const crossDown = await pay(crossService, 100000);
        const crossCompleted = await complete(crossService);
        const crossPaid = await pay(crossService, 155000);
        const cancelled = await create(service, [part(cross, 3, '80000.00')]);
        const cancellationDown = await pay(cancelled, 180000);
        const draft = await record(cancelled);
        const used = (await transaction('pemakaian', { ...confirmed(draft), pemakaian: [{ id_detail: draft.items[0].id_detail, jumlah: 3 }] })).hasil.id_mutasi;
        const inProgress = await record(cancelled);
        assert.deepEqual(inProgress.asal_retur.map((row) => [row.jumlah, row.harga_modal]), [[1, '50000.00'], [2, '60000.00']]);
        const origin = inProgress.asal_retur[1];
        const returned = (await transaction('batal', { ...confirmed(inProgress), alasan: 'Retur satu unit dummy', refund_disepakati: 120000,
            alokasi_asal: [{ id_alokasi_asal: origin.id_alokasi, jumlah: 1 }] })).hasil.id_mutasi;
        const cancelledRecord = await record(cancelled);
        assert.deepEqual(cancelledRecord.alokasi.filter((row) => row.jenis === 'pengembalian').map((row) => [row.id_batch, row.id_alokasi_asal, row.jumlah]),
            [[origin.id_batch, origin.id_alokasi, 1]]);
        const firstRefund = await refund(cancelled, 50000);
        const lastRefund = await refund(cancelled, 70000);
        const free = await create({ jenis: 'retail' }, [part(cross, 1, '80000.00')], { tipe_diskon: 'persen', nilai_diskon: 100 });
        await transaction('batal', { ...confirmed(await record(free)), alasan: 'Batal anonim Rp0', refund_disepakati: 0 });
        const zero = await record(free);
        assert.deepEqual([zero.transaksi.id_pelanggan, zero.transaksi.total, zero.transaksi.status_pembayaran, zero.ringkasan_refund.total_pembayaran],
            [null, '0.00', 'lunas', '0.00']);
        const manual = { id_sparepart: cross, jumlah: 1 };
        const estimate = await request(routes.inventory + '/keluar/estimasi', 200, manual);
        const issueForm = await request(routes.inventory + '/keluar/formulir', 200, {});
        const issued = await request(routes.inventory + '/keluar', 201, { ...manual, ...issueForm, estimasi: estimate.fingerprint, keterangan: 'Kerugian dummy' });
        fixture('clock', {
            transactions: [[crossService, date('2021-01-10'), date('2021-02-03'), null],
                [cancelled, date('2021-01-20'), null, date('2021-02-07')], [free, date('2021-02-15'), null, date('2021-02-15')]],
            payments: [[crossDown, date('2021-01-10')], [crossPaid, date('2021-03-03')], [cancellationDown, date('2021-01-20')],
                [firstRefund, date('2021-02-10')], [lastRefund, date('2021-03-08')]],
            movements: [...movementsAt(crossCompleted, '2021-02-03'), ...movementsAt(used, '2021-02-04'), ...movementsAt(returned, '2021-02-07'),
                [issued.id, date('2021-02-12')]],
        });
        await stockReceipt(cross, 'pembelian', 2, 90000, '2021-04-05');
        const skuEndpoint = `/suku-cadang/rekaman?id=${cross}`;
        const sku = await request(skuEndpoint, 200);
        await request(`/suku-cadang/status?id=${cross}`, 200, { version: sku.version, active: false }, 'PATCH');
        const marchForm = await expenseForm(admin);
        await request(routes.expense, 201, { ...expense('2021-03-15', '20000'), request_key: marchForm.request_key });

        const beforeDashboard = fixture('checksum');
        for (const [period, expected] of crosses) {
            const { ringkasan } = await report(period);
            const { pendapatan, laba_rugi, arus_kas, piutang, persediaan } = ringkasan;
            assert.deepEqual([pendapatan.total, laba_rugi.hpp_selesai, laba_rugi.kerugian_stok_manual, laba_rugi.hpp_pembatalan,
                laba_rugi.dana_pembatalan_ditahan, laba_rugi.laba_bersih, arus_kas.kas_masuk, arus_kas.kas_keluar,
                piutang.piutang.saldo, piutang.refund.kewajiban, persediaan.stok.jumlah_unit, persediaan.stok.nilai], expected, period.join(' '));
            await compareDashboard(period, ringkasan);
        }
        const monthly = ['2020-12-01', '2021-04-30'];
        await compareDashboard(monthly, (await report(monthly)).ringkasan);
        assert.deepEqual(fixture('checksum'), beforeDashboard);
        console.log('[PASS] Integrasi Phase 12: Dashboard dan Laporan identik pada tujuh periode/cutoff fixture Phase 11, checksum tetap');
        const cutoff = (await report(crosses[1][0], { jenis: 'transaksi', status_transaksi: 'proses' })).detail.rekaman;
        assert.deepEqual(cutoff.map((row) => [row.id_transaksi, row.status_transaksi, row.total, row.pembayaran, row.sisa_tagihan]),
            [[cancelled, 'proses', null, '180000.00', null], [crossService, 'proses', null, '100000.00', null]]);
        for (const [cutoffDay, refundPaid, due] of [['2021-02-07', '0.00', '120000.00'], ['2021-02-28', '50000.00', '70000.00'],
            ['2021-03-31', '120000.00', '0.00']]) {
            const refunds = await report(['2021-01-01', cutoffDay], { jenis: 'piutang', detail: 'refund' });
            const row = refunds.detail.rekaman.find((item) => item.id_transaksi === cancelled);
            assert.deepEqual([row.refund_disepakati, row.refund_aktual, row.sisa_refund], ['120000.00', refundPaid, due]);
        }
        for (const [day, expected] of [['2021-02-06', ['3', '180000.00']], ['2021-02-07', ['4', '240000.00']]]) {
            const { stok } = (await report([day, day], { jenis: 'persediaan' })).ringkasan.persediaan;
            assert.deepEqual([stok.jumlah_unit, stok.nilai], expected);
        }
        assert.deepEqual(fixture('batches', [cross]), [[2, 0, '50000.00'], [5, 3, '60000.00'], [2, 2, '90000.00']]);
        const stockDetail = (await report(crosses[4][0], { detail: 'stok' })).detail.rekaman.find((row) => row.id_sparepart === cross);
        assert.deepEqual([stockDetail.status_master_terkini, stockDetail.nilai], [0, '360000.00']);
        const all = fixture('reconcile', ['2020-12-01', '2022-02-28']);
        assert.deepEqual(all.differences, []);
        assert.ok(all.checksum_identical);
        assert.ok(Object.values(all.checks).every((count) => count === 0), JSON.stringify(all.checks));
        console.log('[PASS] DP dan settlement lintas periode, refund, HPP neto, stok historis, kerugian manual, SKU nonaktif dan audit saldo akhir');

        const clean = fixture('checksum');
        const probe = fixture('probe', [serviceId, serviceMovements[0], cancelled, expenseId]);
        for (const name of ['billing_mismatches', 'payment_status_mismatches', 'cancellation_ledger_mismatches',
            'transaction_stock_date_mismatches', 'expense_source_mismatches']) {
            assert.equal(probe.bad[name] - probe.before[name], 1, name);
        }
        assert.deepEqual(probe.after, probe.before);
        assert.deepEqual(fixture('checksum'), clean);
        console.log('[PASS] Audit mendeteksi lima anomali independen dan rollback memulihkan checksum');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('checksum'), fixtureBaseline, 'Cleanup mengembalikan 16 checksum fixture');
    }
}
