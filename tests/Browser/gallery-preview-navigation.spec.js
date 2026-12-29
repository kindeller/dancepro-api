import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const foundation = readFileSync('resources/views/layouts/partials/foundation-styles.blade.php', 'utf8');

const pixel = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"/>');
const form = (kind, concert) => `<form action="http://localhost/save-selection" ${concert ? 'data-selection-form data-preview-form data-kind' : 'data-selection-form data-selection-kind'}="${kind}">
<input name="product" value="photo"><input name="${concert ? 'asset_uuid' : 'photo_uuid'}" ${concert ? '' : 'data-viewer-photo'} value="one"><input name="action" data-viewer-action value="add"><button type="submit" ${kind === 'cart' ? 'data-viewer-cart' : 'data-viewer-favourite'}>${kind}</button></form>`;

for (const kind of ['competition', 'concert']) {
    test(`${kind} preview arrows work during and after saving to cart`, async ({ page }) => {
        const concert = kind === 'concert';
        const blade = readFileSync(`resources/views/customers/${concert ? 'concerts' : 'competitions'}/gallery.blade.php`, 'utf8');
        const script = [...blade.matchAll(/<script[^\n]*>\n([\s\S]*?)<\/script>/g)].at(-1)[1]
            .replace(/{{[\s\S]*?}}/g, 'false').replace('@json($focusPhoto)', 'null');
        const prefix = concert ? 'concert' : 'gallery';
        const photos = ['one', 'two', 'three'].map((uuid, index) => concert
            ? `<article class="concert-photo-tile" data-asset="${uuid}" data-preview="${pixel}#${index}" data-owned="false" data-cart="false" data-favourite="false"><a href="#" class="concert-photo">Open ${uuid}</a></article>`
            : `<article data-photo-uuid="${uuid}"><a href="#" data-preview="${pixel}#${index}" data-cart="false" data-favourite="false">Open ${uuid}</a></article>`).join('');
        const html = `${foundation}<div id="${prefix}-photos">${photos}</div><div id="${prefix}-selection-bar"><input id="gallery-selection-action"><span id="${prefix}-selection-count"></span><button id="${prefix}-selection-submit"></button><div id="gallery-selection-fields"></div><button id="${prefix}-selection-cancel"></button></div>
<div id="${prefix}-feedback" hidden></div><dialog tabindex="-1" id="${concert ? 'concert-viewer' : 'gallery-photo-viewer'}"><div data-photo-load-frame><img id="${prefix === 'gallery' ? 'gallery-viewer' : 'concert-viewer'}-image"><div id="gallery-viewer-feedback" hidden></div><span data-photo-load-actions>${form('cart', concert)}${form('favourite', concert)}</span></div><span data-photo-position></span><button data-previous>Previous</button><button data-next>Next</button><button data-close>Close</button></dialog>`;
        await page.route('http://localhost/preview-fixture', route => route.fulfill({ body: html, contentType: 'text/html' }));
        let release;
        await page.route('http://localhost/save-selection', async route => {
            await new Promise(resolve => { release = resolve; });
            await route.fulfill({ json: { success: true, message: 'Saved', data: { product: 'photo', photo_uuid: 'one', asset_uuid: 'one', in_cart: true, is_favourite: false, cart_count: 1, favourite_count: 0 } } });
        });
        await page.goto('http://localhost/preview-fixture');
        await page.addScriptTag({ content: script });
        await page.getByRole('link', { name: 'Open one' }).click();
        const viewer = page.locator('dialog');
        const cart = viewer.locator('[data-viewer-cart]');
        const image = viewer.locator('img');
        await cart.click();
        await expect(cart).toBeDisabled();
        await page.keyboard.press('ArrowRight');
        await expect(image).toHaveAttribute('src', `${pixel}#1`);
        await expect.poll(() => typeof release).toBe('function');
        release();
        await expect(cart).toBeEnabled();
        await page.keyboard.press('ArrowRight');
        await expect(image).toHaveAttribute('src', `${pixel}#2`);
        await page.keyboard.press('ArrowLeft');
        await expect(image).toHaveAttribute('src', `${pixel}#1`);
        await page.keyboard.press('ArrowLeft');
        await expect(image).toHaveAttribute('src', `${pixel}#0`);
        await page.keyboard.press('ArrowLeft');
        await expect(image).toHaveAttribute('src', `${pixel}#0`);
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('Tab');
        await expect.poll(() => page.evaluate(() => getComputedStyle(document.activeElement).outlineColor)).toBe('rgb(10, 160, 219)');
        await expect.poll(() => page.evaluate(() => getComputedStyle(document.body, '::selection').backgroundColor)).toBe('rgb(10, 160, 219)');
        await page.keyboard.press('Escape');
        await expect(viewer).not.toBeVisible();
        await page.keyboard.press('ArrowLeft');
        await expect(viewer).not.toBeVisible();
    });
}
