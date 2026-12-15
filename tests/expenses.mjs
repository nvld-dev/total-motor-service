import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';

const route = '/pengeluaran';
const csrfToken = (response) => response.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
const parse = (response) => JSON.parse(response.body);
const rowIds = (response) => [...parse(response).html.matchAll(/data-expense-form="(\d+)"/g)]
    .map((match) => Number(match[1])).filter((id, index, all) => all.indexOf(id) === index);

function api(client, csrf) {
    return {
        search: (payload) => json(client, csrf, route + '/cari', payload),
        form: (id) => json(client, csrf, route + '/formulir' + (id ? '?id=' + id : ''), {}),
        create: (data) => json(client, csrf, route, data),
        update: (id, data) => json(client, csrf, route + '/rekaman?id=' + id, data, 'PATCH'),
    };
}

function json(client, csrf, url, data, method = 'POST') {
    return client.request(url, {
        method, body: JSON.stringify(data),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
    });
}

export async function expenseTests({ base, client, login, server, php, root, tag, password }) {
    function fixture(operation) {
        const result = spawnSync(php, ['tests/expense-fixture.php', operation, tag], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, operation + ' ' + result.stderr);
        return result.stdout ? JSON.parse(result.stdout) : undefined;
    }
    const guest = client(base);
    assert.equal((await guest.request(route)).headers.get('location'), '/login');
    assert.equal((await json(guest, '', route, {})).status, 401);
    const inactive = client(base);
    await login(inactive, { username: 'auth-' + tag + '-inactive', password });
    assert.equal((await json(inactive, '', route + '/formulir', {})).status, 401);
    const admin = client(base);
    assert.equal((await login(admin)).status, 303);
    const page = await admin.request(route);
    assert.equal(page.status, 200);
    assert.equal(page.headers.get('cache-control'), 'no-store');
    assert.equal((await admin.request(route, { method: 'HEAD' })).status, 200);
    assert.equal((await admin.request(route + '/rekaman', { method: 'DELETE' })).status, 405);
    assert.equal((await json(admin, 'invalid', route, {})).status, 403);
    const csrf = csrfToken(page);
    assert.ok(csrf);
    const first = api(admin, csrf);
    const baseline = parse(await first.search({})).summary;
    try {
        const { user, legacy } = fixture('prepare');
        const isolation = fixture('snapshot');
        for (const table of ['transaksi', 'transaksi_detail', 'pembayaran', 'persediaan', 'batch_stok', 'alokasi_stok',
            'jadwal_servis', 'riwayat_pengingat']) assert.ok(isolation[table].rows > 0, table);

        const other = client(base);
        assert.equal((await login(other, { username: 'auth-' + tag + '-revoke', password })).status, 303);
        const second = api(other, csrfToken(await other.request(route)));
        const legacyForm = parse(await second.form(legacy));
        assert.equal(legacyForm.record.jumlah, '9999999999999.99');
        const payload = {
            tanggal: '2004-02-28', kategori: tag + ' Rutin', nama_pengeluaran: tag + ' Listrik',
            metode: 'tunai', keterangan: '', jumlah: '100.50',
        };
        const historicalEdit = {
            ...payload, tanggal: '2004-02-29', request_key: legacyForm.request_key, version: legacyForm.record.version,
            jumlah: legacyForm.record.jumlah, nama_pengeluaran: tag + ' Historis diperbarui', keterangan: 'Catatan lama',
        };
        assert.equal((await second.update(legacy, historicalEdit)).status, 200);
        const retained = parse(await first.form(legacy)).record;
        assert.equal(retained.jumlah, '9999999999999.99');
        assert.equal(retained.tanggal, '2004-02-29 21:50:00');
        assert.equal(retained.keterangan, 'Catatan lama');
        assert.equal(retained.id_user, user);
        assert.equal(parse(await second.update(legacy, historicalEdit)).replay, true);
        assert.equal((await second.update(legacy, { ...historicalEdit, keterangan: 'Berbeda' })).status, 409);

        const addForm = parse(await first.form());
        const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', dateStyle: 'short' }).format(new Date());
        assert.equal(addForm.today, today);
        const request = { ...payload, request_key: addForm.request_key };
        const parallel = api(client(await server(), admin.cookie()), csrf);
        const results = await Promise.all([first.create(request), parallel.create(request)]);
        assert.deepEqual(results.map(({ status }) => status).sort(), [200, 201]);
        const id = parse(results[0]).id;
        assert.equal(parse(results[1]).id, id);
        assert.equal((await second.create(request)).status, 409);
        assert.equal((await first.create({ ...request, jumlah: '100.51' })).status, 409);
        const cash = parse(await first.form(id)).record;
        assert.deepEqual([cash.jumlah, cash.keterangan, cash.tanggal, cash.metode], ['101.00', null, '2004-02-28 00:00:00', 'tunai']);

        const common = { ...payload, tanggal: today, metode: 'transfer', keterangan: 'Keterangan operasional' };
        const draft = parse(await first.form()).request_key;
        for (const invalid of [
            { jumlah: '0' }, { jumlah: '0.49' }, { jumlah: '-1' }, { jumlah: '1e3' }, { jumlah: 1.5 }, { jumlah: 'abc' },
            { jumlah: '9999999999999.50' }, { jumlah: '10000000000000' }, { jumlah: [] }, { tanggal: '2004-02-30' },
            { tanggal: '9999-12-31' }, { kategori: '💫'.repeat(51) }, { nama_pengeluaran: 'a'.repeat(101) },
            { kategori: ' ' }, { nama_pengeluaran: ' ' }, { metode: 'kredit' }, { keterangan: 'é'.repeat(32768) },
            { id_user: 2147483647 }, { id_pengeluaran: legacy },
        ]) {
            const rejected = await first.create({ ...common, ...invalid, request_key: draft });
            assert.equal(rejected.status, 422, Object.keys(invalid).join(' ') + ' ' + rejected.body.slice(0, 220));
        }
        assert.equal((await first.form(2147483647)).status, 404);
        assert.equal((await first.form('NaN')).status, 400);
        assert.equal((await admin.request(route, {
            method: 'POST', body: '{', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        })).status, 400);
        const limit = await first.create({ ...common, jumlah: '9999999999999.49', request_key: draft });
        assert.equal(limit.status, 201);
        const transfer = parse(await first.form(parse(limit).id)).record;
        assert.deepEqual([transfer.jumlah, transfer.keterangan, transfer.tanggal, transfer.metode],
            ['9999999999999.00', common.keterangan, today + ' 00:00:00', 'transfer']);

        const editForms = [parse(await first.form(id)), parse(await second.form(id))];
        const patch = (draft, data) => ({ ...common, ...data, request_key: draft.request_key, version: draft.record.version });
        const edit = patch(editForms[0], {
            tanggal: '2004-02-29', kategori: tag + ' Transfer', nama_pengeluaran: tag + ' Air_%', jumlah: '0.50',
        });
        const edits = await Promise.all([first.update(id, edit), second.update(id, patch(editForms[1], { jumlah: '199' }))]);
        assert.deepEqual(edits.map(({ status }) => status).sort(), [200, 409]);
        if (edits[0].status !== 200) {
            assert.equal((await first.update(id, patch(parse(await first.form(id)), editWithoutKey(edit)))).status, 200);
        }
        const edited = parse(await first.form(id)).record;
        assert.deepEqual([edited.kategori, edited.nama_pengeluaran, edited.jumlah, edited.metode, edited.id_user],
            [edit.kategori, edit.nama_pengeluaran, '1.00', 'transfer', user]);
        assert.equal(edited.tanggal, '2004-02-29 00:00:00');
        assert.equal((await first.update(2147483647, edit)).status, 409);

        const failedForm = parse(await first.form()).request_key;
        const failedPayload = { ...common, nama_pengeluaran: 'FAIL-' + tag, jumlah: '1', request_key: failedForm };
        fixture('fail-on');
        try {
            const failed = await first.create(failedPayload);
            assert.equal(failed.status, 500);
            assert.doesNotMatch(failed.body, /PDO|SQLSTATE|Expense fixture storage failure|berhasil/);
            assert.deepEqual(rowIds(await first.search({ q: failedPayload.nama_pengeluaran })), []);
        } finally {
            fixture('fail-off');
        }
        assert.equal((await first.create(failedPayload)).status, 201);
        console.log('[PASS] Mutasi, WIB, nominal historis dan batas, dua proses PHP, replay, konflik, rollback, otorisasi dan CSRF');

        const filter = { q: 'Air_%', kategori: edit.kategori, metode: 'transfer', awal: '2004-02-29', akhir: '2004-02-29' };
        const matched = await first.search(filter);
        assert.deepEqual(rowIds(matched), [id]);
        assert.deepEqual(parse(matched).summary, parse(await first.search({})).summary);
        assert.equal((await first.search({ awal: '2004-03-01', akhir: '2004-02-29' })).status, 422);
        assert.deepEqual(rowIds(await first.search({ ...filter, metode: 'tunai' })), []);
        const period = fixture('period');
        assert.equal(period.nominal, '10000000000000.99');
        assert.equal(period.jumlah_entri, 2);
        assert.deepEqual(period.metode, [
            { metode: 'transfer', nominal: '1.00', jumlah_entri: 1 },
            { metode: 'tunai', nominal: '9999999999999.99', jumlah_entri: 1 },
        ]);
        assert.deepEqual(period.kategori.map(({ kategori, nominal }) => [kategori, nominal]),
            [[tag + ' Rutin', '9999999999999.99'], [tag + ' Transfer', '1.00']]);
        assert.equal(parse(matched).summary.jumlah_entri, baseline.jumlah_entri + 5);
        assert.equal(parse(matched).summary.bulan_ini, addMoney(baseline.bulan_ini, '10000000000000.00'));

        const expectedIds = [];
        for (let index = 0; index < 11; index++) {
            const name = tag + ' Halaman ' + index;
            const key = parse(await first.form()).request_key;
            const item = await first.create({ ...payload, nama_pengeluaran: name, request_key: key });
            assert.equal(item.status, 201);
            expectedIds.unshift(parse(item).id);
        }
        assert.deepEqual(rowIds(await first.search({ q: tag + ' Halaman' })), expectedIds.slice(0, 10));
        assert.deepEqual(rowIds(await first.search({ q: tag + ' Halaman', page: 2 })), expectedIds.slice(10));
        const markup = '<img src=x onerror=window.expenseXss=1>';
        const xss = await first.create({ ...common, nama_pengeluaran: markup, kategori: tag + ' Uji',
            keterangan: markup, request_key: parse(await first.form()).request_key });
        assert.equal(xss.status, 201);
        const escaped = parse(await first.search({ q: markup })).html;
        assert.match(escaped, /&lt;img/);
        assert.doesNotMatch(escaped, /<img src=x/);
        console.log('[PASS] Filter gabungan, wildcard literal, urutan dan paginasi, KPI global, agregat periode dan escaping');
        if (process.argv.includes('--browser')) {
            const { expenseBrowserTests } = await import('./expense-browser.mjs');
            await expenseBrowserTests({ base, cookie: admin.cookie(), tag, markup });
        }
        const expiring = client(await server({ AUTH_IDLE_TIMEOUT: '3' }));
        assert.equal((await login(expiring)).status, 303);
        const expiringApi = api(expiring, csrfToken(await expiring.request(route)));
        const activeDraft = parse(await expiringApi.form());
        const inFlight = { ...payload, tanggal: '2004-03-03', nama_pengeluaran: 'WAIT-' + tag,
            request_key: activeDraft.request_key };
        const blocker = spawn(php, ['tests/expense-fixture.php', 'hold-account', tag], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true, stdio: ['ignore', 'pipe', 'inherit'],
        });
        const closed = once(blocker, 'close');
        try {
            const lines = createInterface({ input: blocker.stdout })[Symbol.asyncIterator]();
            assert.equal((await lines.next()).value, 'READY');
            const pending = expiringApi.create(inFlight);
            assert.equal((await lines.next()).value, 'WAITED');
            assert.equal((await pending).status, 201);
            assert.equal((await expiringApi.create(inFlight)).status, 401);
            assert.equal(rowIds(await first.search({ q: inFlight.nama_pengeluaran })).length, 1);
            console.log('[PASS] Pengeluaran menunggu lock melewati idle timeout, commit satu kali, lalu replay dari sesi kedaluwarsa ditolak');
        } finally {
            assert.equal((await closed)[0], 0, 'Fixture lock administrator');
        }

        assert.deepEqual(fixture('snapshot'), isolation);
        console.log('[PASS] Checksum transaksi, ledger pembayaran/refund, stok, batch, alokasi, HPP, jadwal dan riwayat pengingat identik');
    } finally {
        fixture('cleanup');
    }
    assert.deepEqual(parse(await first.search({})).summary, baseline);
}

function editWithoutKey(data) {
    const { request_key, version, ...fields } = data;
    return fields;
}

function addMoney(left, right) {
    const amount = BigInt(left.replace('.', '')) + BigInt(right.replace('.', ''));
    return (amount / 100n) + '.' + String(amount % 100n).padStart(2, '0');
}
