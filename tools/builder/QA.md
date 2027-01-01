# Verification report

## 1.0.0-alpha.4 — HOLD

### Local animation after 6f9a081

[96 registry checks, negative cases and browser results](evidence/solid.txt). Inline JSON uses the existing 8 KiB field cap. Up to 16 solid layers and 60 keyframes per transform track, 1024px per dimension, 60 frames per second and 30 seconds. Supports translation, anchor, scale, rotation and opacity. Timing uses linear interpolation or holds. Easing, masks, shapes, precompositions, parenting, expressions, external images and audio are outside this subset. The compiler sends only numeric tracks and validated colors to the browser. The player starts paused. lottie.mjs measures changed pixels, pause and resume. Provider isolation retested.

The unpacked source checkout triggered Plugin Check on the Git-only .gitattributes file. The two builds from pack.py were identical (SHA-256 19fbfa7a3acf30f7e16f89a26ffc9d700ac58382f9da2fa9fc0f50f17326108c). The installed ZIP passed Plugin Check 2.2.0. local-load.mjs used four clients with 24 requests each to the local public animation fixture. All 96 requests returned HTTP 200 and the same drawing data. This short run does not establish sustained capacity. Node tests 14/14. 448 catalog strings.

### External embeds after 0843c2b

PASS [95 registry probes and gated provider controls](evidence/embeds.txt). Use embed-test.php in the WP-CLI lab and embeds.mjs on a blank page. The 390px browser test intercepted provider requests. It observed none before activation and exactly one per activated frame. Keyboard removal, public share URL, accessible title, no-referrer attribute, inert markup, escaped label and 32 invalid inputs checked. Only Google Maps embed URLs with the pb parameter and canonical public Facebook page, post or video paths are accepted. External display, provider availability, third-party cookie rules and legal review remain unverified. No external SDK or account keys included. 444 strings generated for the template and two draft translations.

### Review access after 1d762f9

PASS [two-account policy checks](evidence/review-mode.txt). On the disposable site run roles.mjs, then review.mjs for the same PAGE with EDITOR and EDITOR_PASS set to the created editor credentials. Recheck after the editor changes the canvas. No draft autosave fired during the three-second observation. Direct REST preview succeeded, all three write operations failed with 403, and the previous revision and draft were unchanged. The script restored the previous editor mode. 434 source strings, with German and Arabic catalogs generated. External review remains open.

### Static migration after b6e98f7

PASS 14 Node tests, TypeScript build and [two Chromium runs](evidence/portable-fields.txt) with the local WordPress site. migration.mjs uses synthetic source data and an existing local media item. Verified ten converted rows after export and reimport, including a 38px spacer, 82 percent progress and four stars. Fractional stars, non-pixel spacers, dynamic settings and out-of-range controls are omitted rather than approximated. Unused keys remain in the downloadable omission report. The query regression repeated author, search, tag, page source, offset and ordering checks. No external reference runtime or customer export was used.

### Catalog and order checks after 427cdb3

[Recorded results](evidence/catalog-fields.txt) on disposable WordPress 7.2, SQLite, PHP 8.4.29, Chromium 158, WooCommerce 11.4.2 via activate-shop.php. The catalog fixture combines category and product tag, stock and featured filters with a hidden and an untagged control. The editor added SKU, rating, product terms and a purchase action. The 390px guest cart contained exactly the selected product once. shop.mjs with FREE_ORDER=1 exercised variations, responsive classic checkout, confirmation and guest account access.

The initial signed-in coupon probe reached the WooCommerce coming-soon screen. Repeated on loopback with store visibility temporarily enabled, then restored. order-test.php and order.mjs passed guest isolation, shipping totals, synthetic tax arithmetic, offline partial refund, account history and coupon removal after reload. No external gateway, carrier or tax service was used. 90 registry probes and 13 Node tests passed. Four independent writers raced on each of three draft revisions and one role policy revision.

### Inbox follow-up after 432a41f

PASS on isolated WordPress 7.2, PHP 8.4.29, SQLite and Chromium 158. Run inbox.mjs on an empty inbox and new page. Then seed inbox-fixture.php using WP-CLI with DUSK_BUILDER_LAB enabled and run inbox-bulk.mjs with separate administrator and subscriber credentials (LOGIN/PASS and SUB_LOGIN/SUB_PASS). Use disposable sites only. [Browser and pressure results](evidence/inbox-bulk.txt).

