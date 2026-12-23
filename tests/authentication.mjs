import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync } from 'node:fs';
import { realpath, rm } from 'node:fs/promises';
import net from 'node:net';
import path from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const php = process.env.TMS_PHP ?? (process.platform === 'win32'
    ? 'C:/laragon/bin/php/php-8.3.37-nts-Win32-vs16-x64/php.exe' : 'php');
const cookieName = 'TMS2SESSIDTEST';
const tag = randomBytes(12).toString('hex');
const username = 'auth-' + tag + '-active';
const inactive = 'auth-' + tag + '-inactive';
const revoked = 'auth-' + tag + '-revoke';
const password = ' ' + randomBytes(18).toString('hex') + ' ';
const servers = [];
const storageRuns = new Set();

function check(result, message) {
    assert.ok(result, message);
}

function pass(message) {
    console.log('[PASS] ' + message);
}

function fixture(operation) {
    const result = spawnSync(php, ['tests/auth-fixture.php', operation, tag], {
        cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true,
        input: operation === 'create' ? password : '',
    });
    check(result.status === 0, 'Fixture gagal pada operasi ' + operation);
}

async function freePort() {
    const listener = net.createServer();
    await new Promise((resolve, reject) => listener.once('error', reject).listen(0, '127.0.0.1', resolve));
    const { port } = listener.address();
    await new Promise((resolve, reject) => listener.close((error) => error ? reject(error) : resolve()));
    return port;
}

async function server(config = {}, router) {
    const port = await freePort();
    const environment = {
        ...process.env, APP_ENV: 'test', AUTH_TEST_RUN: tag,
        AUTH_IDLE_TIMEOUT: '1800', AUTH_ABSOLUTE_LIFETIME: '43200',
        AUTH_RATE_LIMIT: '5', AUTH_RATE_SOURCE_LIMIT: '30', AUTH_RATE_WINDOW: '5',
        ...config,
    };
    if (environment.APP_ENV === 'test') storageRuns.add(environment.AUTH_TEST_RUN);
    const args = ['-S', '127.0.0.1:' + port, '-t', 'public'];
    if (router) args.push(router);
    const child = spawn(php, args, {
        cwd: root, env: environment, stdio: 'ignore', windowsHide: true,
    });
    const closed = new Promise((resolve) => {
        child.once('error', resolve);
        child.once('close', resolve);
    });
    const url = 'http://127.0.0.1:' + port;
    servers.push({ child, closed, url });
    for (let attempt = 0; attempt < 50; attempt++) {
        try {
            await fetch(url + '/assets/icons/favicon.svg');
            return url;
        } catch {
            await wait(100);
        }
    }
    throw new Error('Server PHP test tidak dapat dijalankan.');
}

async function stopServer(url) {
    const server = servers.find((entry) => entry.url === url && entry.child.exitCode === null);
    if (server) {
        server.child.kill();
        await server.closed;
    }
}

function client(base, initialCookie = '') {
    let cookie = initialCookie;
    return {
        cookie: () => cookie,
        async request(route, { method = 'GET', fields, body, headers = {} } = {}) {
            const response = await fetch(base + route, {
                method, redirect: 'manual', body: body ?? (fields && new URLSearchParams(fields)),
                headers: cookie ? { ...headers, Cookie: cookie } : headers,
            });
            for (const item of response.headers.getSetCookie()) {
                if (item.startsWith(cookieName + '=')) cookie = item.split(';', 1)[0];
            }
            return { status: response.status, headers: response.headers, body: await response.text() };
        },
    };
}

function token(page) {
    const value = page.body.match(/name="_csrf" value="([a-f0-9]{64})"/)?.[1];
    check(Boolean(value), 'Token formulir tersedia.');
    return value;
}

async function submit(agent, csrf, fields, route = '/login') {
    return agent.request(route, { method: 'POST', fields: { _csrf: csrf, ...fields } });
}

async function login(agent, credentials = { username, password }, route = '/login') {
    return submit(agent, token(await agent.request('/login')), credentials, route);
}

function redirect(response, status, route) {
    assert.equal(response.status, status);
    assert.equal(response.headers.get('location'), route);
}

function bodyIncludes(response, phrase) {
    check(response.body.includes(phrase), 'Isi respons harus memuat ' + phrase);
}

