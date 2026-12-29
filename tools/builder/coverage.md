# Functional and acceptance matrix for 1.0.0-alpha.4

The plugin registers 88 kinds including layout containers, data sources and native store page slots. The [registry probe](evidence/registry.txt) covers all 88 kinds. It cannot certify all controls, data sources, authoring paths or third-party parity. The [full test report](QA.md) gives the environment and limits. PASS always refers to the named check.

| Area | PASS evidence | NOT_RUN or BLOCKED | NOT_IMPLEMENTED |
|---|---|---|---|
| Editor | Studio insertion, direct edit, focus, shortcuts, context duplicate, floating and folding panels, keyboard spacing, drag and JSON in browser.mjs | NOT_RUN touch, long-session restore and independent device testing | Multiselect, per-side margin handles and fully live dynamic preview |
| Layers | Outline fold in Chrome, nested movement and 2,500 seeded commands in test.mjs | NOT_RUN manual screen reader review | Full keyboard tree and bulk operations |
| Structure | Stack, grid, responsive CSS with 1–6 columns, 3,000-row cap and depth eight in registry and engine tests | NOT_RUN deeply nested visual matrix | User-defined breakpoints and virtualization |
| Content | Schema fixtures for heading, text, quote, button, list, rule, code, rich, testimonial, notice, table, pricing, spacer, stars, counter, countdown and icon box. [Mobile browser checks](evidence/collection.txt) cover curved SVG text, a keyboard-operated disclosure card with flip transition, filtered HTML, share links and a public read-more target. Real table cells and sanitized hostile text checked | NOT_RUN all individual controls and timed countdown expiry | Rich toolbar, SVG icon editor and hotspots |
| Media | Native image, video, audio, gallery and carousel schemas. Two local image attachments loaded and second caption verified in Chrome. [Playlist](screenshots/collection.png) selection in three engines, automatic advance in Chrome | NOT_RUN gallery selection UI across browsers | Media remapping |
| Interaction | Details, popup, modal, accordion, tabs, slides and progress. Tested click, Escape, delayed modal, tab suppression, switch with arrows, slide navigation and reduced motion | NOT_RUN complex motion combinations | Nested popup canvas, campaign schedules and timeline editor |
| Navigation | Drawer, profile, contact and social links, contents, reading progress, announcement, anchor, sitemap, navigation, post navigation and breadcrumb. Destinations, drawer focus, contents links and progress tested | NOT_RUN sticky behavior across themes and deep menus | Nested menu authoring and arbitrary widget nesting in drawer |
| Data | Site, title, date, author, excerpt, featured, body, tags, categories, field, logo, archive title and archive text. Tested field grants, revocation, provider exception and isolation | BLOCKED real companion certification. NOT_RUN membership filters | Structured relationships and expression builder |
| Queries | Posts, products, search, results and page navigation. Bounded sort and limits tested for rejection | NOT_RUN broad data ordering and pagination | Visual query designer, taxonomy filters, loop carousel and item template editor |
| WooCommerce | Products, price, stock, product image, reviews, SKU, buy, cart link, related, upsells, attributes, short description, product tabs, cart, checkout and my account. Browser selected a native variation, switched details and reviews, checked responsive checkout, reached free confirmation and guest login | FAIL unassisted first activation on WooCommerce 11.4.1. PASS local clean-install helper. PASS [customer orders and coupons](evidence/order.txt), shipping line, synthetic inclusive and exclusive tax arithmetic and offline partial refund. PASS [Checkout Block](screenshots/block.png) hydration, single slot, line item and email persistence across resize. NOT_RUN block order submission, live rate lookup and shipping zone selection. BLOCKED live gateway certification | Independent gateway buttons, visual checkout field designer, shop archive layout and cart item designer |
| Forms | Eight typed field kinds. Optional one-question steps, branching, keyboard progression, backtracking and native inline errors in [Chrome](evidence/steps.txt). Without scripts all questions appear and the server applies the conditions. [Capture](screenshots/steps.png). Chained responses, hidden injected answers, missing required values, captured mail, provider contract and throttle checked | BLOCKED real delivery and companion certification. NOT_RUN stress abuse review | Submission inbox, file uploads and webhook configuration |
| Design | Shared accent, radius, gap, font choice, surfaces, responsive size and spacing. Verified token markup, CSS constraints and phone padding | NOT_RUN all token and motion combinations | Named aliases, typography scales and inheritance designer |
| Components | Linked public component, private source exclusion, editable copy endpoint, personal templates and shortcode. Seven starter layouts in source | NOT_RUN all starter combinations and detach UI | Version pinning, parameter overrides and dependency graph |
| Theme | Additive header/footer and single, home/archive, search, 404 and product replacements. Tested filter exclusions, assignment, fallback and native variation page | NOT_RUN broader themes, taxonomy permutations and multiple cache layers | Full header/footer replacement, competing rule priority chains and custom post type designer |
| Persistence | Shared draft, autosave, conflicts, preview, publication, restore and layout history. Browser and WP-CLI fixtures | NOT_RUN simultaneous writers, disk pressure and data recovery | Offline edits, merging and collaborative presence |
| Access | Admin restrictions, native, draft-only and disabled, stale policy, subscriber denial and object restrictions | NOT_RUN all custom role combinations | Per-action grants and serialized concurrent policy writes |
| Integrations | WordPress, WooCommerce, local actions, public fields and versioned form provider fixtures | BLOCKED live external services and version certification | AI Bridge, Backup, Doctor, SEO, Media, Hub and MCP workflows |
| Extension SDK | Typed properties and bounded manifests tested locally | NOT_RUN provider conflict matrix | Third-party widget and asset registration |
| Migration | Schema 1 draft round trip and invalid input rejection | BLOCKED comparison against a clean authorized runtime | Third-party format migration, loss report, inert review and portable media |
| Languages | 350 source messages with German and Arabic catalogs. Previous build tested German editing, Arabic RTL and English mobile captures | BLOCKED independent language review. NOT_RUN all other locales | Additional bundled translations |

