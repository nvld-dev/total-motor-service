import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { setTimeout as wait } from 'node:timers/promises';

const key = () => randomBytes(16).toString('hex');
const pass = (message) => console.log('[PASS] ' + message);

export async function vehicleTests({ base, client, login, server, php, root, tag, username, password }) {
    const prefix = 'VP-' + tag + '-';
    const plate = 'D-' + tag.slice(0, 6).toUpperCase();
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const args = (name, ...values) => ['tests/vehicle-fixture.php', name, tag, ...values.map(String)];
    const fixture = (name, ...values) => {
        const proc = spawnSync(php, args(name, ...values), { ...options, encoding: 'utf8', timeout: 12000 });
        assert.equal(proc.status, 0, name + ': ' + proc.stderr);
        return proc.stdout.trim() ? JSON.parse(proc.stdout) : null;
    };
    const holders = new Set();
    async function hold(name, ...values) {
        const child = spawn(php, args(name, ...values), { ...options, stdio: ['pipe', 'pipe', 'inherit'] });
        const closed = once(child, 'close');
        holders.add(child);
        const ready = await Promise.race([
            once(child.stdout, 'data').then(([chunk]) => chunk.toString().trim()),
            closed.then(() => 'CLOSED'),
        ]);
        assert.equal(ready, 'READY');
        return async () => {
            child.stdin.end('RELEASE\n');
            const [code] = await closed;
            holders.delete(child);
            assert.equal(code, 0, name);
        };
    }

    async function session(origin, authenticated = true) {
        const agent = client(origin);
        if (authenticated) assert.equal((await login(agent)).status, 303);
        const page = await agent.request(authenticated ? '/kendaraan' : '/login');
        assert.equal(page.status, 200);
        const csrf = page.body.match(/name="csrf-token" content="([^"]+)"/)?.[1];
        if (authenticated) assert.ok(csrf);
        return async (url, method = 'GET', data, token = csrf, raw) => {
            const headers = { Accept: 'application/json' };
            if (method !== 'GET') {
                headers['Content-Type'] = 'application/json';
                if (token) headers['X-CSRF-Token'] = token;
            }
            const response = await agent.request(url, { method, headers, body: raw ?? JSON.stringify(data) });
            return { status: response.status, data: JSON.parse(response.body) };
        };
    }
    const expect = async (promise, status) => {
        const response = await promise;
        assert.equal(response.status, status, JSON.stringify(response.data));
        return response.data;
    };
    const record = (id) => '/kendaraan/rekaman?id=' + id;
    const status = (id) => '/kendaraan/status?id=' + id;
    const transfer = (id) => '/kendaraan/pindah-pemilik?id=' + id;
    const customerRecord = (id) => '/pelanggan/rekaman?id=' + id;

    const initial = fixture('counts');
    assert.deepEqual(initial, { customers: 0, vehicles: 0 }, 'Skema uji harus kosong untuk pengujian empty state.');
    try {
        const guest = client(base);
        const redirect = await guest.request('/kendaraan');
        assert.equal(redirect.status, 302);
        assert.equal(redirect.headers.get('location'), '/login');
        const anonymous = await session(base, false);
        for (const [url, method] of [
            ['/kendaraan', 'GET'], ['/kendaraan', 'POST'], ['/kendaraan/cari', 'POST'], ['/kendaraan/pemilik', 'POST'],
            [record(1), 'GET'], [record(1), 'PATCH'], [record(1), 'DELETE'], [status(1), 'PATCH'], [transfer(1), 'PATCH'],
        ]) {
            await expect(anonymous(url, method, method === 'GET' ? undefined : {}), 401);
        }

        const send = await session(base);
        const other = await session(await server());
        const third = await session(await server());
        const list = async (filters = {}) => (await expect(send('/kendaraan/cari', 'POST', filters), 200)).html;
        const owners = (q = '', exclude) => expect(send('/kendaraan/pemilik', 'POST', { q, exclude }), 200);
        const detail = (id) => expect(send(record(id)), 200);
        const makeVehicle = (owner, suffix, extra = {}) => ({
            id_pelanggan: owner, no_polisi: plate + suffix, merek: 'Merek Dummy', model: 'Model Dummy', request_key: key(), ...extra,
        });
        assert.match((await expect(send('/kendaraan'), 200)).html, /Belum ada kendaraan/);
        assert.deepEqual(await owners(), { owners: [], more: false });
        await expect(send('/kendaraan', 'POST', makeVehicle(2147483647, 'NONE')), 422);
        const addOwner = async (label, phone) => (await expect(send('/pelanggan', 'POST', {
            nama_pelanggan: prefix + label, no_whatsapp: phone, request_key: key(),
        }), 201)).id;
        const setOwnerStatus = async (id, active) => {
            const { version } = await expect(send(customerRecord(id)), 200);
            return expect(send('/pelanggan/status?id=' + id, 'PATCH', { active, version }), 200);
        };
        const oldOwner = await addOwner('Asal', '081234567810');
        const newOwner = await addOwner('Tujuan', '081234567820');
        const disabledOwner = await addOwner('Nonaktif', '081234567830');
        const raceOwner = await addOwner('Alternatif', '081234567840');
        const statusRaceOwner = await addOwner('Status', '081234567850');
        await setOwnerStatus(disabledOwner, false);
        assert.deepEqual((await owners('+62 (812) 3456-7820')).owners.map(({ id_pelanggan }) => id_pelanggan), [newOwner]);
        assert.deepEqual((await owners('Tujuan', newOwner)).owners, []);
        assert.deepEqual((await owners('Nonaktif')).owners, []);
        assert.ok((await owners('Asal')).owners[0].no_whatsapp);
        await expect(send('/kendaraan', 'POST', makeVehicle(disabledOwner, 'N')), 422);
        for (const [input, formatted] of [
            ['bm 0 ns', 'BM 0 NS'], ['bm1234xx', 'BM 1234 XX'], ['BM   5678   AB', 'BM 5678 AB'],
            ['bm9012cd', 'BM 9012 CD'], ['b0123ac', 'B 0123 AC'], ['cd  10  24', 'CD 10 24'], ['cc1024', 'CC1024'],
        ]) {
            const added = await expect(send('/kendaraan', 'POST', makeVehicle(oldOwner, '', { no_polisi: input })), 201);
            const saved = await detail(added.id);
            assert.equal(saved.no_polisi, formatted);
            assert.equal(fixture('snapshot', added.id).vehicle.no_polisi, formatted);
            for (const q of [formatted, formatted.replaceAll(' ', '').toLowerCase()]) {
                assert.ok((await list({ q })).includes(formatted));
                assert.ok((await expect(send('/kendaraan', 'POST', makeVehicle(newOwner, '', { no_polisi: q })), 422)).errors.no_polisi);
            }
            await expect(send(record(added.id), 'DELETE', { version: saved.version, confirmed: true }), 200);
        }
        fixture('legacy-plate', oldOwner, 'BM9012CD');
        fixture('legacy-plate', newOwner, 'BM 9012 CD');
        const audit = spawnSync(php, ['database/audit-license-plates.php', '--dry-run'], { ...options, encoding: 'utf8' });
        assert.equal(audit.status, 1);
        const plan = JSON.parse(audit.stdout);
        assert.equal(plan.needs_format, 1);
        assert.equal(plan.conflict_ids.length, 2);
        assert.match(await list({ q: 'bm9012cd' }), /BM 9012 CD/);
        assert.match((await expect(send(customerRecord(oldOwner)), 200)).html, /BM 9012 CD/);
        assert.equal(fixture('snapshot', plan.format_ids[0]).vehicle.no_polisi, 'BM9012CD');
        for (const legacy of plan.conflict_ids) {
            const saved = await detail(legacy);
            await expect(send(record(legacy), 'DELETE', { version: saved.version, confirmed: true }), 200);
        }
        const racePlates = await Promise.all([
            other('/kendaraan', 'POST', makeVehicle(oldOwner, ' XR')),
            third('/kendaraan', 'POST', makeVehicle(newOwner, 'xr')),
        ]);
        assert.deepEqual(racePlates.map(({ status }) => status).sort(), [201, 422]);
        assert.ok(racePlates.find(({ status }) => status === 422).data.errors.no_polisi);
        const winnerId = racePlates.find(({ status }) => status === 201).data.id;
        await expect(send(record(winnerId), 'DELETE', { version: (await detail(winnerId)).version, confirmed: true }), 200);
        pass('Format umum dan khusus, pencarian canonical, audit konflik baca-saja, serta konkurensi antarformat');
        pass('Guest ditolak pada semua route, administrator dapat membuka daftar, empty state dan pencarian pemilik aktif');

        const blank = makeVehicle(oldOwner, '', { no_polisi: '   ', merek: '', model: [], tahun: '26' });
        const invalid = await expect(send('/kendaraan', 'POST', blank), 422);
        assert.deepEqual(Object.keys(invalid.errors), ['no_polisi', 'merek', 'model', 'tahun']);
        const year = Number(new Intl.DateTimeFormat('en', { timeZone: 'Asia/Jakarta', year: 'numeric' }).format(new Date()));
        for (const invalidYear of [0, '0000', '1900', String(year + 2), 2020.5, true, {}]) {
            assert.ok((await expect(send('/kendaraan', 'POST', makeVehicle(oldOwner, 'YEAR', { tahun: invalidYear })), 422)).errors.tahun);
        }
        const original = makeVehicle(oldOwner, '', {
            no_polisi: plate.toLowerCase() + ' \t\u00a0x',
        });
        const duplicates = await Promise.all([send('/kendaraan', 'POST', original), send('/kendaraan', 'POST', original)]);
        assert.deepEqual(duplicates.map((result) => result.status).sort(), [200, 201]);
        const id = duplicates[0].data.id;
        assert.equal(duplicates[1].data.id, id);
        let current = await detail(id);
        assert.equal(current.no_polisi, plate + ' X');
        assert.equal(current.tahun, null);
        assert.equal(current.is_active, 1);
        assert.match(current.html, /Belum ada riwayat transaksi/);
        assert.match(current.html, /Belum ada jadwal servis aktif/);
        assert.ok((await expect(send('/kendaraan', 'POST', makeVehicle(newOwner, 'x')), 422)).errors.no_polisi);
        fixture('legacy-plate', oldOwner, plate + ' L');
        assert.ok((await expect(send('/kendaraan', 'POST', makeVehicle(newOwner, 'l')), 422)).errors.no_polisi);
        assert.match(await list({ q: plate + 'l' }), /Merek Fixture/);
        const finishPlate = await hold('hold-plate', newOwner, plate + 'R');
        let plateFinished = false;
        const conflicting = other('/kendaraan', 'POST', makeVehicle(oldOwner, 'r')).then((result) => {
            plateFinished = true;
            return result;
        });
        await wait(250);
        assert.equal(plateFinished, false, 'INSERT menunggu UNIQUE pada koneksi lain.');
        await finishPlate();
        assert.ok((await expect(conflicting, 422)).errors.no_polisi);
        pass('Validasi field/tahun, normalisasi nomor polisi baru dan lama, submit ulang satu ID, UNIQUE pada dua koneksi');

        fixture('history', id);
        const history = fixture('snapshot', id);
        current = await detail(id);
        assert.match(current.html, /Jumlah transaksi<\/dt><dd>2/);
        assert.match(current.html, /Servis selesai<\/dt><dd>2/);
        assert.match(current.html, /10\/12\/2026/);
        assert.match(current.html, /6281234567810/);
        assert.equal(current.can_delete, false);
        await expect(send(record(id), 'PATCH', {
            no_polisi: plate + 'Y', merek: 'Mobil <img src=x onerror=void(0)>', model: 'Nama Model',
            tahun: year + 1, id_pelanggan: newOwner, is_active: false, version: current.version,
        }), 200);
        await expect(send(record(id), 'PATCH', { ...original, version: current.version }), 409);
        current = await detail(id);
        assert.equal(current.id_pelanggan, oldOwner);
        assert.equal(current.is_active, 1);
        assert.equal(Number(current.tahun), year + 1);
        assert.match(current.html, /&lt;img/);
        assert.doesNotMatch(current.html, /<img src=x/);
        assert.deepEqual(fixture('snapshot', id).transactions, history.transactions);
        for (const q of [plate + ' y', 'Mobil', 'Nama Model', prefix + 'Asal']) {
            assert.match(await list({ q }), new RegExp(plate + 'Y'));
        }
        await expect(send(record(id), 'PATCH', { ...original, no_polisi: plate + 'L', version: current.version }), 422);
        pass('Detail riwayat dan jadwal aktual, edit hanya field kendaraan, snapshot tetap, pencarian dan escaping');

        await expect(send(status(id), 'PATCH', { active: false, version: current.version }), 200);
        const inactiveListing = await list({ status: 'nonaktif' });
        for (const [label, value] of [['Total Kendaraan', 3], ['Kendaraan Aktif', 2], ['Kendaraan Nonaktif', 1]]) {
            assert.match(inactiveListing, new RegExp(label + '</span></h3>[\\s\\S]*?<p class="kpi-value">' + value + '</p>'));
        }
        assert.match(inactiveListing, /1–1 dari 1 kendaraan/);
        assert.deepEqual(fixture('snapshot', id).schedules, history.schedules);
        await expect(send(status(id), 'PATCH', { active: true, version: (await detail(id)).version }), 200);
        assert.deepEqual(fixture('snapshot', id).schedules, history.schedules);

        const version = current.version;
        for (const owner of [oldOwner, disabledOwner, 2147483647, [], null]) {
            const problem = await expect(send(transfer(id), 'PATCH', { id_pelanggan: owner, version }), 422);
            assert.ok(problem.errors.id_pelanggan);
        }
        const releaseSchedule = await hold('hold-schedule', id);
        assert.equal(fixture('transfer-timeout', id, newOwner, version), 409);
        await releaseSchedule();
        assert.deepEqual(fixture('snapshot', id).schedules, history.schedules);
        assert.equal((await detail(id)).id_pelanggan, oldOwner);
        const releaseStatus = await hold('hold-owner-status', statusRaceOwner);
        let statusFinished = false;
        const rejectedTransfer = other(transfer(id), 'PATCH', { id_pelanggan: statusRaceOwner, version }).then((result) => {
            statusFinished = true;
            return result;
        });
        await wait(200);
        assert.equal(statusFinished, false);
        await releaseStatus();
        assert.ok((await expect(rejectedTransfer, 422)).errors.id_pelanggan);
        assert.equal((await detail(id)).id_pelanggan, oldOwner);

        const unlockVehicle = await hold('hold-vehicle', id);
        const competing = [other(transfer(id), 'PATCH', { id_pelanggan: newOwner, version }),
            third(transfer(id), 'PATCH', { id_pelanggan: raceOwner, version })];
        await wait(200);
        await unlockVehicle();
        const moved = await Promise.all(competing);
        assert.deepEqual(moved.map((result) => result.status).sort(), [200, 409]);
        const winner = moved[0].status === 200 ? newOwner : raceOwner;
        current = await detail(id);
        assert.equal(current.id_pelanggan, winner);
        assert.match(current.html, /Belum ada jadwal servis aktif/);
        const afterTransfer = fixture('snapshot', id);
        assert.deepEqual(afterTransfer.schedules.map((schedule) => schedule.status), ['nonaktif', 'digantikan']);
        assert.deepEqual(afterTransfer.transactions, history.transactions);
        assert.deepEqual(afterTransfer.reminders, history.reminders);
        const oldDetail = await expect(send(customerRecord(oldOwner)), 200);
        const newDetail = await expect(send(customerRecord(winner)), 200);
        assert.doesNotMatch(oldDetail.html, new RegExp(plate + 'Y'));
        assert.match(newDetail.html, new RegExp(plate + 'Y'));
        assert.match(oldDetail.html, /Transaksi<\/dt><dd>2/);
        assert.match(newDetail.html, /Transaksi<\/dt><dd>0/);
        const customerListing = (await expect(send('/pelanggan/cari', 'POST', { q: prefix }), 200)).html;
        for (const owner of [oldOwner, winner]) {
            const row = customerListing.match(new RegExp('<tr[^>]*>(?:(?!<\\/tr>)[\\s\\S])*data-customer-id="' + owner + '"[\\s\\S]*?<\\/tr>'))?.[0];
            assert.ok(row);
            const vehicles = Number(owner === winner);
            // Pemilik asal hanya memiliki satu kendaraan fixture lain, yaitu nomor lama dengan spasi.
            const count = vehicles + Number(owner === oldOwner) + Number(owner === newOwner);
            const numericCells = [...row.matchAll(/<td class="numeric">\s*(\d+)\s*<\/td>/g)];
            assert.equal(Number(numericCells.at(-1)?.[1]), count);
        }
        await expect(send(customerRecord(winner), 'DELETE', { confirmed: true, version: newDetail.version }), 409);
        await expect(send(transfer(id), 'PATCH', { id_pelanggan: oldOwner, version: current.version }), 200);
        assert.deepEqual(fixture('snapshot', id).schedules, afterTransfer.schedules);
        pass('Transfer atomik, lock wait rollback, status tujuan menang, dua transfer bersaing, integrasi pelanggan dan histori tetap');

        current = await detail(id);
        await expect(send(status(id), 'PATCH', { active: false, version: current.version }), 200);
        assert.equal((await detail(id)).is_active, 0);
        assert.match(await list({ status: 'nonaktif' }), new RegExp(plate + 'Y'));
        assert.doesNotMatch(await list({ status: 'aktif' }), new RegExp(plate + 'Y'));
        await setOwnerStatus(oldOwner, false);
        await expect(send(status(id), 'PATCH', { active: true, version: (await detail(id)).version }), 200);
        assert.match((await detail(id)).html, /Status pemilik[\s\S]*?Nonaktif/);
        assert.equal((await detail(id)).is_active, 1);
        assert.deepEqual(fixture('snapshot', id).schedules, afterTransfer.schedules);
        await setOwnerStatus(oldOwner, true);
        const blocked = await expect(send(record(id), 'DELETE', { version: (await detail(id)).version, confirmed: true }), 409);
        assert.match(blocked.message, /Gunakan status Nonaktif/);
        const temp = (await expect(send('/kendaraan', 'POST', makeVehicle(oldOwner, 'DEL')), 201)).id;
        await expect(send(record(temp), 'DELETE', { version: (await detail(temp)).version }), 422);
        await expect(send(record(temp), 'DELETE', { version: (await detail(temp)).version, confirmed: true }), 200);
        await expect(send(record(temp)), 404);
        const race = (await expect(send('/kendaraan', 'POST', makeVehicle(oldOwner, 'REF')), 201)).id;
        const raceVersion = (await detail(race)).version;
        const releaseReference = await hold('hold-reference', race);
        let deleteFinished = false;
        const deletion = other(record(race), 'DELETE', { version: raceVersion, confirmed: true }).then((result) => {
            deleteFinished = true;
            return result;
        });
        await wait(200);
        assert.equal(deleteFinished, false);
        await releaseReference();
        assert.match((await expect(deletion, 409)).message, /riwayat transaksi/);
        assert.equal(fixture('snapshot', race).transactions.length, 1);
        pass('Status kendaraan independen, jadwal lama tetap, hapus aman dan referensi baru mencegah penghapusan');

        for (const index of Array.from({ length: 11 }, (_, index) => index)) {
            await expect(send('/kendaraan', 'POST', makeVehicle(oldOwner, 'P' + String(index).padStart(2, '0'))), 201);
        }
        const full = await list();
        assert.match(full, /1–10 dari 15 kendaraan/);
        assert.match(await list({ page: 2 }), /11–15 dari 15 kendaraan/);
        assert.match(await list({ page: '9999' }), /Halaman 2 dari 2/);
        assert.match(await list({ q: 'tidak ditemukan' }), /Kendaraan tidak ditemukan/);
        assert.match(await list({ q: "x' OR '1'='1" }), /Kendaraan tidak ditemukan/);
        assert.match(await list({ q: '%_' }), /Kendaraan tidak ditemukan/);
        assert.match(full, /href="\/kendaraan">Reset Filter/);

        for (const [url, method] of [
            ['/kendaraan', 'POST'], ['/kendaraan/cari', 'POST'], ['/kendaraan/pemilik', 'POST'],
            [record(id), 'PATCH'], [record(id), 'DELETE'], [status(id), 'PATCH'], [transfer(id), 'PATCH'],
        ]) {
            await expect(send(url, method, {}, ''), 403);
            await expect(send(url, method, {}, 'invalid'), 403);
        }
        for (const invalidId of ['0', '-1', '0002', '2147483648', '%3Cscript%3E', '1%20OR%201%3D1']) {
            await expect(send(record(invalidId)), 400);
        }
        await expect(send('/kendaraan/rekaman?id[]=3'), 400);
        await expect(send(record(2147483647)), 404);
        await expect(send('/kendaraan', 'PUT', {}), 405);
        await expect(send('/kendaraan', 'POST', undefined, undefined, '{"invalid"'), 400);
        await expect(send('/kendaraan', 'POST', []), 400);
        pass('Ringkasan/filter dan 10 kendaraan per halaman, CSRF, pencarian literal, ID, JSON dan HTTP method');

        if (process.argv.includes('--browser')) {
            const { vehicleBrowserTests } = await import('./vehicle-browser.mjs');
            await vehicleBrowserTests(base, { username, password, prefix, plate });
        }
    } finally {
        await Promise.all([...holders].map(async (child) => {
            const closed = once(child, 'close');
            if (child.exitCode === null) {
                child.kill();
                await closed;
            }
        }));
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), initial);
        pass('Fixture pelanggan dan kendaraan dibersihkan dari skema uji');
    }
}
