import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {Page} from '@playwright/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

declare const Alpine: any;

const HTML_ENDPOINT = '/loki_components/index/html';
const SOURCE_ID = 'LokiComponentsTestDummy1';

async function postUpdateWithRedirect(page: Page, redirect: string) {
    await page.route(url => url.pathname.includes(HTML_ENDPOINT), route => route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({redirect}),
    }));

    const responsePromise = page.waitForResponse(response => response.url().includes(HTML_ENDPOINT));
    await page.evaluate((sourceId) => {
        Alpine.store('LokiComponents').get(sourceId).post('foo');
    }, SOURCE_ID);
    await responsePromise;
}

for (const theme of THEMES) {
    test.describe(`Loki Components AJAX redirects (${theme})`, () => {
        test.beforeEach(async ({page}) => {
            await configure(page, {theme});
            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
        });

        test('does not follow a javascript: redirect', async ({page}) => {
            const url = page.url();
            await page.evaluate(() => (window as any).lokiRedirectXss = false);

            await postUpdateWithRedirect(page, 'javascript:window.lokiRedirectXss=true');
            await page.waitForTimeout(500);

            expect(await page.evaluate(() => (window as any).lokiRedirectXss)).toBe(false);
            expect(page.url()).toBe(url);
        });

        test('follows an https redirect', async ({page}) => {
            const target = new URL('/loki-components-redirect-target', page.url()).toString();
            await page.route(target, route => route.fulfill({status: 200, contentType: 'text/html', body: 'redirected'}));

            const navigation = page.waitForURL(target);
            await postUpdateWithRedirect(page, target);
            await navigation;

            expect(page.url()).toBe(target);
        });
    });
}
