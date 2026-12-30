# DUSK Builder

[Product](https://duskcms.org/) · [Development issue](https://github.com/Brinkhagen/dusk-for-wordpress/issues/21) · [Blueprint](https://github.com/Brinkhagen/dusk-for-wordpress/tree/docs/dusk-builder-blueprint/docs/builder)

Experimental local editor for WordPress pages. This branch is a test build for isolated sites. It has no license server, AI calls, usage reporting or separate paid product. See [coverage](coverage.md), [QA](QA.md), [performance](performance.md), [security](security.md) and [release status](RELEASE.md).

## Try a layout

Install the single ZIP in Plugins. Create a WordPress page and save it. In DUSK Builder select the page and use the studio template or add elements. In the full-screen editor, click the DUSK mark to return to Pages. Double-click a heading, paragraph, quote, list or button, press F2 on a focused element or use Edit on canvas. Escape ends direct editing and exits focus mode. Drag a new element from the palette to insert before a leaf or append to a group. A selected group receives new children. Other selections insert a sibling after the selected subtree. Drop on a group to append or on a leaf to insert before it. The move, nest and unnest buttons use the same commands. Choose a device to edit that font size. The canvas represents structure. Open Preview to inspect the server output including dynamic values. Theme styles can differ.

Drafts are shared by authorized page editors. Apply layout immediately switches the content filter on a published page. It never changes page status. Library restores WordPress content, loads one of three prior live layouts as a draft or round-trips a DUSK JSON file. A JSON file references local media IDs. Review the destination before applying. Use the displayed shortcode to reference a public page. Theme editors can assign a separate snapshot without contact forms above or below theme output. Choose Off to remove a snapshot. Later changes to the source do not edit the copy.

## Workspace and templates

Use Outline to filter and fold groups. Move focus with Up/Down, Home/End (including between pages), Right to expand or enter a group, and Left to collapse or return to its parent. Enter selects the focused layer, Space toggles it, Shift extends a range, and Ctrl/Command-click toggles an individual layer. Ctrl/Command+A selects all currently visible results, including subsequent pages. The Multi-select button enables selection by touch or mouse without a modifier. The selection count warns when selected layers are hidden by a filter or collapsed group. Duplicate and Delete act on the complete selection, including descendants, once per subtree and as one undoable edit. Ctrl/Command+D and Delete invoke the same actions. Escape returns to a single layer. Inspecting, moving, copying and pasting remain single-layer operations. Duplication is refused atomically when it would exceed the document limits or duplicate a native store page slot. Right-click a block for local editing commands. On desktop, float a panel from its title bar, drag the bar to move it and use the resize corner. The selected padding handle supports dragging and the arrow keys. Tablet and phone padding default to desktop until overridden. Form, table, accordion and progress elements display samples in the editor.

Library can save a selected subtree as a personal copy. Insertions receive fresh IDs. A linked layout instead reads a public source at render time. A theme assignment pins a snapshot. Assign only on disposable sites. Single post, archive/home, search, missing page and product templates replace the active template with a standalone shell. Header and footer remain additive. Use the same slot's Off control to restore the previous theme path.

Administrators can restrict existing roles and change shared design values. Draft-only roles cannot apply layouts. A disabled role takes precedence among multiple roles. Administrators retain access. Shared design changes affect opted-in public elements immediately.

## Building a store page

Use the native WooCommerce cart, checkout and account pages configured by the shop. Retain the original shortcode or block and add the matching DUSK slot once at depth zero with visibility set to all devices. The content filter surrounds the already rendered native content. A conflicting slot assignment rejects publication. If the assignment changes later, the original output takes precedence. Summary layout controls apply to classic checkout markup. The product route can use the current product's native purchase form and detail tabs. WooCommerce remains responsible for product selection, totals, accounts, payment and order creation.

## Conditions and interactions

Form fields can depend on one earlier answer. Conditions can be chained. A disabled ancestor removes its descendants from validation and delivery. A referenced field must be unlinked before removal. On the site, native inputs stay available without JavaScript and the server applies the same routing rules. A trusted local plugin can filter `dusk_builder_forms_manifest` with the previous descriptor, page ID, element ID and API version 1. Return null for WordPress mail or a descriptor with integer api 1, boolean enabled true and a submit Closure. The closure receives page, element, reply, message and visible answers by original index. Only strict true acknowledges receipt. A failed or incompatible provider returns 503 without duplicate delivery. Configure privacy notices, consent and retention in the site integration.

Section filters accept comma-separated positive IDs. Include and exclude refer to singular objects. Category and tag lists apply to singular posts and corresponding taxonomy archives. Each configured list must match. Within each list one matching value is sufficient. Exclusions win. There is one assignment per slot.

Use the image picker or local attachment IDs. Carousel rows use image ID, a vertical bar and caption. Text slides, tabs, accordions and prices accept a label and detail separated by a vertical bar. The table of contents links to nonempty DUSK headings in the same document. Profile, social, drawer and announcement entries accept up to twelve label and destination pairs. Use HTTPS, site-relative paths or fragments. Contact entries can additionally use tel and mailto. Panel coordinates and collapse state are stored in the browser tab when available. Linked components can become editable local copies if the source is public and the editor has permission to edit it.

## Build from a clean checkout

Use Node 24.18.0, npm with the committed lock, Python 3.14 and polib 1.2.0. From tools/builder run the following. Build commands write compiled assets to plugins/dusk-builder. The ZIP uses fixed entry metadata, sorted paths, LF-normalized text and stored entries. It excludes development dependencies, tests, reports and the reference inventory.

```sh
npm ci --ignore-scripts
npm run build
npm test
python -m pip install polib==1.2.0
python locales.py
python pack.py ../../../out
python pack.py ../../../repeat
```

Compare the two printed SHA-256 values. On Windows check PHP line endings before PHPCS. To regenerate directory graphics set CHROME to a local Chromium executable and run node artwork.mjs. The artwork depends on the system font and browser, separately from the ZIP. Run node benchmark.mjs to repeat the engine benchmark. See QA.md for the WordPress tests. The editor uses the WordPress-provided React, i18n, media and apiFetch packages. No Node process runs on the site.

## Architecture decisions

* engine.ts has no WordPress dependency. Version 1 stores a flat preorder sequence with stable IDs and an explicit depth. Groups own the following deeper range. This eliminates parent cycles by construction. A move copies the ordered array and changes only the moved rows when depth changes. Selection and insertion can scan O(n). Memoized React blocks keep unchanged leaf content stable. The navigator paginates filtered rows in groups of 60. Unaffected root groups reuse their rendered trees during selection changes. The canvas retains every element.
* editor.tsx binds the portable operations to WordPress. An 80-step history coalesces typing within 700 ms. Autosave waits 2.2 seconds with a 15-second maximum during continuous edits. Server validation gates both preview and storage. The server stores private non-autoloaded options per blog and page with a monotonic revision and conditional SQL update. This keeps the draft, live snapshot and three previous layouts together. Large writes and persistent object cache behavior remain review items.
* The PHP adapter renders only validated rows and emits no editor runtime on the public page. Native disclosure and popover controls use browser behavior. CSS container queries use 900 and 540 px. Public output uses inline scoped rules. Strict CSP and themes with aggressive filters require compatibility work.
* The editor depends on secure-context Web Crypto for new IDs. Use HTTPS or loopback. No worker, WASM or external compute service is shipped. The measured JSON work is small in these fixtures. Full document rendering and storage still need profiling on slower devices.
* The dusk_builder_ready action announces contract version 1 and reserved DUSK provider names. dusk_builder_published exposes page ID, revision and operation after apply or detach. The dusk_builder_public_fields filter accepts an array of explicitly public scalar post meta keys and the page ID. Protected metadata is excluded. No provider receives drafts automatically. The contracts do not establish companion compatibility.

## Optional local field integration

A trusted WordPress extension may filter `dusk_builder_fields_manifest` with three arguments (previous manifest, target post ID, requested API integer). Return the previous value for unknown targets and versions. One active manifest per object is supported. A minimal local fixture for a post with a public project name follows.

```php
add_filter(
    'dusk_builder_fields_manifest',
    static function ( $previous, $post_id, $api ) {
        if ( 1 !== $api || 123 !== $post_id ) {
            return $previous;
        }
        return array( 'api' => 1, 'enabled' => true, 'public_meta' => array( 'project_name' ) );
    },
    10,
    3
);
```

Only opt in keys that are public to every visitor. The inspector suggests keys for the current page. Rendering negotiates again for the actual target object. Revocation removes the grant on the next uncached render. The older public fields filter grants keys independently. Remove both grants and purge external caches when revoking access. No remote call, credential, draft or provider callback is stored in the document. Test coverage uses a fixture adapter. Compatibility with a released DUSK Fields plugin remains open.

## Provenance

Project source is GPL-2.0-or-later. The plugin includes the repository GPL text. The mark is the provisional BRINKHAGEN asset from branding/logo.svg, unchanged except for intrinsic sizing of menu.svg. The banner is original. See the [brand notes](../../branding/README.md). WordPress supplies runtime libraries. Development packages, exact versions and integrity data are recorded in package-lock.json. No reference application or third-party artwork is included. This work was AI-assisted and requires independent review.

### Order regression

Use a disposable shop at http://127.0.0.1:8920 with WP_HTTP_BLOCK_EXTERNAL enabled, mail intercepted, and the published native pages from shop-test.php. Set a random DUSK_TEST_PASS for this process only. Assign the JSON output of wp eval-file order-test.php to ORDER and run node order.mjs with CHROME and BASE. The test persists a local customer, physical product, coupon, order and offline refund. Discard the fixture database afterwards. The shipping item uses an explicit amount. Tax tests use a synthetic rate. No gateway is called.

### Public collection regression

On the disposable WordPress site, generate two silent local WebM samples named skyblue.webm and teal.webm in the WP-CLI working directory, for example with ffmpeg -f lavfi -i color=c=teal:s=320x180:d=2 -c:v libvpx -an teal.webm. Use the numeric result of wp eval-file collection-test.php as PAGE and set BASE to the loopback origin and CHROME to the Chrome executable. Run node collection.mjs with Playwright Firefox and WebKit installed. This writes collection.png in the working directory. The test publishes two pages and imports both attachments.

### Checkout Block on a disposable shop

Use the order regression environment with a classic assigned DUSK checkout and the original WooCommerce checkout block page still at slug checkout. Record the original woocommerce_checkout_page_id. Set DUSK_BLOCK_LAB=1, then set it to the JSON output of wp eval-file block-test.php. Temporarily assign the returned id as woocommerce_checkout_page_id. Run node block.mjs and restore the original option in a finally clause. The test stops before submitting a purchase.

For studio.mjs set BASE to the isolated local WordPress origin, LOGIN and PASS to a temporary English editor account, PAGE to a new blank disposable page ID and CHROME to Chrome. This saves an unpublished portfolio draft. The public filtering and cycling checks run in behavior.mjs. Only the bounded set of public posts returned by the query contributes category choices.

Use the same isolated editor setup with pins.mjs, a fresh published lab page and TEST_IMAGE set to a public image attachment ID. This test publishes fixture content locally. It checks canvas previews and image annotations through the real inspector, the REST repository and a 390 px public page.

### Public WordPress sources

The Widget area and Approved shortcode elements store only a public alias. No sources are exposed by default. A trusted site plugin may opt in using the following filter. Provide only output that may appear to any visitor. Each shortcode is a single registered tag with fixed arguments. Do not register privileged operations, personalized data, or code that accepts untrusted parameters. WordPress executes the approved callback under its normal trust model.

```php
add_filter(
    'dusk_builder_public_sources',
    static function ( $sources, $kind, $page ) {
        if ( 'sidebar' === $kind ) {
            $sources['footer'] = 'footer-1';
        } elseif ( 'shortcode' === $kind ) {
            $sources['hours'] = '[studio_hours location="west"]';
        }
        return $sources;
    },
    10,
    3
);
```

Aliases use lowercase ASCII letters, digits, hyphens and underscores, start with a letter and have at most 64 characters. The first 100 definitions are evaluated. Removing an alias, unregistering the shortcode or deactivating the widget area suppresses output at the next uncached render. Editor data contains only names. The REST preview skips callback execution. The renderer suppresses nested native source evaluation.

For sources.mjs use the editor lab credentials, a fresh published lab page and source-fixture.php as a temporary MU plugin on the disposable loopback installation. Set DUSK_SOURCE_LAB=yes only on that PHP test server. The scenario verifies both palette entries, public rendering and rejected raw shortcode input. The behavior fixture also checks filter failure, callback failure, multiple tags, recovery and revocation.

### Display conditions

Author, category and tag ID lists accept at most 40 positive IDs per group. A match in any exclusion group takes priority. Each nonempty inclusion group must match at least one of its IDs. Author filters apply to singular content or the current author archive. Category and tag filters use the current post or the corresponding term archive. They do not filter the posts inside archive loops.

Run node target.mjs on a fresh isolated English WordPress site with no section assignments, a blank public PAGE and administrator LOGIN and PASS. Set BASE to the loopback origin and CHROME to Chrome. This creates a tag and a post, publishes a local layout, assigns test routes, and clears both routes on completion. Leave ARCHIVES_ONLY unset for the full suite.

### Local form inbox

Enable Deliver to the local inbox only in a contact element to use local storage instead of the default delivery route. Visitors see the storage notice. Manage messages in DUSK Builder → Form inbox with manage_options. Each message stores the source link, form name, sender address, visible answers and message in protected metadata. Read status is shared. Deletion is permanent. The inbox displays the last 30 days. An hourly WP-Cron task removes up to 100 expired records per invocation. Ensure cron is running, especially on low-traffic sites. Deactivating Builder stops cleanup, and site backups have separate retention. WordPress privacy export and erasure use the sender address.

Run node inbox.mjs using the target.mjs lab setup with a fresh site. The test publishes a form and deletes its synthetic message. Run wp eval-file inbox-test.php with DUSK_BUILDER_LAB true in that disposable installation. The script creates a subscriber and exercises privacy hooks and expiry.

### Signed form delivery

A trusted site plugin can offer page-specific HTTPS destinations. Use a distinct random signing secret of at least 32 bytes per destination. Every author allowed to publish on the page may select its configured aliases. Keep endpoint URLs and secrets out of documents and scripts.

```php
add_filter(
    'dusk_builder_form_webhooks',
    static function ( $routes, $page ) {
        if ( 42 === $page ) {
            $routes['crm'] = array(
                'url' => getenv( 'STUDIO_WEBHOOK_URL' ),
                'secret' => getenv( 'STUDIO_WEBHOOK_SECRET' ),
            );
        }
        return $routes;
    },
    10,
    2
);
```

With local inbox delivery off, choose the alias under Form webhook. The site discloses forwarding in the form. Exactly one synchronous JSON POST is attempted, with a five-second timeout and no redirects. A missing alias, exception or non-2xx response fails delivery. No fallback mail, automatic retry or local copy is made. Select default delivery to return to the existing provider or site email.

The request contains version 1, an event UUID and data with page, id, reply, message and visible answers (index, label, value). Verify X-Dusk-Signature as sha256= followed by the lowercase hexadecimal HMAC-SHA256 of X-Dusk-Time, a dot and the exact raw body. Use the shared secret, constant-time comparison, a short timestamp window and event deduplication. Retrying the form creates a new event.

Run webhook.mjs with the inbox lab setup and webhook-fixture.php installed as a temporary MU plugin on the disposable site. Define DUSK_BUILDER_LAB true and set DUSK_HOOK_TEST=yes for that test server. This checks the WordPress HTTP boundary, including the signature, without contacting any provider. PHPStan scans must include the core time constants MINUTE_IN_SECONDS, HOUR_IN_SECONDS and DAY_IN_SECONDS.

### Component revisions

A linked layout follows the published source until Pin published version is selected. Only editors who can edit the source and publish pages may create a pin. The server snapshots the current published layout into protected source metadata keyed by the layout digest. Repeated pins of identical content reuse the same record. Metadata remains available while other pages use the snapshot and is removed with permanent source deletion. The renderer suppresses a linked revision while its source is private, password protected or detached. Dynamic data and global styles remain live. Update pinned version takes a new snapshot. Follow live changes removes the reference. Detach as editable copy uses the selected revision and creates independent rows.

Run node versions.mjs with the isolated target.mjs setup. It creates a source, changes publication and visibility, and verifies the resulting public parent after each editor action.

### Query and result designer

Use Recent posts, Post portfolio or Products. Compose a result template by adding fields and moving them around the linked title. The query returns at most 24 results with up to 500 skipped. Post and page searches support author and text. Post queries also support category and tag. Use native product category, stock and featured filters for the store. Hidden products and protected entries are excluded.

Run query.mjs with the target.mjs setup. On the disposable WooCommerce shop at port 8920 run wp eval-file catalog-test.php, assign its slug output to GROUP, and run catalog.mjs as an English administrator with a new public PAGE. Both tests publish fixture layouts. [Editor](screenshots/query.png) and [mobile product result](screenshots/catalog.png).

### Private form attachments

Enable local inbox delivery, then select optional or required attachment. Each submission accepts one JPEG, PNG or PDF up to 1 MiB. PHP Fileinfo is required. Image dimensions are limited to 25 million pixels. PHP upload and request limits still apply. The private file is stored as a separate non-autoloaded database option. No public media URL or original client filename is retained. Download through the administrator inbox. WordPress privacy erasure, permanent message deletion and scheduled expiration remove the file as well. Text privacy exports do not include the binary. Provide requested file copies through the administrator download after verifying the requester.

Type checks do not scan for malware. Treat downloads as untrusted. Monitor database size, rate limits, backups and cron. Do not enable uploads where the site's scanning or retention requirements are unmet.

Run attachment.mjs and optional.mjs on separate disposable installations with the target.mjs setup. Set DUSK_BUILDER_LAB true for the WP-CLI process and run wp eval-file files-test.php on the optional.mjs installation to verify non-autoloaded storage and deletion by the privacy hook.

### Role restrictions

Under Library → Site design and roles set a baseline and independent restrictions per role for private library access, copying linked layouts, creating versions, removing live layouts and template assignments. Restrictions combine across roles. Administrators retain access. Core capabilities and object permissions still apply. The copy setting restricts the snapshot endpoint, not access to public page content. The removal setting restricts detachment, not normal editing. Policy writes compare the previous option value atomically.

Run roles.mjs on an isolated fresh site with English admin credentials and a published blank PAGE. It creates a separate editor and changes that site's policy. For policy-race.mjs set PHP, WP and WP_ROOT to local absolute paths, LAB to a WP-CLI bootstrap defining DUSK_BUILDER_LAB true and selecting the disposable database. Use separate clean installations for workspace-test.php, whose draft-only fixture assumes personal library access.

### Import review

Library → Import JSON accepts native layout version 1 or a content array with section, column, container and widget nodes. Foreign headings, text-editor content (plain text), buttons and images are converted locally. The review maps logical alignment and whole pixel typography (10–128, desktop, tablet and phone). Download the local JSON report before applying. It lists source IDs or paths, destination row IDs, ignored top-level setting names and omission reasons without storing setting values. Keep the original file for manual recovery of nested settings. The review lists skipped widget paths and requires a WordPress image selection for every image. Review all links and text before replacing a draft. No remote media is fetched. This is a lossy conversion, not a site backup. Native exports still refer to local IDs.

Run node migration.mjs with the same environment as versions.mjs on an isolated English WordPress site with one public PNG in Media Library and a disposable published PAGE. The script replaces the page layout. npm test covers malformed nodes, image IDs, depth and size.

The block-test.php fixture now creates a zero-price virtual product. Run block.mjs only with the isolated checkout clone as the active checkout page, guest orders enabled, US billing defaults, outbound mail disabled and external HTTP blocked. It places one real local test order via the Checkout Block. Restore the original checkout option in a finally block.

In a Products query, add Purchase action to insert the native product add-to-cart link, text and accessible description at the selected position. WooCommerce determines whether the link adds a product or opens its details. The catalog.mjs test checks the resulting product ID and quantity through the guest Store API.

For draft-race.mjs use the policy-race.mjs environment and PAGE set to the ID of a newly published empty page without a DUSK option. Four WP-CLI processes synchronize at the option read on three successive revisions. Use a fresh page for conflict.mjs with the same browser environment as migration.mjs. Its two editor tabs deliberately conflict and it checks the export of unsaved changes and guest output.
