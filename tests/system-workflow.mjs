import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { financialTestContext } from './financial-integration.mjs';
import { confirmLifecycleReminder } from './reminder-browser.mjs';
import { scanFreeRetail, systemNavigationTests } from './system-workflow-browser.mjs';

const january = ['2024-01-01', '2024-01-31'];
const day = (number) => '2024-01-' + String(number).padStart(2, '0');
const at = (number) => day(number) + ' 10:00:00';

// Independent ledger in IDR: service 290k − 10k, two retail 80k each, one free.
// Completed FIFO 160k + 3×60k, cancelled FIFO 60k + 70k after return.
// Purchases 2×50k + 5×60k + 4×70k, manual issue 70k. Final stock 2×70k.
// Cash receipts 280k + 2×80k + 150k. Cash out purchases + 100k refund + 20k expense.
const expected = {
    service: '280000.00', retail: '160000.00', discount: '90000.00', labor: '50000.00', parts: '480000.00',
    hpp: '340000.00', cancellation_hpp: '130000.00', retained: '50000.00', expenses: '20000.00',
    received: '590000.00', refunded: '100000.00', purchases: '680000.00', manual_loss: '70000.00',
    receivables: '0.00', refund_due: '0.00', stock_units: '2', stock_value: '140000.00',
    revenue: '440000.00', gross: '100000.00', profit: '-70000.00', cash_out: '800000.00', cash_net: '-210000.00',
};

