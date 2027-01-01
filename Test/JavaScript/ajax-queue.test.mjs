import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {runInNewContext} from 'node:vm';

const template = readFileSync(new URL('../../view/base/templates/script/ajax-queue.phtml', import.meta.url), 'utf8');
const scheduler = template.slice(template.indexOf('const LokiAjaxQueue = {'), template.indexOf('        async post(incomingRequests)'))
    .replace('<?= (int)$interval ?>', '40');

function setup(t) {
    t.mock.timers.enable({apis: ['Date', 'setTimeout', 'setInterval']});
    const queue = runInNewContext(`${scheduler}};\n${template.match(/LokiAjaxQueue\.run\(\);/)[0]}\nLokiAjaxQueue`, {
        document: {addEventListener() {}},
        performance: {now: Date.now},
        setInterval,
        setTimeout,
        clearTimeout,
    });
    const flush = t.mock.method(queue, 'postQueue');
    const sent = [];
    queue.post = async requests => {
        sent.push(Array.from(requests, request => request.update));
    };

    return {queue, flush, sent, tick: ms => t.mock.timers.tick(ms)};
}

const source = template.slice(template.indexOf('const LokiAjaxQueue = {'), template.indexOf('LokiAjaxQueue.run();'))
    .replace(/<\?(php|=)[\s\S]*?\?>/g, '0');

function setupPost(t, {status = 409, body = '{"reload": true, "message": "Outdated"}', lastReload} = {}) {
    const storage = new Map(lastReload === undefined ? [] : [['loki-stale-signature-reload', String(lastReload)]]);
    const reload = t.mock.fn();
    const messages = [];
    const fetch = t.mock.fn(async () => ({
        ok: status < 300,
        status,
        statusText: 'Error',
        headers: {get: () => null},
        text: async () => body,
    }));
    const queue = runInNewContext(`${source}\nLokiAjaxQueue`, {
        document: {cookie: '', addEventListener() {}, dispatchEvent() {}},
        CustomEvent: class {},
        LokiComponentsLogger: {error() {}},
        Alpine: {store: () => ({addErrorMessage: message => messages.push(message)})},
        window: {location: {reload}},
        sessionStorage: {getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value)},
        fetch,
        FormData,
        performance,
        setTimeout,
        clearTimeout,
    });
    queue.getFormKey = () => 'formkey';
    queue.getPostUrl = () => '/loki_components/index/html';
    queue.buildRequestBody = () => '{}';

    return {queue, reload, messages, fetch};
}

function postingComponent() {
    return component({beforePost() {}, afterPostSuccess() {}, afterPostFinally() {}});
}

test('reloads on the reload signal and sends nothing after it', async t => {
    const {queue, reload, messages, fetch} = setupPost(t);
    const first = queue.postExclusive([{component: postingComponent(), update: 'first'}]);
    const second = queue.postExclusive([{component: postingComponent(), update: 'second'}]);
    void second;
    await first;
    queue.add(postingComponent(), 'third');
    await queue.postQueue();

    assert.equal(reload.mock.callCount(), 1);
    assert.equal(fetch.mock.callCount(), 1);
    assert.deepEqual(messages, []);
});

test('shows the message instead of reloading twice within 30 seconds', async t => {
    const {queue, reload, messages} = setupPost(t, {lastReload: Date.now() - 1000});
    await queue.postExclusive([{component: postingComponent(), update: 'first'}]);

    assert.equal(reload.mock.callCount(), 0);
    assert.deepEqual(messages, ['Outdated']);
});

test('reloads again once 30 seconds have passed', async t => {
    const {queue, reload} = setupPost(t, {lastReload: Date.now() - 30_001});
    await queue.postExclusive([{component: postingComponent(), update: 'first'}]);

    assert.equal(reload.mock.callCount(), 1);
});

for (const [status, body] of [[400, 'Payload was tampered with'], [409, 'Conflict'], [409, '{"reload": false}'], [500, '{"reload": true}']]) {
    test(`does not reload on HTTP ${status} with body ${body}`, async t => {
        const {queue, reload} = setupPost(t, {status, body});
        await queue.postExclusive([{component: postingComponent(), update: 'first'}]);

        assert.equal(reload.mock.callCount(), 0);
        assert.equal(queue.reloading, false);
    });
}

function component(options = {}) {
    return {lazyUpdate: false, beforePost() {}, ...options};
}

test('never wakes the scheduler while idle', t => {
    const {flush, tick} = setup(t);
    tick(30_000);
    assert.equal(flush.mock.callCount(), 0);
});

test('batches updates in order without extending the window', t => {
    const {queue, sent, tick} = setup(t);
    const field = component();
    tick(10);
    queue.add(field, 'first');
    tick(25);
    queue.add(field, 'second');
    tick(14);
    assert.deepEqual(sent, []);
    tick(1);
    assert.deepEqual(sent, [['first', 'second']]);
});

test('manual flush clears the pending timer and preserves reentrant adds', async t => {
    const {queue, flush, sent, tick} = setup(t);
    const field = component({beforePost: () => queue.add(component(), 'from hook')});
    queue.add(field, 'manual');
    await queue.postQueue();
    assert.deepEqual(sent, [['manual']]);
    tick(40);
    assert.deepEqual(sent, [['manual'], ['from hook']]);
    assert.equal(flush.mock.callCount(), 2);
});

