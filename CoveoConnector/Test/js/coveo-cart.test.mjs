// Run with (Node 20.10 or later):
//   node --experimental-default-type=module --test CoveoConnector/Test/js
// The flag lets Node read the browser modules in view/frontend/web/js as ES modules.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    cartKey,
    createCartSync,
    diffCart,
    loadSnapshot,
    saveSnapshot,
    toCartItems,
} from '../../view/frontend/web/js/coveo-cart.js';

const line = (sku, price, qty, name = 'Drill') => ({
    product_sku: sku,
    product_name: name,
    product_price_value: price,
    qty,
});

test('one line becomes one cart item', () => {
    const items = toCartItems({items: [line('A1', 10, 2)]});
    assert.deepEqual(Object.values(items), [{productId: 'A1', name: 'Drill', price: 10, quantity: 2}]);
});

test('same SKU with different prices stays two items (custom option prices)', () => {
    const items = Object.values(toCartItems({items: [line('A1', 10, 1), line('A1', 20, 1)]}));
    assert.equal(items.length, 2);
    const total = items.reduce((sum, i) => sum + i.price * i.quantity, 0);
    assert.equal(total, 30, 'not 2 x 20');
});

test('same SKU, name and price are added together', () => {
    const items = Object.values(toCartItems({items: [line('A1', 10, 1), line('A1', 10, 2)]}));
    assert.deepEqual(items.map((i) => i.quantity), [3]);
});

test('same SKU with another name is another item', () => {
    const items = toCartItems({items: [line('A1', 10, 1, 'Red'), line('A1', 10, 1, 'Blue')]});
    assert.equal(Object.keys(items).length, 2);
});

test('lines without a SKU and empty carts are ignored', () => {
    assert.deepEqual(toCartItems({items: [{product_name: 'x', qty: 1}]}), {});
    assert.deepEqual(toCartItems(undefined), {});
    assert.deepEqual(toCartItems({}), {});
});

test('decimal quantities are kept', () => {
    assert.equal(Object.values(toCartItems({items: [line('C1', 4, '0.5')]}))[0].quantity, 0.5);
});

// ---- diffCart ----

const item = (productId, price, quantity) => ({productId, name: 'n', price, quantity});
const cartOf = (...items) => Object.fromEntries(items.map((i) => [cartKey(i), i]));

test('diffCart: new, changed and removed lines', () => {
    const previous = cartOf(item('A', 1, 1), item('B', 1, 2), item('C', 1, 1));
    const current = cartOf(item('A', 1, 1), item('B', 1, 5), item('D', 1, 1));
    const updates = diffCart(previous, current).map((u) => `${u.productId}:${u.quantity}`).sort();
    assert.deepEqual(updates, ['B:5', 'C:0', 'D:1']);
});

test('diffCart: nothing changed means no updates', () => {
    const cart = cartOf(item('A', 1, 1));
    assert.deepEqual(diffCart(cart, {...cart}), []);
});

// ---- snapshots ----

const memoryStorage = (initial = {}) => {
    const data = {...initial};
    return {
        data,
        getItem: (k) => (k in data ? data[k] : null),
        setItem: (k, v) => { data[k] = v; },
    };
};

test('snapshot round trip, per organization', () => {
    const storage = memoryStorage();
    saveSnapshot(storage, 'org1', cartOf(item('A', 1, 1)));
    assert.equal(Object.keys(loadSnapshot(storage, 'org1')).length, 1);
    assert.equal(loadSnapshot(storage, 'org2'), null);
});

test('snapshot: bad JSON, missing or blocked storage give null and never throw', () => {
    assert.equal(loadSnapshot(memoryStorage({'coveoui-cart:o': '{oops'}), 'o'), null);
    assert.equal(loadSnapshot(null, 'o'), null);
    assert.doesNotThrow(() => saveSnapshot(null, 'o', {}));
    const blocked = {getItem: () => { throw new Error('blocked'); }, setItem: () => { throw new Error('blocked'); }};
    assert.equal(loadSnapshot(blocked, 'o'), null);
    assert.doesNotThrow(() => saveSnapshot(blocked, 'o', {}));
});

