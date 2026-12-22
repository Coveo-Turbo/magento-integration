# Plan: Coveo Atomic for Commerce UI in the Magento connector

Branch: `feature/atomic-commerce-ui`

## Why

A comparison with the Algolia Magento integration shows that indexing is at parity. The storefront UI is the main gap: type-ahead, search results page, facets, sorting, pagination, category pages and event tracking are missing. Server-side rendering is also missing.

## Goal

Ship a storefront UI built on Coveo Atomic for Commerce inside the same Composer package as the connector. A merchant should turn it on in the admin and get search and category pages without custom front-end work.

## Out of scope for the first release

- Server-side rendering and SEO (hard, do last).
- Merchandising Hub, Coveo ML and ranking setup (platform work, not connector work).
- Personalized recommendations (platform work).

## Open questions

1. Load Atomic from the Coveo CDN or bundle it in the module?
2. Replace the Magento default search, or run next to it behind a switch?
3. Token approach: Magento controller that issues a search token, or a public API key limited to search?
4. Which Atomic for Commerce version to pin, and is the beta route acceptable?
5. Which Magento themes to support (Luma, Hyva, both)?

## Phases

### Phase 1: Admin settings and token
- New config group in `etc/adminhtml/system.xml`: enable UI, search hub, tracking ID, platform URL, Atomic version.
- Defaults in `etc/config.xml`.
- Controller (frontend) that returns a short-lived search token for the current store view and customer group. The API key stays on the server.
- Per store view settings, same as the existing connector.

### Phase 2: Search box and results page
- Frontend module layout and templates in `view/frontend/`.
- `atomic-commerce-interface`, search box with instant products, product list, query summary, facets, sort, pagination.
- A route such as `/coveo-search` and a switch to take over `/catalogsearch/result`.
- Product tile template that matches the fields the connector pushes (name, price, image, URL, stock).

### Phase 3: Category and listing pages
- Listing interface on category pages, filtered by category path from the connector's category hierarchy.
- Respect store view and B2B shared catalog visibility.

### Phase 4: Tracking
- Atomic sends search and click events. Add view, add-to-cart and purchase events from Magento (cart and order observers or JS hooks).
- Pass the Magento customer id and context as Coveo context.
- Check that add to cart from a tile also sends the click event.

### Phase 5: Recommendations (optional)
- Atomic recommendation interface on product, cart and home pages. Needs slot configuration in the Coveo org.

### Phase 6: Packaging and docs
- `composer.json` and a version support matrix (Magento, PHP, Atomic).
- README section: setup, theme support, token flow, tracking.
- CHANGELOG entry.
- Tests: unit tests for the token controller and config helper. Basic JS tests for templates if feasible.

### Phase 7: Server-side rendering and SEO (later)
- Evaluate Atomic SSR or a Magento-rendered fallback for crawlers.

## Risks

- Atomic for Commerce is in beta. Pin the version and note it in the docs.
- Theme differences (Luma, Hyva) can add work.
- Token handling must never expose the API key in the browser.
- Full-page cache and token expiry need care.

## Done when

- A merchant can enable the UI per store view and see search box, results, facets, sort, pagination and category pages.
- Click, view, cart and purchase events appear in Coveo Usage Analytics.
- The package installs with Composer and the README lists supported versions.
