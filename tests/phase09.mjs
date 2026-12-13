import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { setTimeout as delay } from 'node:timers/promises';

const api = '/api/transaksi';
const history = '/riwayat-servis';
const historyUrl = (id) => `${history}/detail?id_transaksi=${id}`;
const transactionUrl = (id) => `/transaksi/detail?id_transaksi=${id}`;

export async function phase09Tests({ base, client, login, php, root, tag, reminderLifecycle = false }) {
    function fixture(args, input) {
        const [operation, ...parameters] = args;
        const result = spawnSync(php, ['tests/transaction-fixture.php', operation, tag, ...parameters.map(String)], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
            input: input === undefined ? undefined : JSON.stringify(input) + '\n',
        });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    }

    const probe = (...args) => fixture(['phase09', ...args]);
    const schedules = (...args) => fixture(['schedule', ...args]);
    const checksum = () => fixture(['receipt-checksum']);
    const baseline = checksum();
    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const csrf = (await agent.request('/dashboard')).body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);

    async function request(path, status, payload, { method = payload === undefined ? 'GET' : 'POST', key } = {}) {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf };
        if (key) headers['Idempotency-Key'] = key;
        const response = await agent.request(path, { method, headers, body: JSON.stringify(payload) });
        assert.equal(response.status, status, response.body.slice(0, 500));
        return JSON.parse(response.body);
    }

    async function html(path, status = 200) {
        const response = await agent.request(path);
        assert.equal(response.status, status);
        return response.body;
    }

    const masterUrl = (path, id) => `${path}/rekaman?id=${id}`;
    const master = (path, id) => request(masterUrl(path, id), 200);
    const create = async (path, payload) => (await request(path, 201,
        { ...payload, request_key: randomBytes(16).toString('hex') })).id;
    async function revise(path, id, payload, route = masterUrl(path, id)) {
        const { version } = await master(path, id);
        return request(route, 200, { ...payload, version }, { method: 'PATCH' });
    }

    const status = (path, id, active) => revise(path, id, { active }, `${path}/status?id=${id}`);
    const read = (id) => request(`${api}/rekaman?tampilan=1&id_transaksi=${id}`, 200);
    const issue = async (operation) => (await request(`${api}/kunci`, 201, { operasi: `transaksi.${operation}` })).kunci;
    const stock = (id) => fixture(['stock', id]);
    const search = async (q) => (await request(`${history}/cari`, 200, { q })).html;
    const historyRecord = (id) => probe('history', id);
    function countFromDetails(fragment, label) {
        const count = fragment.match(new RegExp(`<dt>${label}</dt><dd>([0-9]+)</dd>`))?.[1];
        assert.notEqual(count, undefined, label);
        return Number(count);
    }

    async function operation(type, payload, expected = 200) {
        const path = type === 'buat' ? api : `${api}/${type}`;
        return request(path, expected, payload, { key: await issue(type) });
    }

    const payment = (id, amount, method = 'transfer', received) => operation('pembayaran',
        { id_transaksi: id, jumlah: amount, metode: method, uang_diterima: received }, 201);
    const newSale = async (payload) => (await operation('buat', payload, 201)).id_transaksi;
    async function updated(id, fields = {}) {
        return { id_transaksi: id, versi: (await read(id)).versi, konfirmasi: true, ...fields };
    }

    async function schedulePanel(id, expected) {
        for (const path of [historyUrl(id), transactionUrl(id)]) {
            const panel = (await html(path)).match(/<section[^>]+aria-labelledby="service-schedule-title"[\s\S]+?<\/section>/)?.[0];
            assert.ok(panel, path);
            assert.ok(panel.includes(expected), path);
        }
    }

    try {
        const prefix = `TRX-${tag}-`;
        const historicalName = `${prefix}Pemilik Asal`;
        const currentName = `${prefix}Nama Diperbarui`;
        const otherName = `${prefix}Pemilik Baru`;
        const phone = '081234567840';
        const owner = await create('/pelanggan', { nama_pelanggan: historicalName, no_whatsapp: phone });
        const other = await create('/pelanggan', { nama_pelanggan: otherName, no_whatsapp: '081234567841' });
        const digits = (Number.parseInt(tag.slice(0, 8), 16) % 9000) + 1000;
        const legacyPlate = `BM${digits}QA`;
        const formattedPlate = `BM ${digits} QA`;
        const newPlate = `BM ${digits} QB`;
        const vehicleFields = { merek: 'Merek Dummy', model: 'Model Dummy', tahun: 2020 };
        const vehicle = await create('/kendaraan', { ...vehicleFields, id_pelanggan: owner, no_polisi: formattedPlate });
        // Simulate a stored legacy plate, which views must format on read.
        assert.equal(fixture(['pos-plate', vehicle, legacyPlate]), 1);
        const laborId = await create('/jasa-servis', { nama_jasa: `${prefix}Jasa`, harga: '50000' });
        const freeId = await create('/jasa-servis', { nama_jasa: `${prefix}Gratis`, harga: '0' });
        const partId = await create('/suku-cadang', { kode_sparepart: `${prefix}PART`, nama_sparepart: 'Suku Cadang Dummy',
            satuan: 'pcs', harga_jual: '80000' });
        const labor = { tipe: 'jasa', id_jasa: laborId, qty: 1, harga_dilihat: '50000' };
        const part = { tipe: 'sparepart', id_sparepart: partId, qty: 1, harga_dilihat: '80000' };
        const service = (items = [labor]) => newSale({ jenis: 'servis', id_kendaraan: vehicle, id_pelanggan: owner, items });
        const transferRoute = `/kendaraan/pindah-pemilik?id=${vehicle}`;
        const transfer = (id_pelanggan) => revise('/kendaraan', vehicle, { id_pelanggan }, transferRoute);
        const ownershipHistory = async () => {
            const customerView = (await master('/pelanggan', owner)).html;
            const vehicleView = (await master('/kendaraan', vehicle)).html;
            return [countFromDetails(customerView, 'Transaksi'), countFromDetails(customerView, 'Servis selesai'),
                countFromDetails(vehicleView, 'Jumlah transaksi'), countFromDetails(vehicleView, 'Servis selesai')];
        };

        async function receive(jumlah, harga_beli, tanggal) {
            const key = await request('/persediaan/formulir', 200, {});
            const row = await request('/persediaan', 201, { ...key, id_sparepart: partId, jumlah, harga_beli, tanggal,
                sumber_mutasi: 'pembelian', metode_pembayaran: 'tunai' });
            return probe('batch', row.id);
        }

        const firstBatch = await receive(2, 50000, '2025-04-01T08:00');
        const secondBatch = await receive(5, 60000, '2025-04-02T08:00');
        assert.ok(firstBatch > 0 && secondBatch !== firstBatch);
        assert.deepEqual(stock(partId), { stok: 7, nilai: '400000.00', keluar: 0 });
        const first = await service([labor, { ...part, qty: 3 }]);
        assert.equal((await read(first)).jadwal, undefined);
        await html(historyUrl(first), 404);
        const { id_detail: firstDetail } = (await read(first)).items.find(({ tipe }) => tipe === 'sparepart');
        await payment(first, '80000', 'tunai', '100000');
        await operation('pemakaian', await updated(first, { pemakaian: [{ id_detail: firstDetail, jumlah: 1 }] }));
        assert.deepEqual(stock(partId), { stok: 6, nilai: '350000.00', keluar: 1 });
        await operation('selesai', await updated(first, { interval_bulan: 1, pemakaian_akhir: [{ id_detail: firstDetail, jumlah: 2 }] }));
        const completed = await read(first);
        assert.equal(completed.items.find(({ tipe }) => tipe === 'sparepart').total_hpp, '160000.00');
        assert.deepEqual(completed.alokasi.map((row) => [row.id_batch, row.jumlah, row.harga_modal]), [
            [firstBatch, 1, '50000.00'], [firstBatch, 1, '50000.00'], [secondBatch, 1, '60000.00'],
        ]);
        assert.deepEqual(stock(partId), { stok: 4, nilai: '240000.00', keluar: 2 });
        const partial = historyRecord(first);
        assert.equal(partial.payment.ringkasan.sisa_tagihan, '210000.00');
        assert.equal(partial.payment.ringkasan.status_pembayaran, 'sebagian');
        assert.equal(partial.schedule.status, 'aktif');
        assert.match(await search(partial.header.no_nota), />Sebagian<\/span>/);
        assert.match(await html(historyUrl(first)), /Sisa tagihan<\/dt><dd>Rp210\.000/);
        await payment(first, '210000');
        const paid = historyRecord(first);
        assert.deepEqual([paid.header, paid.items, paid.schedule], [partial.header, partial.items, partial.schedule]);
        assert.deepEqual(paid.payment.riwayat.map(({ jumlah }) => jumlah).sort(), ['210000.00', '80000.00']);
        assert.equal(paid.payment.ringkasan.sisa_tagihan, '0.00');
        assert.equal(paid.payment.ringkasan.status_pembayaran, 'lunas');
        assert.match(await search(paid.header.no_nota), />Lunas<\/span>/);
        assert.match(await html(historyUrl(first)), /Sisa tagihan<\/dt><dd>Rp0<\/dd>/);
        console.log('[PASS] A: DP Rp80.000, tiga unit FIFO/HPP Rp160.000, sisa Rp210.000, jadwal Aktif dan pelunasan tanpa perubahan snapshot.');

        if (reminderLifecycle) {
            const target = probe('reminder-clock', first);
            const schedule = (await read(first)).jadwal;
            const id = schedule.id_jadwal;
            assert.equal(schedule.status, 'aktif');
            assert.equal(schedule.tanggal_servis_berikutnya, target);
            const reminder = '/api/pengingat-servis';
            const reminderHistory = async () => (await request(`${reminder}/riwayat?id_jadwal=${id}`, 200)).rows;
            const start = Date.parse(`${target}T00:00:00+07:00`);
            const day = 86400000;
            const eligibility = (millis) => fixture(['reminder', 'eligible', JSON.stringify({ id, now: new Date(millis).toISOString() })]);
            const beforeReads = checksum();
            assert.equal(eligibility(start - 7 * day - 1), null);
            for (let daysUntilDue = 7; daysUntilDue >= -1; daysUntilDue -= 1) {
                const candidate = eligibility(start - daysUntilDue * day);
                const category = daysUntilDue > 0 ? 'akan_jatuh_tempo' : daysUntilDue === 0 ? 'jatuh_tempo_hari_ini' : 'lewat_jatuh_tempo';
                assert.deepEqual([candidate.id_jadwal, candidate.selisih_hari, candidate.klasifikasi, candidate.status],
                    [id, daysUntilDue, category, 'aktif']);
            }
            assert.deepEqual(checksum(), beforeReads);
            assert.deepEqual(await reminderHistory(), []);
            const recipient = '6281234567840';
            const message = `Halo ${historicalName}, kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan ${vehicleFields.merek} ${vehicleFields.model} dengan nomor polisi ${formattedPlate} pada ${target.split('-').reverse().join('/')}. Terima kasih.`;
            const note = '🚗'.repeat(500);
            const { confirmLifecycleReminder } = await import('./reminder-browser.mjs');
            const time = () => fixture(['reminder', 'wib']);
            const before = time();
            assert.match(await confirmLifecycleReminder({ base, cookie: agent.cookie(), id, recipient, message, note }), /WIB/);
            const after = checksum();
            for (const table of Object.keys(beforeReads).filter((name) => !['riwayat_pengingat', 'idempotency_keys'].includes(name))) {
                assert.equal(after[table], beforeReads[table], table);
            }
            const [saved] = await reminderHistory();
            assert.deepEqual(await reminderHistory(), [saved]);
            assert.deepEqual([saved.no_whatsapp, saved.pesan, saved.keterangan], [recipient, message, note]);
            assert.ok(saved.tanggal_kirim >= before && saved.tanggal_kirim <= time());
            const listed = (await request(reminder, 200)).rows.find((row) => row.id_jadwal === id);
            assert.deepEqual(listed.riwayat.terakhir, { id_pengingat: saved.id_pengingat, tanggal_kirim: saved.tanggal_kirim });
            console.log('[PASS] Phase 10: servis HTTP, FIFO dua batch, pembayaran, H-8 sampai overdue, preview, wa.me terintersep, 500 karakter, satu riwayat dan checksum tabel bisnis identik.');

            await revise('/pelanggan', owner, { nama_pelanggan: currentName, no_whatsapp: '081234567842' });
            await revise('/kendaraan', vehicle, { ...vehicleFields, no_polisi: newPlate });
            const replacement = await service();
            await operation('selesai', await updated(replacement, { interval_bulan: 3 }));
            assert.equal((await read(first)).jadwal.status, 'digantikan');
            await status('/kendaraan', vehicle, false);
            await status('/pelanggan', owner, false);
            await transfer(other);
            assert.equal((await read(replacement)).jadwal.status, 'nonaktif');
            const newAdmin = 'Admin Dummy Diperbarui';
            try {
                assert.equal(probe('rename-reminder-admin', newAdmin), 1);
                assert.deepEqual(await reminderHistory(), [{ ...saved, nama_admin: newAdmin }]);
                const panel = await html(historyUrl(first));
                assert.match(panel, new RegExp(`href="/pengingat-servis\\?riwayat=${id}"`));
                const snapshot = checksum();
                const audit = probe('reminder-audit-probe', first, replacement);
                assert.ok(Object.values(audit.before).every((count) => count === 0), JSON.stringify(audit.before));
                assert.deepEqual(audit.invalid, { ...audit.before, invalid_reminder_recipients: 1, invalid_reminder_messages: 1,
                    invalid_reminder_notes: 1, invalid_reminder_confirmation_times: 1, idempotency_reminder_receipt_mismatches: 1 });
                assert.equal(audit.early.invalid_reminder_confirmation_times, 1);
                assert.deepEqual(audit.receipts, [1, 1, 1, 1, 1, 1]);
                assert.deepEqual(audit.duplicate, { ...audit.before, duplicate_idempotency_reminder_results: 1 });
                assert.deepEqual(audit.orphans, { ...audit.before, reminder_orphan_references: 2 });
                assert.deepEqual(audit.after, audit.before);
                assert.deepEqual(checksum(), snapshot);
            } finally {
                probe('rename-reminder-admin', saved.nama_admin);
            }
            console.log('[PASS] Phase 10: histori tetap setelah edit master, supersesi, status nonaktif dan transfer; nama admin terkini, tautan riwayat dan probe audit lulus.');
            return;
        }

        await delay(1050);
        const blank = await service();
        await operation('selesai', await updated(blank));
        assert.deepEqual((await read(first)).jadwal, paid.schedule);
        assert.equal((await read(blank)).jadwal, null);
        await schedulePanel(blank, 'Transaksi servis ini tidak memiliki jadwal.');

        const latest = (await read(blank)).transaksi.tanggal_selesai;
        const target = paid.schedule.tanggal_servis_berikutnya;
        const asOf = (offset) => new Date(Date.parse(`${target}T00:00:00+07:00`) + offset * 86400000).toISOString();
        const eligible = (at) => schedules('eligible', at);
        const rename = { nama_pelanggan: currentName, no_whatsapp: phone };
        await revise('/pelanggan', owner, rename);
        await revise('/kendaraan', vehicle, { ...vehicleFields, no_polisi: newPlate });
        assert.ok(latest > paid.header.tanggal_selesai);
        const beforeReads = checksum();
        assert.deepEqual(eligible(new Date(Date.parse(asOf(-7)) - 1).toISOString()), []);
        for (const offset of [-7, -1, 0, 1]) {
            const rows = eligible(asOf(offset));
            assert.equal(rows.length, 1);
            const row = rows[0];
            assert.deepEqual([row.id_jadwal, row.id_transaksi, row.id_kendaraan, row.id_pelanggan, row.id_pemilik_sekarang],
                [paid.schedule.id_jadwal, first, vehicle, owner, owner]);
            assert.deepEqual([row.nama_pelanggan, row.nama_pemilik_sekarang, row.no_whatsapp, row.no_polisi_historis, row.no_polisi],
                [historicalName, currentName, '6281234567840', formattedPlate, newPlate]);
            assert.deepEqual([row.tanggal_selesai, row.tanggal_servis_terakhir, row.tanggal_servis_berikutnya,
                row.interval_bulan, row.status, row.pelanggan_historis_aktif, row.pemilik_sekarang_aktif, row.kendaraan_aktif],
            [paid.header.tanggal_selesai, latest, target, 1, 'aktif', 1, 1, 1]);
        }
        assert.deepEqual(checksum(), beforeReads);
        for (const [path, id] of [['/pelanggan', owner], ['/kendaraan', vehicle]]) {
            await status(path, id, false);
            assert.deepEqual(eligible(asOf(0)), []);
            assert.equal(historyRecord(first).schedule.status, 'aktif');
            assert.ok(Object.values(probe('audit')).every((count) => count === 0));
            await status(path, id, true);
            assert.equal(eligible(asOf(0)).length, 1);
        }
        assert.equal(schedules('phone', owner, 'invalid-fixture'), 1);
        assert.deepEqual(eligible(asOf(0)), []);
        await revise('/pelanggan', owner, rename);
        assert.equal(eligible(asOf(0)).length, 1);
        const reminderState = checksum();
        const reminderProbe = probe('reminder-probe', first, asOf(0), other);
        for (const key of ['digantikan', 'nonaktif', 'selesai', 'differentOwner']) assert.deepEqual(reminderProbe[key], []);
        assert.equal(reminderProbe.aktif.length, 1);
        assert.equal(reminderProbe.ownerMismatchCount, 1);
        assert.deepEqual(checksum(), reminderState);
        console.log('[PASS] Kontrak Phase 10: batas H-8/H-7 WIB, H-1, hari H, overdue, status/keaktifan/nomor/pemilik, identitas dan tanggal terpisah, baca-saja.');

        const replacement = await service();
        await operation('selesai', await updated(replacement, { interval_bulan: 3 }));
        assert.deepEqual(schedules('rows').map(({ id_transaksi, status }) => [id_transaksi, status]),
            [[first, 'digantikan'], [replacement, 'aktif']]);
        await schedulePanel(first, '>Digantikan</span>');
        await schedulePanel(replacement, '>Aktif</span>');
        assert.equal(historyRecord(first).schedule.id_jadwal, paid.schedule.id_jadwal);
        assert.equal(historyRecord(replacement).schedule.interval_bulan, 3);
        console.log('[PASS] B: servis tanpa interval mempertahankan jadwal. Servis ketiga menggantikannya, dengan jadwal asal pada kedua detail.');

        const previousOwnerDraft = await service([part]);
        const returnedOwnerDraft = await service();
        const historyBeforeTransfer = await ownershipHistory();
        assert.deepEqual(historyBeforeTransfer, [5, 3, 5, 3]);
        const beforeTransfer = checksum();
        const version = (await master('/kendaraan', vehicle)).version;
        const afterBothTargets = asOf(180);
        assert.deepEqual(eligible(afterBothTargets).map(({ id_transaksi }) => id_transaksi), [replacement]);
        assert.deepEqual(fixture(['schedule', 'fault-transfer', 'transition'], { id: vehicle,
            payload: { version, id_pelanggan: other } }), { rolledBack: true });
        assert.deepEqual(checksum(), beforeTransfer);
        await transfer(other);
        const transferred = await master('/kendaraan', vehicle);
        assert.equal(transferred.id_pelanggan, other);
        assert.match(transferred.html, /Belum ada jadwal servis aktif\./);
        assert.deepEqual(eligible(afterBothTargets), []);
        assert.equal(historyRecord(replacement).schedule.status, 'nonaktif');
        assert.deepEqual(await ownershipHistory(), historyBeforeTransfer);
        assert.equal(countFromDetails((await master('/pelanggan', other)).html, 'Transaksi'), 0);
        const { id_detail: draftDetail } = (await read(previousOwnerDraft)).items[0];
        const attempt = await updated(previousOwnerDraft, { pemakaian_akhir: [{ id_detail: draftDetail, jumlah: 1 }] });
        const key = await issue('selesai');
        const beforeRejected = checksum();
        const rejected = await request(`${api}/selesai`, 422, { ...attempt, interval_bulan: 2 }, { key });
        assert.match(rejected.errors.interval_bulan, /Pemilik kendaraan sudah berubah/);
        assert.deepEqual(checksum(), beforeRejected);
        await request(`${api}/selesai`, 200, attempt, { key });
        assert.equal(historyRecord(previousOwnerDraft).schedule, null);
        assert.equal(historyRecord(previousOwnerDraft).header.id_pelanggan, owner);
        await transfer(owner);
        assert.match((await master('/kendaraan', vehicle)).html, /Belum ada jadwal servis aktif\./);
        assert.deepEqual(eligible(afterBothTargets), []);
        await operation('selesai', await updated(returnedOwnerDraft, { interval_bulan: 2 }));
        await schedulePanel(replacement, '>Nonaktif</span>');
        await schedulePanel(returnedOwnerDraft, '>Aktif</span>');
        console.log('[PASS] C: rollback transfer dan completion ditolak atomik, tanpa interval dapat selesai, transfer kembali menghasilkan jadwal baru tanpa aktivasi ulang.');

        const draft = await service();
        const canceled = await service();
        const retail = await newSale({ jenis: 'retail', id_pelanggan: owner, items: [part] });
        for (const id of [draft, canceled, retail]) assert.equal((await read(id)).jadwal, undefined);
        const unrelated = schedules('rows');
        await payment(canceled, '30000');
        await operation('batal', await updated(canceled, { alasan: 'Pembatalan fixture', refund_disepakati: '20000' }));
        await operation('refund', { id_transaksi: canceled, metode: 'transfer', jumlah: '20000', konfirmasi: true }, 201);
        assert.equal((await read(canceled)).ringkasan_refund.sisa_refund, '0.00');
        await operation('selesai', await updated(retail, { interval_bulan: 1 }), 422);
        await operation('selesai', await updated(retail));
        for (const id of [draft, canceled, retail]) await html(historyUrl(id), 404);
        assert.deepEqual(schedules('rows'), unrelated);
        const free = await service([{ ...labor, id_jasa: freeId, harga_dilihat: '0' }]);
        await operation('selesai', await updated(free, { interval_bulan: 1 }));
        assert.equal(historyRecord(free).payment.ringkasan.status_pembayaran, 'lunas');
        assert.deepEqual(historyRecord(free).payment.riwayat, []);
        await schedulePanel(free, '>Aktif</span>');
        console.log('[PASS] D: Proses, Batal dan Retail terisolasi. Pembatalan dan refund menjaga jadwal lain. Servis Rp0 dapat menjadwalkan.');

        await revise('/jasa-servis', laborId, { nama_jasa: `${prefix}Jasa Baru`, harga: '95000' });
        const price = await request(`/pengelolaan-harga/formulir?id=${partId}`, 200, {});
        await request(masterUrl('/pengelolaan-harga', partId), 200,
            { request_key: price.request_key, version: price.version, harga_jual: '105000' }, { method: 'PATCH' });
        await status('/jasa-servis', laborId, false);
        await status('/suku-cadang', partId, false);
        const audit = probe('audit-probe', first, free, blank, draft, canceled, retail);
        assert.ok(Object.values(audit.before).every((count) => count === 0), JSON.stringify(audit.before));
        assert.deepEqual(audit.constraints, { unique: 1062, foreignKey: 1452, check: 3819 });
        assert.deepEqual(audit.orphan, { ...audit.before, transaction_orphan_references: 1 });
        assert.deepEqual(audit.clamped, audit.before);
        assert.deepEqual(audit.calendar, { ...audit.before, invalid_schedule_intervals: 1,
            schedule_target_mismatches: 1, vehicles_with_multiple_active_schedules: 1, idempotency_schedule_receipt_mismatches: 2 });
        assert.equal(audit.sources.invalid_schedule_sources, 3);
        assert.deepEqual(audit.idempotency, { ...audit.receiptsBefore, idempotency_state_mismatches: 1,
            idempotency_schedule_receipt_mismatches: audit.receiptsBefore.idempotency_schedule_receipt_mismatches + 1 });
        assert.deepEqual(audit.after, audit.before);
        console.log('[PASS] Audit fixture membedakan anomali sumber, interval, kalender, jadwal aktif, kepemilikan, tanda terima dan status idempotensi; constraint FK/UNIQUE/CHECK teruji.');

        await transfer(other);
        await status('/pelanggan', owner, false);
        await status('/kendaraan', vehicle, false);
        const beforeHistory = checksum();
        const final = historyRecord(first);
        assert.deepEqual(final.items, paid.items);
        assert.deepEqual(final.payment, paid.payment);
        assert.deepEqual([final.header.id_pelanggan, final.header.nama_pelanggan, final.header.no_polisi,
            final.header.id_pemilik_sekarang, final.header.nama_pemilik_sekarang, final.header.pelanggan_historis_aktif, final.header.kendaraan_aktif],
        [owner, historicalName, legacyPlate, other, otherName, 0, 0]);
        for (const path of [historyUrl(first), transactionUrl(first), `${history}?id_kendaraan=${vehicle}`]) {
            assert.ok((await html(path)).includes(formattedPlate), path);
        }
        for (const plate of [legacyPlate, formattedPlate]) assert.ok((await search(plate)).includes(paid.header.no_nota));
        assert.deepEqual(checksum(), beforeHistory);
        assert.deepEqual(probe('audit'), audit.before);
        console.log('[PASS] E: snapshot pelanggan, nopol, item, harga dan pembayaran tetap terbaca setelah edit, transfer, dan penonaktifan master.');
    } finally {
        fixture(['cleanup']);
        assert.deepEqual(checksum(), baseline);
    }
}
