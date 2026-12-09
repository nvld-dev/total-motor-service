import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { setTimeout as wait } from 'node:timers/promises';

const recordUrl = (id) => '/pelanggan/rekaman?id=' + id;
const statusUrl = (id) => '/pelanggan/status?id=' + id;
const key = () => randomBytes(16).toString('hex');
const pass = (message) => console.log('[PASS] ' + message);

export async function customerTests({ base, client, login, server, php, root, tag, username, password }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const fixtureArgs = (operation, id) => ['tests/customer-fixture.php', operation, tag, ...(id ? [String(id)] : [])];
    const fixture = (operation, id) => {
        const result = spawnSync(php, fixtureArgs(operation, id), { ...options, encoding: 'utf8' });
        assert.equal(result.status, 0, 'Fixture pelanggan ' + operation);
        return result.stdout.trim();
    };
    assert.equal(fixture('empty'), '0', 'Gunakan skema test dengan tabel pelanggan kosong.');
    const prefix = 'CP-' + tag + '-';

    const guest = client(base);
    const guestPage = await guest.request('/pelanggan');
    assert.equal(guestPage.status, 302);
    assert.equal(guestPage.headers.get('location'), '/login');
    const headers = { Accept: 'application/json' };
    for (const [url, method] of [
        ['/pelanggan', 'GET'], ['/pelanggan', 'POST'], ['/pelanggan/cari', 'POST'],
        [recordUrl(1), 'GET'], [recordUrl(1), 'PATCH'], [recordUrl(1), 'DELETE'], [statusUrl(1), 'PATCH'],
    ]) {
        assert.equal((await guest.request(url, { method, headers })).status, 401);
    }

    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const page = await agent.request('/pelanggan');
    assert.equal(page.status, 200);
    assert.equal(page.headers.get('cache-control'), 'no-store');
    assert.match(page.body, /Belum ada pelanggan/);
    assert.match(page.body, /Tambah Pelanggan/);
    const csrf = page.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);
    pass('Guest ditolak pada semua metode modul; admin dapat melihat empty state dan token sesi');

    const send = async (url, method = 'GET', data, token = csrf, origin = base, raw) => {
        const requestHeaders = { ...headers, Cookie: agent.cookie() };
        if (data !== undefined || raw !== undefined) requestHeaders['Content-Type'] = 'application/json';
        if (token) requestHeaders['X-CSRF-Token'] = token;
        const response = await fetch(origin + url, {
            method, headers: requestHeaders, redirect: 'manual', body: raw ?? JSON.stringify(data),
        });
        const json = response.headers.get('content-type')?.startsWith('application/json');
        return { status: response.status, body: json ? await response.json() : await response.text() };
    };
    const list = async (data = {}) => {
        const response = await send('/pelanggan/cari', 'POST', data);
        assert.equal(response.status, 200, JSON.stringify(response.body).slice(0, 200));
        return response.body.html;
    };
    const newData = (name, phone, extra = {}) => ({
        nama_pelanggan: prefix + name, no_whatsapp: phone, request_key: key(), ...extra,
    });
    const create = async (data) => {
        const response = await send('/pelanggan', 'POST', data);
        assert.equal(response.status, 201, JSON.stringify(response.body));
        return response.body.id;
    };
    const detail = async (id) => {
        const response = await send(recordUrl(id));
        assert.equal(response.status, 200, JSON.stringify(response.body));
        return response.body;
    };

    try {
        const valid = newData('Kontrol', '081234560001');
        for (const [url, method] of [
            ['/pelanggan', 'POST'], ['/pelanggan/cari', 'POST'], [recordUrl(1), 'PATCH'], [statusUrl(1), 'PATCH'], [recordUrl(1), 'DELETE'],
        ]) {
            for (const token of ['', 'salah']) {
                assert.equal((await send(url, method, valid, token)).status, 403);
            }
        }
        assert.equal((await send('/pelanggan', 'POST', undefined, csrf, base, '{"invalid"')).status, 400);
        assert.equal((await agent.request('/pelanggan', { method: 'PUT' })).status, 405);
        assert.equal((await send(recordUrl('0'))).status, 400);
        assert.equal((await send(recordUrl('2147483648'))).status, 400);
        assert.equal((await send('/pelanggan/rekaman?id[]=1')).status, 400);
        assert.equal((await send(recordUrl('2147483647'))).status, 404);
        for (const [field, value] of [
            ['nama_pelanggan', '  '], ['nama_pelanggan', 'x'.repeat(101)], ['nama_pelanggan', []],
            ['no_whatsapp', ''], ['no_whatsapp', '0812ABC'], ['no_whatsapp', '+1 202 555 0100'],
            ['no_whatsapp', '02112345678'], ['no_whatsapp', '080123456789'], ['alamat', 'kontrol\0'],
        ]) {
            const response = await send('/pelanggan', 'POST', { ...valid, [field]: value });
            assert.equal(response.status, 422);
            assert.ok(response.body.errors[field], field);
        }
        assert.equal(fixture('empty'), '0');
        pass('Validasi nama, WhatsApp, alamat, ID, JSON, metode, serta penolakan CSRF kosong dan salah');

        const replay = newData('Zulu-Rangkap', '6281234560001');
        const second = await server();
        const duplicates = await Promise.all([
            send('/pelanggan', 'POST', replay), send('/pelanggan', 'POST', replay, csrf, second),
        ]);
        assert.deepEqual(duplicates.map((response) => response.status).sort(), [200, 201]);
        assert.equal(duplicates[0].body.id, duplicates[1].body.id);
        const duplicateId = duplicates[0].body.id;
        const primary = await create(newData('Riwayat', '+62 (812) 3456-0001', { nama_pelanggan: ' ' + prefix + 'Riwayat   Bengkel ' }));
        const escaped = await create(newData('A <b>Fixture</b> & O\'Brien', '08 1234 560002', { alamat: '<i>Alamat</i>' }));
        for (const id of [duplicateId, primary]) {
            const data = await detail(id);
            assert.equal(data.no_whatsapp, '6281234560001');
            assert.equal(data.alamat, null);
            assert.equal(Number(data.is_active), 1);
            assert.match(data.html, /Belum ada kendaraan/);
        }
        assert.equal((await detail(primary)).nama_pelanggan, prefix + 'Riwayat Bengkel');
        assert.equal((await detail(escaped)).alamat, '<i>Alamat</i>');
        assert.match((await detail(escaped)).html, /&lt;i&gt;Alamat&lt;\/i&gt;/);
        pass('Format 08, 62, +62, trim nama, alamat opsional, status default dan replay request di dua proses');

        const filler = [];
        for (let index = 0; index < 9; index++) {
            filler.push(await create(newData('Data ' + index, '0812345610' + String(index).padStart(2, '0'))));
        }
        let html = await list();
        assert.match(html, /1–10 dari 12 pelanggan/);
        assert.doesNotMatch(html, /Zulu-Rangkap/);
        html = await list({ page: 2 });
        assert.match(html, /11–12 dari 12 pelanggan/);
        assert.match(html, /Zulu-Rangkap/);
        assert.match(await list({ page: '999' }), /11–12 dari 12 pelanggan/);
        assert.match(await list({ q: 'riwayat bengkel' }), /1–1 dari 1 pelanggan/);
        assert.match(await list({ q: '(0812) 3456-0001' }), /1–2 dari 2 pelanggan/);
        assert.match(await list({ q: '+62 81234560001' }), /1–2 dari 2 pelanggan/);
        assert.match(await list({ q: 'O\'Brien' }), /1–1 dari 1 pelanggan/);
        assert.match(await list({ q: '%_' }), /Pelanggan tidak ditemukan/);
        assert.match(await list({ q: "' OR '1'='1" }), /Pelanggan tidak ditemukan/);
        html = await list({ q: '<b>Fixture</b>' });
        assert.doesNotMatch(html, /<b>Fixture<\/b>/);
        assert.match(html, /&lt;b&gt;Fixture&lt;\/b&gt;/);
        assert.match((await agent.request('/pelanggan')).body, /1–10 dari 12 pelanggan/);
        pass('Daftar, summary, server-side pagination, reset, pencarian nama/WhatsApp, literal LIKE, metakarakter SQL dan escaping XSS');

        fixture('history', primary);
        fixture('transaction-only', escaped);
        const original = JSON.parse(fixture('snapshot', primary));
        assert.deepEqual(Object.values(original).map((rows) => rows.length), [1, 1, 1]);
        const linked = await detail(primary);
        assert.equal(linked.can_delete, false);
        assert.match(linked.html, /Merek Dummy Model Dummy 2022/);
        assert.match(linked.html, /Kendaraan Terkait \(1\)/);
        assert.match(linked.html, /Pengingat terkonfirmasi dari transaksi pelanggan<\/dt><dd>1/);
        assert.equal((await detail(escaped)).can_delete, false);
        const changes = { nama_pelanggan: prefix + 'Riwayat Baru', no_whatsapp: '081234560003', alamat: 'Alamat revisi' };
        assert.equal((await send(recordUrl(primary), 'PATCH', { ...changes, version: linked.version })).status, 200);
        const edited = await detail(primary);
        assert.equal(edited.nama_pelanggan, changes.nama_pelanggan);
        assert.equal(edited.no_whatsapp, '6281234560003');
        assert.equal(edited.alamat, changes.alamat);
        assert.equal((await send(recordUrl(primary), 'PATCH', { ...changes, version: linked.version })).status, 409);
        for (const id of [primary, escaped]) {
            const view = await detail(id);
            assert.equal((await send(recordUrl(id), 'DELETE', { version: view.version, confirmed: true })).status, 409);
        }

        assert.equal((await send(statusUrl(primary), 'PATCH', { active: false, version: edited.version })).status, 200);
        assert.equal((await send(statusUrl(primary), 'PATCH', { active: false, version: edited.version })).status, 200);
        assert.equal((await send(recordUrl(primary), 'PATCH', { ...changes, version: edited.version })).status, 409);
        const inactive = await detail(primary);
        assert.equal(Number(inactive.is_active), 0);
        assert.match(await list({ status: 'nonaktif', q: 'Riwayat' }), /1–1 dari 1 pelanggan/);
        assert.match(await list({ status: 'aktif', q: 'Riwayat' }), /Pelanggan tidak ditemukan/);
        assert.match(await list({ status: 'aktif' }), /1–10 dari 11 pelanggan/);
        html = await list({ status: 'nonaktif' });
        assert.match(html, /Pelanggan Nonaktif[\s\S]*?<p class="kpi-value">1<\/p>/);
        assert.match(html, /Total Pelanggan[\s\S]*?<p class="kpi-value">12<\/p>/);
        assert.equal((await send(statusUrl(primary), 'PATCH', { active: true, version: inactive.version })).status, 200);
        assert.equal(Number((await detail(primary)).is_active), 1);
        assert.deepEqual(JSON.parse(fixture('snapshot', primary)), original);
        pass('Detail kendaraan/riwayat, edit, status & filter, konflik data lama dan snapshot historis identik');

        const deletable = await detail(duplicateId);
        assert.equal(deletable.can_delete, true);
        assert.equal((await send(recordUrl(duplicateId), 'DELETE', { version: deletable.version })).status, 422);
        assert.equal((await send(recordUrl(duplicateId), 'DELETE', { version: deletable.version, confirmed: true })).status, 200);
        assert.equal((await send(recordUrl(duplicateId))).status, 404);
        assert.equal((await send(recordUrl(duplicateId), 'PATCH', { ...changes, version: deletable.version })).status, 404);
        assert.match(await list({ page: 99 }), /11–11 dari 11 pelanggan/);
        const lastFiller = filler.at(-1);
        assert.equal((await send(recordUrl(lastFiller), 'DELETE', {
            version: (await detail(lastFiller)).version, confirmed: true,
        })).status, 200);
        assert.match(await list({ page: 2 }), /1–10 dari 10 pelanggan/);
        await create(newData('Data 8', '081234561008'));
        pass('Konfirmasi wajib, hapus pelanggan bebas referensi, detail/edit 404, dan penyesuaian halaman');

        const raceId = await create(newData('Uji Konkurensi', '081234560004'));
        const { version } = await detail(raceId);
        const holder = spawn(php, fixtureArgs('hold-reference', raceId), { ...options, stdio: ['pipe', 'pipe', 'ignore'] });
        const closed = once(holder, 'close');
        try {
            const [ready] = await Promise.race([once(holder.stdout, 'data'), closed]);
            assert.equal(String(ready).trim(), 'READY');
            let response;
            const deleting = send(recordUrl(raceId), 'DELETE', { confirmed: true, version }, csrf, second)
                .then((result) => { response = result; });
            await wait(250);
            assert.equal(response, undefined, 'Penghapusan menunggu foreign key dari transaksi lain.');
            holder.stdin.end('COMMIT\n');
            assert.equal((await closed)[0], 0);
            await deleting;
            assert.equal(response.status, 409);
            assert.match(response.body.message, /Gunakan status Nonaktif/);
            assert.equal((await detail(raceId)).can_delete, false);
        } finally {
            if (holder.exitCode === null) holder.kill();
            await closed;
        }
        pass('Penghapusan menunggu insert kendaraan yang belum commit dan ditolak setelah referensi tersimpan');

        const broken = await send('/pelanggan', 'GET', undefined, csrf, await server({ DB_TEST_PORT: '1' }));
        assert.equal(broken.status, 500);
        assert.equal(broken.body.trim(), 'Terjadi kesalahan internal.');
        pass('Gangguan database menghasilkan 500 generik');

        if (process.argv.includes('--browser')) {
            const { customerBrowserTests } = await import('./customer-browser.mjs');
            await customerBrowserTests(base, { username, password, prefix });
        }
    } finally {
        fixture('cleanup');
        assert.equal(fixture('empty'), '0');
    }
    pass('Fixture pelanggan, kendaraan, transaksi dan pengingat dibersihkan di skema test');
}
