# DUSK Doctor

**1.0.0-alpha.1 · Staging only · GPL-2.0-or-later · BRINKHAGEN**

[Project](https://duskcms.org/) · [Development](https://github.com/Brinkhagen/dusk-for-wordpress/issues/11) · [Support](https://github.com/Brinkhagen/dusk-for-wordpress/issues)

Use a disposable WordPress site with PHP 8.2+ and WordPress 6.6+. Upload the review ZIP under Plugins, activate per site, then open DUSK Doctor. Network activation is rejected. Use a super administrator on multisite. See QA.md in source for actual coverage and outstanding release gates.

## Investigate a fault

1. Open Site Health to review the ten runtime checks. REST registration is a local check. Use Safe Updates to make HTTP requests to the configured site.
2. Select a day in Overview to narrow the latest 300 events. Select it again to clear. Error Monitor groups by type, component and line. Activity Log keeps individual entries. Live views refresh every 15 seconds. Browser errors are counted only on privileged admin screens, at most once per minute per user.
3. Run a database sample under Diagnostics. It measures a posts query, local checks and callbacks attached to the sampling hook. Up to 500 query entries are analyzed, with limited detail events. Identical SQL is flagged as a duplicate. Five distinct statements sharing a normalized shape suggest N+1. Timing and stack attribution are estimates. No raw SQL or query parameters are saved by Doctor. Core holds query data in request memory until exit.
4. For a test on **single-site staging** set the standard WordPress environment type to staging, development or local in your host configuration. Copy tools/dusk-doctor-probe.php to wp-content/mu-plugins/dusk-doctor-probe.php. Run a control, then exclude one plugin per test. A 30-second single-use grant binds the test to the initiating login cookie. A temporary filter changes the active list only for loading one admin AJAX request. A successful response reports selected count and peak memory. A failure is a lead, not proof of cause. Repeat to confirm. Remove the helper manually when finished. Other plugins can still write data during bootstrap, so use a disposable copy.
5. Export JSON under Diagnostics. Treat versions, plugin identifiers, times and counts as private. Erase the local journal in Settings. Deactivation pauses jobs and preserves data. Uninstall deletes site tables and Doctor options. Short-lived transients expire separately.

## Updates and emergency access

Verify a separate backup and restore drill first. Capture a baseline before changing anything. Record the package versions externally. After the update, run Check again. The last pair of snapshots is retained. The generic installer hooks can capture an automatic baseline and request a comparison via WP-Cron after two minutes. Core upgrades and nonstandard installers may bypass them. Redirects, blocked loopbacks or a busy server can fail these checks. Check HTTP status, HTML and REST schema together.

If WordPress stops loading, use the WordPress recovery email or a trusted host shell. With WP-CLI and a working database client, replace wp_ with the affected site's prefix and run:

    wp --skip-plugins --skip-themes db query "SELECT stamp,kind,origin,metric FROM wp_dusk_doctor ORDER BY id DESC LIMIT 20"

Inspect the last package changed, confirm the affected component on a clone and use your verified host backup for restoration. MU plugins still load in many WP-CLI commands. Doctor has no public recovery script and cannot restore files or a database. Failures before its handler loads and database outages may leave no incident.

## Administration and development

Hourly WP-Cron checks health and trims the journal to 5,000 rows and 1–90 days (default 14). Up to 40 ordinary entries per request. With cron disabled, old events accumulate. Email is off by default. When enabled the site administrator receives grouped counts through wp_mail. Failed handoff retries after the configured interval. Delivery beyond WordPress is unverified. No telemetry, AI, license keys or remote update server.

- GET /wp-json/dusk-doctor/v1/report requires manage_options and a super administrator on multisite. Use standard REST authentication and X-WP-Nonce for cookies. The response includes checks, recent events and update snapshots.
- wp dusk-doctor report prints JSON. wp dusk-doctor maintain runs cleanup and may send the configured digest.
- Actions dusk_doctor_sample() for trusted read-only work, dusk_doctor_baseline($state) and dusk_doctor_result($state, $baseline) for local consumers. Filter dusk_doctor_slow_seconds($seconds) defaults to 0.1.
- The standalone build includes a German catalog. Use official language packs for directory distribution. See TRANSLATIONS.md in source.

## Build from the repository root

Use Python 3.10+ and polib 1.2.0. Run the following in a clean checkout.

    python -m pip install polib==1.2.0
    python plugins/dusk-doctor/tools/build.py
    python plugins/dusk-doctor/tools/build.py

Compare the printed digests. The ZIP uses sorted entries, LF text, fixed permissions and timestamps, uncompressed files and an explicit file set. Tests, private data, artwork and source catalogs stay out of the installation. The logo is the unchanged repository branding/logo.svg. The license text is the repository GPL v2 text. No external runtime library is bundled.
