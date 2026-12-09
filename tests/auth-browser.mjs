import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

export async function browserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const executablePath = process.env.TMS_CHROME_PATH
        ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined);
    const browser = await chromium.launch({
        executablePath, headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase04/login-background/', import.meta.url);
    try {
        console.log('Chrome ' + browser.version());
        await mkdir(screenshots, { recursive: true });
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const mobile = width < 1024;
                const context = await browser.newContext({
                    viewport: { width, height }, isMobile: mobile, hasTouch: mobile, colorScheme: theme,
                });
                try {
                    await reviewLogin(context, base, credentials, theme, width, height, screenshots);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function reviewLogin(context, base, credentials, theme, width, height, screenshots) {
    const page = await context.newPage();
    const failures = [];
    page.on('response', (response) => {
        const url = new URL(response.url());
        if (response.status() >= 400 && url.pathname.startsWith('/assets/')) failures.push(url.pathname);
    });
    page.on('requestfailed', (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/assets/')) failures.push(url.pathname);
    });
    page.on('pageerror', () => failures.push('Kesalahan JavaScript'));
    page.on('console', (message) => {
        if (message.type() === 'error') failures.push('Kesalahan konsol');
    });
    const [background] = await Promise.all([
        page.waitForResponse((response) => new URL(response.url()).pathname === '/assets/images/login-bg.webp'),
        page.goto(base + '/login', { waitUntil: 'networkidle' }),
    ]);
    assert.equal(background.status(), 200);
    assert.match(background.headers()['content-type'], /^image\/webp\b/);

    const root = page.locator('html');
    const username = page.locator('#username');
    const password = page.locator('#password');
    const toggle = page.getByRole('button', { name: 'Tampilkan kata sandi' });
    const button = page.getByRole('button', { name: 'Masuk', exact: true });
    const themeButton = page.getByRole('button', { name: 'Tema gelap' });
    const inFocus = (locator) => locator.evaluate((element) => element.matches(':focus-visible'));

    assert.equal(await root.getAttribute('data-theme'), theme);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    assert(await page.locator('.login-card').isVisible());
    const card = await page.locator('.login-card').boundingBox();
    assert(card.x >= 0 && card.x + card.width <= width && card.y >= 0 && card.y + card.height <= height);
    assert(await page.evaluate(async () => {
        await document.fonts.ready;
        return document.fonts.check('400 14px Poppins') && [...document.fonts].some((font) => font.status === 'loaded');
    }));
    const scene = await page.locator('.login-page').evaluate(async (element) => {
        const style = getComputedStyle(element);
        const photo = new Image();
        photo.src = '/assets/images/login-bg.webp';
        await photo.decode();
        return {
            background: style.backgroundImage, size: style.backgroundSize, height: element.offsetHeight,
            photoWidth: photo.naturalWidth, photoHeight: photo.naturalHeight,
        };
    });
    assert.match(scene.background, /linear-gradient.*login-bg\.webp/);
    assert.match(scene.size, /^cover(?:, cover)*$/);
    assert(scene.height >= height && scene.photoWidth > 0 && scene.photoHeight > 0);
    assert.equal(await page.locator('.login-form a').count(), 0);
    await page.screenshot({ path: fileURLToPath(new URL('login-' + width + '-' + theme + '.png', screenshots)) });

    await page.keyboard.press('Tab');
    assert(await inFocus(themeButton));
    await page.keyboard.press('Tab');
    assert(await inFocus(username));
    await page.keyboard.press('Tab');
    assert(await inFocus(password));
    await page.keyboard.press('Tab');
    assert(await inFocus(toggle));
    await page.keyboard.press('Tab');
    assert(await inFocus(button));
    await page.keyboard.press('Enter');
    assert.equal(await username.getAttribute('aria-invalid'), 'true');
    assert.equal(await password.getAttribute('aria-invalid'), 'true');
    assert(await inFocus(username));
    assert(await page.getByText('Masukkan kata sandi.', { exact: true }).isVisible());

    await username.fill(credentials.username);
    await password.fill(credentials.password);
    await toggle.click();
    assert.equal(await password.getAttribute('type'), 'text');
    assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
    await toggle.click();
    assert.equal(await password.getAttribute('type'), 'password');
    await themeButton.click();
    assert.equal(await root.getAttribute('data-theme'), theme === 'light' ? 'dark' : 'light');
    await themeButton.click();

    await page.evaluate(() => {
        document.addEventListener('submit', (event) => {
            // Observe the UI after its submit handler and keep this measurement on the same page.
            event.preventDefault();
            const submit = event.submitter;
            document.body.dataset.loadingObserved = String(submit.disabled && submit.getAttribute('aria-busy') === 'true'
                && submit.querySelector('.spinner').getClientRects().length > 0
                && submit.innerText.includes('Sedang masuk'));
        }, { once: true });
    });
    await button.click();
    assert.equal(await page.locator('body').getAttribute('data-loading-observed'), 'true');
    await page.reload({ waitUntil: 'networkidle' });
    await username.fill(credentials.username);
    await password.fill(credentials.password);
    await button.click();
    await page.waitForURL('**/dashboard');
    await page.getByText('Dashboard operasional belum tersedia').waitFor();
    assert.equal(await root.getAttribute('data-theme'), theme);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    assert.equal(await page.locator('.kpi-grid').count(), 0);
    const account = page.locator('.topbar summary');
    assert.equal(await account.getAttribute('aria-label'), 'Admin Dummy <TMS>');
    await account.click();
    await page.locator('.topbar .dropdown-item').click();
    const dialog = page.getByRole('dialog', { name: 'Keluar dari aplikasi?' });
    await dialog.waitFor();
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    assert(await account.evaluate((element) => document.activeElement === element));

    if (width < 1024) {
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        await page.locator('#mobile-drawer').getByRole('button', { name: 'Keluar', exact: true }).click();
    } else {
        await page.locator('#desktop-sidebar').getByRole('button', { name: 'Keluar', exact: true }).click();
    }
    await dialog.getByRole('button', { name: 'Keluar', exact: true }).click();
    await page.waitForURL('**/login');
    await page.getByRole('heading', { name: 'Masuk' }).waitFor();
    await page.goBack();
    await page.getByRole('heading', { name: 'Masuk' }).waitFor();
    assert.equal(await page.locator('#password').inputValue(), '');
    const storage = await page.evaluate(() => ({
        local: Object.keys(localStorage).sort(), session: Object.keys(sessionStorage),
    }));
    assert.deepEqual(storage, { local: ['tms-theme'], session: [] });
    assert.deepEqual(failures, []);
    console.log('[PASS] Chrome ' + width + 'x' + height + ' ' + theme + ', keyboard, loading, logout dan aset');
}
