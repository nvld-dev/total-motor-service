import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { setTimeout as delay } from 'node:timers/promises';

const api = '/api/transaksi';
const addDays = (day, count) => new Date(Date.parse(day + 'T00:00:00Z') + count * 86400000).toISOString().slice(0, 10);

export async function serviceScheduleTests({ base, client, login, server, php, root, tag }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true };
    const args = (...values) => ['tests/transaction-fixture.php', values[0], tag, ...values.slice(1).map(String)];
    function run(values, input) {
        const result = spawnSync(php, args(...values), { ...options, input: input && JSON.stringify(input) + '\n' });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    }
    const fixture = (...values) => run(values);
    const schedule = (...values) => fixture('schedule', ...values);
    const workers = [];
    async function pause(operation, statement, input) {
        const child = spawn(php, args('schedule', operation, statement), options);
        child.stdin.on('error', () => {});
        let output = '';
        let errors = '';
        let locked;
        const ready = new Promise((resolve) => { locked = resolve; });
        child.stdout.on('data', (chunk) => {
            output += chunk;
            if (output.startsWith('LOCKED')) locked(true);
        });
        child.stderr.on('data', (chunk) => { errors += chunk; });
        const done = new Promise((resolve) => child.once('close', (code) => resolve({ code, output, errors })));
        workers.push({ child, done });
        child.stdin.write(JSON.stringify(input) + '\n');
        assert.equal(await Promise.race([ready, done, delay(6000, 'timeout', { ref: false })]), true);
        return async () => {
            child.stdin.end('continue\n');
            const result = await done;
            assert.equal(result.code, 0, result.errors + result.output);
            return JSON.parse(result.output.slice('LOCKED\n'.length));
        };
    }

    async function session(origin) {
        const agent = client(origin);
        assert.equal((await login(agent)).status, 303);
        const dashboard = await agent.request('/dashboard');
        const csrf = dashboard.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return (path, input, { method = input === undefined ? 'GET' : 'POST', key, token = csrf } = {}) => agent.request(path, {
            method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': token,
                ...(key ? { 'Idempotency-Key': key } : {}) }, body: JSON.stringify(input),
        });
    }
    async function expect(pending, status = 200) {
        const response = await pending;
        assert.equal(response.status, status, response.body.slice(0, 500));
        return JSON.parse(response.body);
    }
    async function stillWaiting(pending) {
        assert.equal(await Promise.race([pending.then((response) => response.status), delay(250, 'waiting')]), 'waiting');
    }

    const baseline = fixture('pos-counts');
    try {
        assert.deepEqual(schedule('calendar'), ['2027-03-12', '2027-02-28', '2028-02-29', '2027-02-28', '2027-02-28',
            '2029-02-28', '2027-02-28', '2027-01-13', '2027-01-14']);
        console.log('[PASS] 9 kasus kalender: akhir bulan, Februari biasa/kabisat, lintas tahun dan tengah malam WIB');
        const data = fixture('setup');
        const a = await session(base);
        const b = await session(await server());
        const issue = async (operation) => (await expect(a(api + '/kunci', { operasi: 'transaksi.' + operation }), 201)).kunci;
        const read = (id) => expect(a(api + '/rekaman?id_transaksi=' + id));
        const newSale = async (input) => (await expect(a(api, input, { key: await issue('buat') }), 201)).id_transaksi;
        const retail = (item) => newSale({ jenis: 'retail', id_pelanggan: data.customer, items: [item] });
        const labor = { tipe: 'jasa', id_jasa: data.labor, qty: 1, harga_dilihat: '50000' };
        const part = (id, price, qty = 1) => ({ tipe: 'sparepart', id_sparepart: id, qty, harga_dilihat: price });
        const service = (items = [labor], owner = data.customer) => newSale({ jenis: 'servis', id_kendaraan: data.vehicle, id_pelanggan: owner, items });
        const prepare = async (id, months) => {
            const record = await read(id);
            return { key: await issue('selesai'), payload: { id_transaksi: id, versi: record.versi, konfirmasi: true,
                pemakaian_akhir: record.items.filter((line) => line.tipe === 'sparepart' && line.qty > line.qty_digunakan)
                    .map((line) => ({ id_detail: line.id_detail, jumlah: line.qty - line.qty_digunakan })),
                ...(months === undefined ? {} : { interval_bulan: months }) } };
        };
        const complete = ({ key, payload }, request = a, headers = {}) => request(api + '/selesai', payload, { key, ...headers });
        const vehiclePath = '/kendaraan/rekaman?id=' + data.vehicle;
        const transferPath = '/kendaraan/pindah-pemilik?id=' + data.vehicle;
        const transferInput = async (owner) => ({ id_pelanggan: owner, version: (await expect(a(vehiclePath))).version });
        const transfer = async (owner) => expect(a(transferPath, await transferInput(owner), { method: 'PATCH' }));
        const status = async (path, id, active) => {
            const { version } = await expect(a(path + '/rekaman?id=' + id));
            await expect(a(path + '/status?id=' + id, { active, version }, { method: 'PATCH' }));
        };
        const rows = () => schedule('rows');
        const active = () => rows().filter(({ status }) => status === 'aktif').map(({ id_transaksi }) => id_transaksi);

        const first = await service([part(data.small, '1000')]);
        const request = await prepare(first, 3);
        assert.deepEqual(rows(), []);
        await expect(complete(request, a, { token: '' }), 403);
        for (const invalid of [0, -1, 1.5, '1.5', 'tiga', true, [], 2147483648, 2147483647]) {
            const problem = await expect(complete({ ...request, payload: { ...request.payload, interval_bulan: invalid } }), 422);
            assert.ok(problem.errors.interval_bulan);
        }
        assert.equal((await read(first)).transaksi.status_transaksi, 'proses');
        assert.deepEqual(rows(), []);
        const duplicate = await Promise.all([complete(request), complete(request, b)].map((pending) => expect(pending)));
        assert.deepEqual(duplicate.map(({ diulang }) => diulang).sort(), [false, true]);
        assert.deepEqual(duplicate[0].hasil, duplicate[1].hasil);
        const firstRecord = await read(first);
        const firstSchedule = firstRecord.jadwal;
        assert.equal(firstRecord.transaksi.status_pembayaran, 'belum_bayar');
        assert.equal(firstRecord.items[0].total_hpp, '100.00');
        assert.deepEqual(firstRecord.pembayaran, []);
        assert.deepEqual(fixture('stock', data.small), { stok: 0, nilai: '0.00', keluar: 1 });
        assert.deepEqual(firstSchedule, duplicate[0].hasil.jadwal);
        assert.deepEqual(active(), [first]);
        assert.equal((await expect(complete({ ...request, payload: { ...request.payload, interval_bulan: '003' } }, b))).diulang, true);
        const conflict = await expect(complete({ ...request, payload: { ...request.payload, interval_bulan: 4 } }, b), 409);
        assert.equal(conflict.errors.kunci, 'isi_berbeda');
        const blank = await service();
        const blankRequest = await prepare(blank, '');
        const blankReceipt = await expect(complete(blankRequest));
        assert.equal(blankReceipt.hasil.jadwal, undefined);
        assert.equal((await read(blank)).jadwal, null);
        const { interval_bulan, ...withoutInterval } = blankRequest.payload;
        assert.equal((await expect(complete({ ...blankRequest, payload: withoutInterval }, b))).diulang, true);
        assert.deepEqual(rows(), [{ ...firstSchedule, id_kendaraan: data.vehicle }]);
        console.log('[PASS] Validasi interval, CSRF, servis belum lunas, FIFO tunggal, kosong, replay lintas sesi dan konflik fingerprint');

        const free = await service([{ ...labor, id_jasa: data.zero, harga_dilihat: '0' }]);
        await expect(complete(await prepare(free, 1)));
        assert.equal((await read(free)).transaksi.total, '0.00');
        assert.equal((await read(free)).transaksi.status_pembayaran, 'lunas');
        assert.equal((await read(first)).jadwal.status, 'digantikan');
        assert.deepEqual(active(), [free]);
        await expect(complete(request, b));
        assert.deepEqual(active(), [free]);
        const retailId = await retail(part(data.oil, '80000'));
        await expect(complete(await prepare(retailId, 2)), 422);
        await expect(complete(await prepare(retailId)));
        assert.equal((await read(retailId)).jadwal, undefined);
        const canceled = await service();
        await expect(a(api + '/batal', { id_transaksi: canceled, versi: (await read(canceled)).versi, konfirmasi: true,
            alasan: 'Fixture pembatalan jadwal', refund_disepakati: 0 }, { key: await issue('batal') }));
        await expect(complete(await prepare(canceled, 2)), 409);
        assert.deepEqual(rows().map(({ id_transaksi }) => id_transaksi), [first, free]);
        console.log('[PASS] Servis Rp0 menggantikan jadwal, replay mempertahankan pengganti, retail dan servis batal tidak menjadwalkan');

        const faulty = await service([part(data.oil, '80000', 2)]);
        const faultRequest = await prepare(faulty, 2);
        const beforeFault = [await read(faulty), fixture('stock', data.oil), rows()];
        for (const statement of ['insert', 'transition']) {
            assert.deepEqual(run(['schedule', 'fault', statement], faultRequest), { rolledBack: true, keySaved: 0 });
            assert.deepEqual([await read(faulty), fixture('stock', data.oil), rows()], beforeFault);
        }
        await expect(complete(faultRequest));
        assert.deepEqual(active(), [faulty]);
        assert.equal((await read(faulty)).items[0].total_hpp, '110000.00');
        console.log('[PASS] Gagal INSERT dan UPDATE jadwal membatalkan FIFO, HPP, completion, perubahan jadwal lama dan hasil idempotensi');

        const replacement = (await read(faulty)).jadwal;
        const originDate = (await read(faulty)).transaksi.tanggal_selesai;
        await delay(1050);
        const laterNoSchedule = await service();
        await expect(complete(await prepare(laterNoSchedule)));
        const latestDate = (await read(laterNoSchedule)).transaksi.tanggal_selesai;
        assert.ok(latestDate > originDate);
        const day = replacement.tanggal_servis_berikutnya;
        const dueAt = (offset) => addDays(day, offset) + 'T00:00:00+07:00';
        assert.equal(schedule('eligible', dueAt(-7)).length, 0, 'nomor fixture awal invalid');
        assert.equal(schedule('phone', data.customer, '081234567890'), 1);
        const priorPlate = (await read(faulty)).transaksi.no_polisi;
        fixture('pos-plate', data.vehicle, 'BM 412 KP');
        assert.equal(schedule('eligible', dueAt(-8)).length, 0);
        for (const offset of [-7, 0, 4]) {
            const eligible = schedule('eligible', dueAt(offset));
            assert.deepEqual(eligible.map(({ id_transaksi, no_polisi, no_whatsapp }) => [id_transaksi, no_polisi, no_whatsapp]),
                [[faulty, 'BM 412 KP', '6281234567890']]);
            assert.equal(eligible[0].tanggal_selesai, originDate);
            assert.equal(eligible[0].tanggal_servis_terakhir, latestDate);
        }
        assert.equal((await read(first)).transaksi.no_polisi, firstRecord.transaksi.no_polisi);
        assert.equal((await read(faulty)).transaksi.no_polisi, priorPlate);
        const suspended = await service();
        for (const [path, id] of [['/kendaraan', data.vehicle], ['/pelanggan', data.customer]]) {
            await status(path, id, false);
            assert.equal(schedule('eligible', dueAt(0)).length, 0);
            assert.deepEqual(active(), [faulty]);
            await expect(complete(await prepare(suspended, 1)), 422);
            await status(path, id, true);
            assert.equal(schedule('eligible', dueAt(0)).length, 1);
        }
        console.log('[PASS] H-7, hari H dan lewat; WhatsApp valid, nomor polisi terkini, snapshot lama, dan eligibility aktif tanpa perubahan status jadwal');

        const oldDraft = await service();
        const returnDraft = await service();
        await transfer(data.otherCustomer);
        assert.deepEqual(active(), []);
        assert.equal((await read(faulty)).jadwal.status, 'nonaktif');
        assert.equal((await read(first)).jadwal.status, 'digantikan');
        assert.equal((await read(first)).transaksi.nama_pelanggan, firstRecord.transaksi.nama_pelanggan);
        const oldRequest = await prepare(oldDraft, 2);
        assert.match((await expect(complete(oldRequest), 422)).errors.interval_bulan, /Pemilik kendaraan sudah berubah/);
        await expect(complete({ ...oldRequest, payload: { ...oldRequest.payload, interval_bulan: null } }));
        assert.equal((await read(oldDraft)).jadwal, null);
        await transfer(data.customer);
        assert.deepEqual(active(), []);
        await expect(complete(await prepare(returnDraft, 1)));
        assert.deepEqual(active(), [returnDraft]);
        console.log('[PASS] Transfer nonaktifkan jadwal saja, servis lama selesai tanpa interval, dan setelah transfer kembali kecocokan pemilik diperiksa ulang');

        const firstRace = await service();
        const secondRace = await service();
        const secondRequest = await prepare(secondRace, 2);
        const releaseCompletion = await pause('pause-completion', 'insert', await prepare(firstRace, 1));
        const parallelCompletion = complete(secondRequest, b);
        await stillWaiting(parallelCompletion);
        await releaseCompletion();
        await expect(parallelCompletion);
        assert.deepEqual(active(), [secondRace]);
        assert.equal((await read(firstRace)).jadwal.status, 'digantikan');

        const beforeTransfer = await service();
        const ownerChange = await transferInput(data.otherCustomer);
        const releaseBeforeTransfer = await pause('pause-completion', 'insert', await prepare(beforeTransfer, 1));
        const waitingTransfer = b(transferPath, ownerChange, { method: 'PATCH' });
        await stillWaiting(waitingTransfer);
        await releaseBeforeTransfer();
        await expect(waitingTransfer);
        assert.equal((await read(beforeTransfer)).jadwal.status, 'nonaktif');
        assert.deepEqual(active(), []);

        const afterTransfer = await service([labor], data.otherCustomer);
        const staleOwner = await service([labor], data.otherCustomer);
        await expect(complete(await prepare(afterTransfer, 1)));
        const staleRequest = await prepare(staleOwner, 1);
        const releaseTransfer = await pause('pause-transfer', 'transition', { id: data.vehicle, payload: await transferInput(data.customer) });
        const waitingCompletion = complete(staleRequest, b);
        await stillWaiting(waitingCompletion);
        await releaseTransfer();
        await expect(waitingCompletion, 422);
        assert.equal((await read(staleOwner)).transaksi.status_transaksi, 'proses');
        assert.equal((await read(afterTransfer)).jadwal.status, 'nonaktif');
        assert.deepEqual(active(), []);
        assert.deepEqual(Object.values(schedule('audit')), [0, 0, 0, 0]);
        console.log('[PASS] Dua koneksi menyelesaikan servis kendaraan yang sama; completion dan transfer menang bergantian; audit empat invariant jadwal nol');
    } finally {
        await Promise.all(workers.map(({ child, done }) => {
            if (child.exitCode === null) child.stdin.end();
            return done;
        }));
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}