export async function systemWorkflowTests(options) {
    const { base, tag } = options;
    const { admin, request, fixture, report, compareDashboard, stockReceipt, transaction, record, confirmed,
        complete, pay, refund, expenseForm } = await financialTestContext(options);
    const browser = { base, cookie: admin.agent.cookie() };
    const baseline = fixture('checksum');
    const clock = (transactions = [], payments = [], movements = []) => fixture('clock', {
        transactions: transactions.map(([id, created, done, cancelled]) => [id, at(created), done ? at(done) : null, cancelled ? at(cancelled) : null]),
        payments: payments.map(([id, when]) => [id, at(when)]),
        movements: movements.flatMap(([ids, when]) => ids.map((id) => [id, at(when)])),
    });
    const createMaster = async (route, fields) => (await request(route, 201, {
        ...fields, request_key: randomBytes(16).toString('hex'),
    })).id;
    const change = async (operation, id, fields = {}, status = 200) =>
        transaction(operation, { ...confirmed(await record(id)), ...fields }, status);
    const html = async (route, status = 200) => {
        const response = await admin.agent.request(route);
        assert.equal(response.status, status, route);
        return response.body;
    };
    const position = async (cutoff) => (await report([day(1), day(cutoff)])).ringkasan.piutang;
    const noPartialWrite = async (operation) => {
        const businessChecksum = () => Object.entries(fixture('checksum')).filter(([table]) => !table.endsWith('.idempotency_keys'));
        const before = businessChecksum();
        await operation();
        // The server may issue an unused idempotency key before a rejected mutation.
        assert.deepEqual(businessChecksum(), before);
    };

    try {
        const prefix = 'TRX-' + tag + '-';
        const name = prefix + 'Pelanggan Dummy';
        const plate = 'BM ' + ((parseInt(tag.slice(0, 8), 16) % 9000) + 1000) + ' QA';
        const customer = await createMaster('/pelanggan', { nama_pelanggan: name, no_whatsapp: '081234567840' });
        const vehicle = await createMaster('/kendaraan', { id_pelanggan: customer, no_polisi: plate, merek: 'Merek Dummy', model: 'Model Dummy', tahun: 2020 });
        const labor = await createMaster('/jasa-servis', { nama_jasa: prefix + 'Jasa', harga: 50000 });
        const sku = prefix + 'PART';
        const part = await createMaster('/suku-cadang', { kode_sparepart: sku, nama_sparepart: 'Suku Cadang Dummy', satuan: 'pcs', harga_jual: 80000 });
        const item = (qty = 1) => ({ tipe: 'sparepart', id_sparepart: part, qty, harga_dilihat: '80000.00' });
        const laborItem = { tipe: 'jasa', id_jasa: labor, qty: 1, harga_dilihat: '50000.00' };
        const create = async (header, items, discount = {}) => {
            const { id_transaksi, hasil } = await transaction('buat', { ...header, items, ...discount }, 201);
            return { id_transaksi, no_nota: hasil.no_nota };
        };
        const service = { jenis: 'servis', id_pelanggan: customer, id_kendaraan: vehicle };
        const receipt = ({ id_transaksi, no_nota }) => html('/transaksi/nota?id_transaksi=' + id_transaksi).then((body) => {
            const paper = body.match(/<article class="thermal-receipt"[\s\S]*?<\/article>/)?.[0];
            assert.ok(paper?.includes(no_nota), 'Nomor nota tampil pada preview thermal');
            return paper;
        });

        await stockReceipt(part, 'pembelian', 2, 50000, day(1));
        await stockReceipt(part, 'pembelian', 5, 60000, day(2));
        const first = await create(service, [item(3), laborItem], { tipe_diskon: 'nominal', nilai_diskon: 10000 });
        const id = first.id_transaksi;
        const dp = await pay(id, 80000);
        const draft = await record(id);
        const { id_detail } = draft.items.find(({ tipe }) => tipe === 'sparepart');
        const used = (await change('pemakaian', id, { pemakaian: [{ id_detail, jumlah: 1 }] })).hasil.id_mutasi;
        const finished = (await change('selesai', id, { interval_bulan: 1, pemakaian_akhir: [{ id_detail, jumlah: 2 }] })).hasil.id_mutasi;
        clock([[id, 3, 5]], [[dp, 3]], [[used, 4], [finished, 5]]);
        const partial = await record(id);
        assert.deepEqual([partial.transaksi.total, partial.transaksi.status_transaksi, partial.transaksi.status_pembayaran,
            partial.informasi_pembayaran.ringkasan.sisa_tagihan, partial.items.find(({ tipe }) => tipe === 'sparepart').total_hpp],
        ['280000.00', 'selesai', 'sebagian', '200000.00', '160000.00']);
        assert.deepEqual(partial.alokasi.map(({ jumlah, harga_modal }) => [jumlah, harga_modal]),
            [[1, '50000.00'], [1, '50000.00'], [1, '60000.00']]);
        assert.deepEqual(fixture('batches', [part]), [[2, 0, '50000.00'], [5, 4, '60000.00']]);
        assert.equal((await position(5)).piutang.saldo, '200000.00');

        await noPartialWrite(async () => {
            await transaction('pembayaran', { id_transaksi: id, jumlah: 200001, metode: 'transfer' }, 422);
            await change('batal', id, { alasan: 'Servis selesai', refund_disepakati: 0 }, 409);
        });
        const paid = await pay(id, 200000);
        clock([], [[paid, 6]]);
        assert.equal((await record(id)).transaksi.status_pembayaran, 'lunas');
        assert.equal((await position(6)).piutang.saldo, '0.00');
        assert.match(await receipt(first), /Sisa tagihan<\/dt><dd>Rp0/);
        const historyUrl = '/riwayat-servis/detail?id_transaksi=';
        const history = await html(historyUrl + id);
        assert.ok(history.includes(first.no_nota) && history.includes('service-schedule-title'));

        const { id_jadwal: schedule, tanggal_servis_berikutnya: target } = (await record(id)).jadwal;
        assert.equal(target, '2024-02-05');
        assert.equal(fixture('eligible', [schedule, '2024-01-28 23:59:59']), null);
        assert.equal(fixture('eligible', [schedule, '2024-01-29 00:00:00']).klasifikasi, 'akan_jatuh_tempo');
        const reminderHistory = '/api/pengingat-servis/riwayat?id_jadwal=' + schedule;
        assert.deepEqual((await request(reminderHistory, 200)).rows, []);
        const recipient = '6281234567840';
        const message = 'Halo ' + name + ', kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan Merek Dummy Model Dummy dengan nomor polisi ' + plate + ' pada 05/02/2024. Terima kasih.';
        const note = '🚗'.repeat(500);
        await confirmLifecycleReminder({ ...browser, id: schedule, recipient, message, note, evidence: 'phase13-1' });
        assert.deepEqual((await request(reminderHistory, 200)).rows.map(({ no_whatsapp, pesan, keterangan }) =>
            [no_whatsapp, pesan, keterangan]), [[recipient, message, note]]);
        console.log('[PASS] SYS-A: servis Rp280.000, HPP Rp160.000, stok 4 × Rp60.000, piutang Rp200.000 → Rp0, nota, jadwal 05/02/2024, H-8/H-7, satu riwayat simulasi wa.me');

        const anonymous = await create({ jenis: 'retail' }, [item()]);
        await noPartialWrite(() => change('selesai', anonymous.id_transaksi, {}, 409));
        const anonymousPaid = await pay(anonymous.id_transaksi, 80000);
        const anonymousMovement = await complete(anonymous.id_transaksi);
        const named = await create({ jenis: 'retail', id_pelanggan: customer }, [item()]);
        const namedDp = await pay(named.id_transaksi, 30000);
        const namedMovement = await complete(named.id_transaksi);
        assert.equal((await record(named.id_transaksi)).transaksi.status_pembayaran, 'sebagian');
        const namedPaid = await pay(named.id_transaksi, 50000);
        const freeId = await scanFreeRetail({ ...browser, sku });
        const free = await record(freeId);
        assert.deepEqual([free.transaksi.id_pelanggan, free.transaksi.total, free.transaksi.status_pembayaran, free.pembayaran],
            [null, '0.00', 'lunas', []]);
        const freeMovement = await complete(freeId);
        clock([[anonymous.id_transaksi, 7, 7], [named.id_transaksi, 8, 8], [freeId, 9, 9]],
            [[anonymousPaid, 7], [namedDp, 8], [namedPaid, 9]], [[anonymousMovement, 7], [namedMovement, 8], [freeMovement, 9]]);
        assert.equal((await position(8)).piutang.saldo, '50000.00');
        for (const retailId of [anonymous.id_transaksi, named.id_transaksi, freeId]) {
            const saved = await record(retailId);
            assert.deepEqual([saved.transaksi.jenis, saved.transaksi.id_kendaraan, saved.transaksi.status_transaksi,
                saved.transaksi.status_pembayaran, saved.items[0].total_hpp, saved.jadwal], ['retail', null, 'selesai', 'lunas', '60000.00', undefined]);
            assert.match(await receipt(saved.transaksi), /Retail/);
            await html(historyUrl + retailId, 404);
        }
        assert.deepEqual(fixture('batches', [part]), [[2, 0, '50000.00'], [5, 1, '60000.00']]);
        console.log('[PASS] SYS-B: retail anonim lunas, retail teridentifikasi diserahkan dengan sisa Rp50.000 lalu lunas, retail Rp0 dari barcode tanpa ledger; HPP Rp60.000 per nota, riwayat servis 404');

        await stockReceipt(part, 'pembelian', 4, 70000, day(10));
        const cancelled = (await create(service, [item(3)])).id_transaksi;
        const cancellationDown = await pay(cancelled, 150000);
        const cancellationDraft = await record(cancelled);
        const consumed = (await change('pemakaian', cancelled, { pemakaian: [{ id_detail: cancellationDraft.items[0].id_detail, jumlah: 3 }] })).hasil.id_mutasi;
        const usedRecord = await record(cancelled);
        assert.deepEqual(usedRecord.asal_retur.map(({ jumlah, harga_modal }) => [jumlah, harga_modal]), [[1, '60000.00'], [2, '70000.00']]);
        const origin = usedRecord.asal_retur[1];
        const returned = (await change('batal', cancelled, { alasan: 'Retur satu unit dummy', refund_disepakati: 100000,
            alokasi_asal: [{ id_alokasi_asal: origin.id_alokasi, jumlah: 1 }] })).hasil.id_mutasi;
        const cancelledRecord = await record(cancelled);
        assert.equal(cancelledRecord.transaksi.status_transaksi, 'batal');
        assert.equal(cancelledRecord.items[0].total_hpp, '130000.00');
        assert.deepEqual(cancelledRecord.alokasi.filter(({ jenis }) => jenis === 'pengembalian')
            .map(({ id_batch, id_alokasi_asal, jumlah }) => [id_batch, id_alokasi_asal, jumlah]), [[origin.id_batch, origin.id_alokasi, 1]]);
        await noPartialWrite(() => transaction('refund', { id_transaksi: cancelled, jumlah: 100001, metode: 'tunai', konfirmasi: true }, 422));
        const partialRefund = await refund(cancelled, 40000);
        clock([[cancelled, 11, null, 13]], [[cancellationDown, 11], [partialRefund, 14]], [[consumed, 12], [returned, 13]]);
        assert.equal((await position(14)).refund.kewajiban, '60000.00');
        const finalRefund = await refund(cancelled, 60000);
        clock([], [[finalRefund, 15]]);
        assert.equal((await position(15)).refund.kewajiban, '0.00');
        console.log('[PASS] SYS-C: satu unit kembali ke batch asal, HPP batal Rp130.000, refund Rp100.000 melalui Rp40.000 + Rp60.000, kewajiban Rp60.000 → Rp0');

        const expenseFields = { tanggal: day(16), kategori: 'Utilitas', nama_pengeluaran: 'Listrik Dummy', metode: 'tunai', jumlah: 15000 };
        const { request_key } = await expenseForm(admin);
        const { id: expenseId } = await request('/pengeluaran', 201, { ...expenseFields, request_key });
        assert.equal((await request('/pengeluaran', 200, { ...expenseFields, request_key })).id, expenseId);
        const editForm = await expenseForm(admin, expenseId);
        const staleForm = await expenseForm(admin, expenseId);
        const expenseEdit = { ...expenseFields, tanggal: day(17), metode: 'transfer', jumlah: 20000,
            request_key: editForm.request_key, version: editForm.record.version };
        const expenseUrl = '/pengeluaran/rekaman?id=' + expenseId;
        await request(expenseUrl, 200, expenseEdit, 'PATCH');
        await noPartialWrite(() => request(expenseUrl, 409, { ...expenseEdit, jumlah: 21000,
            request_key: staleForm.request_key, version: staleForm.record.version }, 'PATCH'));
        const edited = (await expenseForm(admin, expenseId)).record;
        assert.deepEqual([edited.tanggal, edited.metode, edited.jumlah], [day(17) + ' 00:00:00', 'transfer', '20000.00']);
        const manual = { id_sparepart: part, jumlah: 1 };
        const estimate = await request('/persediaan/keluar/estimasi', 200, manual);
        const issueForm = await request('/persediaan/keluar/formulir', 200, {});
        const issued = await request('/persediaan/keluar', 201, { ...manual, ...issueForm, estimasi: estimate.fingerprint, keterangan: 'Kerugian dummy' });
        clock([], [], [[[issued.id], 18]]);
        const price = await request('/pengelolaan-harga/formulir?id=' + part, 200, {});
        await request('/pengelolaan-harga/rekaman?id=' + part, 200, { version: price.version, request_key: price.request_key, harga_jual: 90000 }, 'PATCH');
        assert.match((await request('/pengelolaan-harga/riwayat/cari', 200, { q: sku })).html, /90\.000/);
        assert.equal((await record(id)).items.find(({ tipe }) => tipe === 'sparepart').harga, '80000.00');
        assert.deepEqual(fixture('batches', [part]), [[2, 0, '50000.00'], [5, 0, '60000.00'], [4, 2, '70000.00']]);
        assert.equal((await report([day(16), day(16)])).ringkasan.pengeluaran.nominal, '0.00');
        console.log('[PASS] SYS-D: biaya Rp15.000 tunai → Rp20.000 transfer tanggal 17, stok manual Rp70.000, harga jual Rp90.000, snapshot lama Rp80.000, saldo 2 unit Rp140.000');

        const inProcess = (await create(service, [laborItem])).id_transaksi;
        clock([[inProcess, 19]]);
        const beforeReads = fixture('checksum');
        const reconciliation = fixture('reconcile', january);
        assert.deepEqual(reconciliation.actual, expected);
        assert.deepEqual(reconciliation.differences, []);
        assert.ok(reconciliation.checksum_identical);
        assert.ok(Object.values(reconciliation.checks).every((count) => count === 0), JSON.stringify(reconciliation.checks));

        const { ringkasan } = await report(january);
        await compareDashboard(january, ringkasan);
        const dashboard = await request('/api/dashboard?periode=kustom&awal=' + day(1) + '&akhir=' + day(31), 200);
        assert.deepEqual(dashboard.grafik.komposisi_selesai, { servis: 1, retail: 3 });
        assert.deepEqual([dashboard.kpi.servis_proses, dashboard.kpi.transaksi_selesai], [1, 4]);
        assert.deepEqual(dashboard.transaksi_terbaru.map(({ id_transaksi }) => id_transaksi), [inProcess, cancelled, freeId, named.id_transaksi, anonymous.id_transaksi]);
        const operations = dashboard.rincian_operasional;
        for (const [group, key, value] of [['servis_proses', 'id_transaksi', inProcess], ['stok_perlu_restok', 'id_sparepart', part],
            ['pengingat_servis', 'id_jadwal', schedule]]) {
            assert.equal(operations[group].jumlah, 1);
            assert.deepEqual(operations[group].baris.map((row) => row[key]), [value]);
        }
        assert.deepEqual([dashboard.perhatian.stok_habis.jumlah_sku, dashboard.perhatian.stok_menipis.jumlah_sku,
            dashboard.perhatian.pengingat_servis.per_klasifikasi.lewat_jatuh_tempo], [0, 1, 1]);
        for (const metric of dashboard.grafik.keuangan.seri) {
            const cents = (value) => BigInt(value.replace('.', ''));
            assert.equal(dashboard.grafik.keuangan.bucket.reduce((sum, row) => sum + cents(row.nilai[metric]), 0n),
                cents(dashboard.ringkasan_keuangan[metric]), metric);
        }
        await request('/api/laporan?awal=2024-01-31&akhir=2024-01-01', 422);
        await systemNavigationTests({ ...browser, receiptId: id });
        assert.deepEqual(fixture('checksum'), beforeReads, 'Audit, Dashboard, Laporan, dan navigasi tidak mengubah data');
        console.log('[PASS] SYS-E: ' + JSON.stringify(reconciliation.actual));
        console.log('[PASS] SYS-E: ' + Object.keys(reconciliation.checks).length + ' pemeriksaan sumber, Dashboard dan Laporan sepadan, checksum 16/16');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('checksum'), baseline, 'Cleanup mengembalikan 16 checksum fixture');
        console.log('[PASS] SYS-CLEAN: checksum 16/16 tabel kembali ke baseline sebelum skenario');
    }
}
