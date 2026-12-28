import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createRequire } from 'node:module';
import { createMonthlyDashboard } from '../resources/js/monthly-dashboard.js';

/** Provide deterministic browser scheduling and a GridStack boundary that rejects use after destruction. */
function dashboardHarness(t, items = [], { Engine, heights = {}, mobile = false } = {}) {
    const ticks = [];
    const frames = new Map();
    const fitted = [];
    const updates = [];
    const loads = [];
    const staticStates = [];
    const mediaListeners = new Set();
    let observer;
    let frameId = 0;
    let initialized = 0;
    let destroyed = 0;
    let component;
    let engine;
    const globals = ['window', 'ResizeObserver', 'requestAnimationFrame', 'cancelAnimationFrame'];
    const originals = globals.map((key) => Object.getOwnPropertyDescriptor(globalThis, key));
    t.after(() => {
        component?.destroy();
        globals.forEach((key, index) => {
            if (originals[index]) Object.defineProperty(globalThis, key, originals[index]);
            else delete globalThis[key];
        });
    });
    const media = {
        matches: mobile,
        addEventListener: (_event, handler) => mediaListeners.add(handler),
        removeEventListener: (_event, handler) => mediaListeners.delete(handler),
    };
    globalThis.window = { matchMedia: () => media, dispatchEvent: () => {} };
    globalThis.ResizeObserver = class {
        constructor(callback) { observer = this; this.callback = callback; this.disconnected = false; }
        observe() {}
        disconnect() { this.disconnected = true; }
    };
    globalThis.requestAnimationFrame = (callback) => { frames.set(++frameId, callback); return frameId; };
    globalThis.cancelAnimationFrame = (id) => frames.delete(id);
    const alive = () => assert.equal(destroyed, 0, 'Destroyed grids must never receive new work');
    const grid = {
        getGridItems() { alive(); return items; },
        on() { alive(); },
        setStatic(value) { alive(); staticStates.push(value); },
        resizeToContent(item) {
            alive();
            fitted.push(item.gridstackNode.id);
            if (engine && heights[item.gridstackNode.id]) engine.moveNode(item.gridstackNode, { h: heights[item.gridstackNode.id] });
        },
        update(item, changes) { alive(); updates.push([item.gridstackNode.id, changes]); },
        load(layout) { alive(); loads.push(layout); },
        destroy(removeDOM) { assert.equal(removeDOM, false); destroyed++; },
    };
    const layout = [{ id: 'transfers', x: 0, y: 0, w: 12, h: 5 }];
    component = createMonthlyDashboard({ init(options) {
        initialized++;
        if (Engine) {
            engine = new Engine({ column: options.column, mode: options.mode });
            items.forEach((item) => { item.gridstackNode = engine.addNode(item.gridstackNode); });
        }
        return grid;
    } }, layout, { saved: 'Saved', error: 'Failed' });
    component.$refs = { grid: {} };
    component.$nextTick = (callback) => ticks.push(callback);
    return {
        component, fitted, updates, loads, frames, mediaListeners, layout, staticStates,
        get observer() { return observer; },
        get initialized() { return initialized; },
        get destroyed() { return destroyed; },
        mount() { component.init(); ticks.splice(0).forEach((callback) => callback()); },
        breakpoint(matches) { media.matches = matches; mediaListeners.forEach((handler) => handler()); },
        flushFrames() { const queued = [...frames.values()]; frames.clear(); queued.forEach((callback) => callback()); },
    };
}

/** Content fitting must skip transient DOM elements without nodes and still size the live widgets. */
test('content fitting tolerates widgets whose GridStack node has been removed', (t) => {
    const widget = (id) => ({ gridstackNode: { id }, querySelector: () => ({}) });
    const transfers = widget('transfers');
    const participants = widget('participants');
    const harness = dashboardHarness(t, [{}, transfers, participants]);

    harness.mount();
    harness.flushFrames();
    delete transfers.gridstackNode;
    harness.observer.callback();
    harness.flushFrames();

    assert.deepEqual(harness.fitted, ['transfers', 'participants', 'participants']);
});

/** Small screens use CSS document flow without measuring or writing desktop grid coordinates. */
test('mobile mounting never fits desktop rows or saves and resets personal layouts', async (t) => {
    const item = { gridstackNode: { id: 'income' }, querySelector: () => ({}) };
    const harness = dashboardHarness(t, [item], { mobile: true });
    harness.mount();
    harness.flushFrames();
    harness.component.edit();
    await harness.component.save();
    await harness.component.reset();
    harness.observer.callback();
    harness.flushFrames();

    assert.equal(harness.component.editing, false);
    assert.deepEqual(harness.fitted, []);
    assert.deepEqual(harness.loads, []);
    assert.deepEqual(harness.staticStates, [true]);
});

/** A pending desktop fit must stop on mobile and resume after rotation without discarding unsaved edits. */
test('breakpoints suspend editing and queued measurements without reloading saved geometry', (t) => {
    const item = { gridstackNode: { id: 'income' }, querySelector: () => ({}) };
    const harness = dashboardHarness(t, [item]);
    harness.mount();
    harness.component.edit();
    harness.breakpoint(true);
    harness.flushFrames();
    assert.deepEqual(harness.fitted, []);
    assert.equal(harness.component.mobile, true);
    assert.equal(harness.component.editing, true);
    assert.equal(harness.staticStates.at(-1), true);

    harness.breakpoint(false);
    harness.flushFrames();
    assert.equal(harness.staticStates.at(-1), false);
    assert.deepEqual(harness.fitted, ['income']);
    assert.deepEqual(harness.loads, []);
});