A filter submission drops paged. Both filters persist across pages. Messages with absent read metadata and those explicitly marked unread match the same filter. Bulk changes require manage_options, a valid nonce and at most 20 current private entries. Every target is checked before writes. This is not a transactional write guarantee. No bulk deletion or download.

PASS 13 Node tests and 400 identical 3,000-row renders across four PHP workers. The measured p95 was 68.25 ms for rendering alone. Sustained HTTP load, independent accessibility review, and private reference comparisons remain open. German and Arabic catalogs generated for 433 strings at this checkpoint, pending linguistic review.

### Layer navigator checkpoint (after 492ebd0)

This checkpoint covers the layer navigator and its shared TypeScript operations. The existing alpha version, WordPress PHP implementation, registry and branding are unchanged.

| Status | Evidence |
|---|---|
| PASS | [12 engine tests](evidence/layers-node.txt): subtree deduplication, atomic delete/duplicate, one-step undo/redo, stale IDs, 3,000-row cap, render-cost and REST payload limits and native store slot refusal. |
| PASS | [Installed WordPress browser](evidence/layers-browser.txt): WordPress 6.8.3, PHP 8.3 via Playground CLI 3.1.73 / SQLite, Chromium 158.0.8127.0. Collapse, expand, parent/child focus, modifier selection, Shift range, keyboard bulk actions, REST persistence and guest rendering. Home/End across 125 layers, select-all, hidden selection notice, pointer selection mode and 390px viewport. |
| PASS | Guest REST denied (401), malformed duplicate IDs rejected (400) without changing the saved revision, and native checkout slot duplication refused in the editor. No WooCommerce installation or payment service was used for this checkpoint. |
| PASS | Scoped axe scan of the outline in light and dark modes, no uncaught browser errors. [Desktop](screenshots/layers-multi-desktop.png) and [mobile-sized](screenshots/layers-multi-mobile.png) captures. Initial selected-label contrast failure was corrected and the browser suite repeated. |
| PASS | [Engine pressure](evidence/layers-pressure.json): 100 duplications of 1,500 to 3,000 rows and 100 deletions. p95 respectively 10.966 ms and 0.139 ms. Local in-process measurements, not public-render or HTTP throughput. |
| PASS | Strict TypeScript, identical repeated esbuild output, POT and German/Arabic catalog generation (385 entries each), two identical 20-file ZIPs, SHA-256 `8e2918b0dce840296e78e6cd786a48fd6fdcb7b343446f43f624f5044e00a709`. |
| NOT_RUN | New Firefox/WebKit, physical touch, assistive-technology and locale runtime checks. Existing WooCommerce, Plugin Check, PHPStan, PHPCS and PHPUnit evidence is from previous checkpoints; not rerun here. |
| BLOCKED | Private comparison ZIP and clean reference runtime unavailable, independent acceptance still outstanding. |

Reproduce from `tools/builder` with the locked dependencies and a **fresh local** WordPress installation with Builder active, a published test page and an administrator test user. No customer data. Set BASE, PAGE, LOGIN, PASS, OUT and CHROME as for browser.mjs. The fixture writes a synthetic draft and publishes only the disposable local page; it blocks external browser requests. Run:

```sh
npm run build
npm test
node --experimental-strip-types layers-pressure.mjs
node --experimental-strip-types layers.mjs
```

This is not a release or parity sign-off. The subsequent historical report is retained for previously tested functionality.

### Current technical checkpoint

