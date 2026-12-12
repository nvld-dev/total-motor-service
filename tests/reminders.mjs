import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';

const api = '/api/pengingat-servis';
const detailPath = (id) => api + '/rekaman?id_jadwal=' + id;
const historyPath = (id) => api + '/riwayat?id_jadwal=' + id;
const ids = ({ rows }) => rows.map(({ id_jadwal }) => id_jadwal);
const upcoming = 'akan_jatuh_tempo';
const today = 'jatuh_tempo_hari_ini';
const overdue = 'lewat_jatuh_tempo';

export async function reminderTests({ base, client, login, php, root, tag }) {
    function fixture(operation, ...args) {
        const result = spawnSync(php, ['tests/transaction-fixture.php', operation, tag, ...args], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    }
    const probe = (operation, input) => fixture('reminder', operation, JSON.stringify(input ?? {}));
    const checksum = () => fixture('receipt-checksum');
    const baseline = checksum();
    const guest = client(base);
    const agent = client(base);
    const json = { Accept: 'application/json' };
    for (const path of [api, detailPath(1), historyPath(1)]) {
        assert.equal((await guest.request(path, { headers: json })).status, 401);
        assert.equal((await guest.request(path)).headers.get('location'), '/login');
    }
    assert.equal((await guest.request(api + '/cari', { method: 'POST', headers: json })).status, 401);
    assert.equal((await login(agent)).status, 303);
    const csrf = (await agent.request('/dashboard')).body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);
    const headers = { ...json, 'Content-Type': 'application/json', 'X-CSRF-Token': csrf };
    const get = (path, options) => agent.request(path, { headers: json, ...options });
    const post = (path, input, options = {}) => agent.request(path, {
        method: 'POST', headers, body: JSON.stringify(input), ...options,
    });
    async function expect(pending, status = 200) {
        const response = await pending;
        assert.equal(response.status, status);
        assert.equal(response.headers.get('cache-control'), 'no-store');
        return response.body === '' ? null : JSON.parse(response.body);
    }
    const search = (input, status) => expect(post(api + '/cari', input), status);
    const detail = (id) => expect(get(detailPath(id)));
    const history = (id) => expect(get(historyPath(id)));
    const initialKpis = (await expect(get(api))).summary;

    assert.equal(await expect(get(api, { method: 'HEAD' })), null);
    for (const path of [api, detailPath(1), historyPath(1)]) {
        const response = await get(path, { method: 'PATCH' });
        assert.equal(response.status, 405);
        assert.equal(response.headers.get('allow'), 'GET, HEAD');
    }
    await expect(get(api + '/cari'), 405);
    for (const token of [undefined, 'salah']) {
        await expect(post(api + '/cari', {}, { headers: {
            ...json, 'Content-Type': 'application/json', ...(token ? { 'X-CSRF-Token': token } : {}),
        } }), 403);
    }
    await expect(post(api + '/cari', {}, { headers: { ...headers, 'Content-Type': 'text/plain' } }), 415);
    for (const body of ['{', '[]', JSON.stringify({ q: 'x'.repeat(8192) })]) {
        await expect(post(api + '/cari', {}, { body }), 400);
    }
    for (const invalid of [{ q: null }, { q: [] }, { q: 'x'.repeat(101) }, { klasifikasi: 'aktif' },
        { klasifikasi: [] }, { page: 0 }, { page: 1.5 }, { page: '2147483648' }, { page: null }]) {
        await search(invalid, 422);
    }
    for (const path of [api + '?page[]=1', api + '?klasifikasi=aktif', api + '?q=dummy', api + '/rekaman',
        detailPath('0'), detailPath('2147483648'), historyPath('abc'), api + '/riwayat?id_jadwal[]=1']) {
        await expect(get(path), 422);
    }
    await expect(get(detailPath(2147483647)), 404);
    await expect(get(historyPath(2147483647)), 404);
    console.log('[PASS] Akses administrator, CSRF pencarian, metode, no-store, JSON, dan validasi parameter serta ID');

    try {
        const data = probe('setup');
        const r = data.records;
        const now = data.day + 'T00:00:00+07:00';
        const midnight = new Date(now);
        const beforeMidnight = new Date(midnight.getTime() - 1).toISOString();
        const eligibility = (record, instant = now) => probe('eligible', { id: record.id, now: instant });
        const beforeReads = checksum();
        assert.equal(eligibility(r.h7, beforeMidnight), null);
        assert.equal(eligibility(r.h7, midnight.toISOString()).selisih_hari, 7);
        for (const [key, days, category] of [['h7', 7, upcoming], ['h1', 1, upcoming], ['today', 0, today],
            ['overdue', -1, overdue], ['old', -4000, overdue]]) {
            const result = eligibility(r[key]);
            assert.equal(result.selisih_hari, days);
            assert.equal(result.klasifikasi, category);
            assert.equal(result.status, 'aktif');
        }
        assert.equal(eligibility(r.today, beforeMidnight).klasifikasi, upcoming);
        assert.equal(eligibility(r.overdue, beforeMidnight).klasifikasi, today);
        for (const key of ['h8', 'replaced', 'inactive', 'finished', 'customerOff', 'vehicleOff',
            'differentOwner', 'invalidPhone', 'process', 'canceled', 'retail']) {
            assert.equal(eligibility(r[key]), null, key);
            assert.equal((await detail(r[key].id)).pengingat, null, key);
        }
        const initial = await detail(r.today.id);
        assert.equal(initial.tanggal_acuan, data.day);
        assert.equal(initial.pengingat.id_transaksi, r.today.transaction);
        assert.equal(initial.pengingat.id_pelanggan, r.today.customer);
        assert.equal(initial.pengingat.id_pemilik_sekarang, r.today.customer);
        assert.equal(initial.pengingat.id_kendaraan, r.today.vehicle);
        assert.equal(initial.pengingat.nama_pelanggan_historis, 'Identitas Snapshot');
        assert.equal(initial.pengingat.nama_pemilik_sekarang, data.prefix + 'today');
        assert.equal(initial.pengingat.no_whatsapp, '6281200000001');
        assert.equal(initial.pengingat.interval_bulan, 1);
        assert.equal(initial.pengingat.tanggal_selesai, r.today.completed);
        assert.equal(initial.pengingat.tanggal_servis_terakhir, data.lastCompleted);
        assert.notEqual(initial.pengingat.id_transaksi, data.withoutInterval);
        assert.equal(await expect(get(detailPath(r.today.id), { method: 'HEAD' })), null);
        assert.equal(await expect(get(historyPath(r.today.id), { method: 'HEAD' })), null);
        console.log('[PASS] Batas H-8/H-7, rollover WIB, tiga klasifikasi, overdue 4.000 hari, 11 penolakan, serta servis asal dan terbaru');

        const expected = [r.old, ...Array.from({ length: 10 }, (_, i) => r['page' + (i + 1)]), r.overdue, r.today, r.h1, r.h7]
            .map(({ id }) => id);
        const page1 = await search({ q: data.prefix });
        const page2 = await search({ q: data.prefix, page: 2 });
        assert.deepEqual(ids(page1), expected.slice(0, 10));
        assert.deepEqual(ids(page2), expected.slice(10));
        assert.deepEqual([page1.count, page1.lastPage, page1.pageSize, page2.page, page2.offset], [15, 2, 10, 2, 10]);
        assert.deepEqual(await search({ q: data.prefix, page: 2147483647 }), page2);
        assert.deepEqual(page1.summary, { [upcoming]: initialKpis[upcoming] + 2, [today]: initialKpis[today] + 1,
            [overdue]: initialKpis[overdue] + 12 });
        const fixed = probe('listing', { now, filter: { q: data.prefix } });
        assert.deepEqual(fixed, page1);
        assert.deepEqual(page2.summary, page1.summary);
        for (const [category, expectedCount, expectedRows] of [[upcoming, 2, [r.h1.id, r.h7.id]],
            [today, 1, [r.today.id]], [overdue, 12, expected.slice(0, 10)]]) {
            const filtered = await search({ q: data.prefix, klasifikasi: category });
            assert.equal(filtered.count, expectedCount);
            assert.deepEqual(ids(filtered), expectedRows);
            assert.deepEqual(filtered.summary, page1.summary);
        }
        assert.deepEqual(ids(await expect(get(api + '?klasifikasi=' + today + '&page=1')))
            .filter((id) => expected.includes(id)), [r.today.id]);
        const formatted = r.today.plate.replace(/^BM(\d+)([A-Z]+)$/, 'BM $1 $2');
        assert.equal(initial.pengingat.no_polisi, formatted);
        for (const q of [r.today.plate, formatted.toLowerCase(), 'merek fixture model %_!', '%_!', data.prefix + 'TODAY']) {
            const result = await search({ q });
            assert.deepEqual(ids(result), [r.today.id], q);
            assert.deepEqual(result.rows[0].riwayat, initial.riwayat);
        }
        for (const q of ['Identitas Snapshot', "' OR 1=1 --", 'Nopol tidak ada']) {
            const empty = await search({ q, page: 10 });
            assert.deepEqual(ids(empty), []);
            assert.deepEqual([empty.page, empty.lastPage, empty.count], [1, 1, 0]);
            assert.deepEqual(empty.summary, page1.summary);
        }
        console.log('[PASS] Cari nama/nopol/merek/model, wildcard literal, tiga filter, paginasi 10+5, urutan seri dan KPI global');

        const originalHistory = await history(r.today.id);
        assert.deepEqual(originalHistory.rows.map(({ id_pengingat }) => id_pengingat),
            [data.latest['last-tie'], data.latest['first-tie'], data.latest.older]);
        assert.deepEqual(initial.riwayat, { jumlah: 3, terakhir: {
            id_pengingat: data.latest['last-tie'], tanggal_kirim: originalHistory.rows[0].tanggal_kirim,
        } });
        const { no_whatsapp, pesan, keterangan, id_user } = originalHistory.rows[0];
        assert.deepEqual([no_whatsapp, pesan, keterangan, id_user],
            ['0812 0000 0000', 'Snapshot last-tie', 'Konfirmasi manual fixture', data.user]);
        assert.deepEqual((await detail(r.h7.id)).riwayat, { jumlah: 0, terakhir: null });
        assert.deepEqual(await history(r.h7.id), { id_jadwal: r.h7.id, rows: [] });
        assert.deepEqual(checksum(), beforeReads);

        const snapshot = probe('snapshot', { id: r.today.id, customer: r.today.customer, day: data.day });
        assert.deepEqual(snapshot.before, initial);
        assert.equal(snapshot.after.pengingat.no_whatsapp, '6281200000099');
        assert.equal(snapshot.after.riwayat.jumlah, 4);
        const savedHistory = await history(r.today.id);
        assert.deepEqual(savedHistory.rows.slice(1), originalHistory.rows);
        assert.equal(probe('phone', { customer: r.today.customer, phone: '0813-0000-0007' }), 1);
        const changed = await detail(r.today.id);
        assert.equal(changed.pengingat.no_whatsapp, '6281300000007');
        assert.equal(changed.pengingat.nama_pemilik_sekarang, data.prefix + 'Nama Terkini');
        assert.equal(changed.jadwal.nama_pelanggan_historis, initial.jadwal.nama_pelanggan_historis);
        assert.equal(changed.pengingat.tanggal_servis_terakhir, data.lastCompleted);
        assert.deepEqual(await history(r.today.id), savedHistory);
        assert.deepEqual(ids(await search({ q: data.prefix + 'Nama Terkini' })), [r.today.id]);
        assert.deepEqual(ids(await search({ q: data.prefix + 'today' })), []);

        const replacement = probe('replace', r.today);
        assert.equal((await detail(r.today.id)).jadwal.status, 'digantikan');
        assert.equal(eligibility(r.today), null);
        assert.ok(eligibility({ id: replacement.id_jadwal }));
        assert.deepEqual(await history(r.today.id), savedHistory);
        const replacementHistory = await history(replacement.id_jadwal);
        assert.equal(replacementHistory.rows[0].pesan, 'Snapshot jadwal pengganti');
        const transferred = probe('transfer', { vehicle: r.today.vehicle, owner: data.otherOwner });
        assert.equal(transferred.id_pelanggan, data.otherOwner);
        assert.equal(Number(transferred.is_active), 0);
        const customerPath = '/pelanggan/rekaman?id=' + r.today.customer;
        const master = await expect(get(customerPath));
        await expect(post('/pelanggan/status?id=' + r.today.customer, { active: false, version: master.version }, { method: 'PATCH' }));
        const afterChanges = checksum();
        assert.equal((await detail(replacement.id_jadwal)).jadwal.status, 'nonaktif');
        assert.equal(eligibility({ id: replacement.id_jadwal }), null);
        assert.equal((await detail(r.today.id)).pengingat, null);
        assert.deepEqual(await history(r.today.id), savedHistory);
        assert.deepEqual(await history(replacement.id_jadwal), replacementHistory);
        assert.deepEqual(ids(await search({ q: data.prefix + 'Nama Terkini' })), []);
        assert.deepEqual(checksum(), afterChanges);
        console.log('[PASS] Snapshot konsisten lintas koneksi, riwayat bertahan setelah perubahan master, supersesi dan transfer; checksum baca identik');

        assert.equal(probe('revoke-admin'), 1);
        for (const path of [api, detailPath(r.today.id), historyPath(r.today.id)]) await expect(get(path), 401);
        await search({}, 401);
        console.log('[PASS] Sesi administrator yang dicabut kehilangan akses ke semua rute pengingat');
    } finally {
        probe('cleanup');
    }
    assert.deepEqual(checksum(), baseline);
    console.log('[PASS] Pembersihan fixture pengingat mengembalikan checksum seluruh tabel di skema uji');
}
