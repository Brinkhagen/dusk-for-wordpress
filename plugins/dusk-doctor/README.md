# DUSK Doctor

**1.0.0 · Release review · GPL-2.0-or-later · BRINKHAGEN**

[Project](https://duskcms.org/) · [Development](https://github.com/Brinkhagen/dusk-for-wordpress/issues/11) · [Support](https://github.com/Brinkhagen/dusk-for-wordpress/issues)

Use a disposable WordPress site with PHP 8.2+ and WordPress 6.6+. Upload the review ZIP under Plugins, activate per site, then open DUSK Doctor. Network activation is rejected. Use a super administrator on multisite. See QA.md in source for actual coverage and outstanding release gates.

## Investigate a fault

1. Open Site Health to review thirteen runtime checks. REST registration is a local check. Use Safe Updates to make HTTP requests to the configured site.
2. Select a day in Overview to narrow the latest 300 events. Select it again to clear. Error Monitor groups by type, component and line. Activity Log keeps individual entries. Live views refresh every 15 seconds. Browser errors are counted only on privileged admin screens, at most once per minute per user.
3. Run a database sample under Diagnostics. It measures a posts query, local checks and callbacks attached to the sampling hook. Up to 500 query entries are analyzed, with limited detail events. Identical SQL is flagged as a duplicate. Five distinct statements sharing a normalized shape suggest N+1. Timing and stack attribution are estimates. No raw SQL or query parameters are saved by Doctor. Core holds query data in request memory until exit.
4. For a test on **single-site staging** set the standard WordPress environment type to staging, development or local in your host configuration. Copy tools/dusk-doctor-probe.php to wp-content/mu-plugins/dusk-doctor-probe.php. Replace any older helper when upgrading. Run a control with the active theme, then exclude one plugin per test or select an installed theme for the request. The stored theme remains unchanged. A 30-second single-use grant binds the test to the initiating login cookie and AJAX nonce. A temporary filter changes the active list only for loading one admin AJAX request. A successful response reports selected count and peak memory. A failure is a lead, not proof of cause. Repeat to confirm. Remove the helper manually when finished. Other plugins can still write data during bootstrap, so use a disposable copy.
5. Export JSON under Diagnostics. Treat versions, plugin identifiers, times and counts as private. Erase the local journal in Settings. Deactivation pauses jobs and preserves data. Uninstall deletes site tables and Doctor options. Short-lived transients expire separately.

## Updates and emergency access

Verify a separate backup and restore drill first. Capture a baseline before changing anything. Record the package versions externally. After the update, run Check again. The last pair of snapshots is retained. The generic installer hooks can capture an automatic baseline and request a comparison via WP-Cron after two minutes. Doctor hooks core downloads and the generic installation pipeline. Nonstandard installers and manual file changes may bypass these hooks. Redirects, blocked loopbacks or a busy server can fail these checks. Check HTTP status, HTML and REST schema together.

If WordPress stops loading, use the WordPress recovery email or a trusted host shell. With WP-CLI and a working database client, replace wp_ with the affected site's prefix and run:

    wp --skip-plugins --skip-themes db query "SELECT stamp,kind,origin,metric FROM wp_dusk_doctor ORDER BY id DESC LIMIT 20"

For a broken ordinary plugin on a non-production single site, the included rescue.php runs with normal plugins and themes skipped. Use a trusted host shell, take a separate backup, stop competing activation changes and check the exact plugin identifier in status. With the standard content path:

    wp --skip-plugins --skip-themes eval-file wp-content/plugins/dusk-doctor/rescue.php status
    wp --skip-plugins --skip-themes eval-file wp-content/plugins/dusk-doctor/rescue.php hold example/example.php CONFIRM

Hold changes the active list globally on the test site, bypassing normal activation hooks. It stores one checkpoint before the change. After repairing and verifying the package, use resume with the same identifier and confirmation to restore the previous list. Use accept to keep the current list and discard the checkpoint. A changed list blocks automatic restoration. Status works without confirmation. This tool cannot run when core, MU plugins or database access fail. It does not repair files.

Inspect the last package changed, confirm the affected component on a clone and use your verified host backup for restoration. MU plugins still load in many WP-CLI commands. For database and WordPress core recovery use the separate offline host tool in [RECOVERY.md](RECOVERY.md). Doctor has no public recovery script. Failures before its handler loads and database outages may leave no incident.

## Controlled package rollback on a staging host

This is a manual, host-only file checkpoint for one plugin or theme directory. Take a separate verified full backup. Stop concurrent writes and put the test site behind maintenance access at the host. Run as the site owner, never as root. Provision a fresh empty private directory outside **all** web roots on the same filesystem. Set DUSK_DOCTOR_PRIVATE to its absolute canonical path in the shell. Unix permissions must be 0700. On Windows restrict the directory ACL to the operator. Doctor cannot check web server aliases or Windows ACLs.

From the WordPress root, substitute the actual directory slug and save the printed SHA-256 separately before updating.

    wp --skip-plugins --skip-themes eval-file wp-content/plugins/dusk-doctor/package.php checkpoint plugin example
    wp --skip-plugins --skip-themes eval-file wp-content/plugins/dusk-doctor/package.php rollback plugin example SAVED_SHA256 CONFIRM

For themes use theme instead of plugin. The second command moves the changed directory into private storage and installs the verified snapshot. If interrupted between moves, rerun with the same digest. Inspect both paths on any error. Verify ownership, permissions, caches and the site before reopening. Keep or securely dispose of private copies under your own retention policy. Uninstall does not touch them. Use a fresh private directory for the next operation.

Only standard directories inside a non-production single site are eligible. No core, Doctor itself, loose plugin files, linked content, special files, trees above 20,000 entries or 256 MiB. No database or activation rollback. Changes to database schema, permissions, ACLs and ownership require independent review. This workflow assumes a trusted local filesystem and exclusive operator access. It cannot safely recover a compromised host.

## Administration and development

Hourly WP-Cron checks health and trims the journal to 5,000 rows and 1–90 days (default 14). Up to 40 ordinary entries per request. With cron disabled, old events accumulate. Email is off by default. When enabled the site administrator receives grouped counts through wp_mail. Failed handoff retries after the configured interval. Delivery beyond WordPress is unverified. No telemetry, automatic AI requests, license keys or remote update server.

- GET /wp-json/dusk-doctor/v1/report requires manage_options and a super administrator on multisite. Use standard REST authentication and X-WP-Nonce for cookies. The response includes checks, recent events and update snapshots.
- wp dusk-doctor report prints JSON. wp dusk-doctor sample returns timing bands and repeat statistics. wp dusk-doctor maintain runs cleanup and may send the configured digest.
- Actions dusk_doctor_sample() for trusted read-only work, dusk_doctor_baseline($state) and dusk_doctor_result($state, $baseline) for local consumers. Filter dusk_doctor_slow_seconds($seconds) defaults to 0.1.
- The standalone build includes a German catalog. Use official language packs for directory distribution. See TRANSLATIONS.md in source.

## Optional companions

When DUSK Backup grants access to its local vault, Updates and Recovery show the checkpoint count. On a single site an authorized operator can explicitly queue a full backup. Doctor checks the pending flag and blocks a second queue request. Check progress and verify or restore in Backup. Creation, verification and restore events use the local activity timeline. No keys, paths or vault records are copied into Doctor.

With DUSK AI Bridge, Diagnostics and Error Monitor show local connection status and generate a limited prompt from the chosen event category and count. Review it before sharing manually. There is no remote inference API in Bridge 0.9.5. Doctor does not transmit the prompt. Any external provider costs depend on the chosen assistant.

## Build from the repository root

Use Python 3.10+ and polib 1.2.0. Run the following in a clean checkout.

    python -m pip install polib==1.2.0
    python plugins/dusk-doctor/tools/build.py
    python plugins/dusk-doctor/tools/build.py

Compare the printed digests. Pass --directory to omit standalone German runtime catalogs for WordPress.org packaging. See NOTICE for the modified GPL components. The ZIP uses sorted entries, LF text, fixed permissions and timestamps, uncompressed files and an explicit file set. Tests, private data, artwork and source catalogs stay out of the installation. The offline host utility is distributed separately. The logo is the unchanged repository branding/logo.svg. The license text is the repository GPL v2 text. No external runtime library is bundled.