Code [6b3a7fe](https://github.com/Brinkhagen/dusk-for-wordpress/commit/6b3a7fe9f9156fc965050b7027f4745ccf232666). Findings are cumulative. Each row describes its own scope. Earlier browser fixtures were retained for unchanged features. [Current functional matrix](coverage.md).

| Status | Evidence |
|---|---|
| PASS | [Installed distribution and reproduction](evidence/rebuild90.txt), version 1.0.0-alpha.4, TypeScript build and 362 messages per catalog. WordPress Plugin Check, PHPCS and PHPStan level 4 passed. |
| PASS | [8 Node tests](evidence/node90.txt), PHPUnit 10 tests and 81 assertions, [90 registry probes](evidence/registry.txt) and [205 PHP checks plus 90 insert/round-trip/duplicate/delete scenarios](evidence/sources.txt). Public source checks cover absent, malformed, failing and revoked providers. |
| PASS | Chrome [editor and frontend image annotations](evidence/pins.txt), [post category filtering and carousel](evidence/portfolio.txt), [author and taxonomy rules](evidence/routes.txt), [WordPress source aliases](evidence/sources.txt). Chrome, Firefox and WebKit [mobile collection](evidence/collection.txt). Real WebM playback verified in Chrome. |
| PASS | [Customer login, order history, coupon lifecycle](evidence/order.txt), [native Checkout Block](evidence/block.txt) and [mobile capture](screenshots/block.png). No gateway transaction. [Parallel renderer](performance.md) measured at the 88-type checkpoint, before the final route and native source additions. |
| FAIL | WooCommerce 11.4.1 first activation on an empty database without the isolated helper can query the missing attribute table. Reproduced independently of Builder. No core modification. |
| BLOCKED | Independent accessibility, localization and security acceptance, live provider and payment certification, trusted reference runtime. |
| NOT_RUN | Individual reference behavior comparisons, full assistive technology and minimum-version matrices, long-running traffic and concurrent writes, disaster recovery, real shipping and tax lookup, live refunds and Checkout Block order submission. |
| NOT_IMPLEMENTED | Eight unmapped reference paths include Google Maps, Lottie, two gateway widgets and four Facebook integrations. Other gaps include component versioning, a visual query and item template editor, form inbox and uploads, fine-grained permissions, migration and external clients. See the matrix for all tracked families. |

### Combined 88-type checkpoint

- PASS — [196 PHP checks and 88 editor operation sequences](evidence/behavior-combined.txt), [registry](evidence/registry.txt), [mobile browsers](evidence/collection.txt), [capture](screenshots/collection.png), [8 Node tests](evidence/combined-node.txt), PHPUnit 9 tests and 74 assertions, PHPCS and PHPStan level 4. LTR and RTL behavior tests used a fresh disposable SQLite site and Chrome 159.
- PASS — [Installed site](evidence/combined-integration.txt) rejected oversized answers, invalid message shape and NUL input before delivery. Server limits now count HTML UTF-16 units with CRLF normalization. [Workspace tests](evidence/combined-workspace-test.txt) checked role policies and private components. [Order checks](evidence/order.txt) cover a customer, coupons, shipping line, synthetic tax calculations and an offline refund.
- PASS — [Four-worker rendering](performance.md), 344 catalog entries, Plugin Check on the installed 20-file ZIP b6a43e4a23498a0a5b941d2d30c5529f171272e3a36dbc780ecb6225f82f1528. Plugin Check rejected a source copy containing .gitattributes. Packaging excludes it.
- HOLD — [Current matrix](coverage.md). No comparison runtime or independent acceptance. Previous counts below apply to earlier checkpoints only.

### Widget follow-up

[Console output](evidence/behavior.txt) from a disposable WordPress Playground 7.2 site with PHP 8.3.38, SQLite and synthetic data. The PHP fixture ran after WordPress bootstrap with Builder loaded. Browser checks used the actual generated HTML and interactions.js in isolated Playwright pages with outbound requests aborted. No live provider, media decoding or full installed editor exercise in this follow-up.

- PASS — 190 PHP checks. Each of 85 engine defaults accepted and each corresponding out-of-range phone spacing rejected. Ten malformed widget inputs rejected and ten visibility, store, trigger, fragment and layout checks passed.
- PASS — 85 editor insert, JSON round-trip, duplicate identity and delete cases. Chromium 158 at 1280 LTR and 390 RTL passed the [behavior suite](behavior.mjs). Additional checks include rich text filtering, table, accordion, price rows, gallery, anchors, post limits, progress, stars, spacer, contents, reduced motion and horizontal overflow.
- PASS — strict TypeScript and esbuild, catalog generation with 339 source, German and Arabic entries. No linguistic sign-off.
- BLOCKED — original private per-path crosswalk and clean comparison runtime unavailable. The 22 and 134 counts remain historical. No parity claims.
- NOT_RUN — prior package, static, shop, Firefox and WebKit results below apply to earlier code only. Rebuild and recheck before release.

To reproduce from tools/builder after npm ci and npm run build, use a fresh disposable UTC WordPress site without WooCommerce, with Builder active. Never run on an existing site. The fixture writes posts, media metadata and taxonomy records. Define DUSK_BUILDER_LAB as true and DUSK_BUILDER_ROWS as the absolute path of the generated rows JSON in the disposable PHP environment. Discard the site afterwards.

```sh
node behavior.mjs --rows > /tmp/rows.json
wp --path=/path/to/lab eval-file behavior.php > /tmp/rendered.json
CHROME=/path/to/chromium node behavior.mjs /tmp/rendered.json
```

### Previous alpha.4 evidence

Tested code [4946a5c](https://github.com/Brinkhagen/dusk-for-wordpress/commit/4946a5cc176f8f20ab0db121ec402c1efc29ad93). Evidence files are excerpts from local command output with account and host details omitted. All sites and checkout data were disposable. The [functional matrix](coverage.md) describes the scope of each family. No independent approval, release or production deployment.

| Status | Check | Evidence and limits |
|---|---|---|
| PASS | Installed ZIP and clean build | Fresh git archive, npm ci with lifecycle scripts disabled, TypeScript build, 319 strings in each catalog and deterministic packaging matched [SHA-256 and 20-entry manifest](evidence/package.txt). No test scripts or reference code in the plugin. |
| PASS | Editor engine | [Eight tests](evidence/node.txt) include 2,500 seeded operations with depth, stable IDs, bounded history, undo and redo invariants. |
| PASS | PHP | [Eight tests, 62 assertions](evidence/unit.txt) on PHP 8.3.38. [Static checks](evidence/static.txt) include PHPCS WordPress, PHPStan level 4, Plugin Check and npm audit. PHPStan scans WordPress and WooCommerce type definitions. |
| PASS | Registry | [All 77 kinds](evidence/registry.txt) passed minimal configuration acceptance, output wrapper and script marker checks. Rejected seven invalid options and 3,001 elements. Accepted 3,000 elements. A wrapper alone cannot certify full functionality. |
| PASS | Installed-site security | [Integration](evidence/integration.txt) covers subscriber denial, stale saves, nonce, invalid email, mail interception, throttle, hidden-answer injection, inactive ancestor rules, provider exceptions, version rejection, metadata, protected content and cleanup. [Workspace](evidence/workspace-test.txt) covers public and private copies, role restrictions, settings, malformed rules and scoped field discovery. |
| PASS | WordPress 7.2 | Single-site SQLite, [network-active MariaDB 11.4.14 and MySQL 8.4.13](evidence/db.txt). Single-site MySQL for shop checkout. Temporary database services were loopback only. No public hosting. |
| PASS | Browser regression | [Chrome 159.0.8154.113, Firefox 162.0.1 and WebKit 27.2](evidence/browser.txt) passed their respective branches. Axe returned zero violations on each sampled editor root. The broader Chrome branch exercised outline, keys, floating panels, selection templates, JSON, stale state, section exclusions, four template routes and theme fallback, keyboard tabs, Escape, drawer focus, conditional fields, real image carousel, progress and reduced motion. |
| PASS | WooCommerce 11.4.1 | [Shop run](evidence/shop.txt) selected a variation and verified its ID. The test switched between description, additional information and reviews and checked the previous panel was hidden. Checked cart, checkout nonce, split desktop and stacked phone layout, free virtual order confirmation and signed-out account form. Native shortcodes, no payment instrument, local mail interception. [Checkout](screenshots/checkout.png) and [product](screenshots/variable.png). |
| PASS | Isolated activation helper | The first clean MySQL bootstrap used [activate-shop.php](activate-shop.php). The attribute table was present and readable after activation with zero initial attributes. The debug log on the guarded site contained no database error. WordPress update requests were intentionally blocked, producing update warnings. WooCommerce also logged an early translation loading notice. |
| PASS | Localization and layout | English and Arabic editor captures at 390 × 844 had zero horizontal document overflow. Verified an Arabic control and document direction. German authoring fixture. [RTL](screenshots/mobile.png), [desktop](screenshots/editor.png), [form](screenshots/form.png), [layers](screenshots/layers.png), [route](screenshots/route.png). |
| PASS | Load fixture | [Measured performance](performance.md) and [raw observations](alpha4-results.json). At 3,000 rows, 17.4 ms selection p95 and 27.14 MiB used JS heap. No field or sustained-load claim. |
| FAIL | Unassisted first activation | Without Builder installed, WooCommerce 11.4.1 called its visual attribute registration before creating the attribute table. The original CLI and administration paths logged an absent table. [Browser reproducer](activate-shop.mjs). The guarded helper addresses the local fixture only. No core patch. |
| BLOCKED | Independent acceptance | No independent accessibility, security, language or release sign-off. No authorized clean runtime for vendor comparison or configured third-party provider and payment certification environment. |
| NOT_RUN | Extended checks | PHP 8.2 and WordPress 6.8 minimum combination, wider theme and device matrix, full screen reader audit, concurrent editing, sustained traffic, disk failures, backup restoration, real mail, payment, refund and shipping, logged-in account and Checkout Block workflows. |
| NOT_IMPLEMENTED | Remaining capabilities | See [matrix](coverage.md). Includes widget families, query and campaign designers, full theme conditions, component versions, migration adapters, provider clients, per-action policies and collaboration. |

### Regression findings

An outer form wrapper matched the original event selector. The final implementation binds only to form elements. A variation fixture used inconsistent attribute case. Corrected the fixture. The original product test verified tab markup without exercising visibility. The stronger interaction test failed on a block theme. Explicitly enqueueing the registered WooCommerce single-product script for native tabs corrected it. All three amended scenarios passed in the last run.

### Reproduce this candidate

Follow [README](README.md) in a clean checkout. Use isolated loopback sites. Do not use any shop script on a site with customer data. Follow the historical browser setup below, add two local image attachments and set TEST_MEDIA to two lines of ID, vertical bar and caption, with captions First and Second. Use CAPTURE=1 with the WordPress user language set to ar and then en_US. BENCH=1 uses a separate page. Run npm test, PHPUnit on DocumentTest.php, integration.php and workspace-test.php via WP-CLI eval-file. Set DUSK_KINDS to the JSON array exported as kinds from engine.ts before running registry-test.php. Repeat on the network main blog after network activation. Use node --experimental-strip-types for TypeScript imports.

For WooCommerce install its official package without activation on a fresh isolated single site, then run wp eval-file activate-shop.php. The separate activate-shop.mjs exercises the upstream administration path only on a different disposable installation. Keep outbound requests and actual mail disabled. Configure local access to the test storefront and intercept pre_wp_mail with a test-only must-use plugin returning true. The [shop fixture](shop-test.php) creates products and changes the assigned store pages and product template. Pass its JSON output as SHOP to [shop.mjs](shop.mjs), with BASE pointing at loopback, OUT pointing at an evidence directory and CHROME pointing at Chromium. FREE_ORDER=1 enables the zero-total synthetic submission only. Discard test sites afterwards.

## Historical 1.0.0-alpha.3

Tested code 0b89dff163e1ee5a9f7e42293447211cfba2a41b on disposable loopback sites. Package digest in [RELEASE](RELEASE.md). A fresh git archive, npm ci, TypeScript build, catalog generation and packaging reproduced the same SHA-256. No independent reviewer or production approval.

| Check | Evidence | Limits |
|---|---|---|
| Engine and renderer | TypeScript, seven Node tests, six PHPUnit tests with 43 assertions, PHPStan level 4 with local WordPress and WooCommerce definitions, WordPress PHPCS, Plugin Check and npm audit passed | PHP 8.3.38, WordPress 7.2. No exhaustive version sweep |
| Chrome 159.0.8154.113 | Studio, outline folding, panel undock/collapse, context duplicate, keyboard duplicate, spacing handle geometry and arrow change, inline editing, focus, selection store/insert/remove, drag, JSON, nonce and stale-tab rejection, preview, publication and restoration passed | No full touch or low-end device matrix |
| Public route tests | Assigned and removed single post, search, 404 and home/archive shells. Checked public output and theme fallback for each. Footer assignment also exercised | No product route screenshot, priority conflicts or broad theme coverage |
| Controls | Browser checked required select, modal click, Escape, automatic opening and tab suppression after reload, phone padding, accordion click, table cell and form sample height | Scroll trigger, full keyboard focus audit, submission delivery and advanced rules pending |
| Firefox 162.0.1 and WebKit 27.2 | Shared browser workflow passed on final ZIP. Axe returned no violations on the sampled editor root in all three engines | Chrome-only branches in browser.mjs cover additional editor and route checks. No accessibility certification |
| Database | integration.php and workspace-test.php passed on SQLite and on network-active MariaDB 11.4.14 and MySQL 8.4.13. Single-site MariaDB and MySQL also passed before the final field manifest and menu checks were added | Simultaneous writers and external caches pending |
| Permissions and fields | Tested stale policy, restricted publishing, disabled role, isolated personal copies, private source exclusion, responsive markup, shared design values and motion class. Field manifest fixture covered incompatible, allowed, protected or malformed keys, different object, revoked, exception and absent cases | No released companion tested |
| WooCommerce 11.4.1 | MySQL simple product price, SKU, add URL, cart URL and exclusion of draft product passed. Initial WP-CLI activation logged a missing attribute taxonomy table in WooCommerce CLI initialization. The next attribute lookup succeeded with zero terms on the empty site and subsequent checks passed | Investigate activation message before approval. No order, payment or variation workflow |
| Languages | 233 catalog strings, German runtime. English and Arabic fallback captured with zero page overflow at 390 px before final sample CSS and fields changes | Linguistic approval and additional locales open |

[Editor](screenshots/editor.png) · [Layers](screenshots/layers.png) · [Form](screenshots/form.png) · [Standalone route](screenshots/route.png) · [Preview](screenshots/preview.png) · [Dark](screenshots/dark-en.png) · [Mobile](screenshots/mobile-en.png) · [RTL](screenshots/mobile.png)

The initial runs exposed a covered handle, a panel label mismatch, a library loading race, overlapping form samples and a login timeout. Corrected the UI and increased the browser timeout. The repeated workflow passed. For performance methodology see [measurements](performance.md).

## Historical 1.0.0-alpha.2 editor update

Installed the new ZIP over the previous development build on the isolated WordPress 7.2 SQLite site. Chrome 159 passed the studio workflow, new palette drag, direct heading edits, undo, focus mode and Escape, existing drag and keyboard moves, JSON exchange, stale tab, preview, publication and restoration. An early assertion read the block before paint. The test now compares textContent and the selected element stays visible. Axe returned no findings on the sampled editor root. English and Arabic fallback layouts showed no document overflow at 390 px. TypeScript, 5 engine tests, PHPStan level 4, PHPCS, PHPUnit (4 tests, 28 assertions) and Plugin Check passed. Catalog check matched 142 strings. Browser screenshots in this folder now reflect alpha.2, except the public theme example retained from alpha.1. Firefox, WebKit, MySQL, MariaDB and detailed performance results below apply to alpha.1 only.

## Historical alpha.1 matrix

Tested code b8dbab664ea71267513142d2fae2204ba0b83d2d, 1.0.0-alpha.1. Tests used local, disposable sites and synthetic data. No production authorization. Final ZIP SHA-256 is listed in RELEASE.md.

## Local results

| Check | Result and extent |
|---|---|
| Strict TypeScript 5.9.3, esbuild 0.28.2 | npm run build passed including clean npm ci --ignore-scripts. npm audit returned zero findings on the development lockfile. |
| Node 24.18.0 | npm test passed 5 engine cases including subtree identity, nesting, coalescing, redo and stress limit. |
| PHP 8.3.38 | PHPStan 2.4.1 level 4 passed for plugin PHP with WordPress stubs, wpdb, core constants and a declaration of the core minute constant. PHPCS 3.13.6 WordPress standard passed plugin and test PHP. PHPUnit 11.5.58 passed 4 tests and 28 assertions. |
| WordPress 7.2 | Plugin Check 2.2.0 default CLI check completed with no errors on the installed final ZIP. It does not imply directory approval or full runtime review. |
| Database matrix | MySQL Community 8.4.13 and MariaDB 11.4.14 each passed CLI integration on a single site and on the main site after network conversion and network activation. Deactivation and reactivation passed. No subsite isolation or domain mapping test. |
| SQLite Database Integration 3.2.1 | Local browser host. Installed ZIP, overwrote earlier development builds, reactivated, ran integration and Plugin Check. No historical stable upgrade path exists. |
| Browser | Playwright 1.66.1, Chrome 159.0.8154.113, Firefox 162.0.1 and WebKit 27.2 on Windows. Studio layout, autosave, draft privacy, undo/redo, save, reopen, sandbox preview, apply, anonymous public rendering, stale second tab, invalid documents, footer assignment and original restoration passed. Additional Chrome tests exercised actual drag, keyboard reorder, JSON export/import and invalid nonce. |
| Accessibility | axe-core 4.14.1 reported zero violations within the initial loaded studio editor root in all three engines. Manual screenshot inspection included menu icon and label fixes. No certification, manual screen reader walkthrough, exhaustive keyboard or device test. |
| Languages | 136 distinct strings matched by locales.py and 136 nonempty de_DE mappings. English and German runtime exercised. Arabic WordPress with English fallback and RTL layout captured. At 390 px the English and RTL document had zero horizontal overflow. No reviewed Arabic UI translation. Other locales, long pseudo-translations, independent German review, GlotPress and translated readme pending. |
| Reproducibility | Matching SHA-256 from two output paths and from the committed tree exported with git archive after clean dependency installation and compilation. |

The full database and browser matrix ran before a final menu SVG background correction. PHP, JavaScript, CSS and catalogs were unchanged by that correction. SQLite integration, Plugin Check, expanded Chrome tests and a clean build ran again on the final ZIP. Browser fixtures use the Ipsum 1.0 theme. CLI integration verifies draft, stale save, publish, escaped script text, previous revision, restore, subscriber denial, protected page, form validation, mail capture, throttle, custom field allowlist and cleanup. The mail filter intercepted all synthetic messages. No actual delivery was attempted.

## Reproduce

From tools/builder follow README.md. Use a disposable loopback WordPress site and administrator login studio. Run wp plugin install with the generated ZIP and --activate. Run wp eval-file integration.php and wp eval-file workspace-test.php from this directory with --path pointing at the installation. The script creates a temporary page and a test subscriber. Rebuild the test site between runs. Repeat after wp core multisite-convert and wp plugin activate dusk-builder --network. Install and activate Plugin Check and run wp plugin check dusk-builder --format=json. Run phpunit DocumentTest.php and phpcs --standard=WordPress --extensions=php ../../plugins/dusk-builder DocumentTest.php integration.php workspace-test.php benchmark.php. PHPStan requires WordPress definitions available to static analysis.

For node browser.mjs install Playwright browsers and set BASE to http://127.0.0.1:8916, LOGIN, PASS, PAGE to a fresh published page ID with body Original studio, OUT to a writable evidence folder and ENGINE to chromium, firefox or webkit. CHROME may point at a local Chrome binary. Use de_DE for the main run. CAPTURE=1 reopens an existing fixture for dark and mobile views. BENCH=1 overwrites the draft with synthetic documents on a separate fixture. Run only on a throwaway site with no previous site sections. Tests replace and clear footer, single post, search, archive and missing page assignments. Use plain permalinks, a published post at ID 1, the posts homepage and an unused ID 999991. The workspace fixture writes site settings and changes role restrictions. Discard the test site afterwards.

## Historical alpha.1 negative and incomplete results

Early runs found coding-standard issues, an uninitialized-operation warning, a missing static declaration for a WordPress constant, nested or duplicate landmarks and a WebKit login timeout. Corrected and reran. WebKit now signs in through the Playwright context request before using the editor. Initial Plugin Check invocation lacked the activated command provider. Activated it and repeated. No Elementor reference was executed. Recovery under disk pressure, persistent caches, multi-host concurrency, real WooCommerce, provider consent, deep localization review, managed hosting and independent security review remain open.

[Editor](screenshots/editor.png) · [Preview](screenshots/preview.png) · [Public](screenshots/public.png) · [Dark](screenshots/dark-en.png) · [Mobile](screenshots/mobile-en.png) · [RTL](screenshots/mobile.png)