async function requestTests(base) {
    const guest = client(base);
    redirect(await guest.request('/'), 302, '/login');
    redirect(await guest.request('/index.php'), 302, '/login');
    redirect(await guest.request('/dashboard'), 302, '/login');
    assert.equal((await guest.request('/dashboard', { headers: { Accept: 'application/json' } })).status, 401);
    assert.equal((await guest.request('/dev/ui')).status, 404);
    const method = await guest.request('/logout');
    assert.equal(method.status, 405);
    assert.equal(method.headers.get('allow'), 'POST');
    assert.equal((await guest.request('/login', { method: 'PUT' })).status, 405);
    assert.equal((await guest.request('/dashboard', { method: 'POST' })).status, 405);
    pass('Root, rute tamu, metode HTTP, akses JSON, dan 404 rute development pada APP_ENV=test');

    const agent = client(base);
    const page = await agent.request('/login', { headers: { 'X-Forwarded-Proto': 'https' } });
    assert.equal(page.status, 200);
    assert.equal(page.headers.get('cache-control'), 'no-store');
    const cookie = page.headers.getSetCookie().join(' ');
    check(/HttpOnly/i.test(cookie) && /SameSite=Lax/i.test(cookie) && /path=\//i.test(cookie)
        && !/;\s*Secure/i.test(cookie), 'Atribut cookie sesi HTTP lokal.');
    const before = agent.cookie();
    const csrf = token(page);

    let response = await agent.request('/login', { method: 'POST', fields: { username, password } });
    assert.equal(response.status, 403);
    bodyIncludes(response, 'Formulir tidak dapat diverifikasi');
    const json = await agent.request('/login', {
        method: 'POST', fields: { username, password }, headers: { Accept: 'application/json', 'X-CSRF-Token': 'salah' },
    });
    assert.equal(json.status, 403);
    check(json.headers.get('content-type').startsWith('application/json'), 'CSRF JSON mengembalikan JSON.');
    bodyIncludes(json, 'Formulir tidak dapat diverifikasi');
    response = await submit(client(base), csrf, { username, password });
    assert.equal(response.status, 403);
    pass('CSRF login menolak token kosong, salah, dan token milik sesi lain pada HTML serta JSON');

    const invalidInputs = [
        [{ username: '', password: '' }, 'Masukkan username.', 'Masukkan kata sandi.'],
        [{ username: "dummy'--", password }, 'Gunakan maksimal 50', null],
        [{ username: '<b>dummy</b>', password }, '&lt;b&gt;dummy&lt;/b&gt;', null],
        [{ 'username[]': username, 'password[]': password }, 'Masukkan username.', 'Masukkan kata sandi.'],
        [{ username, password: 'x'.repeat(73) }, 'Kata sandi tidak valid.', null],
        [{ username, password: 'dummy\0password' }, 'Kata sandi tidak valid.', null],
    ];
    for (const [fields, first, second] of invalidInputs) {
        redirect(await submit(agent, csrf, fields), 303, '/login');
        const form = await agent.request('/login');
        bodyIncludes(form, first);
        if (second) bodyIncludes(form, second);
        check(!form.body.includes('<b>dummy</b>') && !form.body.includes(password), 'Input tidak dirender sebagai markup atau password.');
    }
    for (const credentials of [
        { username: 'unknown-' + tag, password },
        { username, password: password.trim() },
        { username: inactive, password },
    ]) {
        redirect(await submit(agent, csrf, credentials), 303, '/login');
        const form = await agent.request('/login');
        bodyIncludes(form, 'Username atau kata sandi salah.');
        check(!form.body.includes(password), 'Kata sandi tidak tersimpan dalam feedback.');
    }
    pass('Validasi server, input bentuk array, metakarakter SQL, escaping HTML, akun salah/nonaktif dan pesan generik');

    const fixed = client(base, cookieName + '=' + randomBytes(16).toString('hex'));
    const provided = fixed.cookie();
    await fixed.request('/login');
    check(fixed.cookie() !== provided, 'Strict mode mengganti ID sesi yang dipasok dan belum dikenal.');
    response = await submit(agent, csrf, { username: ' ' + username.toUpperCase() + ' ', password },
        '/login?next=https://example.invalid/');
    redirect(response, 303, '/dashboard');
    const signedIn = agent.cookie();
    check(signedIn !== before, 'ID sesi berubah setelah autentikasi.');
    redirect(await client(base, before).request('/dashboard'), 302, '/login');
    redirect(await agent.request('/'), 302, '/dashboard');
    redirect(await agent.request('/login'), 302, '/dashboard');
    const dashboard = await agent.request('/dashboard');
    assert.equal(dashboard.status, 200);
    assert.equal(dashboard.headers.get('cache-control'), 'no-store');
    bodyIncludes(dashboard, 'Admin Dummy &lt;TMS&gt;');
    bodyIncludes(dashboard, 'data-dashboard-content');
    const logoutToken = token(dashboard);
    check(logoutToken !== csrf && !dashboard.body.includes(password), 'Token dirotasi dan password tidak dirender.');
    pass('Login aktif dari MySQL, trim username, password utuh, regenerasi sesi, redirect tetap, dashboard terlindungi');

    response = await agent.request('/logout', { method: 'POST' });
    assert.equal(response.status, 403);
    response = await submit(agent, 'salah', {}, '/logout');
    assert.equal(response.status, 403);
    assert.equal((await agent.request('/dashboard')).status, 200);
    response = await agent.request('/logout', { method: 'POST', headers: { 'X-CSRF-Token': logoutToken } });
    redirect(response, 303, '/login');
    check(/Max-Age=0/i.test(response.headers.getSetCookie().join(' ')), 'Cookie sesi dihapus saat logout.');
    redirect(await agent.request('/dashboard'), 302, '/login');
    redirect(await client(base, signedIn).request('/dashboard'), 302, '/login');
    pass('Logout menolak token kosong/salah, menerima header Fetch, menghapus cookie dan membatalkan sesi lama');

    const account = client(base);
    redirect(await login(account, { username: revoked, password }), 303, '/dashboard');
    assert.equal((await account.request('/dashboard')).status, 200);
    const stale = account.cookie();
    fixture('revoke');
    redirect(await account.request('/dashboard'), 302, '/login');
    bodyIncludes(await account.request('/login'), 'Sesi berakhir');
    redirect(await client(base, stale).request('/dashboard'), 302, '/login');
    pass('Middleware mencabut akses ketika akun dinonaktifkan');
}

