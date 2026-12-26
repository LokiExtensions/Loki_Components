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
