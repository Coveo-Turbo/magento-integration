/**
 * Starts every Atomic for Commerce interface on the page.
 * Each interface carries its settings in data-coveo-config (no secrets).
 * The search token comes from the Magento endpoint named in tokenUrl.
 */
const SELECTOR = 'atomic-commerce-interface[data-coveo-config]';

async function fetchToken(url) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {Accept: 'application/json'},
    });
    if (!response.ok) {
        throw new Error('Search token request failed (HTTP ' + response.status + ')');
    }
    const data = await response.json();
    if (!data.token) {
        throw new Error('Search token response had no token');
    }
    return data.token;
}

async function start(element) {
    const config = JSON.parse(element.dataset.coveoConfig);
    await customElements.whenDefined('atomic-commerce-interface');
    const accessToken = await fetchToken(config.tokenUrl);
    await element.initialize({
        accessToken,
        organizationId: config.organizationId,
        analytics: {trackingId: config.trackingId},
        context: config.context,
        renewAccessToken: () => fetchToken(config.tokenUrl),
    });
    if (config.firstRequest) {
        element.executeFirstRequest();
    }
}

document.querySelectorAll(SELECTOR).forEach((element) => {
    start(element).catch((error) => console.error('[Coveo]', error));
});