test('lazy-only work waits for its original deadline across repeated adds', t => {
    const {queue, sent, tick} = setup(t);
    const lazy = component({lazyUpdate: true, lazyUpdateTimeout: 75});
    queue.add(lazy, 'first');
    tick(30);
    queue.add(lazy, 'second');
    tick(44);
    assert.deepEqual(sent, []);
    tick(1);
    assert.equal(lazy.lazyUpdate, false);
    assert.deepEqual(sent, [['first', 'second']]);
});

test('ready work carries lazy updates without cancelling their timeout', async t => {
    const {queue, sent, tick} = setup(t);
    const lazy = component({lazyUpdate: true, lazyUpdateTimeout: 100});
    const ready = component({lazyUpdate: true, lazyUpdateTimeout: 0});
    queue.add(lazy, 'lazy');
    await queue.postQueue();
    assert.deepEqual(sent, []);
    queue.add(ready, 'ready');
    assert.equal(ready.lazyUpdate, false);
    tick(40);
    assert.deepEqual(sent, [['lazy', 'ready']]);
    assert.equal(lazy.lazyUpdate, true);
    tick(60);
    assert.equal(lazy.lazyUpdate, false);
    assert.deepEqual(sent, [['lazy', 'ready']]);
});

test('hands off exclusive work in order after settlement without polling', async t => {
    const {queue, tick} = setup(t);
    const starts = [];
    const active = Promise.withResolvers();
    const exclusive = Promise.withResolvers();
    queue.post = async requests => {
        const [request] = requests;
        starts.push(request.update);
        if (request.update === 'active') {
            await active.promise;
        } else if (request.update === 'exclusive') {
            await exclusive.promise;
        }
    };

    const prepared = t.mock.fn();
    queue.add(component({skipQueue: true, beforePost: prepared}), 'active');
    const first = queue.postExclusive([{update: 'exclusive'}]);
    let firstFinished = false;
    void first.then(() => firstFinished = true);
    queue.add(component({skipQueue: true, beforePost: prepared}), 'skip');
    const lazy = component({lazyUpdate: true, lazyUpdateTimeout: 75});
    queue.add(lazy, 'normal');
    tick(100);
    assert.deepEqual(starts, ['active']);
    assert.equal(prepared.mock.callCount(), 2);
    assert.equal(lazy.lazyUpdate, false);

    active.resolve();
    await new Promise(setImmediate);
    assert.deepEqual(starts, ['active', 'exclusive']);
    assert.equal(firstFinished, false);

    exclusive.resolve();
    await first;
    await new Promise(setImmediate);
    assert.deepEqual(starts, ['active', 'exclusive', 'skip', 'normal']);
    assert.equal(queue.posting, false);
});

test('rejects a failed exclusive call and continues draining', async t => {
    const {queue} = setup(t);
    const active = Promise.withResolvers();
    const starts = [];
    queue.post = async ([request]) => {
        starts.push(request.update);
        if (request.update === 'fail') {
            await active.promise;
        }
    };
    const first = queue.postExclusive([{update: 'fail'}]);
    const next = queue.postExclusive([{update: 'next'}]);
    active.reject(new Error('failed'));
    await assert.rejects(first, /failed/);
    assert.deepEqual(starts, ['fail', 'next']);
    await next;
    assert.equal(queue.posting, false);
});

test('retries any update once with the form key that the server replaced', async t => {
    const {queue, fetch, messages} = setupPost(t);
    const keys = [];
    queue.setFormKey = key => keys.push(key);
    const respond = (status, body) => ({
        ok: status < 300,
        status,
        statusText: 'Error',
        headers: {get: () => 'abcdefgh12345678'},
        text: async () => body,
    });
    const sentKeys = [];
    fetch.mock.mockImplementation(async (url, {headers}) => {
        sentKeys.push(headers['X-Magento-Form-Key']);

        return respond(400, 'Invalid Form Key. Please refresh the page');
    });

    await queue.postExclusive([{component: postingComponent(), update: 'first'}]);

    assert.deepEqual(sentKeys, ['formkey', 'abcdefgh12345678']);
    assert.deepEqual(messages, ['Invalid Form Key. Please refresh the page']);
});

function setupRedirect({cancel}) {
    const assign = [];
    const events = [];
    const queue = runInNewContext(`${source}\nLokiAjaxQueue`, {
        document: {
            addEventListener() {},
            dispatchEvent(event) {
                events.push(event);
                return !cancel;
            },
            location: {assign: url => assign.push(url)},
        },
        CustomEvent: class {
            constructor(type, options) {
                Object.assign(this, {type}, options);
            }
        },
        window: {location: {href: 'https://shop.test/checkout'}},
        URL,
    });

    return {queue, assign, events};
}

test('announces a redirect before following it', () => {
    const {queue, assign, events} = setupRedirect({cancel: false});
    queue.handleJson({redirect: 'https://shop.test/pay'});

    assert.deepEqual(assign, ['https://shop.test/pay']);
    assert.equal(events[0].type, 'loki-components.ajax.before-redirect');
    assert.equal(events[0].cancelable, true);
    assert.equal(events[0].detail.url, 'https://shop.test/pay');
});

test('does not follow a redirect that a listener cancels', () => {
    const {queue, assign} = setupRedirect({cancel: true});
    queue.handleJson({redirect: 'https://shop.test/pay'});

    assert.deepEqual(assign, []);
});

test('follows the redirect of an expired session without announcing it', () => {
    const {queue, assign, events} = setupRedirect({cancel: true});
    queue.handleJson({ajaxExpired: true, ajaxRedirect: 'https://shop.test/login'});

    assert.deepEqual(assign, ['https://shop.test/login']);
    assert.deepEqual(events, []);
});
