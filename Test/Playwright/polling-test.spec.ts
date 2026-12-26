import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {Page} from '@playwright/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

const POLLING_ENDPOINT = '/loki_components/index/polling';
const POLLING_INTERVAL_PATH = 'loki_components/general/polling_interval';

async function openWithControlledPolling(page: Page, theme: string, initiallyHidden = false) {
    await configure(page, {theme, config: {[POLLING_INTERVAL_PATH]: 500}});
    await page.clock.install({time: new Date('2026-01-01T00:00:00Z')});
    await page.clock.pauseAt(new Date('2026-01-01T00:00:30Z'));
    await page.addInitScript(({endpoint, initiallyHidden}) => {
        let hidden = initiallyHidden;
        Object.defineProperty(document, 'hidden', {get: () => hidden});

        const fetch = window.fetch.bind(window);
        const requests: {resolve: (response: Response) => void; reject: () => void}[] = [];
        window.fetch = (input, init) => {
            if (typeof input !== 'string' || !input.includes(endpoint)) {
                return fetch(input, init);
            }

            return new Promise((resolve, reject) => requests.push({
                resolve,
                reject: () => reject(new TypeError('Network failure')),
            }));
        };

        Object.assign(window, {
            pollingTest: {
                requests,
                setHidden(value: boolean) {
                    hidden = value;
                    document.dispatchEvent(new Event('visibilitychange'));
                },
            },
        });
    }, {endpoint: POLLING_ENDPOINT, initiallyHidden});

    await openTestPage(page, TEST_PAGE_HANDLES);
    await expect.poll(() => page.evaluate(() => Boolean((window as any).Alpine?.store('Message')))).toBe(true);
    await page.evaluate(() => {
        const messages = (window as any).Alpine.store('Message');
        const addErrorMessage = messages.addErrorMessage.bind(messages);
        const pollingTest = (window as any).pollingTest;
        pollingTest.errors = [];
        messages.addErrorMessage = (error: Error) => {
            pollingTest.errors.push(error.message);
            return addErrorMessage(error);
        };
    });

    return {
        count: () => page.evaluate(() => (window as any).pollingTest.requests.length),
        errors: () => page.evaluate(() => (window as any).pollingTest.errors),
        setHidden: (value: boolean) => page.evaluate(value => (window as any).pollingTest.setHidden(value), value),
        respond: (status: number, body = '[]') => page.evaluate(({status, body}) => {
            (window as any).pollingTest.requests.at(-1).resolve(new Response(body, {
                status,
                statusText: `Test status ${status}`,
            }));
        }, {status, body}),
        reject: (bodyRead = false) => page.evaluate(bodyRead => {
            const request = (window as any).pollingTest.requests.at(-1);
            if (bodyRead) {
                const stream = new ReadableStream({
                    start(controller) {
                        controller.error(new TypeError('Body read failed'));
                    },
                });
                request.resolve(new Response(stream));
            } else {
                request.reject();
            }
        }, bodyRead),
    };
}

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

        test('waits for the active poll and pauses while hidden', async ({page}) => {
            const polling = await openWithControlledPolling(page, theme, true);
            await page.clock.runFor(2000);
            expect(await polling.count()).toBe(0);

            await polling.setHidden(false);
            await page.clock.runFor(500);
            expect(await polling.count()).toBe(1);
            await page.clock.runFor(2000);
            expect(await polling.count()).toBe(1);

            await polling.setHidden(true);
            await polling.setHidden(false);
            await page.clock.runFor(500);
            expect(await polling.count()).toBe(1);

            await polling.setHidden(true);
            await polling.respond(200, '[{"message":"Finished while hidden"}]');
            await expect.poll(() => page.evaluate(() =>
                (window as any).Alpine.store('Message').messages.map((message: any) => message.text)
            )).toContain('Finished while hidden');
            await page.clock.runFor(1000);
            expect(await polling.count()).toBe(1);

            await polling.setHidden(false);
            await page.clock.runFor(499);
            expect(await polling.count()).toBe(1);
            await page.clock.runFor(1);
            expect(await polling.count()).toBe(2);
            await polling.respond(200);
            await page.clock.runFor(250);
            await polling.setHidden(true);
            await page.clock.runFor(1000);
            expect(await polling.count()).toBe(2);

            await polling.setHidden(false);
            await page.clock.runFor(500);
            expect(await polling.count()).toBe(3);
        });

        test('backs off transient failures up to the cap and resets after recovery', async ({page}) => {
            const polling = await openWithControlledPolling(page, theme);
            await page.clock.runFor(500);
            expect(await polling.count()).toBe(1);

            for (const [index, delay] of [1000, 2000, 4000, 8000, 16000, 30000, 30000].entries()) {
                if (index < 2) {
                    await polling.reject(index === 1);
                } else {
                    await polling.respond([429, 408, 503, 503, 503][index - 2]);
                }
                await page.clock.runFor(delay - 1);
                expect(await polling.count()).toBe(index + 1);
                await page.clock.runFor(1);
                expect(await polling.count()).toBe(index + 2);
            }

            await polling.respond(200);
            await page.clock.runFor(499);
            expect(await polling.count()).toBe(8);
            await page.clock.runFor(1);
            expect(await polling.count()).toBe(9);
        });

        for (const status of [400, 403]) {
            test(`stops permanently on HTTP ${status}`, async ({page}) => {
                const polling = await openWithControlledPolling(page, theme);
                await page.clock.runFor(500);
                expect(await polling.count()).toBe(1);
                await polling.respond(status);
                await page.clock.runFor(1000);
                await polling.setHidden(true);
                await polling.setHidden(false);
                await page.clock.runFor(2000);
                expect(await polling.count()).toBe(1);
                expect(await polling.errors()).toEqual([`Test status ${status}`]);
            });
        }
    });
}
