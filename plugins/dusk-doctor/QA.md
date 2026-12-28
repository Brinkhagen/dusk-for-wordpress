# QA and feature matrix

**Release blocked.** Development evidence for issue #11. No production authorization.

|Area|Working scope|Remaining work|
|---|---|---|
|Health and diagnostics|Ten local checks, hourly refresh, JSON export|Broader filesystem, server and configuration checks|
|Errors|PHP handler and shutdown record, admin browser events, grouping, filters and polling|Early bootstrap and caught exceptions, stack-level diagnosis, frontend JS|
|Database and performance|Fixed admin sample, slow/duplicate/shape heuristics, errors and peak memory|Arbitrary selected requests, background trends, robust query attribution|
|Conflicts|Optional single-site one-request plugin exclusions|Theme isolation, automated bisection, concurrent visitor and cache matrix|
|Updates|Manual and generic installer snapshots, HTTP and response structure, scheduled comparison|Full core coverage, version history, visual diff, rollback and crash-safe operation journal|
|Recovery|Host-side read-only SQL instructions, native recovery guidance|Independent recovery runner and restore drills|
|Activity and mail|Selected lifecycle events, account event types, settings, configurable digest|Complete audit history, transport tests and concurrency controls|
|Developer tools|Read REST route, two WP-CLI commands, local hooks|Extended API discovery and annotations|
|Ecosystem|Standalone|No Backup or AI Bridge integration|
|Accessibility and languages|Logical layout, native controls, English and German runtime samples|Assistive technology, long translations, genuine RTL packs and reviewer approval|

## Local evidence

Disposable WordPress 7.2 with SQLite integration. PHP 8.2.37, 8.3.38, 8.4.29 and 8.5.14 ran tests/wordpress.php. This exercises permissions, warnings/notices, query patterns, a real missing table, sensitive message exclusion, simulated HTTP success/503, WP_Error preservation, intercepted mail and request caps. The 10,000-attempt loop checks ingestion limits, not concurrent throughput. An uncaught synthetic exception after wp-load.php produced a fatal row. PHPUnit 11.5.58 exercised four source classifications.

Chrome via Playwright checked anonymous REST denial, missing nonce on deletion, export, settings, sample submission, a plugin exclusion and anonymous fixture responses before and after the probe. English and German screenshots use the installed plugin. 390px mobile layout tested with HTML direction toggled for all sections. This is not a screen reader audit.

## Reproduction on a fresh isolated fixture only

See .github/workflows/dusk-doctor.yml. Set WP_ENVIRONMENT_TYPE to local and DOCTOR_DISPOSABLE=yes. The integration test clears test events and changes settings. Run wp eval-file plugins/dusk-doctor/tests/wordpress.php on a fresh activation. Run phpunit plugins/dusk-doctor/tests/ComponentTest.php separately.

For tests/browser.cjs use a fresh local installation at http://127.0.0.1:8894 with plain permalinks, account local (ID 1), German core pack and only Doctor and Plugin Check active. Install the optional helper and tests/visitor-fixture.php in mu-plugins on this temporary site only. Set DOCTOR_SITE, DOCTOR_CLI (phar), DOCTOR_PHP and DOCTOR_CHROME to absolute paths. Install Playwright and run node plugins/dusk-doctor/tests/browser.cjs from the repository root. This changes the synthetic password, locale and retention, starts a loopback PHP server, generates artwork from the canonical logo and saves screenshots. Discard the fixture after testing.

Real failed upgrades, recovery, concurrency, supported version coverage, full WordPress standards, accessibility and directory acceptance remain release blockers.
