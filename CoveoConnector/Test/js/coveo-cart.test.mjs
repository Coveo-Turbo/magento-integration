// Run with (Node 20.10 or later):
//   node --experimental-default-type=module --test CoveoConnector/Test/js
// The flag lets Node read the browser modules in view/frontend/web/js as ES modules.
import test from 'node:test';
import assert from 'node:assert/strict';
import {cartKey, toCartItems} from '../../view/frontend/web/js/coveo-cart.js';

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

test('cartKey differs when price differs', () => {
    assert.notEqual(
        cartKey({productId: 'A', name: 'n', price: 1}),
        cartKey({productId: 'A', name: 'n', price: 2})
    );
});
