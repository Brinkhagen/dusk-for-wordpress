# QA and feature matrix

**1.0.0 validation report · issue #11.** Publication requires maintainer authorization and directory acceptance. See PLUGIN-CHECK.md for all 48 original findings.

|Area|Working scope|Remaining work|
|---|---|---|
|Health and diagnostics|Thirteen local checks, hourly refresh, JSON export|Broader filesystem, server and configuration checks|
|Errors|PHP handler and shutdown record, admin browser events, grouping, filters and polling|Early bootstrap and caught exceptions, stack-level diagnosis, frontend JS|
|Database and performance|Admin and CLI sample, slow/duplicate/shape heuristics, errors and peak memory|Arbitrary selected requests, background trends, robust query attribution|
|Conflicts|Single-site one-request plugin exclusions and alternate theme|Automated bisection, concurrent visitor and cache matrix|
|Updates|Manual, core and generic installer snapshots, HTTP and response structure, scheduled comparison, host-only package checkpoints|Automatic deployment, visual diffs and vendor-specific updaters|
|Recovery|Verified offline core and database restoration to new targets, WP-CLI status and reversible plugin hold|Production cutover and arbitrary application migrations|
|Activity and mail|Selected lifecycle events, account event types, settings, configurable digest|Complete audit history, transport tests and concurrency controls|
|Developer tools|Read REST route, three WP-CLI commands, local hooks|Extended API discovery and annotations|
|Ecosystem|Local vault count, backup queue, completion events, AI Bridge health and local summary|Provider-side explanations unavailable in Bridge 0.9.5|
|Accessibility and languages|Logical layout, native controls, axe checks, English and German runtime samples|Manual assistive technology and language review|

## Local evidence

Disposable WordPress 7.2 with SQLite integration. PHP 8.2.37, 8.3.38, 8.4.29 and 8.5.14 ran tests/wordpress.php. This exercises permissions, warnings/notices, query patterns, a real missing table, sensitive message exclusion, simulated HTTP success/503, WP_Error preservation, intercepted mail and request caps. The 10,000-attempt loop checks ingestion limits, not concurrent throughput. An uncaught synthetic exception after wp-load.php produced a fatal row. PHPUnit 11.5.58 exercised 17 assertions covering source classification, memory parsing, SQL groups, boundaries and privacy.

Chrome via Playwright checked anonymous REST denial, missing nonce on deletion, export, settings, sample submission, a plugin exclusion together with an alternate theme, unchanged stored theme and anonymous fixture responses before and after the probe. English and German screenshots use the installed plugin. Checked 1440px desktop, 768px tablet and 390px mobile layouts. Toggled HTML direction across all mobile sections. Also loaded the official Arabic WordPress 7.2 pack with English Doctor fallback. All panels fit at 1440, 768 and 390 pixels. The numeric health ratio and recent count are isolated left-to-right. axe-core 4.10.3 returned zero WCAG 2 A/AA and 2.1 A/AA violations in the Doctor container for the three overview modes and mobile sections. The axe checks are supplemented by the virtual reader and keyboard tests below.

A genuine local WP_Upgrader run rejected a corrupt synthetic ZIP (incompatible_archive). Doctor recorded an incomplete plugin update at shutdown. A synthetic plugin threw during bootstrap and was identified by component and line. A host-side hold without confirmation failed. The confirmed operation allowed bootstrap and resume restored the previous active list after the fixture was repaired. Single-directory plugin and theme rollbacks restored nested test files. A wrong digest left the changed file in place. The browser also verified grant replay rejection. These tests do not establish atomicity across arbitrary filesystems or safe handling of migrations.

Local PHPCS with WordPress-Core passed. The wider WordPress standard on runtime PHP reports 26 advisory findings concerning the same custom table and diagnostic operations discussed in PLUGIN-CHECK.md. PHPStan level 4 passed using WordPress, WP-CLI and local constant stubs. Plugin Check on the staging package returned zero errors and 27 warnings including database access, error instrumentation, the request-local core query switch and the uninstall schema change. The 27 remaining advisory findings have individual decisions and test references in PLUGIN-CHECK.md. GPL reuse is intentional. See NOTICE. The original source archive and licensing machinery are excluded.

