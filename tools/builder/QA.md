# Verification report

## 1.0.0-alpha.2 editor update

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

From tools/builder follow README.md. Use a disposable loopback WordPress site and administrator login studio. Run wp plugin install with the generated ZIP and --activate. Run wp eval-file integration.php from this directory with --path pointing at the installation. The script creates a temporary page and a test subscriber. Rebuild the test site between runs. Repeat after wp core multisite-convert and wp plugin activate dusk-builder --network. Install and activate Plugin Check and run wp plugin check dusk-builder --format=json. Run phpunit DocumentTest.php and phpcs --standard=WordPress --extensions=php ../../plugins/dusk-builder DocumentTest.php integration.php benchmark.php. PHPStan requires WordPress definitions available to static analysis.

For node browser.mjs install Playwright browsers and set BASE to http://127.0.0.1:8916, LOGIN, PASS, PAGE to a fresh published page ID with body Original studio, OUT to a writable evidence folder and ENGINE to chromium, firefox or webkit. CHROME may point at a local Chrome binary. Use de_DE for the main run. CAPTURE=1 reopens an existing fixture for dark and mobile views. BENCH=1 overwrites the draft with synthetic documents on a separate fixture. Run only on a throwaway site with no previous site sections. Tests change the footer assignment.

## Negative and incomplete results

Early runs found coding-standard issues, an uninitialized-operation warning, a missing static declaration for a WordPress constant, nested or duplicate landmarks and a WebKit login timeout. Corrected and reran. WebKit now signs in through the Playwright context request before using the editor. Initial Plugin Check invocation lacked the activated command provider. Activated it and repeated. No Elementor reference was executed. Recovery under disk pressure, persistent caches, multi-host concurrency, real WooCommerce, provider consent, deep localization review, managed hosting and independent security review remain open.

[Editor](screenshots/editor.png) · [Preview](screenshots/preview.png) · [Public](screenshots/public.png) · [Dark](screenshots/dark-en.png) · [Mobile](screenshots/mobile-en.png) · [RTL](screenshots/mobile.png)
