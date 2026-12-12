import assert from 'node:assert/strict';

function snapshot() {
    const sidebar = document.getElementById('desktop-sidebar');
    const brand = sidebar.querySelector('.wordmark').getBoundingClientRect();
    const bar = document.querySelector('.topbar').getBoundingClientRect();
    const nav = document.querySelector('.bottom-navigation').getBoundingClientRect();
    const shell = sidebar.getBoundingClientRect();
    return {
        viewport: [document.documentElement.clientWidth, window.innerHeight],
        scroll: [window.scrollX, window.scrollY, sidebar.querySelector('.module-navigation').scrollTop],
        pageHeight: document.scrollingElement.scrollHeight,
        rowsHeight: document.querySelector('.data-table:has(tbody [data-dropdown])')?.getBoundingClientRect().height,
        sidebar: [shell.top, shell.height, shell.width],
        brand: [brand.top, brand.bottom, brand.height],
        bar: [bar.top, bar.bottom, bar.height],
        bottomBar: nav.height ? nav.top : window.innerHeight,
    };
}

export async function verifyFloatingActions(page, listing) {
    // The compact KPI row can leave the ten-row tablet fixture shorter than the viewport.
    // Supply scroll room for this interaction test without changing the application layout.
    const spacer = await page.evaluateHandle(() => {
        const scroll = document.scrollingElement;
        if (scroll.scrollHeight - scroll.clientHeight >= 24) return null;
        const element = document.createElement('div');
        element.style.height = '25vh';
        element.setAttribute('aria-hidden', 'true');
        document.body.append(element);
        return element;
    });
    try {
        await checkFloatingActions(page, listing);
    } finally {
        await spacer.evaluate((element) => element?.remove());
        await spacer.dispose();
    }
}

