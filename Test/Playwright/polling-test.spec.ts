import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

const POLLING_ENDPOINT = '/loki_components/index/polling';
const POLLING_INTERVAL_PATH = 'loki_components/general/polling_interval';

for (const theme of THEMES) {
    test.describe(`Loki Components polling (${theme})`, () => {
        test.afterEach(async ({page}) => {
            await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 0}});
        });

        test('does not poll without a polling interval', async ({page}) => {
            await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 0}});

            const pollingRequests: string[] = [];
            page.on('request', request => {
                if (request.url().includes(POLLING_ENDPOINT)) {
                    pollingRequests.push(request.url());
                }
            });

            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
            await page.waitForTimeout(1500);

            expect(pollingRequests).toEqual([]);
        });

        test('ignores off-origin and non-HTTP polling redirects', async ({page}) => {
            await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 500}});
            await page.route('**' + POLLING_ENDPOINT + '**', route => route.fulfill({
                json: [
                    {redirectUrl: 'https://other.invalid/', redirectMessage: 'Blocked redirect'},
                    {redirectUrl: '//other.invalid/', redirectMessage: 'Blocked redirect'},
                    {redirectUrl: 'data:,test', redirectMessage: 'Blocked redirect'},
                    {message: 'Polling complete'}
                ]
            }), {times: 1});

            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
            const messages = () => page.evaluate(() =>
                (window as any).Alpine.store('Message').messages.map((message: any) => message.text)
            );
            await expect.poll(messages).toContain('Polling complete');
            expect(await messages()).not.toContain('Blocked redirect');
        });

        test('resolves a polling redirect against the page URL, not the document base', async ({page}) => {
            await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 500}});
            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
            const destination = new URL('#polling-target', page.url());
            await page.evaluate(() => {
                const base = document.createElement('base');
                base.href = '/different-base/';
                document.head.prepend(base);
            });
            await page.route('**' + POLLING_ENDPOINT + '**', route => route.fulfill({
                json: [{redirectUrl: '#polling-target'}]
            }), {times: 1});

            await expect(page).toHaveURL(destination.href, {timeout: 10000});
        });

        test('polls the polling endpoint with the configured interval', async ({page}) => {
            await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 500}});

            const responsePromise = page.waitForResponse(response => response.url().includes(POLLING_ENDPOINT));
            await openTestPage(page, TEST_PAGE_HANDLES);

            const response = await responsePromise;
            expect(response.request().method()).toBe('POST');
            expect(response.url()).not.toContain('form_key=');
            expect(response.request().headers()['x-magento-form-key']).toBeTruthy();
            expect(response.status()).toBe(200);
            expect(response.headers()['cache-control']).toContain('no-store');
            expect(await response.json()).toEqual([]);
        });
    });
}
