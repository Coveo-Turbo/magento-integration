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
