=== DUSK Backup ===
Contributors: brinkhagen
Tags: backup, recovery, archive
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Local file and database backups with integrity checks and same-site recovery.

== Description ==

Development build for isolated testing. Single site only. ZIP and Sodium extensions required. No external service or account required.

== Installation ==

1. Prepare an empty private directory outside all public roots with access restricted to the PHP account.
2. Define DUSK_BACKUP_DIR and DUSK_BACKUP_PUBLIC_ROOT as absolute paths in wp-config.php.
3. Set DUSK_BACKUP_PASSWORD in the server environment for AES encryption. Store the password and vault key separately.
4. Activate and open DUSK Backup. Use a disposable site.

== Frequently Asked Questions ==

= What happens on removal? =

Archives and the vault key remain. The saved schedule is removed on uninstall.

== Changelog ==

= 0.2.0 =
* Add host-authorized chunked import, domain migration, file rollback and system theme.

= 0.1.0 =
* Initial local development build.