async function rateTests() {
    const run = randomBytes(12).toString('hex');
    const [first, second] = await Promise.all([
        server({ AUTH_TEST_RUN: run }), server({ AUTH_TEST_RUN: run }),
    ]);
    const agents = Array.from({ length: 8 }, (_, index) => client(index % 2 ? first : second));
    const pages = await Promise.all(agents.map((agent) => agent.request('/login')));
    const wrong = { username, password: 'password-dummy-salah' };
    const responses = await Promise.all(agents.map((agent, index) => submit(agent, token(pages[index]), wrong)));
    assert.deepEqual(responses.map(({ status }) => status).sort(), [303, 303, 303, 303, 429, 429, 429, 429]);
    for (const response of responses.filter(({ status }) => status === 429)) {
        assert(Number(response.headers.get('retry-after')) > 0);
        bodyIncludes(response, 'Terlalu banyak percobaan masuk.');
    }
    const newBrowser = client(second);
    const csrf = token(await newBrowser.request('/login'));
    const blocked = await newBrowser.request('/login', {
        method: 'POST', fields: { _csrf: csrf, username: username.toUpperCase(), password },
        headers: { 'X-Forwarded-For': '192.0.2.40', 'X-Real-IP': '192.0.2.41' },
    });
    assert.equal(blocked.status, 429);
    await wait((Number(blocked.headers.get('retry-after')) + 0.1) * 1000);
    redirect(await submit(newBrowser, csrf, { username, password }), 303, '/dashboard');
    pass('Dua proses dan delapan sesi gagal bersamaan menghasilkan tepat empat 303 dan empat 429; jendela pulih');

    const sourceBase = await server({ AUTH_TEST_RUN: randomBytes(12).toString('hex'), AUTH_RATE_SOURCE_LIMIT: '3' });
    const source = client(sourceBase);
    for (let index = 0; index < 3; index++) {
        const response = await login(source, { username: 'unknown-' + index, password });
        assert.equal(response.status, index < 2 ? 303 : 429);
    }
    assert.equal((await login(client(sourceBase))).status, 429);
    pass('Batas per alamat berlaku untuk kegagalan lintas username');
}

async function expiryTests() {
    const idle = await server({ AUTH_TEST_RUN: randomBytes(12).toString('hex'), AUTH_IDLE_TIMEOUT: '2' });
    const agent = client(idle);
    redirect(await login(agent), 303, '/dashboard');
    await wait(2200);
    redirect(await agent.request('/dashboard'), 302, '/login');
    bodyIncludes(await agent.request('/login'), 'Sesi berakhir');

    const absolute = await server({
        AUTH_TEST_RUN: randomBytes(12).toString('hex'), AUTH_IDLE_TIMEOUT: '3', AUTH_ABSOLUTE_LIFETIME: '5',
    });
    const active = client(absolute);
    redirect(await login(active), 303, '/dashboard');
    await wait(1100);
    assert.equal((await active.request('/dashboard')).status, 200);
    await wait(1100);
    assert.equal((await active.request('/dashboard')).status, 200);
    await wait(1100);
    assert.equal((await active.request('/dashboard')).status, 200);
    await wait(1100);
    const nearLimit = await active.request('/dashboard');
    if (nearLimit.status === 200) {
        await wait(1100);
        redirect(await active.request('/dashboard'), 302, '/login');
    } else {
        redirect(nearLimit, 302, '/login');
    }
    bodyIncludes(await active.request('/login'), 'Sesi berakhir');
    pass('Idle timeout 2 detik dan masa absolut 5 detik diuji terpisah dengan sesi yang terus aktif');
}

