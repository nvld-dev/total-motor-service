import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

export async function checkFieldFocus(field) {
    await field.evaluate((element) => element.blur());
    const appearance = (element) => {
        const style = getComputedStyle(element);
        const wrapper = getComputedStyle(element.closest('.field-control'));
        const { x, y, width, height } = element.getBoundingClientRect();
        return {
            bounds: [x, y, width, height], width: style.borderTopWidth, radius: style.borderTopLeftRadius,
            color: style.borderTopColor, outline: style.outlineStyle, shadow: style.boxShadow,
            wrapperBorder: wrapper.borderTopWidth, wrapperShadow: wrapper.boxShadow,
        };
    };
    await field.scrollIntoViewIfNeeded();
    const normal = await field.evaluate(appearance);
    await field.focus();
    assert.equal(await field.evaluate((element) => element.matches(':focus-visible')), true);
    const active = await field.evaluate(appearance);
    assert.deepEqual(active, { ...normal, outline: 'none', color: 'rgb(234, 88, 12)' });
    assert.equal(active.width, '1px');
    assert.equal(active.radius, '8px');
    assert.equal(active.shadow, 'none');
    assert.equal(active.wrapperBorder, '0px');
    assert.equal(active.wrapperShadow, 'none');
    assert.notEqual(normal.color, active.color);
}

if (process.argv.includes('--standalone')) {
    const module = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(module.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const base = 'http://total-motor-service-2.localhost';
    try {
        for (const [width, height] of [[1440, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const page = await browser.newPage({ viewport: { width, height }, colorScheme: theme });
                await page.goto(base + '/dev/ui');
                for (const selector of ['#record-search', '#record-filter', '#sample-date', '#sample-amount', '.field textarea']) {
                    await checkFieldFocus(page.locator(selector));
                }
                const invalid = page.locator('.field input[aria-invalid="true"]').first();
                await checkFieldFocus(invalid);
                await invalid.evaluate((element) => element.blur());
                assert.equal(await invalid.getAttribute('aria-invalid'), 'true');
                assert.ok(await page.locator('#' + await invalid.getAttribute('aria-describedby')).isVisible());
                await page.goto(base + '/login');
                await checkFieldFocus(page.locator('#username'));
                await page.keyboard.press('Tab');
                const password = page.locator('#password');
                assert.ok(await password.evaluate((element) => element.matches(':focus-visible')));
                await checkFieldFocus(password);
                await page.close();
                console.log('[PASS] Fokus input, search, select, tanggal, nominal, textarea, error dan password ' + width + '×' + height + ' ' + theme);
            }
        }
    } finally {
        await browser.close();
    }
}
