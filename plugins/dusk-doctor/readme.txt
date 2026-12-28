=== DUSK Doctor ===
Contributors: brinkhagen
Tags: diagnostics, site health, error monitor, performance
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0-alpha.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check WordPress health, group incidents and compare HTTP responses around updates on an isolated staging site.

== Description ==

Development preview. Do not install on production. Local diagnostics, no telemetry or account required. The optional email digest uses your site's configured mail transport. Update checks request your own homepage and REST endpoint. The journal stores timestamps, event categories, source identifiers and numeric metrics. Review README.md before enabling the staging probe.

== Installation ==

1. Upload the ZIP under Plugins, Add New.
2. Activate on an individual test site and open DUSK Doctor.
3. Review Site Health and run a database sample.

== Frequently Asked Questions ==

= Will Doctor roll back updates? =

No. Verify your independent recovery procedure before installing any updates.

== Changelog ==

= 1.0.0-alpha.1 =
* Initial staging build for functional and security review.