async function deploymentTests() {
    const production = client(await server({ APP_ENV: 'production' }));
    assert.equal((await production.request('/dev/ui')).status, 404);
    assert.equal((await production.request('/login', { headers: { 'X-Forwarded-Proto': 'https' } })).status, 403);
    const secure = client(await server({ AUTH_TEST_RUN: randomBytes(12).toString('hex') }, 'tests/auth-https-router.php'));
    const secureLogin = await secure.request('/login');
    assert.equal(secureLogin.status, 200);
    check(/;\s*Secure/i.test(secureLogin.headers.getSetCookie().join(' ')), 'Sinyal HTTPS dari server mengaktifkan Secure.');
    const broken = client(await server({ AUTH_TEST_RUN: randomBytes(12).toString('hex'), DB_TEST_PORT: '1' }));
    const unavailable = await login(broken);
    assert.equal(unavailable.status, 500);
    check(unavailable.body.trim() === 'Terjadi kesalahan internal.', 'Kesalahan database harus generik.');
    pass('Mode production menolak HTTP, rute development 404, sinyal HTTPS server mengaktifkan Secure, dan error MySQL generik');
}

async function cleanup() {
    await Promise.all(servers.map(async ({ child, closed }) => {
        if (child.exitCode === null) child.kill();
        await closed;
    }));
    const parent = path.join(root, 'storage', 'auth', 'test');
    for (const run of storageRuns) {
        const directory = path.join(parent, run);
        if (!existsSync(directory)) continue;
        const resolved = await realpath(directory);
        check(resolved === path.join(await realpath(parent), run), 'Batas pembersihan fixture autentikasi.');
        await rm(resolved, { force: true, recursive: true });
    }
}

