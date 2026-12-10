import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { setTimeout as wait } from 'node:timers/promises';

export async function priceTests({ base, client, login, server, php, root, tag, username, password }) {
    const path = '/pengelolaan-harga';
    const prefix = 'INV-' + tag.toUpperCase() + '-';
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const args = (op, ...values) => ['tests/inventory-fixture.php', op, tag, ...values.map(String)];
    function fixture(op, ...values) {
        const result = spawnSync(php, args(op, ...values), { ...options, encoding: 'utf8' });
        assert.equal(result.status, 0, op + ': ' + result.stderr);
        return result.stdout ? JSON.parse(result.stdout) : undefined;
    }

    async function expect(promise, status) {
        const response = await promise;
        assert.equal(response.status, status, response.body.slice(0, 320));
        return response.headers.get('content-type').startsWith('application/json') ? JSON.parse(response.body) : response.body;
    }

    const json = { Accept: 'application/json', 'Content-Type': 'application/json' };
    const send = (agent, headers) => (url, data, method = data === undefined ? 'GET' : 'POST') => agent.request(url, {
        method, headers, body: JSON.stringify(data),
    });
    async function authenticate(at) {
        const agent = client(at);
        await expect(login(agent), 303);
        const html = await expect(agent.request(path), 200);
        assert.match(html, /id="price-edit-dialog"/);
        assert.match(html, /<\/html>/);
        const csrf = html.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        const headers = { ...json, 'X-CSRF-Token': csrf };
        return { agent, headers, request: send(agent, headers) };
    }

    const initial = fixture('counts');
    try {
        const guest = client(base);
        await expect(guest.request(path), 302);
        await expect(guest.request(path + '/riwayat'), 302);
        await expect(send(guest, json)(path + '/rekaman?id=1', {}, 'PATCH'), 401);
        await expect(send(guest, json)(path + '/formulir?id=1', {}), 401);

        const { agent, headers, request } = await authenticate(base);
        const other = (await authenticate(await server())).request;
        const sku = fixture('create', 'BASE');
        const inactive = fixture('create', 'INACTIVE');
        const unknown = fixture('create', 'UNKNOWN');
        const zero = fixture('create', 'FREE');
        const browserSku = fixture('create', 'BROWSER');
        fixture('price-category', sku);
        for (let index = 0; index < 10; index++) fixture('create', 'PAGE-' + index);
        const form = (id, requester = request, status = 200) => expect(requester(path + '/formulir?id=' + id, {}), status);
        const save = (id, data, status = 200, requester = request) => expect(requester(path + '/rekaman?id=' + id, data, 'PATCH'), status);
        const edit = (record, harga_jual, extra = {}) => ({
            version: record.version, request_key: record.request_key, harga_jual, ...extra,
        });
        const detail = async (id) => (await expect(request(path + '/rekaman?id=' + id), 200)).html;
        const list = async (filters, history = false) => (await expect(request(path + (history ? '/riwayat/cari' : '/cari'), filters), 200)).html;

        await expect(send(agent, json)(path + '/rekaman?id=' + sku, {}, 'PATCH'), 403);
        await expect(send(agent, { ...json, 'X-CSRF-Token': '0'.repeat(64) })(path + '/formulir?id=' + sku, {}), 403);
        for (const route of ['/rekaman?id[]=1', '/riwayat/rekaman?id=1%20OR%201%3D1']) await expect(request(path + route), 400);
        await expect(request(path + '/rekaman?id=2147483647'), 404);
        await expect(request(path + '/riwayat/rekaman?id=2147483647'), 404);
        await expect(request(path + '/riwayat/cari', { awal: '2025-02-30' }), 422);
        await expect(request(path + '/riwayat/cari', { awal: '2025-03-01', akhir: '2025-02-01' }), 422);
        await expect(request(path + '/riwayat/rekaman?id=1', {}, 'DELETE'), 405);
        const firstPage = await list({ q: prefix });
        const kpis = (html) => Array.from(html.matchAll(/class="kpi-value">([0-9.]+)</g), (match) => Number(match[1].replaceAll('.', '')));
        const beforeKpis = kpis(firstPage);
        assert.equal(beforeKpis.length, 4);
        assert.match(firstPage, /1–10 dari 15 hasil/);
        assert.match(await list({ q: prefix, page: 2 }), /11–15 dari 15 hasil/);
        assert.match(await list({ q: prefix, status: 'nonaktif' }), /1–1 dari 1 hasil/);
        assert.match(await list({ q: 'Dummy BASE', kategori: 'Uji Harga ' + tag.slice(0, 8) }), /1–1 dari 1 hasil/);
        assert.match(await list({ q: "' OR 1=1 -- %" }), /0 hasil/);
        assert.match(await list({ q: prefix, status: 'nonaktif' }), /INACTIVE/);
        assert.match(await detail(unknown), /Belum tersedia/);
        assert.match(await detail(unknown), /Belum ada riwayat perubahan harga/);
        await form(inactive, request, 409);
        const unknownForm = await form(unknown);
        assert.equal(unknownForm.biaya_tersedia, null);
        for (const input of ['', '-1', '10000000000000', '9999999999999.50', 2.5, []]) {
            assert.ok((await save(unknown, edit(unknownForm, input), 422)).errors.harga_jual);
        }
        for (const extra of [{ harga_beli: 1 }, { stok: 99 }, { harga_modal: 2 }, { id_user: 1 }, { jenis: 'beli' }]) {
            await save(unknown, edit(unknownForm, '1', extra), 422);
        }
        assert.equal((await save(unknown, edit(unknownForm, '80000'))).id, null);
        assert.deepEqual(fixture('snapshot', unknown).prices, []);
        const unknownZero = await form(unknown);
        const zeroSale = await save(unknown, edit(unknownZero, '0'));
        assert.ok(zeroSale.id);
        await save(unknown, edit(unknownZero, '1'), 409);
        assert.match(await detail(unknown), /Rp0/);

        async function receive(id, price, date, requester = request, source = 'pembelian') {
            const receipt = await expect(requester('/persediaan/formulir', {}), 200);
            return expect(requester('/persediaan', {
                ...receipt, id_sparepart: id, jumlah: 3, harga_beli: price, tanggal: date,
                sumber_mutasi: source, metode_pembayaran: source === 'pembelian' ? 'tunai' : '',
            }), 201);
        }
        const opening = await receive(sku, '50000', '2025-04-01T08:00', request, 'stok_awal');
        assert.equal((await form(sku)).biaya_tersedia, '50000.00');
        await receive(sku, '60000', '2025-04-10T08:00');
        await receive(sku, '58000', '2025-04-08T08:00');
        await receive(sku, '62000', '2025-04-10T08:00');
        const record = await form(sku);
        assert.equal(record.biaya_tersedia, '62000.00');
        fixture('legacy', zero, '12.34');
        assert.equal((await form(zero)).biaya_tersedia, '12.34');
        await receive(zero, '0', '2025-04-10T08:00');
        assert.equal((await form(zero)).biaya_tersedia, '0.00');

        const issue = await expect(request('/persediaan/keluar/formulir', {}), 200);
        const estimate = await expect(request('/persediaan/keluar/estimasi', { id_sparepart: sku, jumlah: 1 }), 200);
        await expect(request('/persediaan/keluar', {
            ...issue, id_sparepart: sku, jumlah: 1, keterangan: 'Dummy harga', estimasi: estimate.fingerprint,
        }), 201);
        const snapshot = fixture('snapshot', sku);
        const sale = fixture('price-sale-snapshot', sku);
        fixture('price-fail', sku);
        assert.deepEqual(fixture('snapshot', sku), snapshot);

        assert.ok((await save(sku, edit(record, '45999.50'), 422)).errors.confirmed_cost);
        assert.ok((await save(sku, edit(record, '45999.50', { confirmed_cost: '60000.00' }), 422)).errors.confirmed_cost);
        const payload = edit(record, '45999.50', { confirmed_cost: '62000.00', keterangan: '<img src=x onerror=alert(1)>' });
        const sameSession = send(client(await server(), agent.cookie()), headers);
        const [saved, replay] = await Promise.all([save(sku, payload), save(sku, payload, 200, sameSession)]);
        assert.ok(saved.id);
        assert.deepEqual(replay, saved);
        assert.deepEqual(await save(sku, payload), saved);
        await save(sku, payload, 409, other);
        const after = fixture('snapshot', sku);
        assert.equal(after.part.harga_jual, '46000.00');
        assert.deepEqual({ ...after.part, harga_jual: snapshot.part.harga_jual }, snapshot.part);
        for (const key of ['movements', 'batches', 'allocationRows', 'stockValue']) assert.deepEqual(after[key], snapshot[key]);
        assert.deepEqual(fixture('price-sale-snapshot', sku), sale);
        assert.deepEqual(after.prices.slice(0, -1), snapshot.prices);
        const last = after.prices.at(-1);
        assert.deepEqual([last.jenis, last.harga_lama, last.harga_baru, last.id_user], ['jual', '80000.00', '46000.00', after.user]);
        assert.ok(Math.abs(Date.now() - Date.parse(last.tanggal.replace(' ', 'T') + '+07:00')) < 120000);
        const afterKpis = kpis(await list({ q: prefix }));
        assert.equal(afterKpis[1] - beforeKpis[1], 2);
        assert.equal(afterKpis[2] - beforeKpis[2], 1);
        assert.equal(afterKpis[3] - beforeKpis[3], 5);
        const summary = await detail(sku);
        assert.match(summary, /Rp-16\.000/);
        assert.match(summary, /-34,78%/);
        assert.match(summary, /Harga jual berada di bawah harga beli/);
        const historyDetail = (await expect(request(path + '/riwayat/rekaman?id=' + saved.id), 200)).html;
        assert.match(historyDetail, /&lt;img src=/);
        assert.doesNotMatch(historyDetail, /<img/);
        const stockDetail = (await expect(request('/persediaan/mutasi?id=' + opening.id), 200)).html;
        assert.match(stockDetail, /Rp46\.000/);
        assert.match((await expect(request('/suku-cadang/rekaman?id=' + sku), 200)).html, /Rp46\.000/);
        assert.match(await list({ q: prefix, jenis: 'beli', sku }, true), /1–3 dari 3 hasil/);
        assert.match(await list({ q: prefix, jenis: 'jual', sku, awal: last.tanggal.slice(0, 10), akhir: last.tanggal.slice(0, 10) }, true),
            /1–1 dari 1 hasil/);
        assert.match(await list({ q: prefix, akhir: '2024-02-05' }, true), /0 hasil/);
        console.log('[PASS] Daftar, KPI, filter, validasi, riwayat, WIB, integrasi, rollback dan integritas stok/FIFO/snapshot');

        async function underLock(id, operations) {
            const holder = spawn(php, args('hold', id), options);
            const closed = once(holder, 'exit');
            const input = createInterface({ input: holder.stdout });
            try {
                const ready = await Promise.race([once(input, 'line'), closed]);
                assert.deepEqual(ready, ['READY']);
                let completed = 0;
                const pending = operations.map(async (operation) => {
                    try { return await operation(); } finally { completed++; }
                });
                const completedRequests = Promise.all(pending);
                void completedRequests.catch(() => {});
                await wait(250);
                assert.equal(completed, 0, 'Semua penulis SKU harus menunggu kunci master.');
                holder.stdin.end('RELEASE\n');
                assert.equal((await closed)[0], 0);
                return await completedRequests;
            } finally {
                input.close();
                if (holder.exitCode === null) holder.kill();
                await closed;
            }
        }

        const a = await form(sku);
        const b = await form(sku, other);
        const [responseA, responseB] = await underLock(sku, [
            () => request(path + '/rekaman?id=' + sku, edit(a, '71000'), 'PATCH'),
            () => other(path + '/rekaman?id=' + sku, edit(b, '72000'), 'PATCH'),
        ]);
        assert.deepEqual([responseA.status, responseB.status].sort(), [200, 409]);
        assert.match((responseA.status === 409 ? responseA : responseB).body, /Harga jual sudah berubah/);
        assert.equal(fixture('snapshot', sku).prices.filter((entry) => entry.jenis === 'jual').length, 2);
        const race = await form(sku);
        await underLock(sku, [
            () => save(sku, edit(race, '85000')),
            () => receive(sku, '64000', '2025-04-11T08:00', other),
        ]);
        const final = fixture('snapshot', sku);
        assert.equal(final.part.harga_beli, '64000.00');
        assert.equal(final.part.harga_jual, '85000.00');
        assert.equal(final.part.stok, snapshot.part.stok + 3);
        assert.deepEqual(final.allocationRows, snapshot.allocationRows);
        assert.deepEqual(final.batches.slice(0, -1), snapshot.batches);
        const preDeactivate = await form(sku);
        fixture('deactivate', sku);
        await save(sku, edit(preDeactivate, '90000'), 409);
        assert.match(await list({ sku }, true), /1–7 dari 7 hasil/);
        assert.match(await detail(sku), /Nonaktif/);

        const stale = await form(zero);
        await save(zero, edit(await form(zero), '75000'));
        await save(zero, edit(await form(zero), '80000'));
        await save(zero, edit(stale, '92000'), 409);
        await save(zero, edit(await form(zero), '70000'));
        const sales = fixture('snapshot', zero).prices.filter((entry) => entry.jenis === 'jual');
        assert.equal(sales.length, 3);
        const history = await list({ q: prefix }, true);
        assert.match(history, /1–10 dari 11 hasil/);
        assert.match(await list({ q: prefix, page: 2 }, true), /11–11 dari 11 hasil/);
        const newestFirst = Array.from((await list({ sku: zero }, true)).matchAll(/data-price-id="(\d+)"/g),
            (match) => Number(match[1])).slice(0, 3);
        assert.deepEqual(newestFirst, sales.map((entry) => entry.id_riwayat).reverse());
        console.log('[PASS] Dua sesi bersamaan, konflik versi, jual dan pembelian serentak, replay dan status nonaktif');

        if (process.argv.includes('--browser')) {
            await receive(browserSku, '50000', '2025-04-01T08:00');
            const { priceBrowserTests } = await import('./prices-browser.mjs');
            await priceBrowserTests(base, { username, password, prefix });
        }
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), initial);
        console.log('[PASS] Jumlah baris skema uji kembali ke kondisi awal');
    }
}
