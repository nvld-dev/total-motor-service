import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { setTimeout as delay } from 'node:timers/promises';

const api = '/api/pengingat-servis';
const paths = ['preview', 'buka-whatsapp', 'konfirmasi', 'pemulihan'];

export async function reminderWhatsAppTests({ base, client, login, server, php, root, tag, password }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true };
    const args = (command, input) => ['tests/transaction-fixture.php', 'reminder', tag, command, JSON.stringify(input ?? {})];
    function fixture(command, input) {
        const result = spawnSync(php, args(command, input), options);
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    }
    function checksum() {
        const result = spawnSync(php, ['tests/transaction-fixture.php', 'receipt-checksum', tag], options);
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout);
    }

    const workers = [];
    function startWorker(command, input, signal) {
        const child = spawn(php, args(command, input), options);
        let output = '';
        let errors = '';
        let signalReady;
        const ready = new Promise((resolve) => { signalReady = resolve; });
        child.stdin.on('error', () => {});
        child.stdout.on('data', (chunk) => {
            output += chunk;
            if (output.startsWith(signal + '\n')) signalReady(true);
        });
        child.stderr.on('data', (chunk) => { errors += chunk; });
        const done = new Promise((resolve) => child.once('close', (code) => resolve({ code, output, errors })));
        workers.push({ child, done });
        return { child, ready, done };
    }

    async function pause(command, input) {
        const { child, ready, done } = startWorker(command, { ...input, pause: true }, 'LOCKED');
        assert.equal(await Promise.race([ready, done, delay(6000, 'timeout', { ref: false })]), true);
        return async () => {
            child.stdin.end('continue\n');
            const result = await done;
            assert.equal(result.code, 0, result.errors + result.output);
            return JSON.parse(result.output.slice('LOCKED\n'.length) || 'null');
        };
    }

    const json = { Accept: 'application/json' };
    const guest = client(base);
    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const { body: dashboard } = await agent.request('/dashboard');
    const csrf = dashboard.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);
    const parallel = client(await server(), agent.cookie());
    const post = (path, body, key, user = agent, token = csrf) => user.request(api + '/' + path, {
        method: 'POST', headers: { ...json, 'Content-Type': 'application/json', 'X-CSRF-Token': token,
            ...(key ? { 'Idempotency-Key': key } : {}) }, body: JSON.stringify(body),
    });
    async function expect(request, status = 200) {
        const response = await request;
        assert.equal(response.status, status, response.status >= 500 ? 'Respons internal' : response.body);
        assert.equal(response.headers.get('cache-control'), 'no-store');
        return JSON.parse(response.body);
    }
    const history = async (id) => (await expect(agent.request(`${api}/riwayat?id_jadwal=${id}`, { headers: json }))).rows;
    const preview = (id, status) => expect(post('preview', { id_jadwal: id }), status);
    const open = (id, prepared, status) => expect(post('buka-whatsapp', { id_jadwal: id, konteks: prepared.konteks }), status);
    const prepare = async (id) => open(id, await preview(id));
    const payload = (id, opened, note) => ({ id_jadwal: id, konteks: opened.konteks, dikirim: true, keterangan: note });
    const confirm = (id, opened, status, note, user) => expect(post('konfirmasi', payload(id, opened, note), opened.kunci, user), status);

    const multiline = 'Halo Éka & 雪!\nServis + cek (oli) #BM? 100% — 🚗';
    for (const phone of ['0812-0000-0001', '+62 812 0000 0001', '6281200000001']) {
        const { url } = fixture('click-to-chat', { phone, message: multiline });
        const uri = new URL(url);
        assert.equal(uri.origin, 'https://wa.me');
        assert.equal(uri.pathname, '/6281200000001');
        assert.deepEqual([...uri.searchParams], [['text', multiline]]);
        assert.match(uri.search, /%26.*%0A.*%2B.*%23.*%3F.*%25/);
    }
    assert.deepEqual(fixture('click-to-chat', { phone: 'https://elsewhere.invalid', message: multiline }), { status: 422 });
    assert.deepEqual(fixture('click-to-chat', { phone: '6281200000001', message: 'x', repeats: 65536 }), { status: 422 });
    for (const path of paths) {
        await expect(post(path, {}, null, guest), 401);
        await expect(post(path, {}, null, agent, 'invalid'), 403);
        await expect(agent.request(api + '/' + path, { headers: json }), 405);
    }
    for (const invalid of [null, 0, 'bad', '2147483648', [1]]) await preview(invalid, 422);
    console.log('[PASS] URL wa.me, nomor, Unicode, multiline, karakter khusus, autentikasi, CSRF, metode dan ID');

    const baseline = checksum();
    try {
        const { records: r, user, otherOwner, prefix } = fixture('setup');
        for (const key of ['h8', 'replaced', 'inactive', 'finished', 'customerOff', 'vehicleOff', 'differentOwner', 'invalidPhone']) {
            await preview(r[key].id, 409);
        }
        for (const [key, category] of [['h7', 'akan_jatuh_tempo'], ['today', 'jatuh_tempo_hari_ini'], ['overdue', 'lewat_jatuh_tempo']]) {
            const result = await preview(r[key].id);
            assert.equal(result.pengingat.klasifikasi, category);
            const { merek, model, no_polisi, tanggal_servis_berikutnya } = result.pengingat;
            assert.equal(result.pesan, `Halo ${prefix + key}, kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan ${merek} ${model} dengan nomor polisi ${no_polisi} pada ${tanggal_servis_berikutnya.split('-').reverse().join('/')}. Terima kasih.`);
        }
        const id = r.h7.id;
        const name = 'Éka & 雪 <b>Fixture</b>';
        fixture('name', { customer: r.h7.customer, name });
        const issuedAfter = Date.parse(fixture('wib').replace(' ', 'T') + '+07:00') / 1000;
        const prepared = await preview(id);
        const expiry = Number(prepared.konteks.split('.')[0]);
        const issuedBefore = Date.parse(fixture('wib').replace(' ', 'T') + '+07:00') / 1000;
        assert.ok(expiry >= issuedAfter + 1800 && expiry <= issuedBefore + 1800);
        assert.equal(prepared.pengingat.nama_pemilik_sekarang, prefix + name);
        assert.deepEqual(fixture('expired-context', { id }), { preview: 409, konfirmasi: 409 });
        const other = client(base);
        assert.equal((await login(other, { username: `auth-${tag}-revoke`, password })).status, 303);
        const otherCsrf = (await other.request('/dashboard')).body.match(/name="csrf-token" content="([a-f0-9]{64})"/)[1];
        const relogin = client(base);
        assert.equal((await login(relogin)).status, 303);
        const reloginCsrf = (await relogin.request('/dashboard')).body.match(/name="csrf-token" content="([a-f0-9]{64})"/)[1];
        const openPayload = { id_jadwal: id, konteks: prepared.konteks };
        await expect(post('buka-whatsapp', { id_jadwal: id }), 422);
        await expect(post('buka-whatsapp', openPayload, null, guest), 401);
        await expect(post('buka-whatsapp', openPayload, null, other, otherCsrf), 409);
        await expect(post('buka-whatsapp', openPayload, null, relogin, reloginCsrf), 409);
        await expect(post('buka-whatsapp', { ...openPayload, no_whatsapp: '6281300000008' }), 422);
        await expect(post('buka-whatsapp', { ...openPayload, pesan: 'Isi berbeda' }), 422);
        assert.deepEqual(await history(id), []);
        const opened = await open(id, prepared);
        assert.deepEqual(await open(id, prepared), opened);
        assert.equal(new URL(opened.url).searchParams.get('text'), prepared.pesan);
        assert.deepEqual(await history(id), []);

        const note = '<img src=x onerror=alert(1)> — &'
            + '\nBaris kedua';
        const input = payload(id, opened, note);
        for (const invalid of [{ no_whatsapp: '6281300000008' }, { id_user: 918 }, { pesan: 'Palsu' }, { tanggal_kirim: '2000-01-01' },
            { dikirim: false }, { keterangan: 'é'.repeat(501) }, { keterangan: 'x\u0001y' }]) {
            await expect(post('konfirmasi', { ...input, ...invalid }, opened.kunci), 422);
        }
        for (const context of [prepared.konteks, opened.konteks.replace(/^[^.]+/, '0000000000'),
            opened.konteks.slice(0, -1) + (opened.konteks.endsWith('a') ? 'b' : 'a')]) {
            await expect(post('konfirmasi', { ...input, konteks: context }, opened.kunci), 409);
        }
        await confirm(r.h1.id, opened, 409, note);
        const unrelatedKey = await expect(agent.request('/api/transaksi/kunci', {
            method: 'POST', headers: { ...json, 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ operasi: 'transaksi.buat' }),
        }), 201);
        assert.equal((await expect(post('konfirmasi', input, unrelatedKey.kunci), 409)).errors.kunci, 'tidak_berlaku');
        assert.deepEqual(await history(id), []);

        const beforeWrite = checksum();
        const beforeTime = fixture('wib');
        const results = await Promise.all([confirm(id, opened, 200, note), confirm(id, opened, 200, note, parallel)]);
        assert.equal(results.filter(({ diulang }) => !diulang).length, 1);
        assert.deepEqual(results[0].hasil, results[1].hasil);
        assert.equal(results[0].id_transaksi, r.h7.transaction);
        const saved = (await history(id))[0];
        assert.equal((await history(id)).length, 1);
        assert.deepEqual([saved.no_whatsapp, saved.pesan, saved.keterangan, saved.id_user], ['6281200000001', prepared.pesan, note, user]);
        assert.ok(saved.tanggal_kirim >= beforeTime && saved.tanggal_kirim <= fixture('wib'));
        assert.deepEqual(fixture('receipt', { id, key: opened.kunci, context: opened.konteks, note }), {
            operation: 'pengingat.konfirmasi', user, transaction: r.h7.transaction, fingerprintMatches: true,
            result: { id_pengingat: saved.id_pengingat, id_jadwal: id, tanggal_kirim: saved.tanggal_kirim },
        });
        const afterWrite = checksum();
        for (const key of Object.keys(beforeWrite).filter((table) => !['riwayat_pengingat', 'idempotency_keys'].includes(table))) {
            assert.equal(beforeWrite[key], afterWrite[key], key);
        }
        assert.equal((await confirm(id, opened, 200, note)).diulang, true);
        assert.equal((await confirm(id, opened, 409, 'Keterangan berbeda')).errors.kunci, 'isi_berbeda');
        await open(id, prepared, 409);
        const second = await prepare(id);
        assert.notEqual(second.kunci, opened.kunci);
        // The first response is discarded. Recovery from another session sees the committed result.
        assert.equal((await post('konfirmasi', payload(id, second), second.kunci)).status, 200);
        const receipt = await expect(post('pemulihan', {}, second.kunci, relogin, reloginCsrf));
        assert.equal(receipt.status, 'tersimpan');
        assert.equal((await history(id)).length, 2);
        assert.equal((await history(id))[0].keterangan, null);
        assert.deepEqual((await expect(post('konfirmasi', payload(id, second), second.kunci, relogin, reloginCsrf))).hasil, receipt.hasil);
        const repeatAudit = fixture('audit-reminders');
        assert.equal(repeatAudit.duplicate_idempotency_reminder_results, 0);
        assert.equal(repeatAudit.idempotency_reminder_receipt_mismatches, 0);
        fixture('phone', { customer: r.h7.customer, phone: '6281300000008' });
        assert.equal((await confirm(id, opened, 200, note)).hasil.id_pengingat, saved.id_pengingat);
        assert.deepEqual((await history(id))[1], saved);
        await expect(post('konfirmasi', input, opened.kunci, other, otherCsrf), 409);
        await expect(post('pemulihan', {}, opened.kunci, other, otherCsrf), 404);
        console.log('[PASS] Preview, konfirmasi eksplisit, snapshot, WIB, tanpa perubahan bisnis, replay, konflik dan pemulihan lintas sesi');

        const fresh = await preview(r.h1.id);
        fixture('phone', { customer: r.h1.customer, phone: '6281300000008' });
        await open(r.h1.id, fresh, 409);
        const abandoned = await prepare(r.h1.id);
        assert.equal((await expect(post('pemulihan', { tutup: true }, abandoned.kunci))).status, 'ditutup');
        await confirm(r.h1.id, abandoned, 409);
        assert.deepEqual(await history(r.h1.id), []);

        const cases = [
            ['phone', r.page1, { customer: r.page1.customer, phone: '6281300000008', numberOnly: true }],
            ['transfer', r.page2, { vehicle: r.page2.vehicle, owner: otherOwner, keepActive: true }],
            ['replace', r.page3, { ...r.page3, completed: r.page3.completed }],
            ['customer-state', r.page4, { customer: r.page4.customer, active: false }],
            ['vehicle-state', r.page5, { vehicle: r.page5.vehicle, active: false }],
        ];
        for (const [command, record, mutation] of cases) {
            const sent = await prepare(record.id);
            const initial = await confirm(record.id, sent);
            const originalHistory = await history(record.id);
            assert.equal(originalHistory.length, 1);
            const unopened = await preview(record.id);
            const candidate = await prepare(record.id);
            const release = await pause(command, mutation);
            const confirmation = post('konfirmasi', payload(record.id, candidate), candidate.kunci, parallel);
            try {
                assert.equal(await Promise.race([confirmation.then((result) => result.status), delay(225, 'waiting')]), 'waiting', command);
            } finally {
                await release();
            }
            const result = await expect(confirmation, 409);
            assert.match(result.message, /Pesan yang sudah dikirim tetap ada di WhatsApp/);
            await open(record.id, unopened, 409);
            const replay = await confirm(record.id, sent);
            assert.equal(replay.diulang, true);
            assert.deepEqual(replay.hasil, initial.hasil);
            assert.deepEqual(await history(record.id), originalHistory);
            assert.equal((await expect(post('pemulihan', {}, candidate.kunci))).status, 'belum_tercatat');
        }
        for (const [command, record, mutation] of [
            ['transfer', r.page7, { vehicle: r.page7.vehicle, owner: otherOwner, keepActive: true }],
            ['replace', r.page8, r.page8],
        ]) {
            const release = await pause('confirm', { id: record.id });
            const { ready, done } = startWorker(command, { ...mutation, announce: true }, 'READY');
            let confirmed;
            try {
                assert.equal(await Promise.race([ready, done, delay(6000, 'timeout', { ref: false })]), true);
                assert.equal(await Promise.race([done, delay(225, 'waiting')]), 'waiting');
            } finally {
                confirmed = await release();
            }
            const changed = await done;
            assert.equal(changed.code, 0, changed.errors + changed.output);
            await preview(record.id, 409);
            assert.deepEqual((await history(record.id)).map(({ id_pengingat }) => id_pengingat), [confirmed.hasil.id_pengingat]);
        }
        for (const [record, fields, label] of [
            [r.page9, { merek: 'Merek Éka & Cek' }, 'Merek Éka & Cek Model page9'],
            [r.page10, { model: 'GT3 RS + 雪' }, 'Merek Fixture GT3 RS + 雪'],
        ]) {
            const original = await prepare(record.id);
            const confirmed = await confirm(record.id, original);
            const savedHistory = await history(record.id);
            const unopened = await preview(record.id);
            const openedBeforeEdit = await open(record.id, unopened);
            fixture('vehicle-identity', { vehicle: record.vehicle, fields });
            await open(record.id, unopened, 409);
            await confirm(record.id, openedBeforeEdit, 409);
            assert.deepEqual((await confirm(record.id, original)).hasil, confirmed.hasil);
            assert.deepEqual(await history(record.id), savedHistory);
            const revised = await preview(record.id);
            assert.ok(revised.pesan.includes('kendaraan ' + label + ' dengan nomor polisi '));
            const openedAfterEdit = await open(record.id, revised);
            assert.equal(new URL(openedAfterEdit.url).searchParams.get('text'), revised.pesan);
            await confirm(record.id, openedAfterEdit);
            const [latest, previous] = await history(record.id);
            assert.equal(latest.pesan, revised.pesan);
            assert.deepEqual(previous, savedHistory[0]);
        }
        console.log('[PASS] Perubahan merek dan model membatalkan konteks lama serta mempertahankan replay dan snapshot.');
        const rollback = fixture('rollback-confirmation', { id: r.page6.id });
        assert.deepEqual(rollback.rollback, [[0, 'belum_tercatat'], [0, 'belum_tercatat']]);
        assert.equal((await history(r.page6.id))[0].id_pengingat, rollback.result.hasil.id_pengingat);
        console.log('[PASS] Konteks usang, locking, replay hasil awal, rollback, serta konfirmasi yang commit lebih dulu dari transfer dan supersesi');

        fixture('revoke-admin');
        for (const path of paths) await expect(post(path, {}), 401);
    } finally {
        for (const { child, done } of workers) {
            if (child.exitCode === null) child.kill();
            await done;
        }
        fixture('cleanup');
        assert.deepEqual(checksum(), baseline);
    }
}
