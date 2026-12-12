import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { setTimeout as wait } from 'node:timers/promises';

const path = '/suku-cadang';
const record = (id) => `${path}/rekaman?id=${id}`;
const status = (id) => `${path}/status?id=${id}`;
const key = () => randomBytes(16).toString('hex');
const pass = (message) => console.log('[PASS] ' + message);
const total = (html, label, value) => assert.match(html, new RegExp(`${label}</span></h3>[\\s\\S]*?<p class="kpi-value">${value}</p>`));

export async function sparepartTests({ base, client, login, server, php, root, tag, username, password }) {
    const prefix = 'SP-' + tag.toUpperCase() + '-';
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const args = (name, ...values) => ['tests/sparepart-fixture.php', name, tag, ...values.map(String)];
    const fixture = (name, ...values) => {
        const process = spawnSync(php, args(name, ...values), { ...options, encoding: 'utf8', timeout: 12000 });
        assert.equal(process.status, 0, name + ': ' + process.stderr);
        return process.stdout.trim() ? JSON.parse(process.stdout) : null;
    };
    const holders = new Set();
    async function hold(name, ...values) {
        const child = spawn(php, args(name, ...values), { ...options, stdio: ['pipe', 'pipe', 'inherit'] });
        const closed = once(child, 'close');
        holders.add(child);
        const ready = await Promise.race([
            once(child.stdout, 'data').then(([chunk]) => chunk.toString().trim()),
            closed.then(() => 'CLOSED'),
            wait(5000, 'TIMEOUT', { ref: false }),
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
        const page = await agent.request(authenticated ? path : '/login');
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
    const expect = async (promise, code) => {
        const response = await promise;
        assert.equal(response.status, code, JSON.stringify(response.data));
        return response.data;
    };
    const snapshot = (id) => fixture('snapshot', id);
    const newPart = (suffix, fields = {}) => ({
        kode_sparepart: prefix + suffix, nama_sparepart: `Suku Cadang Dummy ${suffix}`, kategori: 'Filter Dummy',
        satuan: 'pcs', harga_jual: '57500', request_key: key(), ...fields,
    });
    const identity = ({ kode_sparepart, nama_sparepart, kategori, satuan, version }) => ({
        kode_sparepart, nama_sparepart, kategori, satuan, version,
    });
    const initial = fixture('counts');
    assert.deepEqual(initial, { parts: 0, mutations: 0, batches: 0, allocations: 0, prices: 0, items: 0 });

    try {
        const guest = client(base);
        const redirect = await guest.request(path);
        assert.equal(redirect.status, 302);
        assert.equal(redirect.headers.get('location'), '/login');
        const anonymous = await session(base, false);
        for (const [url, method] of [
            [path, 'GET'], [path, 'POST'], [path + '/cari', 'POST'], [record(1), 'GET'], [record(1), 'PATCH'],
            [record(1), 'DELETE'], [status(1), 'PATCH'],
        ]) {
            await expect(anonymous(url, method, method === 'GET' ? undefined : {}), 401);
        }
        const send = await session(base);
        const other = await session(await server());
        const list = async (filters = {}) => (await expect(send(path + '/cari', 'POST', filters), 200)).html;
        const detail = (id) => expect(send(record(id)), 200);
        const create = async (suffix, fields) => (await expect(send(path, 'POST', newPart(suffix, fields)), 201)).id;
        const empty = (await expect(send(path), 200)).html;
        assert.match(empty, /Belum ada suku cadang/);
        assert.match(empty, /Semua SKU/);
        total(empty, 'Total Suku Cadang', 0);
        pass('Guest ditolak pada semua rute dan administrator melihat empty state dari MySQL');

        for (const [field, value] of [
            ['kode_sparepart', '   '], ['kode_sparepart', 'A'.repeat(51)], ['nama_sparepart', ''], ['satuan', []],
            ['satuan', ''], ['kategori', 'X'.repeat(51)], ['harga_jual', ''], ['harga_jual', '-1'],
            ['harga_jual', '10000000000000'], ['harga_jual', '9999999999999.50'], ['harga_jual', 5.55],
        ]) {
            const rejected = await expect(send(path, 'POST', newPart('INVALID', { [field]: value })), 422);
            assert.ok(rejected.errors[field]);
        }
        const payload = newPart('BASE', { kode_sparepart: `  ${prefix.toLowerCase()}base  `, kategori: '', harga_jual: '57500.50' });
        const [a, b] = await Promise.all([send(path, 'POST', payload), send(path, 'POST', payload)]);
        assert.deepEqual([a.status, b.status].sort(), [200, 201]);
        assert.equal(a.data.id, b.data.id);
        const id = a.data.id;
        const before = snapshot(id);
        assert.deepEqual(before, {
            part: { id_sparepart: id, kode_sparepart: prefix + 'BASE', nama_sparepart: 'Suku Cadang Dummy BASE',
                kategori: null, harga_beli: '0.00', harga_jual: '57501.00', stok: 0, satuan: 'pcs', is_active: 1 },
            mutations: [], batches: [], allocations: [], prices: [], items: [],
        });
        await expect(send(path, 'POST', { ...payload, nama_sparepart: 'Permintaan berbeda' }), 409);
        assert.ok((await expect(send(path, 'POST', newPart('BASE')), 422)).errors.kode_sparepart);
        fixture('legacy-code');
        assert.ok((await expect(send(path, 'POST', newPart('LEGACY')), 422)).errors.kode_sparepart);
        const releaseCode = await hold('hold-code');
        let pendingCode = true;
        const duplicate = other(path, 'POST', newPart('UNIQUE', { kode_sparepart: ` ${prefix.toLowerCase()}unique ` }))
            .finally(() => { pendingCode = false; });
        await wait(300);
        assert.ok(pendingCode, 'INSERT menunggu indeks UNIQUE pada koneksi lain');
        await releaseCode();
        assert.ok((await expect(duplicate, 422)).errors.kode_sparepart);
        const max = await create('MAX', { harga_jual: '9999999999999.49' });
        assert.equal(snapshot(max).part.harga_jual, '9999999999999.00');
        assert.match((await detail(max)).html, /Rp9\.999\.999\.999\.999/);
        pass('Validasi wajib, kategori opsional, batas DECIMAL, pembulatan, kode unik normal dan lama, serta submit ganda');

        const part = await detail(id);
        assert.match(part.html, /Belum ada penerimaan stok tercatat/);
        assert.match(part.html, /Rp57\.501/);
        assert.match(part.html, />Habis</);
        assert.match(part.html, />Aktif</);
        const renamed = identity({ ...part, kode_sparepart: prefix.toLowerCase() + 'edit', nama_sparepart: 'Oli Dummy <strong>', satuan: 'liter' });
        await expect(send(record(id), 'PATCH', renamed), 200);
        await expect(send(record(id), 'PATCH', renamed), 409);
        const after = snapshot(id);
        assert.equal(after.part.stok, before.part.stok);
        assert.equal(after.part.harga_beli, before.part.harga_beli);
        assert.equal(after.part.harga_jual, before.part.harga_jual);
        assert.equal(after.part.satuan, 'liter');
        assert.match((await detail(id)).html, /Oli Dummy &lt;strong&gt;/);
        assert.doesNotMatch((await detail(id)).html, /<strong>/);
        assert.match(await list({ q: prefix.toLowerCase() + 'edit' }), /Oli Dummy &lt;strong&gt;/);
        assert.match(await list({ q: 'Oli Dummy' }), /Oli Dummy &lt;strong&gt;/);
        for (const forbidden of ['stok', 'harga_beli', 'harga_jual', 'is_active', 'id_sparepart']) {
            await expect(send(record(id), 'PATCH', { ...identity(await detail(id)), [forbidden]: 5000 }), 422);
        }
        for (const forbidden of ['stok', 'harga_beli', 'is_active', 'id_sparepart']) {
            await expect(send(path, 'POST', newPart('MANIPULATION', { [forbidden]: 2 })), 422);
        }
        assert.deepEqual(snapshot(id), after);

        const one = await create('STOCK1', { kategori: 'Kampas Dummy' });
        const five = await create('STOCK5');
        const six = await create('STOCK6');
        const depleted = await create('DEPLETED');
        const item = await create('SALE');
        const history = await create('PRICE');
        fixture('receive', one, 1);
        fixture('receive', five, 5, '0.00');
        fixture('receive', six, 6);
        fixture('deplete', depleted, 0);
        fixture('sale', item);
        fixture('price', history);
        for (const [partId, qty, label] of [[id, 0, 'Habis'], [one, 1, 'Menipis'], [five, 5, 'Menipis'], [six, 6, 'Tersedia'], [depleted, 0, 'Habis']]) {
            assert.match((await detail(partId)).html, new RegExp(`>${label}<`));
            const inventory = snapshot(partId);
            assert.equal(inventory.part.stok, qty);
            assert.equal(inventory.batches.reduce((sum, batch) => sum + batch.jumlah_sisa, 0), qty);
        }
        assert.match((await detail(five)).html, /Rp0/);
        assert.doesNotMatch((await detail(five)).html, /Belum ada penerimaan stok/);
        assert.match((await detail(six)).html, /Batch stok/);
        const saleBefore = snapshot(item);
        const soldPart = await detail(item);
        const saleEdit = { ...identity(soldPart), nama_sparepart: 'Nama master yang baru' };
        assert.ok((await expect(send(record(item), 'PATCH', { ...saleEdit, satuan: 'boks' }), 422)).errors.satuan);
        const mutationPart = await detail(depleted);
        assert.ok((await expect(send(record(depleted), 'PATCH', { ...identity(mutationPart), satuan: 'boks' }), 422)).errors.satuan);
        await expect(send(record(item), 'PATCH', saleEdit), 200);
        assert.deepEqual(snapshot(item).items, saleBefore.items);
        pass('Stok master nol, tanpa batch/mutasi fiktif, saldo 0/1/5/6 konsisten, atribut terlindungi dan snapshot tetap');

        const beforeInactive = snapshot(six);
        await expect(send(status(six), 'PATCH', { active: false, version: (await detail(six)).version }), 200);
        assert.deepEqual(snapshot(six), { ...beforeInactive, part: { ...beforeInactive.part, is_active: 0 } });
        assert.match(await list({ status: 'nonaktif', stok: 'tersedia' }), /Suku Cadang Dummy STOCK6/);
        assert.match(await list({ status: 'aktif', stok: 'tersedia' }), /Suku cadang tidak ditemukan/);
        const summary = await list({ kategori: 'Kampas Dummy', stok: 'menipis', status: 'aktif' });
        assert.match(summary, /1–1 dari 1 suku cadang/);
        assert.match(summary, /Suku Cadang Dummy STOCK1/);
        assert.doesNotMatch(summary, /Suku Cadang Dummy STOCK5/);
        total(summary, 'Total Suku Cadang', 10);
        total(summary, 'Stok Menipis', 2);
        total(summary, 'Stok Tersedia', 0);
        total(summary, 'Stok Habis', 7);
        await expect(send(status(six), 'PATCH', { active: true, version: (await detail(six)).version }), 200);
        assert.deepEqual(snapshot(six), beforeInactive);
        const depletedBefore = snapshot(depleted);
        await expect(send(status(depleted), 'PATCH', { active: false, version: (await detail(depleted)).version }), 200);
        assert.deepEqual(snapshot(depleted), { ...depletedBefore, part: { ...depletedBefore.part, is_active: 0 } });
        for (const blocked of [depleted, item, history, one]) {
            const protectedPart = await detail(blocked);
            assert.equal(protectedPart.can_delete, false);
            assert.match(protectedPart.html, /Gunakan status Nonaktif/);
            await expect(send(record(blocked), 'DELETE', { version: protectedPart.version, confirmed: true }), 409);
        }
        const available = await detail(max);
        await expect(send(record(max), 'DELETE', { version: available.version }), 422);
        const deleting = { version: available.version, confirmed: true };
        const deletes = await Promise.all([send(record(max), 'DELETE', deleting), other(record(max), 'DELETE', deleting)]);
        assert.deepEqual(deletes.map((result) => result.status).sort(), [200, 404]);
        const raced = await create('REFERENCE');
        const racedVersion = (await detail(raced)).version;
        const releaseReference = await hold('hold-reference', raced);
        let pendingDelete = true;
        const deletingWithReference = other(record(raced), 'DELETE', { version: racedVersion, confirmed: true })
            .finally(() => { pendingDelete = false; });
        await wait(300);
        assert.ok(pendingDelete, 'DELETE menunggu kunci FK dari koneksi lain');
        await releaseReference();
        await expect(deletingWithReference, 409);
        assert.equal(snapshot(raced).items.length, 1);
        pass('Aktivasi, penonaktifan dengan saldo dan alokasi, hapus aman serta proteksi tiga referensi dan konkurensi FK');

        for (let index = 0; index < 12; index++) await create('PAGE' + String(index).padStart(2, '0'), { kategori: 'Paginasi Dummy' });
        const filtered = { kategori: 'Paginasi Dummy', q: 'dummy page', status: 'aktif', stok: 'habis' };
        const first = await list(filtered);
        const last = await list({ ...filtered, page: 999 });
        assert.match(first, /1–10 dari 12 suku cadang/);
        assert.match(last, /11–12 dari 12 suku cadang/);
        assert.equal((first.match(/<tr data-record/g) ?? []).length, 10);
        assert.equal((last.match(/<tr data-record/g) ?? []).length, 2);
        assert.match(first, /href="\/suku-cadang">Reset Filter/);
        assert.match(await list(), /1–10 dari 22 suku cadang/);
        assert.match(await list({ q: "' OR 1=1 --" }), /Suku cadang tidak ditemukan/);
        assert.match(await list({ q: '%_' }), /Suku cadang tidak ditemukan/);
        for (const bad of ['abc', 0, 2147483648, '1.0']) await expect(send(record(bad)), 400);
        await expect(send(path + '/rekaman?id[]=1'), 400);
        await expect(send(record(2147483647)), 404);
        for (const [url, method] of [[path, 'POST'], [path + '/cari', 'POST'], [record(id), 'PATCH'], [record(id), 'DELETE'], [status(id), 'PATCH']]) {
            await expect(send(url, method, {}, ''), 403);
            await expect(send(url, method, {}, 'salah'), 403);
        }
        await expect(send(path, 'PUT', {}), 405);
        await expect(send(path + '/cari'), 405);
        await expect(send(path, 'POST', undefined, undefined, '{'), 400);
        await expect(send(path, 'POST', []), 400);
        await expect(send(status(id), 'PATCH', { active: 'false', version: (await detail(id)).version }), 422);
        await expect(send(status(id), 'PATCH', { active: true, stok: 9, version: (await detail(id)).version }), 422);
        await expect(send(record(id), 'DELETE', { confirmed: true, stok: 0, version: (await detail(id)).version }), 422);
        pass('Filter kombinasi, pencarian literal, 10 baris per halaman, reset, CSRF, escaping, metode/ID/JSON invalid dan mass assignment');

        if (process.argv.includes('--browser')) {
            const { sparepartBrowserTests } = await import('./sparepart-browser.mjs');
            await sparepartBrowserTests(base, { username, password, prefix });
        }
    } finally {
        await Promise.all([...holders].map(async (child) => {
            const closed = once(child, 'close');
            child.kill();
            await closed;
        }));
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), initial, 'Fixture dibersihkan dari skema uji');
        pass('Fixture suku cadang, mutasi, batch, alokasi, transaksi dan harga dibersihkan dari skema uji');
    }
}