/** Use the installed layout engine to verify actual repacking after content grows and shrinks. */
test('natural card heights close empty rows while keeping chart and table viewports', (t) => {
    const previousSelf = Object.getOwnPropertyDescriptor(globalThis, 'self');
    globalThis.self = globalThis;
    let Engine;
    try {
        const library = createRequire(import.meta.url)('gridstack/dist/gridstack-all.js');
        Engine = (library.GridStack ?? library).Engine;
    } finally {
        if (previousSelf) Object.defineProperty(globalThis, 'self', previousSelf);
        else delete globalThis.self;
    }
    const items = [
        ['income', 0, 0, 4, 3], ['expenses', 4, 0, 4, 3], ['remaining', 8, 0, 4, 3],
        ['shares', 0, 3, 12, 7], ['transfers', 0, 10, 12, 8],
        ['participants', 0, 18, 12, 6], ['costs', 0, 24, 12, 8], ['budgets', 0, 32, 12, 5],
    ].map(([id, x, y, w, h]) => ({ gridstackNode: { id, x, y, w, h }, querySelector: () => ({}) }));
    const heights = { income: 2, expenses: 2, remaining: 2, transfers: 3, participants: 6, budgets: 3 };
    const harness = dashboardHarness(t, items, { Engine, heights });
    const positions = () => items.map(({ gridstackNode: { id, y, h } }) => [id, y, h]);

    harness.mount();
    harness.flushFrames();

    assert.deepEqual(positions(), [
        ['income', 0, 2], ['expenses', 0, 2], ['remaining', 0, 2], ['shares', 2, 7],
        ['transfers', 9, 3], ['participants', 12, 6], ['costs', 18, 8], ['budgets', 26, 3],
    ]);
    assert.deepEqual(harness.fitted, ['income', 'expenses', 'remaining', 'transfers', 'participants', 'budgets']);

    heights.transfers = 10;
    harness.observer.callback();
    harness.flushFrames();
    assert.equal(items.find((item) => item.gridstackNode.id === 'participants').gridstackNode.y, 19);

    heights.transfers = 2;
    heights.participants = 4;
    heights.budgets = 2;
    harness.observer.callback();
    harness.flushFrames();
    assert.deepEqual(positions(), [
        ['income', 0, 2], ['expenses', 0, 2], ['remaining', 0, 2], ['shares', 2, 7],
        ['transfers', 9, 2], ['participants', 11, 4], ['costs', 15, 8], ['budgets', 23, 2],
    ]);
});

/** Destroying a replaced Alpine component before its next tick must not initialize an orphaned grid. */
test('a removed dashboard cannot initialize after a deferred Alpine mount', (t) => {
    const harness = dashboardHarness(t);
    harness.component.init();
    harness.component.destroy();

    harness.mount();

    assert.equal(harness.initialized, 0);
    assert.equal(harness.destroyed, 0);
    assert.equal(harness.frames.size, 0);
});

/** Teardown cancels queued sizes and chart work, even if an observer or stale frame still fires. */
test('destroy disconnects observers and listeners and ignores stale animation callbacks', (t) => {
    const harness = dashboardHarness(t);
    harness.mount();
    const staleFrames = [...harness.frames.values()];
    const staleBreakpoint = [...harness.mediaListeners][0];

    harness.component.destroy();
    harness.component.destroy();
    harness.observer.callback();
    staleBreakpoint();
    staleFrames.forEach((callback) => callback());

    assert.equal(harness.destroyed, 1);
    assert.equal(harness.observer.disconnected, true);
    assert.equal(harness.mediaListeners.size, 0);
    assert.equal(harness.frames.size, 0);
});

/** Keyboard resizing ignores removed nodes instead of throwing, while a live node remains movable. */
test('keyboard movement ignores missing widget nodes', (t) => {
    const harness = dashboardHarness(t, [{}, { gridstackNode: { id: 'shares', x: 0, y: 0, w: 6, h: 5 } }]);
    harness.mount();
    harness.component.edit();
    const event = { key: 'ArrowRight', preventDefault() {}, stopPropagation() {} };

    harness.component.keyboard(event, 'missing');
    harness.component.keyboard(event, 'shares');

    assert.deepEqual(harness.updates, [['shares', { x: 1, y: 0 }]]);
});

/** A layout request completed after a month switch must not reload the destroyed grid. */
test('successful in-flight layout saves do not touch a replaced dashboard', async (t) => {
    const harness = dashboardHarness(t);
    harness.mount();
    let resolve;
    const pending = harness.component.persist(() => new Promise((done) => { resolve = done; }));

    harness.component.destroy();
    resolve(harness.layout);
    await pending;

    assert.deepEqual(harness.loads, []);
    assert.equal(harness.frames.size, 0);
});

/** A failed layout request after teardown must also avoid updating a destroyed grid or error UI. */
test('failed in-flight layout saves are ignored after dashboard replacement', async (t) => {
    const harness = dashboardHarness(t);
    harness.mount();
    let reject;
    const pending = harness.component.persist(() => new Promise((_resolve, fail) => { reject = fail; }));

    harness.component.destroy();
    reject(new Error('Disconnected'));
    await pending;

    assert.equal(harness.component.failed, false);
    assert.equal(harness.frames.size, 0);
});
