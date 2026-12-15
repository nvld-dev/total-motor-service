import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';

export async function dashboardTests({ base, client, login, fixture, server, php, root, tag, password }) {
    const run = spawnSync(php, ['tests/dashboard.php', tag], {
        cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
    });
    console.log(run.stdout.trim());
    assert.equal(run.status, 0, [run.error, run.stderr].filter(Boolean).join('\n'));

    const route = '/api/dashboard';
    const headers = { Accept: 'application/json' };
    const guest = client(base);
    assert.equal((await guest.request(route, { headers })).status, 401);
    assert.equal((await guest.request(route)).headers.get('location'), '/login');
    assert.equal((await guest.request('/dashboard')).headers.get('location'), '/login');
    const inactive = client(base);
    const denial = await login(inactive, { username: 'auth-' + tag + '-inactive', password });
    assert.equal(denial.headers.get('location'), '/login');
    assert.equal((await inactive.request(route, { headers })).status, 401);

    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const page = await agent.request('/dashboard');
    assert.equal(page.status, 200);
    assert.match(page.body, /data-dashboard-content/);
    const response = await agent.request(route, { headers });
    assert.equal(response.status, 200);
    assert.match(response.headers.get('content-type'), /^application\/json/);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    const current = JSON.parse(response.body);
    assert.equal(current.zona_waktu, 'Asia/Jakarta');
    assert.equal(current.mata_uang, 'IDR');
    assert.equal(current.periode.jenis, 'bulan');
    assert.equal(current.periode.awal, current.tanggal_acuan.slice(0, 7) + '-01');
    assert.equal(current.periode.akhir, current.tanggal_acuan);
    assert.equal(current.kpi.pendapatan, '0.00');
    const head = await agent.request(route, { headers, method: 'HEAD' });
    assert.equal(head.status, 200);
    assert.equal(head.headers.get('cache-control'), 'no-store');
    assert.equal(head.body, '');
    assert.doesNotMatch(response.body, /"(?:no_whatsapp|alamat|pesan|password|id_user)"/);
    for (const url of new Set([...Object.values(current.tautan),
        ...Object.values(current.perhatian).map((entry) => entry.url),
        ...Object.values(current.rincian_operasional).map((entry) => entry.url)])) {
        assert.equal((await agent.request(url)).status, 200, url);
    }
    assert.equal((await agent.request('/transaksi?jenis[]=servis&status_transaksi=proses')).status, 422);

    for (const [query, field] of [
        ['?periode[]=bulan', 'periode'],
        ['?periode=bulan%27', 'periode'],
        ['?periode=minggu&awal=2024-01-01', 'awal'],
        ['?periode=kustom&awal=2023-02-29&akhir=2023-03-01', 'awal'],
        ['?periode=kustom&awal=2024-02-02&akhir=2024-02-01', 'akhir'],
        ['?periode=kustom&awal=1000-01-01&akhir=1001-01-02', 'akhir'],
        ['?periode=kustom&awal=9999-01-01&akhir=9999-12-31', 'akhir'],
        ['?periode=kustom&awal=2024-02-01', 'akhir'],
        ['?periode=kustom&awal[]=2024-01-01&akhir=2024-01-31', 'awal'],
        ['?periode=kustom&awal=2024-01-01%27%20OR%201%3D1&akhir=2024-01-31', 'awal'],
        ['?timezone=UTC', 'timezone'],
    ]) {
        const invalid = await agent.request(route + query, { headers });
        assert.equal(invalid.status, 422, query);
        assert.equal(typeof JSON.parse(invalid.body).errors[field], 'string');
    }
    for (const method of ['POST', 'PATCH', 'DELETE', 'OPTIONS']) {
        const denied = await agent.request(route, { headers, method });
        assert.equal(denied.status, 405);
        assert.equal(denied.headers.get('allow'), 'GET, HEAD');
    }
    const unavailable = await client(await server({ DB_TEST_PORT: '1' }), agent.cookie()).request(route, { headers });
    assert.equal(unavailable.status, 500);
    assert.equal(unavailable.body.trim(), 'Terjadi kesalahan internal.');
    assert.equal(unavailable.headers.get('cache-control'), 'no-store');

    const revoked = client(base);
    assert.equal((await login(revoked, { username: 'auth-' + tag + '-revoke', password })).headers.get('location'), '/dashboard');
    assert.equal((await revoked.request(route, { headers })).status, 200);
    fixture('revoke');
    assert.equal((await revoked.request(route, { headers })).status, 401);
    console.log('[PASS] Smoke Dashboard: GET/HEAD, rute terkait, 401, 405, validasi 422, kesalahan generik dan no-store');
}
