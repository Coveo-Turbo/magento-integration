/**
 * Sends the Coveo events Atomic does not send on its own:
 *  - product view (product pages)
 *  - cart actions (add, change, remove) from the Magento cart
 *  - purchase (order success page)
 * Search and click events come from the Atomic components.
 * Settings come from #coveoui-tracking. The token comes from the Magento endpoint.
 */
const dataElement = document.getElementById('coveoui-tracking');

async function fetchToken(url) {
    const response = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
    if (!response.ok) {
        throw new Error('Search token request failed (HTTP ' + response.status + ')');
    }
    return (await response.json()).token;
}

/** Magento cart section line items as Coveo cart items, keyed by SKU. */
function toCartItems(cart) {
    const items = {};
    ((cart && cart.items) || []).forEach((line) => {
        const productId = String(line.product_sku || '');
        if (!productId) {
            return;
        }
        const quantity = Number(line.qty) || 0;
        const previous = items[productId];
        items[productId] = {
            productId,
            name: String(line.product_name || ''),
            price: Number(line.product_price_value) || 0,
            quantity: (previous ? previous.quantity : 0) + quantity,
        };
    });
    return items;
}

function whenCartReady(callback) {
    if (typeof window.require !== 'function') {
        return;
    }
    window.require(['Magento_Customer/js/customer-data'], (customerData) => {
        customerData.getInitCustomerData().done(() => callback(customerData.get('cart')));
    });
}

async function run() {
    const data = JSON.parse(dataElement.textContent);
    const headless = await import(dataElement.dataset.headlessUrl);
    const accessToken = await fetchToken(data.tokenUrl);

    // Order amounts are in the order currency, so a purchase event is labelled with it.
    const context = {...data.context};
    if (data.page.type === 'purchase' && data.page.order.currency) {
        context.currency = data.page.order.currency;
    }

    const engine = headless.buildCommerceEngine({
        configuration: {
            organizationId: data.organizationId,
            accessToken,
            analytics: {trackingId: data.trackingId},
            context,
            renewAccessToken: () => fetchToken(data.tokenUrl),
        },
    });

    if (data.page.type === 'product') {
        headless.buildProductView(engine).view(data.page.product);
    }

    if (data.page.type === 'purchase') {
        const cart = headless.buildCart(engine, {initialState: {items: data.page.order.items}});
        cart.purchase({id: data.page.order.id, revenue: data.page.order.revenue});
        return;
    }

    whenCartReady((cartSection) => {
        // Start from the current cart without sending events, then send the changes.
        let known = toCartItems(cartSection());
        const cart = headless.buildCart(engine, {initialState: {items: Object.values(known)}});

        cartSection.subscribe((value) => {
            const current = toCartItems(value);
            Object.keys(current).forEach((id) => {
                if (!known[id] || known[id].quantity !== current[id].quantity) {
                    cart.updateItemQuantity(current[id]);
                }
            });
            Object.keys(known).forEach((id) => {
                if (!current[id]) {
                    cart.updateItemQuantity({...known[id], quantity: 0});
                }
            });
            known = current;
        });
    });
}

if (dataElement) {
    run().catch((error) => console.error('[Coveo]', error));
}
