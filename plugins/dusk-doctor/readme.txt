=== DUSK Doctor ===
Contributors: brinkhagen
Tags: diagnostics, site health, error monitor, performance
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check WordPress health, group incidents and compare HTTP responses around updates on an isolated staging site.

== Description ==

Use a staging copy for troubleshooting and recovery drills. Local diagnostics, no telemetry or account required. The optional email digest uses your site's configured mail transport. Update checks request your own homepage and REST endpoint. The journal stores timestamps, event categories, source identifiers and numeric metrics. Review README.md before enabling the staging probe.

== Installation ==

1. Upload the ZIP under Plugins, Add New.
2. Activate on an individual test site and open DUSK Doctor.
3. Review Site Health and run a database sample.

== Frequently Asked Questions ==

= Will Doctor roll back updates? =

The staging CLI can restore a previously captured plugin or theme directory after digest verification and operator confirmation. Keep an independent full backup for database and core recovery.

== Changelog ==

= 1.0.0 =
* Adds request-specific theme tests, database time bands, optional local integrations and CLI recovery.
