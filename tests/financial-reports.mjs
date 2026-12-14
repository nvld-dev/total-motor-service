import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';

export async function financialReportTests({ base, client, login, fixture, server, php, root, tag, password }) {
    const run = spawnSync(php, ['tests/financial-reports.php', tag], {
        cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
    });
    assert.equal(run.status, 0, [run.error, run.stdout, run.stderr].filter(Boolean).join('\n'));
    const results = run.stdout.trim().split(/\r?\n/);
    const result = JSON.parse(results.pop());
    assert.equal(result.nominal, '10239999999999989.77');
    const [whole, cent] = result.nominal.split('.');
    assert.equal(BigInt(whole + cent), 1023999999999998977n);
    console.log(results.join('\n'));

    const route = '/api/laporan';
    const period = '?awal=2193-02-01&akhir=2193-02-28';
    const headers = { Accept: 'application/json' };
    const guest = client(base);
    for (const method of ['GET', 'HEAD']) {
        const page = await guest.request('/laporan', { method });
        assert.equal(page.status, 302);
        assert.equal(page.headers.get('location'), '/login');
    }
    assert.equal((await guest.request(route + period, { headers })).status, 401);
    assert.equal((await guest.request(route + period)).headers.get('location'), '/login');
    const inactive = client(base);
    const inactiveLogin = await login(inactive, { username: 'auth-' + tag + '-inactive', password });
    assert.equal(inactiveLogin.status, 303);
    assert.equal(inactiveLogin.headers.get('location'), '/login');
    assert.equal((await inactive.request(route + period, { headers })).status, 401);

    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const page = await agent.request('/laporan');
    assert.equal(page.status, 200);
    assert.match(page.body, /<h1>Laporan<\/h1>/);
    assert.equal(page.headers.get('cache-control'), 'no-store');
    assert.equal((await agent.request('/laporan', { method: 'HEAD' })).body, '');
    const response = await agent.request(route + period, { headers });
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    assert.match(response.headers.get('content-type'), /^application\/json/);
    const report = JSON.parse(response.body);
    assert.deepEqual(report.periode, {
        awal: '2193-02-01', akhir: '2193-02-28', zona_waktu: 'Asia/Jakarta', cutoff: '2193-02-28',
        batas_akhir_eksklusif: '2193-03-01 00:00:00',
    });
    assert.equal(report.mata_uang, 'IDR');
    assert.equal(report.ringkasan.pendapatan.total, '0.00');
    assert.equal(report.ringkasan.arus_kas.arus_kas_bersih, '0.00');
    assert.equal((await agent.request(route + period, { headers, method: 'HEAD' })).body, '');
    const unavailable = await client(await server({ DB_TEST_PORT: '1' }), agent.cookie()).request(route + period, { headers });
    assert.equal(unavailable.status, 500);
    assert.equal(unavailable.body.trim(), 'Terjadi kesalahan internal.');
    assert.equal(unavailable.headers.get('cache-control'), 'no-store');
    for (const method of ['POST', 'PATCH', 'DELETE', 'OPTIONS']) {
        const denied = await agent.request(route + period, { headers, method });
        assert.equal(denied.status, 405);
        assert.equal(denied.headers.get('allow'), 'GET, HEAD');
        assert.equal((await agent.request('/laporan', { headers, method })).status, 405);
    }
    for (const [query, field] of [
        ['', 'awal'],
        ['?awal=2023-02-29&akhir=2024-02-29', 'awal'],
        ['?awal[]=2024-02-01&akhir=2024-02-29', 'awal'],
        ['?awal=2024-02-02&akhir=2024-02-01', 'akhir'],
        ['?awal=9999-12-31&akhir=9999-12-31', 'akhir'],
        [period + '&jenis[]=pendapatan', 'jenis'],
        [period + '&jenis=investasi', 'jenis'],
        [period + '&jenis=piutang&detail=pendapatan', 'detail'],
        [period + '&jenis=pendapatan&detail=pendapatan&page=0', 'page'],
        [period + '&jenis=transaksi&status_transaksi=salah', 'status_transaksi'],
        [period + '&jenis=transaksi&jenis_transaksi=%27%20OR%201%3D1', 'jenis_transaksi'],
        [period + '&timezone=UTC', 'timezone'],
    ]) {
        const invalid = await agent.request(route + query, { headers });
        assert.equal(invalid.status, 422, query);
        assert.equal(typeof JSON.parse(invalid.body).errors[field], 'string');
    }
    const revoked = client(base);
    assert.equal((await login(revoked, { username: 'auth-' + tag + '-revoke', password })).status, 303);
    assert.equal((await revoked.request(route + period, { headers })).status, 200);
    fixture('revoke');
    assert.equal((await revoked.request(route + period, { headers })).status, 401);
    assert.equal((await revoked.request('/laporan')).headers.get('location'), '/login');
    console.log('[PASS] Smoke HTTP, sesi dicabut, admin nonaktif, validasi parameter, 405, 500 generik, no-store dan parsing nominal JS');
}
