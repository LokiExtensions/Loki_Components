import {Page, request, Route} from '@playwright/test';
import {bootstrapFormKey, harnessUrl, postAction} from '@loki/helper/request';

export const THEMES = ['Magento/luma', 'Hyva/default-csp'];

export const TEST_PAGE_HANDLES = ['loki_components_index_test'];

export const isHyva = (theme: string): boolean => theme.startsWith('Hyva/');

export async function configure(page: Page, config: object) {
    const context = await request.newContext({ignoreHTTPSErrors: true});
    try {
        await postAction(context, 'configure', config, await bootstrapFormKey(context));
    } finally {
        await context.dispose();
    }
}

export async function gotoTestPage(
    page: Page,
    query: Record<string, string> = {},
    options: Parameters<Page['goto']>[1] = {}
) {
    const url = harnessUrl('page', undefined, {handles: TEST_PAGE_HANDLES.join(','), ...query});
    const authenticate = async (route: Route) => {
        const response = await route.fetch({
            headers: {...route.request().headers(), 'X-Loki-Test-Token': getToken()},
            maxRedirects: 0,
        });
        await route.fulfill({response});
    };

    await page.route(url, authenticate);
    try {
        return await page.goto(url, options);
    } finally {
        await page.unroute(url, authenticate);
    }
}

export async function waitForLokiComponents(page: Page) {
    await page.waitForFunction(() => {
        const Alpine = (window as any).Alpine;
        return Alpine
            && Alpine.store('LokiComponents')
            && Alpine.store('Message')
            && Alpine.store('LokiComponents').getComponentIds().length > 0;
    });
}

function getToken(): string {
    const token = process.env.TEST_TOKEN;
    if (!token) {
        throw new Error('TEST_TOKEN is not set');
    }

    return token;
}
