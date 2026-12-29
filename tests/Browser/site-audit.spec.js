import { expect, test } from '@playwright/test';

// Real routes and templates, using only the isolated fictional browser database.
// Downloads, email sends and financial actions are covered by feature tests.
const areas = {
    public: { paths: ['/', '/about', '/services', '/help', '/terms', '/privacy', '/galleries', '/book-your-concert', '/login', '/customer/register'] },
    admin: { email: 'staff@dancepro.test', paths: ['/admin', '/admin/hub', '/admin/scheduling-events', '/admin/event-management/pending', '/admin/event-tracker', '/admin/event-tracker?type=competition', '/admin/media/competition-photos', '/admin/media/competition-videos', '/admin/media/concert-photos', '/admin/media/concert-photo-releases', '/admin/media/top-pics', '/admin/media/sales', '/admin/studio-invoices', '/admin/orders', '/admin/customers', '/admin/messages', '/admin/website', '/admin/website/bios', '/admin/website/help', '/admin/crew', '/admin/timesheets', '/admin/venues', '/admin/studios', '/admin/competition-contacts', '/admin/crew-roles', '/admin/event-management/types', '/admin/event-management/checklists', '/admin/crew-management/training', '/admin/media/settings', '/admin/media/publicity/sharing', '/admin/media/publicity/tv-slideshows', '/admin/payment-settings', '/admin/studio-invoices/settings', '/admin/studio-requests', '/admin/exceptions', '/admin/download-links', '/admin/concert-tracker/email-templates', '/admin/concert-tracker/communication-schedule', '/admin/concert-tracker/automation-settings', '/admin/concert-tracker/alerts'] },
    customer: { email: 'orders.customer@dancepro.test', paths: ['/my/media', '/my/media?tab=gallery', '/my/profile', '/my/media/orders', '/my/messages', '/my/studio-hub', '/my/media/help', '/my/media/cart', '/my/media/favourites'] },
    crew: { email: 'jess.crew@dancepro.test', paths: ['/crew/availability', '/crew/availability?view=availability&layout=detailed', '/crew/availability?view=tasks', '/crew/timesheets', '/crew/directory', '/crew/training', '/crew/help'] },
};

for (const [area, { email, paths }] of Object.entries(areas)) {
    test(`${area} pages render without script errors or page overflow`, async ({ page }, testInfo) => {
        test.setTimeout(180_000);
        const errors = [];
        page.on('pageerror', error => errors.push(`${page.url()}: ${error.message}`));
        if (email) {
            await page.goto('/login');
            await page.getByLabel('Email', { exact: true }).fill(email);
            await page.getByLabel('Password', { exact: true }).fill('local-demo-password');
            await page.getByRole('button', { name: 'Sign in', exact: true }).click();
            await expect(page).not.toHaveURL(/\/login$/);
        }
        const findings = [];
        for (const path of paths) {
            const response = await page.goto(path);
            await page.waitForLoadState('domcontentloaded');
            if (response.status() >= 400) findings.push(`${path}: HTTP ${response.status()}`);
            if (await page.locator('h1').count() === 0) findings.push(`${path}: missing page heading`);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
            if (overflow > 2) findings.push(`${path}: horizontal page overflow ${overflow}px`);
            const brokenImages = await page.locator('img').evaluateAll(images => images
                .filter(image => image.complete && image.currentSrc && image.naturalWidth === 0)
                .map(image => image.currentSrc));
            for (const image of brokenImages) findings.push(`${path}: broken image ${image}`);
            // Check the destinations emitted by the actual page, including its
            // forms, without submitting them or requesting downloads.
            const links = await page.locator('a[href], form[action]').evaluateAll(elements => elements
                .map(element => new URL(element.getAttribute('href') || element.getAttribute('action'), location.href).href)
                .filter(url => url.startsWith(location.origin)));
            for (const url of links) {
                const destination = new URL(url);
                if (/undefined|null/.test(destination.pathname)) findings.push(`${path}: invalid destination ${destination.pathname}`);
            }
            await page.screenshot({ path: testInfo.outputPath(`${area}-${paths.indexOf(path)}.png`), fullPage: false });
        }
        await testInfo.attach('audit-findings', { body: JSON.stringify({ findings, errors }, null, 2), contentType: 'application/json' });
        expect([...findings, ...errors]).toEqual([]);
    });
}
