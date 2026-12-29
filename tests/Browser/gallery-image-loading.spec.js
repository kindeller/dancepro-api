import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const loading = readFileSync('resources/views/components/gallery-image-loading.blade.php', 'utf8');
const style = loading.match(/<style>([\s\S]*?)<\/style>/)[1];
const script = loading.match(/<script[^\n]*>\n([\s\S]*?)<\/script>/)[1];
const viewerStyle = readFileSync('resources/views/components/gallery-photo-viewer.blade.php', 'utf8').match(/<style>([\s\S]*?)<\/style>/)[1];
const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="480" height="720"><rect width="480" height="720" fill="blue"/></svg>';
const cached = 'data:image/svg+xml,' + encodeURIComponent(svg);

for (const kind of ['competition', 'concert']) {
    test(`${kind} photo controls wait for each image, including cache, errors and preview changes`, async ({ page }) => {
        const prefix = kind === 'competition' ? 'gallery' : 'concert';
        const blade = readFileSync(`resources/views/customers/${kind === 'competition' ? 'competitions' : 'concerts'}/gallery.blade.php`, 'utf8');
        const galleryStyle = blade.match(/<style>([\s\S]*?)<\/style>/)[1];
        const tile = (id, src) => `<div class="${prefix}-photo-tile"><div class="${prefix}-photo-frame" data-photo-load-frame><a class="${prefix}-photo"><img src="${src}" alt="${id}"></a><div class="${prefix}-photo-actions" data-photo-load-actions><button>Heart</button><button>Cart</button></div></div></div>`;
        const html = `<style>${style}${galleryStyle}${viewerStyle}</style><div class="${prefix}-photos">${tile('slow', 'http://localhost/slow-photo')}${tile('cached', cached)}${tile('failed', 'http://localhost/failed-photo')}</div>`;
        await page.route('http://localhost/loading-fixture', route => route.fulfill({body:html, contentType:'text/html'}));
        let release;
        await page.route('http://localhost/slow-photo', async route => {
            await new Promise(resolve => { release = resolve; });
            await route.fulfill({body:svg, contentType:'image/svg+xml'});
        });
        await page.route('http://localhost/failed-photo', route => route.fulfill({status:404}));
        await page.goto('http://localhost/loading-fixture', {waitUntil:'domcontentloaded'});
        await page.addScriptTag({content:script});
        const slow = page.locator('[data-photo-load-frame]').nth(0);
        const cachedFrame = page.locator('[data-photo-load-frame]').nth(1);
        const failed = page.locator('[data-photo-load-frame]').nth(2);
        await expect(slow.locator('[data-photo-load-actions]')).not.toBeVisible();
        await expect(cachedFrame.locator('[data-photo-load-actions]')).toBeVisible();
        await expect(failed.locator('[data-photo-load-actions]')).not.toBeVisible();
        await expect.poll(() => typeof release).toBe('function');
        release();
        await expect(slow.locator('[data-photo-load-actions]')).toBeVisible();
        const bounds = await slow.evaluate(frame => {
            const a = frame.getBoundingClientRect(), b = frame.querySelector('img').getBoundingClientRect();
            return {width:a.width, imageWidth:b.width, height:a.height, imageHeight:b.height};
        });
        expect(bounds.width).toBe(bounds.imageWidth);
        expect(bounds.height).toBe(bounds.imageHeight);
        expect(bounds.imageHeight / bounds.imageWidth).toBeCloseTo(1.5);
        // Large previews reuse their image element when previous/next is pressed.
        let releaseNext;
        await page.route('http://localhost/next-photo', async route => {
            await new Promise(resolve => { releaseNext = resolve; });
            await route.fulfill({body:svg, contentType:'image/svg+xml'});
        });
        await slow.locator('img').evaluate(image => { image.src='http://localhost/next-photo'; });
        await expect(slow.locator('[data-photo-load-actions]')).not.toBeVisible();
        await expect.poll(() => typeof releaseNext).toBe('function');
        releaseNext();
        await expect(slow.locator('[data-photo-load-actions]')).toBeVisible();
    });
}
