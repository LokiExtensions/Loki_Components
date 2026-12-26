import {openTestPage} from '@loki/open-test-page';
import {test, expect} from '@loki/test';
import {configure, TEST_PAGE_HANDLES, THEMES, waitForLokiComponents} from './helpers/configure';

declare const Alpine: any;
declare const LokiAjaxQueue: any;

const COMPONENTS = [
    {id: 'LokiComponentsTestDummy1', blockId: 'loki-components.test.dummy1', elementId: 'loki-components-test-dummy1'},
    {id: 'LokiComponentsTestDummy2', blockId: 'loki-components.test.dummy2', elementId: 'loki-components-test-dummy2'},
    {id: 'LokiComponentsTestDummyHtml', blockId: 'loki-components.test.dummy-html', elementId: 'loki-components-test-dummy-html'},
];

for (const theme of THEMES) {
    test.describe(`Loki Components store (${theme})`, () => {
        test.beforeEach(async ({page}) => {
            await configure(page, {theme});
            await openTestPage(page, TEST_PAGE_HANDLES);
            await waitForLokiComponents(page);
        });

        for (const component of COMPONENTS) {
            test(`renders and registers component ${component.blockId}`, async ({page}) => {
                const element = page.locator('#' + component.elementId);
                await expect(element).toHaveAttribute('x-data', 'LokiComponent');
                await expect(element).toContainText(component.blockId);

                const initialData = element.locator(':scope > data[x-ref="initialData"]');
                await expect(initialData).toHaveCount(1);
                await expect(initialData).toBeHidden();

                const json = JSON.parse(await initialData.textContent() ?? '{}');
                expect(json.id).toBe(component.id);
                expect(json.blockId).toBe(component.blockId);
                expect(json.elementId).toBe(component.elementId);
                expect(json.filters).toContain('security');

                await expect.poll(() => page.evaluate(() => Alpine.store('LokiComponents').getComponentIds()))
                    .toContain(component.id);

                const registered = await page.evaluate((component) => {
                    const store = Alpine.store('LokiComponents');
                    const byId = store.get(component.id);
                    return {
                        blockId: byId.blockId,
                        elementId: byId.elementId,
                        valid: byId.valid,
                        messages: byId.messages,
                        byElementId: store.getComponentByElementId(component.elementId)?.id,
                        byBlockId: store.getComponentByBlockId(component.blockId)?.id,
                        exists: !!store.exists(byId),
                    };
                }, component);

                expect(registered).toEqual({
                    blockId: component.blockId,
                    elementId: component.elementId,
                    valid: true,
                    messages: [],
                    byElementId: component.id,
                    byBlockId: component.id,
                    exists: true,
                });
            });
        }

        test('throws an error for an unknown component', async ({page}) => {
            const error = await page.evaluate(() => {
                try {
                    Alpine.store('LokiComponents').get('UnknownComponent');
                    return null;
                } catch (e: any) {
                    return e.message;
                }
            });

            expect(error).toBe('No such a component: UnknownComponent');
        });

        test('keeps indexed lookups consistent across ID collisions and overwrites', async ({page}) => {
            const result = await page.evaluate(() => {
                const store = Alpine.store('LokiComponents');
                const lookup = (id: string) => [
                    store.getComponentByElementId(id)?.id,
                    store.getComponentByBlockId(id)?.id,
                ];
                const first = {id: 'indexed:first', elementId: 'original', blockId: 'original'};
                const second = {id: 'indexed:second', elementId: 'shared', blockId: 'shared'};
                store.add(first);
                store.add(second);
                let atRegistration;
                document.addEventListener('loki-components.component-register', () => {
                    atRegistration = lookup('shared');
                }, {once: true});
                store.add({...first, elementId: 'shared', blockId: 'shared'});
                const oldKeysGone = lookup('original').every(id => id === undefined);
                store.add({...first, elementId: 'moved', blockId: 'moved'});
                const remaining = lookup('shared');

                store.add({id: '10', elementId: 'numbered', blockId: 'numbered'});
                store.add({id: '2', elementId: 'numbered', blockId: 'numbered'});
                const numbered = lookup('numbered');
                store.add({id: '__proto__', elementId: '__proto__', blockId: '__proto__'});
                const special = lookup('__proto__');
                let missingThrows = false;
                try {
                    store.get('constructor');
                } catch {
                    missingThrows = true;
                }
                return {atRegistration, oldKeysGone, remaining, numbered, special, missingThrows};
            });

            expect(result).toEqual({
                atRegistration: ['indexed:first', 'indexed:first'],
                oldKeysGone: true,
                remaining: ['indexed:second', 'indexed:second'],
                numbered: ['2', '2'],
                special: ['__proto__', '__proto__'],
                missingThrows: true,
            });
        });

        test('removes components that are no longer in the DOM', async ({page}) => {
            const ids = await page.evaluate(() => {
                document.getElementById('loki-components-test-dummy2')?.remove();
                const store = Alpine.store('LokiComponents');
                store.removeInvisibleComponents();
                return store.getComponentIds();
            });

            expect(ids).toContain('LokiComponentsTestDummy1');
            expect(ids).not.toContain('LokiComponentsTestDummy2');
        });

        test('drops a component that an AJAX update no longer renders', async ({page}) => {
            const ids = await page.evaluate(() => {
                const html = '<html><body><div id="loki-components-test-dummy2" style="display:none">'
                    + '<!-- Not rendered: loki-components.test.dummy2 --></div></body></html>';
                LokiAjaxQueue.updateTargetsAfterPost([{component: {targets: ['loki-components-test-dummy2']}}], html);
                return Alpine.store('LokiComponents').getComponentIds();
            });

            expect(ids).toContain('LokiComponentsTestDummy1');
            expect(ids).not.toContain('LokiComponentsTestDummy2');
        });

        test('keeps a component that an AJAX update renders again', async ({page}) => {
            const result = await page.evaluate((target) => {
                const store = Alpine.store('LokiComponents');
                const old = store.get(target.id);
                const originalDestroy = old.destroy;
                let destroys = 0;
                old.destroy = function () {
                    destroys++;
                    originalDestroy.call(this);
                };
                const html = '<html><body>'
                    + document.getElementById(target.elementId)?.outerHTML
                    + '</body></html>';
                LokiAjaxQueue.updateTargetsAfterPost([{component: {targets: [target.elementId]}}], html);
                return {ids: store.getComponentIds(), replaced: store.get(target.id) !== old, destroys};
            }, COMPONENTS[1]);

            expect(result.ids).toContain('LokiComponentsTestDummy1');
            expect(result.ids).toContain('LokiComponentsTestDummy2');
            expect(result.replaced).toBe(true);
            expect(result.destroys).toBe(1);
        });

        for (const parentFirst of [true, false]) {
            test(`cleans nested AJAX registrations with the ${parentFirst ? 'parent' : 'child'} target first`, async ({page}) => {
                const result = await page.evaluate(({parentFirst, removed, recreated, unaffected}) => {
                    const store = Alpine.store('LokiComponents');
                    const oldRemoved = store.get(removed.id);
                    const oldRecreated = store.get(recreated.id);
                    const oldUnaffected = store.get(unaffected.id);
                    oldRemoved.valid = false;

                    const parent = document.createElement('div');
                    parent.id = 'indexed-test-parent';
                    const removedElement = document.getElementById(removed.elementId)!;
                    const recreatedElement = document.getElementById(recreated.elementId)!;
                    const ignored = document.createElement('div');
                    ignored.id = 'indexed-test-ignored';
                    ignored.setAttribute('x-ignore', '');
                    removedElement.before(parent);
                    Alpine.mutateDom(() => parent.append(removedElement, recreatedElement, ignored));

                    const targets = [parent.id, recreated.elementId, 'absent-target'];
                    if (!parentFirst) {
                        [targets[0], targets[1]] = [targets[1], targets[0]];
                    }
                    const tag = parentFirst ? 'section' : 'div';
                    const html = `<${tag} id="${parent.id}">
                        <div id="${removed.elementId}" x-data="{}"></div>
                        ${recreatedElement.outerHTML}
                        ${ignored.outerHTML}
                    </${tag}>`;
                    LokiAjaxQueue.updateTargetsAfterPost([{component: {targets}}], html);

                    const current = store.get(recreated.id);
                    return {
                        removed: !store.getComponentIds().includes(removed.id)
                            && store.getComponentByElementId(removed.elementId) === undefined
                            && store.getComponentByBlockId(removed.blockId) === undefined,
                        recreated: current !== oldRecreated
                            && store.getComponentByElementId(recreated.elementId) === current
                            && store.getComponentByBlockId(recreated.blockId) === current,
                        unaffected: store.get(unaffected.id) === oldUnaffected,
                        tag: document.getElementById(parent.id)?.tagName,
                        ignoredPreserved: document.getElementById(ignored.id) === ignored,
                    };
                }, {parentFirst, removed: COMPONENTS[0], recreated: COMPONENTS[1], unaffected: COMPONENTS[2]});

                expect(result).toEqual({
                    removed: true,
                    recreated: true,
                    unaffected: true,
                    tag: parentFirst ? 'SECTION' : 'DIV',
                    ignoredPreserved: !parentFirst,
                });
            });
        }

        test('cleans Alpine removals without requiring an AJAX update', async ({page}) => {
            await page.evaluate(([removed, deinitialized]) => {
                document.getElementById(removed.elementId)!.remove();
                document.getElementById(deinitialized.elementId)!.removeAttribute('x-data');
            }, COMPONENTS);

            await expect.poll(() => page.evaluate(([removed, deinitialized, unaffected]) => {
                const store = Alpine.store('LokiComponents');
                const ids = store.getComponentIds();
                return ids.includes(unaffected.id)
                    && [removed, deinitialized].every(component => !ids.includes(component.id)
                        && store.getComponentByElementId(component.elementId) === undefined
                        && store.getComponentByBlockId(component.blockId) === undefined);
            }, COMPONENTS)).toBe(true);
        });

        test('prunes legacy registrations with missing elements and keeps DOM-less entries', async ({page}) => {
            const result = await page.evaluate(() => {
                const store = Alpine.store('LokiComponents');
                store.add({id: 'legacy-missing', elementId: 'legacy-missing', blockId: 'legacy-block'});
                store.add({id: 'dom-less'});
                LokiAjaxQueue.updateTargetsAfterPost([{component: {targets: ['absent-target']}}], '');
                const ids = store.getComponentIds();
                return {
                    removed: !ids.includes('legacy-missing')
                        && store.getComponentByElementId('legacy-missing') === undefined
                        && store.getComponentByBlockId('legacy-block') === undefined,
                    kept: ids.includes('dom-less'),
                };
            });

            expect(result).toEqual({removed: true, kept: true});
        });
    });
}