async function checkFloatingActions(page, listing) {
    const submitters = listing.locator('[data-record]:visible [data-dropdown] > summary');
    const last = await submitters.count() - 1;
    assert.equal(last, 9);
    const desktop = page.viewportSize().width >= 1024;
    if (desktop) {
        const initial = await page.evaluate(snapshot);
        assert.deepEqual(initial.sidebar, [0, initial.viewport[1], 256]);
        assert.deepEqual(initial.brand, [0, 64, 64]);
        const nav = page.locator('#desktop-sidebar .module-navigation');
        const expected = await nav.evaluate((element) => {
            element.scrollTop = 60;
            return Math.min(60, element.scrollHeight - element.clientHeight);
        });
        assert.equal(await nav.evaluate((element) => element.scrollTop), expected);
        assert.equal(await page.evaluate(() => window.scrollY), initial.scroll[1]);
    }
    const directions = new Set();
    let testedScrolled = false;
    for (const index of [0, Math.floor(last / 2), last]) {
        const trigger = submitters.nth(index);
        await trigger.evaluate((element, isLast) => {
            const nav = document.querySelector('.bottom-navigation').getBoundingClientRect();
            const bottom = nav.height ? nav.top : window.innerHeight;
            const rect = element.getBoundingClientRect();
            const target = isLast ? bottom - rect.height - 24 : Math.min(460, bottom * 0.55);
            window.scrollTo(0, window.scrollY + rect.top - target);
        }, index === last);
        const before = await page.evaluate(snapshot);
        const anchor = await trigger.boundingBox();
        assert.ok(anchor.y >= before.bar[1] && anchor.y + anchor.height <= before.bottomBar);
        testedScrolled ||= before.scroll[1] > 0;
        if (page.viewportSize().width < 1024) await trigger.tap();
        else await trigger.click();
        const panel = trigger.locator('..').locator('.dropdown-panel');
        await panel.waitFor();
        const afterOpen = await page.evaluate(snapshot);
        assert.deepEqual(afterOpen, before, 'Membuka dropdown mempertahankan scroll dan dimensi shell/tabel.');
        if (desktop) {
            assert.deepEqual(afterOpen.sidebar, [0, before.viewport[1], 256]);
            assert.deepEqual(afterOpen.brand, afterOpen.bar);
        }
        const box = await panel.boundingBox();
        assert.ok(box.x >= 0 && box.x + box.width <= before.viewport[0]);
        assert.ok(box.y >= before.bar[1] && box.y + box.height <= before.bottomBar);
        directions.add(box.y >= anchor.y + anchor.height ? 'down' : 'up');
        assert.ok(box.y >= anchor.y + anchor.height || box.y + box.height <= anchor.y);
        const visibleToPointer = await panel.evaluate((element) => {
            const bounds = element.getBoundingClientRect();
            const target = document.elementFromPoint(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2);
            return element.contains(target);
        });
        assert.ok(visibleToPointer);
        if (index === 0) {
            await trigger.focus();
            await page.keyboard.press('Tab');
            await panel.getByRole('button', { name: 'Detail', exact: true }).and(page.locator(':focus')).waitFor();
            await page.keyboard.press('Escape');
            await trigger.and(page.locator(':focus')).waitFor();
        } else if (index === last) {
            await trigger.focus();
            await page.keyboard.press('End');
            assert.ok(await panel.evaluate((element) => element.contains(document.activeElement)));
            await page.keyboard.press('Escape');
            await trigger.and(page.locator(':focus')).waitFor();
            await page.keyboard.press('Enter');
            await page.keyboard.press('ArrowDown');
            await page.keyboard.press('Enter');
            const dialog = page.locator('dialog[open]');
            await dialog.waitFor();
            await page.keyboard.press('Escape');
            await dialog.waitFor({ state: 'hidden' });
            await trigger.and(page.locator(':focus')).waitFor();
        } else {
            await page.mouse.click(before.viewport[0] - 5, before.bar[1] + 4);
        }
        await panel.waitFor({ state: 'hidden' });
        assert.deepEqual(await page.evaluate(snapshot), before, 'Menutup dropdown mempertahankan scroll dan dimensi shell/tabel.');
    }
    assert.deepEqual([...directions].sort(), ['down', 'up']);
    if (page.viewportSize().height < 1024 || !desktop) assert.equal(testedScrolled, true);

    const middle = submitters.nth(Math.floor(last / 2));
    const hasRoomToScroll = await middle.evaluate((element) => {
        const offset = window.scrollY + element.getBoundingClientRect().top - window.innerHeight * 0.5;
        window.scrollTo(0, offset);
        return document.scrollingElement.scrollHeight - window.innerHeight - window.scrollY >= 24;
    });
    if (hasRoomToScroll) {
        await middle.click();
        const panel = middle.locator('..').locator('.dropdown-panel');
        const before = await page.evaluate(snapshot);
        const initialY = (await panel.boundingBox()).y;
        await page.evaluate(async () => {
            window.scrollBy(0, 24);
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        });
        const after = await page.evaluate(snapshot);
        assert.deepEqual(after, { ...before, scroll: [before.scroll[0], before.scroll[1] + 24, before.scroll[2]] });
        assert.notEqual((await panel.boundingBox()).y, initialY);
        await page.keyboard.press('Escape');
        await panel.waitFor({ state: 'hidden' });
        assert.deepEqual(await page.evaluate(snapshot), after);
    }

    if (await listing.locator('.data-table').isVisible()) {
        const trigger = submitters.first();
        const cell = trigger.locator('xpath=ancestor::td');
        try {
            await cell.evaluate((element) => { element.style.contain = 'paint'; });
            await trigger.scrollIntoViewIfNeeded();
            await trigger.click();
            const detail = trigger.locator('..').getByRole('button', { name: 'Detail', exact: true });
            const box = await detail.boundingBox();
            assert.ok(box);
            await detail.click({ trial: true, timeout: 2500 });
            await page.keyboard.press('Escape');
        } finally {
            await cell.evaluate((element) => { element.style.removeProperty('contain'); });
        }
    }
    await page.evaluate(() => {
        window.scrollTo(0, 0);
        document.querySelector('#desktop-sidebar .module-navigation').scrollTop = 0;
    });
}
