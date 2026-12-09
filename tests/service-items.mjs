import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { setTimeout as wait } from 'node:timers/promises';

const route = '/jasa-servis';
const record = (id) => route + '/rekaman?id=' + id;
const status = (id) => route + '/status?id=' + id;
const key = () => randomBytes(16).toString('hex');

export async function serviceItemTests({ base, client, login, server, php, root, tag, username, password }) {
    const prefix = 'JS-' + tag + '-';
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const args = (operation, ...values) => ['tests/service-item-fixture.php', operation, tag, ...values.map(String)];
    const fixture = (operation, ...values) => {
        const result = spawnSync(php, args(operation, ...values), { ...options, encoding: 'utf8', timeout: 10000 });
        assert.equal(result.status, 0, operation + ': ' + result.stderr);
        return JSON.parse(result.stdout);
    };

    const before = fixture('counts');
    assert.equal(before.items, 0, 'Tabel jasa pada skema uji harus kosong untuk skenario empty state.');
    const guest = client(base);
    assert.equal((await guest.request(route)).headers.get('location'), '/login');
    for (const [method, endpoint] of [['GET', record(1)], ['POST', route], ['POST', route + '/cari'],
        ['PATCH', status(1)], ['PATCH', record(1)], ['DELETE', record(1)]]) {
        assert.equal((await guest.request(endpoint, { method, headers: { Accept: 'application/json' } })).status, 401);
    }

    const admin = client(base);
    assert.equal((await login(admin)).status, 303);
    const listing = await admin.request(route);
    assert.equal(listing.status, 200);
    assert.match(listing.body, /Belum ada jasa servis/);
    const csrf = listing.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)[1];
    const request = async (method, endpoint, data, expected, agent = admin, token = csrf) => {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
        if (token) headers['X-CSRF-Token'] = token;
        const result = await agent.request(endpoint, { method, headers, body: JSON.stringify(data) });
        assert.equal(result.status, expected, method + ' ' + endpoint + ': ' + result.body.slice(0, 250));
        return JSON.parse(result.body);
    };
    const search = async (filters) => (await request('POST', route + '/cari', filters, 200)).html;
    const detail = (id) => request('GET', record(id), undefined, 200);
    const create = (name, price = '75000') => request('POST', route, {
        nama_jasa: prefix + name, harga: price, request_key: key(),
    }, 201);

    let holder;
    let closed;
    try {
        const valid = { nama_jasa: prefix + '   Tune   Up   ', harga: '75000.50', request_key: key() };
        for (const endpoint of [route, route + '/cari']) {
            await request('POST', endpoint, valid, 403, admin, null);
            await request('POST', endpoint, valid, 403, admin, '0'.repeat(64));
        }
        await request('PATCH', status(1), {}, 403, admin, null);
        await request('DELETE', record(1), {}, 403, admin, '0'.repeat(64));

        for (const [field, invalid] of [['nama_jasa', '  '], ['nama_jasa', 'é'.repeat(101)],
            ['harga', ''], ['harga', '-1'], ['harga', '10000000000000'], ['harga', '9999999999999.50'],
            ['harga', 3.25], ['harga', ['3']]]) {
            const result = await request('POST', route, { ...valid, [field]: invalid }, 422);
            assert.ok(result.errors[field]);
        }
        await request('POST', route, { ...valid, is_active: false }, 422);

        const secondBase = await server();
        const peer = client(secondBase, admin.cookie());
        const [first, replay] = await Promise.all(
            [admin, peer].map(async (agent) => {
                const result = await agent.request(route, {
                    method: 'POST', body: JSON.stringify(valid),
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                });
                return { status: result.status, ...JSON.parse(result.body) };
            }),
        );
        assert.deepEqual([first.status, replay.status].sort(), [200, 201]);
        assert.equal(first.id, replay.id);
        await request('POST', route, { ...valid, harga: '4' }, 409);
        const state = await detail(first.id);
        assert.equal(state.nama_jasa, prefix + ' Tune Up');
        assert.equal(state.harga, '75001.00');
        assert.equal(state.is_active, 1);
        assert.equal(state.transactions, 0);
        assert.match(state.html, /Rp75\.001/);
        for (const id of ['0', '-1', '1e2', '2147483648', '1%20OR%201=1']) await request('GET', record(id), undefined, 400);
        await request('GET', record(2147483647), undefined, 404);
        console.log('[PASS] Autentikasi, CSRF, empty state, validasi, ID, detail, dan submit ganda lintas server');

        const legacyId = fixture('legacy');
        const legacy = await detail(legacyId);
        assert.match(legacy.html, /Rp4,50/);
        await request('PATCH', record(legacyId), { nama_jasa: prefix + 'Legacy Edit', harga: legacy.harga, version: legacy.version }, 200);
        assert.equal((await detail(legacyId)).harga, '4.50');

        const safe = await create('Aman', '0');
        const duplicate = await create('Aman', '9999999999999');
        assert.equal((await detail(duplicate.id)).harga, '9999999999999.00');
        const safeState = await detail(safe.id);
        await request('DELETE', record(safe.id), { version: safeState.version }, 422);
        await request('DELETE', record(safe.id), { version: safeState.version, confirmed: true }, 200);
        await request('GET', record(safe.id), undefined, 404);

        const payload = '<img src=x onerror=alert(1)>';
        const xss = await create(payload);
        assert.doesNotMatch((await detail(xss.id)).html, /<img/);
        const escaped = await search({ q: payload });
        assert.match(escaped, /&lt;img/);
        assert.doesNotMatch(escaped, /<img src=x/);
        for (const q of ["%' OR 1=1 --", '%', '_']) assert.match(await search({ q }), /0 jasa servis/);
        for (let index = 1; index <= 12; index += 1) await create('Dummy Page ' + String(index).padStart(2, '0'));
        assert.match(await search({ q: 'Dummy Page', status: 'aktif' }), /1–10 dari 12 jasa servis/);
        assert.match(await search({ q: 'Dummy Page', page: 2 }), /11–12 dari 12 jasa servis/);
        assert.match(await search({ q: 'Dummy Page', page: 100 }), /11–12 dari 12 jasa servis/);
        assert.match(await search({ q: 'Dummy Page', status: 'nonaktif' }), /0 jasa servis/);
        assert.match(await search({}), /1–10 dari 16 jasa servis/);
        console.log('[PASS] Pencarian literal, SQL injection, XSS, filter, reset, paginasi, harga lama dan hapus aman');

        holder = spawn(php, args('hold-reference', first.id), { ...options, stdio: ['pipe', 'pipe', 'inherit'] });
        closed = once(holder, 'close');
        const [ready] = await Promise.race([
            once(holder.stdout, 'data'),
            closed.then(([code]) => { throw new Error('Fixture konkurensi berhenti sebelum siap: ' + code); }),
        ]);
        assert.match(ready.toString(), /READY/);
        let settled = false;
        const pending = request('DELETE', record(first.id), { version: state.version, confirmed: true }, 409)
            .finally(() => { settled = true; });
        await wait(450);
        const waitedForReference = !settled;
        holder.stdin.end('RELEASE\n');
        assert.equal((await closed)[0], 0);
        assert.match((await pending).message, /Nonaktif/);
        assert.ok(waitedForReference);

        const history = fixture('snapshot', first.id);
        assert.equal(history.length, 2);
        assert.equal(history[0].harga, state.harga);
        assert.equal(history[0].nama_item, state.nama_jasa);
        assert.equal((await detail(first.id)).transactions, 1);
        const changed = { nama_jasa: prefix + 'Tune Up Baru', harga: '12345.49', version: state.version };
        const race = await Promise.all([admin, peer].map((agent) => agent.request(record(first.id), {
            method: 'PATCH', body: JSON.stringify(changed),
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        })));
        assert.deepEqual(race.map((result) => result.status).sort(), [200, 409]);
        const updated = await detail(first.id);
        assert.equal(updated.harga, '12345.00');
        assert.equal(updated.nama_jasa, changed.nama_jasa);
        assert.equal(updated.can_delete, false);
        await request('PATCH', status(first.id), { active: false, version: updated.version }, 200);
        const inactive = await detail(first.id);
        assert.equal(inactive.is_active, 0);
        assert.match(await search({ status: 'nonaktif' }), /1–1 dari 1 jasa servis/);
        await request('PATCH', status(first.id), { active: true, version: inactive.version }, 200);
        assert.equal((await detail(first.id)).is_active, 1);
        assert.deepEqual(fixture('snapshot', first.id), history);
        assert.equal(fixture('counts').prices, before.prices);
        console.log('[PASS] Referensi bersamaan memblokir hapus, edit konflik, status dan snapshot historis');

        if (process.argv.includes('--browser')) {
            const { serviceItemBrowserTests } = await import('./service-item-browser.mjs');
            await serviceItemBrowserTests(base, { username, password, prefix });
        }
    } finally {
        if (holder && holder.exitCode === null) {
            holder.stdin.destroy();
            await closed;
        }
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), before);
        console.log('[PASS] Fixture jasa dan transaksi dibersihkan di skema test');
    }
}
