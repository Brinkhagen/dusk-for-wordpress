# DUSK Builder

[Product](https://duskcms.org/) · [Development issue](https://github.com/Brinkhagen/dusk-for-wordpress/issues/21) · [Blueprint](https://github.com/Brinkhagen/dusk-for-wordpress/tree/docs/dusk-builder-blueprint/docs/builder)

Experimental local editor for WordPress pages. This branch is a test build for isolated sites. It has no license server, AI calls, usage reporting or separate paid product. See [coverage](coverage.md), [QA](QA.md), [performance](performance.md), [security](security.md) and [release status](RELEASE.md).

## Try a layout

Install the single ZIP in Plugins. Create a WordPress page and save it. In DUSK Builder select the page and use the studio template or add elements. In the full-screen editor, click the DUSK mark to return to Pages. Double-click a heading, paragraph, quote, list or button, press F2 on a focused element or use Edit on canvas. Escape ends direct editing and exits focus mode. Drag a new element from the palette to insert before a leaf or append to a group. A selected group receives new children. Other selections insert a sibling after the selected subtree. Drop on a group to append or on a leaf to insert before it. The move, nest and unnest buttons use the same commands. Choose a device to edit that font size. The canvas represents structure. Open Preview to inspect the server output including dynamic values. Theme styles can differ.

Drafts are shared by authorized page editors. Apply layout immediately switches the content filter on a published page. It never changes page status. Library restores WordPress content, loads one of three prior live layouts as a draft or round-trips a DUSK JSON file. A JSON file references local media IDs. Review the destination before applying. Use the displayed shortcode to reference a public page. Theme editors can assign a separate snapshot without contact forms above or below theme output. Choose Off to remove a snapshot. Later changes to the source do not edit the copy.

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

* engine.ts has no WordPress dependency. Version 1 stores a flat preorder sequence with stable IDs and an explicit depth. Groups own the following deeper range. This eliminates parent cycles by construction. A move copies the ordered array and changes only the moved rows when depth changes. Selection and insertion can scan O(n). Memoized React blocks keep unchanged leaf content stable. The navigator shows up to 80 nearby rows. The canvas retains every element.
* editor.tsx binds the portable operations to WordPress. An 80-step history coalesces typing within 700 ms. Autosave waits 2.2 seconds with a 15-second maximum during continuous edits. Server validation gates both preview and storage. The server stores private non-autoloaded options per blog and page with a monotonic revision and conditional SQL update. This keeps the draft, live snapshot and three previous layouts together. Large writes and persistent object cache behavior remain review items.
* The PHP adapter renders only validated rows and emits no editor runtime on the public page. Native disclosure and popover controls use browser behavior. CSS container queries use 900 and 540 px. Public output uses inline scoped rules. Strict CSP and themes with aggressive filters require compatibility work.
* The editor depends on secure-context Web Crypto for new IDs. Use HTTPS or loopback. No worker, WASM or external compute service is shipped. The measured JSON work is small in these fixtures. Full document rendering and storage still need profiling on slower devices.
* The dusk_builder_ready action announces contract version 1 and reserved DUSK provider names. dusk_builder_published exposes page ID, revision and operation after apply or detach. The dusk_builder_public_fields filter accepts an array of explicitly public scalar post meta keys and the page ID. Protected metadata is excluded. No provider receives drafts automatically. The contracts do not establish companion compatibility.

## Provenance

Project source is GPL-2.0-or-later. The plugin includes the repository GPL text. The mark is the provisional BRINKHAGEN asset from branding/logo.svg, unchanged except for intrinsic sizing of menu.svg. The banner is original. See the [brand notes](../../branding/README.md). WordPress supplies runtime libraries. Development packages, exact versions and integrity data are recorded in package-lock.json. No reference application or third-party artwork is included. This work was AI-assisted and requires independent review.