// ---- createCartSync ----

const fakeCartFactory = () => {
    const calls = {created: [], updates: []};
    return {
        calls,
        factory: (items) => {
            calls.created.push(items);
            return {updateItemQuantity: (u) => calls.updates.push(`${u.productId}:${u.quantity}`)};
        },
    };
};

test('createCartSync: first visit sends nothing and starts from the current cart', () => {
    const storage = memoryStorage();
    const {calls, factory} = fakeCartFactory();
    const sync = createCartSync(storage, 'org');
    sync.setCart(cartOf(item('A', 1, 1)));
    sync.start(factory);
    assert.deepEqual(calls.updates, []);
    assert.equal(calls.created[0].length, 1, 'Coveo starts with the current cart');
    assert.equal(Object.keys(loadSnapshot(storage, 'org')).length, 1);
});

test('createCartSync: a change made on a page that reloaded is sent on the next page', () => {
    const storage = memoryStorage();
    // Page 1: cart has A x1
    let sync = createCartSync(storage, 'org');
    sync.setCart(cartOf(item('A', 1, 1)));
    sync.start(fakeCartFactory().factory);
    // The shopper removes A and adds B on the cart page, which reloads. Page 2 starts:
    const {calls, factory} = fakeCartFactory();
    sync = createCartSync(storage, 'org');
    sync.setCart(cartOf(item('B', 1, 1)));
    sync.start(factory);
    assert.deepEqual(calls.updates.sort(), ['A:0', 'B:1']);
    assert.equal(calls.created[0][0].productId, 'A', 'Coveo starts from what it knew');
});

test('createCartSync: changes before Coveo is ready are sent when it starts', () => {
    const storage = memoryStorage();
    const first = createCartSync(storage, 'org');
    first.setCart(cartOf(item('A', 1, 1)));
    first.start(fakeCartFactory().factory);

    const {calls, factory} = fakeCartFactory();
    const sync = createCartSync(storage, 'org');
    sync.setCart(cartOf(item('A', 1, 1)));
    sync.setCart(cartOf(item('A', 1, 3))); // AJAX edit while the library still loads
    assert.deepEqual(calls.updates, [], 'nothing is sent before start');
    sync.start(factory);
    assert.deepEqual(calls.updates, ['A:3']);
});

test('createCartSync: later changes are sent once, with no repeat', () => {
    const storage = memoryStorage();
    const {calls, factory} = fakeCartFactory();
    const sync = createCartSync(storage, 'org');
    sync.setCart(cartOf(item('A', 1, 1)));
    sync.start(factory);
    sync.setCart(cartOf(item('A', 1, 2)));
    sync.setCart(cartOf(item('A', 1, 2)));
    assert.deepEqual(calls.updates, ['A:2']);
});

test('createCartSync: after an order the next page sees an empty cart as normal', () => {
    const storage = memoryStorage();
    const first = createCartSync(storage, 'org');
    first.setCart(cartOf(item('A', 1, 1)));
    first.start(fakeCartFactory().factory);
    first.reset();

    const {calls, factory} = fakeCartFactory();
    const sync = createCartSync(storage, 'org');
    sync.setCart({});
    sync.start(factory);
    assert.deepEqual(calls.updates, []);
});

test('createCartSync: works without storage (no memory across pages)', () => {
    const {calls, factory} = fakeCartFactory();
    const sync = createCartSync(null, 'org');
    sync.setCart(cartOf(item('A', 1, 1)));
    sync.start(factory);
    sync.setCart(cartOf(item('A', 1, 2)));
    assert.deepEqual(calls.updates, ['A:2']);
});

test('cartKey differs when price differs', () => {
    assert.notEqual(
        cartKey({productId: 'A', name: 'n', price: 1}),
        cartKey({productId: 'A', name: 'n', price: 2})
    );
});
