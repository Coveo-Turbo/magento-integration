/**
 * Cart helpers for the Coveo tracking script. No dependencies, so they can be tested with Node.
 */

/**
 * Identity of a cart line. Headless for Commerce identifies a cart item by product ID, name
 * and price, so two lines of the same SKU with different (custom option) prices stay apart.
 *
 * @param {{productId: string, name: string, price: number}} item
 * @returns {string}
 */
export function cartKey(item) {
    return [item.productId, item.name, item.price].join('\u001f');
}

/**
 * Magento cart section -> Coveo cart items, keyed by cartKey.
 * Lines that share a key are added together.
 *
 * @param {{items?: Array<Object>}|undefined} cartSection
 * @returns {Object<string, {productId: string, name: string, price: number, quantity: number}>}
 */
export function toCartItems(cartSection) {
    const items = {};
    ((cartSection && cartSection.items) || []).forEach((line) => {
        const productId = String(line.product_sku || '');
        if (!productId) {
            return;
        }
        const item = {
            productId,
            name: String(line.product_name || ''),
            price: Number(line.product_price_value) || 0,
            quantity: Number(line.qty) || 0,
        };
        const key = cartKey(item);
        if (items[key]) {
            items[key].quantity += item.quantity;
        } else {
            items[key] = item;
        }
    });
    return items;
}

/**
 * Changes between the cart Coveo last heard about and the cart now, as cart item updates.
 * A line that is new or whose quantity changed is sent with its new quantity.
 * A line that is gone is sent with quantity 0.
 *
 * @param {Object<string, Object>} previous
 * @param {Object<string, Object>} current
 * @returns {Array<{productId: string, name: string, price: number, quantity: number}>}
 */
export function diffCart(previous, current) {
    const updates = [];
    Object.keys(current).forEach((key) => {
        if (!previous[key] || previous[key].quantity !== current[key].quantity) {
            updates.push({...current[key]});
        }
    });
    Object.keys(previous).forEach((key) => {
        if (!current[key]) {
            updates.push({...previous[key], quantity: 0});
        }
    });
    return updates;
}

/**
 * Sends cart changes to Coveo without losing any:
 *  - The cart Coveo last heard about is kept in storage, so changes made on a page that
 *    reloads (cart page update, remove link) are found on the next page.
 *  - The cart can be reported (setCart) before Coveo is ready (start). The changes are
 *    sent when start runs.
 *  - First visit: the current cart is the starting point and sends nothing.
 *
 * @param {{getItem: Function, setItem: Function}|null} storage
 * @param {string} organizationId
 * @returns {{setCart: Function, start: Function, reset: Function}}
 */
export function createCartSync(storage, organizationId) {
    let sent = loadSnapshot(storage, organizationId);
    let current = null;
    let createCart = null;
    let cart = null;

    function sync() {
        if (createCart === null || current === null) {
            return;
        }
        if (sent === null) {
            sent = current;
            saveSnapshot(storage, organizationId, sent);
        }
        if (cart === null) {
            cart = createCart(Object.values(sent));
        }
        const updates = diffCart(sent, current);
        updates.forEach((update) => cart.updateItemQuantity(update));
        if (updates.length) {
            sent = current;
            saveSnapshot(storage, organizationId, sent);
        }
    }

    return {
        /** The cart as Magento has it now (output of toCartItems). */
        setCart(items) {
            current = items;
            sync();
        },
        /** Coveo is ready. createCart(items) returns a cart with updateItemQuantity(item). */
        start(factory) {
            createCart = factory;
            sync();
        },
        /** The cart was emptied by an order. */
        reset() {
            sent = {};
            saveSnapshot(storage, organizationId, sent);
        },
    };
}

const SNAPSHOT_PREFIX = 'coveoui-cart:';

/**
 * The cart Coveo last heard about, kept across page loads. Null on the first visit
 * or when the browser blocks storage.
 *
 * @param {{getItem: Function}|null} storage
 * @param {string} organizationId
 * @returns {Object|null}
 */
export function loadSnapshot(storage, organizationId) {
    try {
        const raw = storage && storage.getItem(SNAPSHOT_PREFIX + organizationId);
        const parsed = raw ? JSON.parse(raw) : null;
        return parsed && typeof parsed === 'object' ? parsed : null;
    } catch (error) {
        return null;
    }
}

/**
 * @param {{setItem: Function}|null} storage
 * @param {string} organizationId
 * @param {Object} items
 */
export function saveSnapshot(storage, organizationId, items) {
    try {
        if (storage) {
            storage.setItem(SNAPSHOT_PREFIX + organizationId, JSON.stringify(items));
        }
    } catch (error) {
        // Storage is full or blocked: the next page treats the cart as new.
    }
}
