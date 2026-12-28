# DUSK Backup

BRINKHAGEN • GPL-2.0-or-later • 0.1.0 development build

Premium by design. Open Source by conviction.

A single independent WordPress plugin. This branch implements the first local recovery workflows of [the product plan](docs/coverage.md). No license server, remote service, tracking or commercial feature gate. Only test on disposable installations. Review [QA results and limitations](QA.md) and [security guidance](SECURITY.md) first.

Public project: [DUSK for WordPress](https://github.com/Brinkhagen/dusk-for-wordpress) · [DUSK CMS](https://duskcms.org/) · [BRINKHAGEN](https://brinkhagen.de/).

## Install on an isolated site

1. Use PHP 8.2+ with ZipArchive, a single WordPress site and a writable private folder on the same filesystem as WordPress. Use an empty, dedicated directory per site outside **all** web roots. Unix permissions must be 0700. On Windows restrict the ACL to the PHP account and trusted administrators.
2. Set both absolute paths in wp-config.php before loading WordPress. Adapt the example to the actual document root.

        define( 'DUSK_BACKUP_PUBLIC_ROOT', '/srv/example/public' );
        define( 'DUSK_BACKUP_DIR', '/srv/example/vault' );

3. For AES-256 ZIP entry encryption set DUSK_BACKUP_PASSWORD in both web and CLI environments before creating backups. Use a randomly generated secret of at least 16 characters, kept outside the site. Without the variable, archives are unencrypted. Keep independent protected copies of the password and auth.key.
4. Run `python build.py` from this folder. Compare the package with its .sha256 from a trusted source. Upload only the ZIP from dist in Plugins → Add Plugin → Upload Plugin. Activate and open DUSK Backup.

## Operator guide

- Choose Create backup. Pick the entire site, files or database. Enter exact slash-separated paths relative to the WordPress root to exclude, one per line. A directory excludes its descendants. Enter exact table names including the site prefix to select a subset. Empty means all eligible tables.
- The file tree starts at ABSPATH. Links, empty directories, wp-content/database and resources outside this tree are omitted. Database snapshots store rows and column types for existing site-prefixed alphanumeric/underscore tables. They cannot recreate missing tables, indexes, triggers or users of the database server. Pause concurrent writes during backup and restore.
- Inspect Recovery points, select a type, check the hash and use Verify before restoring. Full snapshots allow a file-only or database-only restore. Restore overwrites matching files and replaces rows in included tables. Extra files remain. The automatic safety copy covers the selected scope without the original exclusions. Restore it manually to roll back overwritten data. Database restores can change accounts, schedules and active plugins. Keep an independent access route.
- The schedule stores one profile. Hourly, daily, weekly and custom hours run relative to execution. Monthly runs on the first day in site time. WP-Cron needs site traffic or a server cron invoking `wp cron event run --due-now`. Rotation applies only to scheduled archives after successful verification. Zero keeps all. Optional mail goes to the site administrator.
- Activity contains the last 100 completed or failed operations. Storage totals count ZIP bytes only. Times on the dashboard follow the browser. Deactivation unschedules the task. Uninstall removes schedule settings, leaving private archives, keys and history intact.

## Command line

Run `wp dusk-backup status`, `wp dusk-backup create --mode=database` or `wp dusk-backup verify --id=ID`. Restore with `wp dusk-backup restore --id=ID --mode=files`. Delete with `wp dusk-backup delete --id=ID`. Destructive commands ask for confirmation.

Without a working WordPress installation, extract a trusted copy of the package outside the web root. From the extracted plugin directory run `php recovery.php SITE_ROOT PRIVATE_DIRECTORY` to list file recovery points. Append an ID to verify and restore files. Confirm the same ID at the prompt. Authentication is through the operating system account and vault access. No browser installer or offline database restore is available.

## Developer interface

GET /wp-json/dusk-backup/v1/vault returns items, job, events, free bytes, encryption configuration, plan, next trigger and runtime versions. POST to the same route with a JSON object. Use WordPress cookie authentication with X-WP-Nonce for wp_rest. Access requires manage_options, install_plugins, edit_users, permission for file changes and single-site context.

| action | Request fields |
|---|---|
| create | mode (full, files, database), exclude and tables as newline-separated strings |
| plan | Same plus interval (off, hourly, daily, weekly, monthly, custom), hours, keep and mail |
| verify | id |
| restore | id, confirm equal to id, mode |
| delete | id and confirm equal to id |

Successful responses return the refreshed status. A conflict returns HTTP 409 with a dusk_backup_ prefixed code. Listen to the dusk_backup_completed action with two parameters for successful manual REST operations, action and archive metadata. No public filter contract yet. The code uses a small class allowlist at runtime and declares a PSR-4 mapping for development.

## Contributing

Start from the appropriate issue and follow the root AGENTS.md. Keep test data synthetic, add regression tests, verify the package allowlist and update the change log. Review the [architecture and requirements](docs/coverage.md) before changing the format. Never attach backups, credentials, or reference distributions.
