/**
 * Sends the Coveo events Atomic does not send on its own:
 *  - product view (product pages)
 *  - cart actions (add, change, remove) from the Magento cart
 *  - purchase (order success page)
 * Search and click events come from the Atomic components.
 * Settings come from #coveoui-tracking. The token comes from the Magento endpoint.
 */
import {createCartSync, toCartItems} from './coveo-cart.js';

const dataElement = document.getElementById('coveoui-tracking');

async function fetchToken(url) {
    const response = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
    if (!response.ok) {
        throw new Error('Search token request failed (HTTP ' + response.status + ')');
    }
    return (await response.json()).token;
}

function whenCartReady(callback) {
    if (typeof window.require !== 'function') {
        return;
    }
    window.require(['Magento_Customer/js/customer-data'], (customerData) => {
        customerData.getInitCustomerData().done(() => callback(customerData.get('cart')));
    });
}

function getStorage() {
    try {
        return window.localStorage;
    } catch (error) {
        return null;
    }
}

async function run() {
    const data = JSON.parse(dataElement.textContent);
    const storage = getStorage();

    // Follow the Magento cart from the start, before the slow parts (library import and token).
    // Changes made meanwhile are not lost: they are sent when Coveo is ready.
    const cartSync = createCartSync(storage, data.organizationId);
    whenCartReady((cartSection) => {
        cartSync.setCart(toCartItems(cartSection()));
        cartSection.subscribe((value) => cartSync.setCart(toCartItems(value)));
    });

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
        // The order emptied the cart.
        cartSync.reset();
        return;
    }

    // Cart changes are compared with the cart Coveo last heard about, which is kept across
    // page loads, so changes made on a page that reloads are found on the next page.
    cartSync.start((items) => headless.buildCart(engine, {initialState: {items}}));
}

if (dataElement) {
    run().catch((error) => console.error('[Coveo]', error));
}
