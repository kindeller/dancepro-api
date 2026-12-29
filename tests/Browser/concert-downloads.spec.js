import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

// Exercise the real download script without media transfers or a streaming player.
test('download-only concert supports pause, resume and reset without duplicate requests', async ({ page }) => {
    await page.clock.install();
    await page.setContent(`
        <a data-concert-download="https://example.test/one">One</a>
        <a data-concert-download="https://example.test/two">Two</a>
        <a data-concert-download="https://example.test/three">Three</a>
        <p id="download-status" role="status"></p>
        <button id="download-all">Start</button>
        <button id="download-pause" disabled>Pause</button>
        <button id="download-reset">Reset</button>
    `);
    await page.evaluate(() => {
        window.downloadRequests = [];
        document.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (link) {
                event.preventDefault();
                window.downloadRequests.push(link.href);
            }
        });
    });
    page.on('dialog', dialog => dialog.accept());
    await page.addScriptTag({ content: readFileSync('resources/js/concert-player.js', 'utf8'), type: 'module' });
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await expect(page.locator('#download-all')).toBeDisabled();
    // Even programmatic double-dispatch must not start a second timer.
    await page.locator('#download-all').dispatchEvent('click');
    await page.getByRole('button', { name: 'Pause', exact: true }).click();
    await page.clock.fastForward(5000);
    expect(await page.evaluate(() => window.downloadRequests)).toEqual(['https://example.test/one']);
    await page.getByRole('button', { name: 'Resume', exact: true }).click();
    await page.clock.fastForward(1000);
    expect(await page.evaluate(() => window.downloadRequests)).toEqual([
        'https://example.test/one', 'https://example.test/two', 'https://example.test/three',
    ]);
    await expect(page.locator('#download-pause')).toBeDisabled();
    await expect(page.getByRole('status')).toContainText('All downloads have been requested');
    await page.getByRole('button', { name: 'Reset', exact: true }).click();
    await expect(page.locator('#download-all')).toBeEnabled();
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await page.getByRole('button', { name: 'Reset', exact: true }).click();
    await page.clock.fastForward(5000);
    expect(await page.evaluate(() => window.downloadRequests)).toHaveLength(4);
});

test('all nine files download even when response headers are slower than the queue', async ({ page }) => {
    const downloads = [];
    const failures = [];
    page.on('download', download => {
        downloads.push(download.suggestedFilename());
        failures.push(download.failure());
    });
    await page.route('https://downloads.example.test/**', async route => {
        const name = new URL(route.request().url()).pathname.split('/').pop();
        await new Promise(resolve => setTimeout(resolve, 1800));
        await route.fulfill({
            status: 200,
            headers: { 'Content-Type': 'video/mp4', 'Content-Disposition': `attachment; filename="${name}"` },
            body: 'test video original',
        });
    });
    const links = Array.from({ length: 9 }, (_, index) => {
        const name = index === 8 ? '18a-studio-video.mp4' : `concert-${index + 1}.mp4`;
        return `<a data-concert-download="https://downloads.example.test/${name}">${name}</a>`;
    });
    await page.setContent(`${links.join('')}${links[0]}
        <p id="download-status" role="status"></p>
        <button id="download-all">Start</button>
        <button id="download-pause" disabled>Pause</button>
        <button id="download-reset">Reset</button>`);
    page.on('dialog', dialog => dialog.accept());
    await page.addScriptTag({ content: readFileSync('resources/js/concert-player.js', 'utf8'), type: 'module' });
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await expect.poll(() => downloads.length, { timeout: 20000 }).toBe(9);
    expect(new Set(downloads).size).toBe(9);
    expect(downloads).toContain('18a-studio-video.mp4');
    expect(await Promise.all(failures)).toEqual(Array(9).fill(null));
    await expect(page.getByRole('status')).toContainText('All downloads have been requested');
});