GitHub Actions [1.0.0 integration run](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52386517713) passed on WordPress 6.6 with PHP 8.2 and MySQL 8.4, and WordPress 7.2 with PHP 8.3/MariaDB 11.4, PHP 8.4/MySQL 8.4 and PHP 8.5/MariaDB 11.4. Each ran the integration suite before and after multisite conversion. The recovery drill, corrupt archive, package rollback and subsite isolation checks passed in all four jobs.

## Companion and compatibility checks

On an isolated site with a fresh private test vault, public DUSK Backup 1.0.0-dev (0e2b71b) returned a zero checkpoint count and accepted a full backup job. The pending flag, anonymous denial and duplicate prevention passed. The three completion hooks were simulated for privacy assertions in tests/companions.php. No final backup or restore is claimed for that adapter test. DUSK AI Bridge 0.9.5 returned local health and remote access state. No data went to an AI service. Each plugin was tested without changing its source. Without companions the base suite still passes.

The repeatable CLI suite uses a synthetic subscriber for REST denial, a simulated core download and a controlled failed HTTP check. The offline drill deliberately removes wp-settings.php, verifies a failed bootstrap and starts a clean recovery root with a different database. Public mail delivery is outside this fixture. The latest PR workflow additionally provisions a separate multisite child and tests event isolation. The optional helper and host recovery writes are restricted to non-production single sites.

## Reproduction on a fresh isolated fixture only

See .github/workflows/dusk-doctor.yml. Set WP_ENVIRONMENT_TYPE to local and DOCTOR_DISPOSABLE=yes. The integration test clears test events and changes settings. Run wp eval-file plugins/dusk-doctor/tests/wordpress.php on a fresh activation. Run phpunit plugins/dusk-doctor/tests/ComponentTest.php separately.

For tests/browser.cjs use a fresh local installation at http://127.0.0.1:8894 with plain permalinks, account local (ID 1), German core pack and only Doctor and Plugin Check active. Install the optional helper and tests/visitor-fixture.php in mu-plugins on this temporary site only. Set DOCTOR_SITE, DOCTOR_CLI (phar), DOCTOR_PHP and DOCTOR_CHROME to absolute paths. Install Playwright and axe-core 4.10.3, make sure Twenty Twenty-Four is installed but inactive and run node plugins/dusk-doctor/tests/browser.cjs from the repository root. The local-only tests/history.php fixture replaces the disposable Doctor journal with seven days of synthetic events for screenshots, chart selection and filter tests. This changes the synthetic password, locale and retention, starts a loopback PHP server, generates artwork from the canonical logo and saves screenshots. Discard the fixture after testing.

## Release scope

The four Linux jobs run tests/offline.sh. The database export and restored schema are compared before booting the second site. Changed SQL, changed core, linked directories, a busy lock, an existing database, missing confirmation and a wrong digest must stop the restore. Eight parallel PHP processes each submit 10,000 journal attempts. Exactly 320 ordinary entries must be stored. Separate tests reserve a single fatal event after saturation. These are bounded synthetic load checks. There is no production capacity claim or automatic cutover.

Browser regression also checks the unmodified control, missing themes, Doctor self-exclusion, missing delete confirmation, keyboard menu navigation, focus restoration, artificial long labels and uncaught page errors. Companion tests require an isolated MU fixture loading both public companion sources and defining DUSK_BACKUP_DIR as DOCTOR_TEST_ROOT plus /vault. Do not load this fixture on any real site.

For the directory package, install @guidepup/virtual-screen-reader 0.36.0 beside Playwright in the test environment. Run node plugins/dusk-doctor/tests/accessibility.cjs under the same disposable-site conditions. The test uses a local browser bundle to inspect virtual speech, Chrome accessibility snapshots for all twelve panels, the current page and pressed states, live filter results, keyboard navigation, activation of the current route, settings submission with Enter and a synthetic browser fault with no message transfer. The browser has one main landmark. A virtual reader does not establish speech output in NVDA, JAWS, VoiceOver or Narrator.

Manual hardware and desktop screen-reader review, real mail provider delivery, language approval and WordPress.org review are outstanding. Host cutover and third-party database migrations are deliberately outside the automated workflow. See PR #20 for the final commit-specific checks.
