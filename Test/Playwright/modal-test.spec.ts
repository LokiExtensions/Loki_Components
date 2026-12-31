import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {configure, gotoTestPage, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

declare const Alpine: any;

const MODAL_ID = 'loki-components-test-modal';

for (const theme of THEMES) {
    test.describe(`Loki Components modal (${theme})`, () => {
        test.beforeEach(async ({page}) => {
            await configure(page, {theme});
            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
            await page.evaluate(() => localStorage.removeItem('loki-modals'));
        });

        test('opens and closes the modal', async ({page}) => {
            const dialog = page.locator('#' + MODAL_ID + ' dialog');
            await expect(dialog).toBeHidden();

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect(dialog).toBeVisible();
            await expect(dialog).toHaveAttribute('open');

            await dialog.locator('.loki-components-test-modal-close').click();
            await expect(dialog).toBeHidden();
        });

        test('closes the modal with the Escape key', async ({page}) => {
            const dialog = page.locator('#' + MODAL_ID + ' dialog');
            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect(dialog).toBeVisible();

            await page.keyboard.press('Escape');
            await expect(dialog).toBeHidden();
        });

        test('closes the modal when clicking the backdrop', async ({page}) => {
            const dialog = page.locator('#' + MODAL_ID + ' dialog');
            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect(dialog).toBeVisible();

            await dialog.dispatchEvent('click');
            await expect(dialog).toBeHidden();
        });

        test('saves the modal state to local storage', async ({page}) => {
            const getModalState = () => page.evaluate(() => JSON.parse(localStorage.getItem('loki-modals') ?? '{}'));

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect.poll(getModalState).toEqual({[MODAL_ID]: true});

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-close').click();
            await expect.poll(getModalState).toEqual({});
        });

        test('restores an open modal after a reload', async ({page}) => {
            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect(page.locator('#' + MODAL_ID + ' dialog')).toBeVisible();

            await gotoTestPage(page);
            await waitForLokiComponents(page);

            await expect(page.locator('#' + MODAL_ID + ' dialog')).toBeVisible();
        });

        test('forgets an open modal that is rendered again without its dialog', async ({page}) => {
            const getModalState = () => page.evaluate(() => JSON.parse(localStorage.getItem('loki-modals') ?? '{}'));

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect.poll(getModalState).toEqual({[MODAL_ID]: true});

            // Like an AJAX update that renders the same block in another state, e.g. after logging in
            await page.evaluate((modalId) => {
                const current = document.getElementById(modalId) as HTMLElement;
                const replacement = document.createElement('div');
                replacement.id = modalId;
                replacement.setAttribute('x-data', 'LokiModal');
                Alpine.destroyTree(current);
                current.replaceWith(replacement);
                Alpine.initTree(replacement);
            }, MODAL_ID);

            await expect.poll(getModalState).toEqual({});
        });

        test('forgets an open modal that is removed from the page', async ({page}) => {
            const getModalState = () => page.evaluate(() => JSON.parse(localStorage.getItem('loki-modals') ?? '{}'));

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect.poll(getModalState).toEqual({[MODAL_ID]: true});

            await page.evaluate((modalId) => {
                const current = document.getElementById(modalId) as HTMLElement;
                Alpine.destroyTree(current);
                current.remove();
            }, MODAL_ID);

            await expect.poll(getModalState).toEqual({});
        });

        test('keeps an open modal that an update renders again', async ({page}) => {
            const getModalState = () => page.evaluate(() => JSON.parse(localStorage.getItem('loki-modals') ?? '{}'));

            await page.locator('#' + MODAL_ID + ' .loki-components-test-modal-open').click();
            await expect.poll(getModalState).toEqual({[MODAL_ID]: true});

            await page.evaluate((modalId) => {
                const current = document.getElementById(modalId) as HTMLElement;
                const html = current.outerHTML.replace(/(<dialog[^>]*?) open(="")?/, '$1');
                Alpine.destroyTree(current);
                current.outerHTML = html;
                Alpine.initTree(document.getElementById(modalId) as HTMLElement);
            }, MODAL_ID);

            await page.waitForTimeout(100);
            expect(await getModalState()).toEqual({[MODAL_ID]: true});
            await expect(page.locator('#' + MODAL_ID + ' dialog')).toBeVisible();
        });
    });
}
