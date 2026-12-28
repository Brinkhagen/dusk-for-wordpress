=== DUSK Backup ===
Contributors: brinkhagen
Tags: backup, recovery, archive
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0-dev
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Create verified local backups, restore files and database rows, and move a WordPress site to a compatible installation.

== Description ==

Development build for isolated testing. ZIP and Sodium extensions required. No external service or account required.

Choose a full, file-only or database snapshot. Reuse unchanged entries in a background backup, schedule automatic snapshots or recover from a local archive. Whole-network backup and recovery require a single network and a super administrator. Dashboard migration supports single sites with compatible tables. The separate shell tools support fresh installations with standard core tables and WP-CLI supports networks with matching site IDs and slugs, including directory and subdomain conversion.

Only import trusted archives after checking the source digest through an independent channel. The target host must authorize the digest using DUSK_BACKUP_IMPORT_SHA256. Restore replaces files, accounts and data. Keep an independent backup and stop concurrent writes.

== External services ==

Local use is independent. Optional cloud transfers require a separately installed operator worker and your own provider account. A transfer sends encrypted site archives, unencrypted archive metadata and object names to the selected destination. Archive names and sizes may be visible. Only connect a provider after reviewing its terms and privacy policy. The host stores OAuth grants outside WordPress. No credentials are sent to BRINKHAGEN.

* Google Drive and Google Cloud Storage: https://policies.google.com/terms and https://policies.google.com/privacy
* Microsoft OneDrive: https://www.microsoft.com/servicesagreement and https://privacy.microsoft.com/privacystatement
* Dropbox: https://www.dropbox.com/terms and https://www.dropbox.com/privacy
* For operator-configured S3-compatible and file servers the operator chooses the endpoint and must obtain the applicable service terms.

== Screenshots ==

1. Backup history, storage and recovery points.
2. Select scope, exclusions and background collection.
3. Dark mode with live site data.
4. Mobile administration.

== Installation ==

1. Use a disposable site. Deactivate 0.1.0 before replacement. Upload the plugin ZIP, activate and open Settings.
2. On eligible POSIX single sites, confirm the proposed private location only after checking it is outside all public directories and aliases. Secure separate copies of archive.secret and auth.key.
3. For manual setup prepare an empty private directory outside all public roots with access restricted to the PHP account. Define DUSK_BACKUP_DIR and DUSK_BACKUP_PUBLIC_ROOT as absolute paths in wp-config.php.
4. Manual setup requires DUSK_BACKUP_PASSWORD in the server environment for AES encryption. Without it manual archives are unencrypted. Store the password and vault key separately.

== Frequently Asked Questions ==

= What happens on removal? =

Archives and the vault key remain. The saved schedule is removed on uninstall.

== Screenshots ==

1. Backup history, storage use and recovery points.
2. Dashboard in dark mode.
3. Scheduled backups and retention.
4. Migration and source verification.

== Changelog ==

= 1.0.0-dev =
* Recreate missing supported InnoDB tables and convert matching network routes.
* Provision an isolated staging copy with the separate installer.
* Configure private storage profiles and browser consent in the recovery kit.
* Save independent schedules and request encrypted external transfers through a host worker.
* Preview selected staging assets before promotion.
* Compare two compatible recovery points by file and table contents. Development only.

= 0.3.0 =
* Add guided encrypted setup, unchanged table reuse and matching subdirectory network migration.
* Restart interrupted restores with the original authenticated safety snapshot.

= 0.2.0 =
* Add host-authorized chunked import, domain migration, file rollback and system theme.

= 0.1.0 =
* Initial local development build.