let fixturesCreated = false;
try {
    fixture('create');
    fixturesCreated = true;
    pass('Seeder Phase 02 membuat tiga akun dummy dan menyimpan hash pada database uji');
    const base = await server();
    if (process.argv.includes('--field-focus')) {
        const { fieldFocusBrowserTests } = await import('./field-focus-browser.mjs');
        await fieldFocusBrowserTests(base, { username, password });
    } else if (process.argv.includes('--phase13-1')) {
        const { systemWorkflowTests } = await import('./system-workflow.mjs');
        await systemWorkflowTests({ base, client, login, php, root, tag, password });
    } else if (process.argv.includes('--phase13-2-security')) {
        const { phase13SecurityTests } = await import('./phase13-2-security.mjs');
        await phase13SecurityTests({ base, client, login, root, server, token });
    } else if (process.argv.includes('--phase13-2-benchmark')) {
        const { phase13Benchmark } = await import('./phase13-2-benchmark.mjs');
        await phase13Benchmark({ base, client, login, php, root, tag, token });
    } else if (process.argv.includes('--dashboard-actions')) {
        const { dashboardBrowserTests } = await import('./dashboard-browser.mjs');
        const agent = client(base);
        check((await login(agent)).status === 303, 'Sesi aktif untuk Chrome.');
        await dashboardBrowserTests({ base, cookie: agent.cookie(), php, root, tag, actionsOnly: true });
    } else if (process.argv.includes('--dashboard')) {
        const { dashboardTests } = await import('./dashboard.mjs');
        await dashboardTests({ base, client, login, fixture, server, php, root, tag, password });
        if (process.argv.includes('--browser')) {
            const { dashboardBrowserTests } = await import('./dashboard-browser.mjs');
            const agent = client(base);
            check((await login(agent)).status === 303, 'Sesi aktif untuk Chrome.');
            await dashboardBrowserTests({ base, cookie: agent.cookie(), php, root, tag });
        }
    } else if (process.argv.includes('--financial-integration')) {
        const { financialIntegrationTests } = await import('./financial-integration.mjs');
        await financialIntegrationTests({ base, client, login, php, root, tag, password });
    } else if (process.argv.includes('--financial-reports')) {
        const { financialReportTests } = await import('./financial-reports.mjs');
        await financialReportTests({ base, client, login, fixture, server, php, root, tag, password });
        if (process.argv.includes('--browser')) {
            const { financialReportBrowserTests } = await import('./financial-reports-browser.mjs');
            const agent = client(base);
            check((await login(agent)).status === 303, 'Sesi aktif untuk Chrome.');
            await financialReportBrowserTests({ base, cookie: agent.cookie(), php, root, tag });
        }
    } else if (process.argv.includes('--expenses')) {
        const { expenseTests } = await import('./expenses.mjs');
        await expenseTests({ base, client, login, server, php, root, tag, password });
    } else if (process.argv.includes('--phase09') || process.argv.includes('--phase10')) {
        const { phase09Tests } = await import('./phase09.mjs');
        await phase09Tests({ base, client, login, php, root, tag, reminderLifecycle: process.argv.includes('--phase10') });
    } else if (process.argv.includes('--reminders')) {
        const { reminderTests } = await import('./reminders.mjs');
        await reminderTests({ base, client, login, php, root, tag });
        const { reminderWhatsAppTests } = await import('./reminder-whatsapp.mjs');
        await reminderWhatsAppTests({ base, client, login, server, php, root, tag, password });
        if (process.argv.includes('--browser')) {
            const { reminderBrowserTests } = await import('./reminder-browser.mjs');
            await reminderBrowserTests({ base, client, login, php, root, tag });
        }
    } else if (process.argv.includes('--service-scheduling')) {
        const { serviceScheduleTests } = await import('./service-scheduling.mjs');
        await serviceScheduleTests({ base, client, login, server, php, root, tag });
        if (process.argv.includes('--browser')) {
            const { servicePosTests } = await import('./service-pos-browser.mjs');
            await servicePosTests({ base, php, root, tag, username, password });
        }
    } else if (['--service-pos', '--retail-pos', '--payment-ui', '--cancellation-ui'].some((flag) => process.argv.includes(flag))) {
        const { servicePosTests } = await import('./service-pos-browser.mjs');
        await servicePosTests({ base, php, root, tag, username, password });
    } else if (process.argv.includes('--kpi')) {
        const { kpiBrowserTests } = await import('./kpi-browser.mjs');
        await kpiBrowserTests({ base, client, login, php, root, tag, username, password });
    } else if (process.argv.includes('--service-history')) {
        const { serviceHistoryTests } = await import('./service-history.mjs');
        await serviceHistoryTests({ base, client, login, php, root, tag, username, password });
    } else if (process.argv.includes('--receipts')) {
        const { receiptTests } = await import('./receipts.mjs');
        await receiptTests({ base, client, login, php, root, tag, username, password });
    } else if (process.argv.includes('--transactions')) {
        const { transactionTests } = await import('./transactions.mjs');
        await transactionTests({ base, client, login, server, stopServer, php, root, tag, password });
    } else if (process.argv.includes('--payments')) {
        const { paymentTests } = await import('./payments.mjs');
        await paymentTests({ base, client, login, server, stopServer, php, root, tag, password });
    } else if (process.argv.includes('--cancellations')) {
        const { cancellationTests } = await import('./cancellations.mjs');
        await cancellationTests({ base, client, login, server, php, root, tag, password });
    } else if (process.argv.includes('--inventory-integration')) {
        const { inventoryIntegrationTests } = await import('./inventory-integration.mjs');
        await inventoryIntegrationTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--prices')) {
        const { priceTests } = await import('./prices.mjs');
        await priceTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--inventory')) {
        const { inventoryTests } = await import('./inventory.mjs');
        await inventoryTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--service-items')) {
        const { serviceItemTests } = await import('./service-items.mjs');
        await serviceItemTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--spareparts')) {
        const { sparepartTests } = await import('./spareparts.mjs');
        await sparepartTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--vehicles')) {
        const { vehicleTests } = await import('./vehicles.mjs');
        await vehicleTests({ base, client, login, server, php, root, tag, username, password });
    } else if (process.argv.includes('--customers')) {
        const { customerTests } = await import('./customers.mjs');
        await customerTests({ base, client, login, server, php, root, tag, username, password });
    } else {
        await requestTests(base);
        await rateTests();
        await expiryTests();
        await deploymentTests();
        if (process.argv.includes('--browser')) {
            const { browserTests } = await import('./auth-browser.mjs');
            await browserTests(base, { username, password });
        }
    }
} finally {
    try {
        if (fixturesCreated) fixture('cleanup');
    } finally {
        await cleanup();
    }
}
