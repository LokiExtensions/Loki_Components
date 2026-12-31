import {bootstrapFormKey, harnessUrl, postAction} from '@loki/helper/request';
import {test, expect} from '@loki/test';
import {Page} from '@playwright/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

declare const Alpine: any;

const HTML_ENDPOINT = '/loki_components/index/html';

async function postValue(page: Page) {
    const response = page.waitForResponse(response => {
        return response.url().includes(HTML_ENDPOINT) && response.request().method() === 'POST';
    });
    await page.evaluate(() => Alpine.store('LokiComponents').get('LokiComponentsTestDummy1').post('playwright'));

    return response;
}

for (const theme of THEMES) {
    test.describe(`Loki Components stale signature (${theme})`, () => {
        test('reloads after a login while the page is open and then works again', async ({page}) => {
            await configure(page, {theme});

            // The harness page needs its token header on every load, including the reload
            const url = harnessUrl('page', undefined, {handles: TEST_PAGE_HANDLES.join(',')});
            await page.route(url, async route => {
                const response = await route.fetch({
                    headers: {...route.request().headers(), 'X-Loki-Test-Token': process.env.TEST_TOKEN!},
                    maxRedirects: 0,
                });
                await route.fulfill({response});
            });
            await page.goto(url);
            await waitForLokiComponents(page);

            await postAction(
                page.request,
                'configure',
                {customer: {email: 'loki-stale-signature@example.com', login: true}},
                await bootstrapFormKey(page.request)
            );

            const reloaded = page.waitForEvent('load');
            expect((await postValue(page)).status()).toBe(409);
            await reloaded;
            await waitForLokiComponents(page);

            expect((await postValue(page)).status()).toBe(200);
        });
    });
}
