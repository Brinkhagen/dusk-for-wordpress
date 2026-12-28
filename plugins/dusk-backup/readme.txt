=== DUSK Backup ===
Contributors: brinkhagen
Tags: backup, recovery, archive
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Create verified local backups, restore files and database rows, and move a WordPress site to a compatible installation.

== Description ==

Development build for isolated testing. ZIP and Sodium extensions required. No external service or account required.

Choose a full, file-only or database snapshot. Reuse unchanged entries in a background backup, schedule automatic snapshots or recover from a local archive. Whole-network backup and recovery require a single network and a super administrator. Portable migration is for single sites with compatible database schemas.

Only import trusted archives after checking the source digest through an independent channel. The target host must authorize the digest using DUSK_BACKUP_IMPORT_SHA256. Restore replaces files, accounts and data. Keep an independent backup and stop concurrent writes.

== Screenshots ==

1. Backup history, storage and recovery points.
2. Select scope, exclusions and background collection.
3. Dark mode with live site data.
4. Mobile administration.

== Installation ==

1. Prepare an empty private directory outside all public roots with access restricted to the PHP account.
2. Define DUSK_BACKUP_DIR and DUSK_BACKUP_PUBLIC_ROOT as absolute paths in wp-config.php.
3. Set DUSK_BACKUP_PASSWORD in the server environment for AES encryption. Store the password and vault key separately.
4. When upgrading from 0.1.0, deactivate that build before replacing it. Activate and open DUSK Backup. Use a disposable site.

== Frequently Asked Questions ==

= What happens on removal? =

Archives and the vault key remain. The saved schedule is removed on uninstall.

== Changelog ==

= 0.3.0 =
* Restart interrupted restores with the original authenticated safety snapshot.

= 0.2.0 =
* Add host-authorized chunked import, domain migration, file rollback and system theme.

= 0.1.0 =
* Initial local development build.
