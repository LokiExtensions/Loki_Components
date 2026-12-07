import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

declare const Alpine: any;

const COMPONENT_ID = 'LokiComponentsTestMessages';
const ELEMENT_ID = 'loki-components-test-messages';

for (const theme of THEMES) {
    test.describe(`Loki Components local messages (${theme})`, () => {
        test.beforeEach(async ({page}) => {
            await configure(page, {theme});
            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
            await expect.poll(() => page.evaluate(() => Alpine.store('LokiComponents').getComponentIds()))
                .toContain(COMPONENT_ID);
        });

        test('renders a persistent live region before any message', async ({page}) => {
            const liveRegion = page.locator('#' + ELEMENT_ID + ' [aria-live]');
            await expect(liveRegion).toHaveCount(1);
            await expect(liveRegion).toHaveAttribute('aria-live', 'polite');
            await expect(liveRegion).toHaveAttribute('aria-atomic', 'true');
            await expect(liveRegion.locator('.loki-components-messages')).toHaveCount(0);
        });

        test('renders local messages inside the live region', async ({page}) => {
            const liveRegion = page.locator('#' + ELEMENT_ID + ' [aria-live="polite"]');
            const liveRegionHandle = await liveRegion.elementHandle();

            await page.evaluate((componentId) => {
                Alpine.store('LokiComponents').get(componentId).addLocalError('Playwright local error');
            }, COMPONENT_ID);

            const messages = liveRegion.locator('ul.loki-components-messages');
            await expect(messages).toBeVisible();
            await expect(messages).toHaveAttribute('id', /.+/);
            await expect(messages.locator('li.error')).toHaveText('Playwright local error');

            const sameRegion = await page.evaluate(
                ([region, elementId]) => region === document.querySelector('#' + elementId + ' [aria-live]'),
                [liveRegionHandle, ELEMENT_ID] as const
            );
            expect(sameRegion, 'Live region is not replaced when a message is added').toBe(true);
        });
    });
}