## Follow-up behavior coverage

See [new tests](QA.md#widget-follow-up) for the precise scope. All 88 types have editor operation and PHP default/bounds checks. These are separate from the vendor reference paths.

| Family | PASS in disposable local fixtures | Still open |
|---|---|---|
| Video playlist | Up to 20 local video IDs with captions, protected and wrong media filtered, first and second panels, keyboard, progressive disclosure, WebM playback and auto-advance in Chrome | Media picker end to end, external playlists |
| Mega menu | Grouped internal links, disclosure keyboard toggle, unsafe targets and 13 links rejected | Arbitrary nested content and theme integration |
| Portfolio | Public posts by category and title, password and draft exclusion, [category filtering and manual post carousel](evidence/portfolio.txt) within the loaded set, native select, keyboard wrap and reload | Server-wide facets, custom item templates |
| Read more | Inline text with escaped markup, public post:ID destination, post fragment link, draft exclusion | Theme anchor placement |
| Product category image | Thumbnail metadata rendered with a disposable WordPress taxonomy | Real WooCommerce archive |
| Share actions | Four outbound links, protected post suppression | Provider runtime and sharing confirmation |
| Map link | Encoded OpenStreetMap search address | Embedded interactive map |
| Hosted payment link | Restricted Stripe and PayPal link formats, invalid hosts and query rejected | No gateway, order reconciliation or payment verification |
| Interaction | Pointer exit versus touch, scroll threshold, countdown transition to zero, reading completion, tabs and slides | Full device and assistive technology coverage |

## Private comparison scope

The confirmed scan contains 5,143 files, 237 module groups, 156 widget-related PHP paths, 7,346 literal control or hook matches and 22,142 PHP signature matches. Counts include base classes, variants and promotions. The local comparison ZIP carries the per-path and per-control evidence. Its 11 unmapped widget-related files are marked NOT_IMPLEMENTED. The remaining 145 paths are marked NOT_RUN for behavioral comparison, including family mappings and infrastructure. The 7,346 individual reference control or hook comparisons remain NOT_RUN. Mapping a variant to a shared DUSK family does not cover its variant-specific options. The modified reference bootstrap was never executed. No clean comparison runtime was available.

The HTML element intentionally accepts restricted tags only. Additional unmapped entries include shortcode execution, third-party maps and embeds, sidebar insertion, animation players, external payment and social-service integrations. No claim of release readiness.
