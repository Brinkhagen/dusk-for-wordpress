=== DUSK Doctor ===
Contributors: brinkhagen
Tags: diagnostics, site health, error monitor, performance
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Diagnose WordPress errors, inspect database performance and compare site health before and after updates. Test conflicts on staging.

== Description ==

DUSK Doctor brings site health, recent incidents and update checks into one WordPress dashboard. The seven-day chart lets you select a day and inspect its events. All features are free and open source. No account, telemetry or paid upgrade is required.

* Run 13 checks for WordPress, PHP, database connectivity, memory, cron, uploads and configuration.
* Group recurring PHP errors and browser errors reported in the admin area. Filter activity and export a private diagnostic report.
* Inspect sampled query timings, repeated queries and possible N+1 patterns. Doctor does not save raw SQL.
* Compare the homepage and REST response before and after updates.
* On an isolated single-site staging copy, test plugin exclusions and a different theme for one administrator request. This requires the optional must-use helper.
* Use the host CLI on staging to pause a faulty plugin or restore a verified plugin or theme checkpoint. The separate Linux recovery tool restores a matching WordPress core and dedicated InnoDB database to fresh targets from an existing snapshot.
* Choose a light, dark or system appearance. Multisite uses per-site activation and super administrator access.

Optional integrations require compatible companion plugins. The DUSK Backup adapter was tested with development code. It shows the checkpoint count and pending state and can request a full backup on single sites. Confirm completion and test restoration separately in Backup. DUSK AI Bridge 0.9.5 reports local status only. Doctor prepares a local summary for manual review. There is no automated AI analysis or transfer.

= Privacy and network activity =

The local journal contains time, event type, component and numeric measurements. Maintenance runs through WP-Cron and normally keeps up to 5,000 rows for 14 days. The dashboard reads up to 300. Optional email summaries use the site's mail transport. Update checks request your own homepage and REST endpoint. Protect exported files and backups. Removing the plugin through WordPress deletes its journal and settings. Remove the optional helper and private snapshots separately.

[Website](https://duskcms.org/) | [Source and support](https://github.com/Brinkhagen/dusk-for-wordpress) | [BRINKHAGEN](https://brinkhagen.de/)

== Installation ==

1. Install DUSK Doctor under Plugins, Add New. Activate on each site individually.
2. Open DUSK Doctor, review Site Health and run a database sample under Diagnostics.
3. Choose retention and optional incident summaries in Settings. Read README.md before enabling staging tools.

== Frequently Asked Questions ==

= How does the conflict test work? =

Copy tools/dusk-doctor-probe.php to wp-content/mu-plugins on a private non-production single site. Run a control and change one variable at a time. The stored plugin list and theme stay unchanged. Remove the helper when done.

= Can I recover if WordPress cannot start? =

Before updating, take an independent full backup and test it. The separate host utility needs a prior snapshot, Linux, Python 3.11 and MySQL clients. It restores core and database into new targets without loading WordPress. Content, configuration and traffic switching remain separate host steps. See README.md.

= Why is the chart different from server logs? =

The chart groups the latest 300 journal entries by site date. Early failures, suppressed errors and events outside the retention window may be absent.

== Screenshots ==

1. Overview with health checks, system details and seven days of activity.
2. Health checks and recommended actions.
3. Host recovery instructions and diagnostic export.
4. Mobile dashboard in dark mode.

== Changelog ==

= 1.0.0 =
* Initial release with local diagnostics, incident monitoring, query analysis, update checks, staging probes and host recovery tools.
