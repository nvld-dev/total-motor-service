import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';

const json = { Accept: 'application/json' };

function checkHeaders(response) {
    assert.equal(response.headers.get('x-powered-by'), null);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    assert.equal(response.headers.get('x-content-type-options'), 'nosniff');
    assert.equal(response.headers.get('x-frame-options'), 'DENY');
    assert.equal(response.headers.get('content-security-policy'), "frame-ancestors 'none'");
    assert.equal(response.headers.get('referrer-policy'), 'no-referrer');
}

export async function phase13SecurityTests({ base, client, login, root, server, token }) {
    const source = await readFile(path.join(root, 'routes/web.php'), 'utf8');
    const routes = [...source.matchAll(/^    '([^']+)' => \[\r?\n([\s\S]*?)^    \],/gm)];
    assert.ok(routes.length >= 60, 'Inventaris rute harus mencakup seluruh modul.');
    const exceptions = new Map([['/', 'optional'], ['/login', 'guest'], ['/dev/ui', 'public']]);
    const guest = client(base);
    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const page = await agent.request('/dashboard');
    assert.equal(page.status, 200);
    checkHeaders(page);
    checkHeaders(await agent.request('/api/dashboard', { method: 'HEAD', headers: json }));

    let authenticatedRoutes = 0;
    let protectedMethods = 0;
    let csrfMethods = 0;
    for (const [, route, definition] of routes) {
        const access = definition.match(/'access' => '(\w+)'/)?.[1];
        assert.equal(access, exceptions.get(route), route);
        if (access) continue;

        authenticatedRoutes++;
        const methods = [...definition.matchAll(/'(GET|HEAD|POST|PATCH|DELETE)' =>/g)].map((match) => match[1]);
        assert.ok(methods.length, route);
        for (const method of methods) {
            const denied = await guest.request(route, { method, headers: json });
            assert.equal(denied.status, 401, `${method} ${route}`);
            checkHeaders(denied);
            protectedMethods++;
            if (method === 'GET' || method === 'HEAD') continue;
            assert.equal((await agent.request(route, { method, headers: json })).status, 403, `${method} ${route}`);
            csrfMethods++;
        }
        const unsupported = await agent.request(route, { method: 'PUT', headers: json });
        assert.equal(unsupported.status, 405, route);
        assert.equal(unsupported.headers.get('allow'), methods.join(', '), route);
    }
    console.log(`[PASS] ${authenticatedRoutes} rute internal, ${protectedMethods} pasangan rute/metode autentikasi, ${csrfMethods} metode CSRF`);

    const validHeaders = { ...json, 'Content-Type': 'application/json', 'X-CSRF-Token': token(page) };
    const request = (route, body) => agent.request(route, { method: 'POST', body, headers: validHeaders });
    const expense = { tanggal: '2024-02-01', kategori: 'Listrik', nama_pengeluaran: 'Dummy audit', jumlah: '1000', metode: 'tunai' };
    for (const [body, status] of [['{', 400], ['[]', 400], [JSON.stringify({ ...expense, id_user: 1 }), 422]]) {
        assert.equal((await request('/pengeluaran', body)).status, status);
    }
    assert.equal((await agent.request('/api/transaksi/rekaman?id_transaksi=0', { headers: json })).status, 422);

    const expiring = client(await server({ AUTH_IDLE_TIMEOUT: '1' }));
    assert.equal((await login(expiring)).status, 303);
    const form = await expiring.request('/dashboard');
    assert.equal(form.status, 200);
    await wait(1500);
    const expired = await expiring.request('/pengeluaran', {
        method: 'POST', body: JSON.stringify(expense), headers: { ...validHeaders, 'X-CSRF-Token': token(form) },
    });
    assert.equal(expired.status, 401);
    checkHeaders(expired);
    console.log('[PASS] Header halaman dan API, JSON rusak, tipe payload, field terlarang, ID invalid dan submit setelah sesi berakhir');
}
