# DUSK Backup

BRINKHAGEN • 1.0.0-dev development build • GPL-2.0-or-later

**Premium by design. Open Source by conviction.**

One independent WordPress plugin. No license server, mandatory external service, tracking or paid features. Use disposable installations only. Read the [test report](QA.md), [coverage matrix](docs/coverage.md) and [security guidance](SECURITY.md) before testing.

[DUSK for WordPress](https://github.com/Brinkhagen/dusk-for-wordpress) · [DUSK CMS](https://duskcms.org/) · [BRINKHAGEN](https://brinkhagen.de/)

![Dashboard in German](docs/screenshots/dashboard-de.png)

## Translation checks

From the plugin folder run the following with WP-CLI 3.0.1 and Python 3.11+. The German development dictionary provides fallbacks for private tests without language packs. Review wording in the source before regenerating. Translation files stay outside both packages.

```sh
wp i18n make-pot . languages/dusk-backup.pot --exclude=dist,tests,docs
python3 tests/catalog.py
wp i18n make-mo languages dist/language-check
git diff --exit-code -- languages
```

See [locale coverage](docs/locales.csv). To regenerate it, run `wp --path=/path/to/test-site language core list --fields=language --format=json | python3 tests/locales.py` from this folder. The [German readme](languages/readme-de_DE.txt) is a draft for separate review.

## Install and upgrade

On supported POSIX single sites, upload the plugin ZIP, activate it and open Settings. Review the [guided encrypted setup](docs/operations.md) instead of manually editing wp-config.php. For other environments follow the steps below. The same guide covers interrupted restores, new installations, matching network migrations and scheduled remote replication.

1. Use PHP 8.2+ with ZIP and Sodium, WordPress 6.5+ and an isolated site. Create an empty, private directory dedicated to this installation outside all public directories, on the same filesystem as WordPress. Set mode 0700 on Unix. Restrict its Windows ACL to trusted administrators and the PHP service account.
2. Set both absolute paths before WordPress loads in wp-config.php. Use the actual document root even when WordPress runs in a subdirectory.

        define( 'DUSK_BACKUP_PUBLIC_ROOT', '/srv/example/public' );
        define( 'DUSK_BACKUP_DIR', '/srv/example/vault' );

3. For AES-256 ZIP encryption, set the same DUSK_BACKUP_PASSWORD in web, cron and CLI environments. Use a random secret of at least 16 characters, kept outside site files. Without the variable ZIPs are unencrypted. Store the password and a protected copy of auth.key independently. Do not lose either.
4. Run `python build.py` from this folder or use a reviewed build. Compare the ZIP digest with the independently trusted value in QA.md. Deactivate 0.1.0 before replacement to prevent its old autoloader from running during activation. Do not uninstall if retaining schedule settings. Upload only `dist/dusk-backup-1.0.0-dev.zip` in Plugins → Add Plugin → Upload Plugin. Activate and follow Settings.
5. For a single Multisite network, activate for the network. The main site super administrator operates the entire network through Network Admin. Keep a vault exclusively for this network. With matching IDs and slugs, WP-CLI supports directory and subdomain routes. See [network conversion](docs/operations.md#matching-networks). Individual subsite extraction is unavailable.

## Backup and recovery

- Choose a full, file-only or database snapshot. Exclusions are exact relative paths with forward slashes, one per line. A directory excludes descendants. Select tables by full name including prefix. A blank selection includes every eligible prefixed table. Dedicate the database or use distinct, non-overlapping prefixes.
- The tree starts at ABSPATH. Links, empty directories, wp-content/database and resources outside the root are omitted. Rows and column types are preserved for existing alphanumeric/underscore table names. Database recovery requires matching columns and transactional InnoDB tables on MySQL or MariaDB. No DDL reconstruction, triggers, routines or database server accounts.
- For background file collection leave WP-Cron enabled. The worker inventories paths, updates up to 256 entries per checkpoint and retries interrupted work. Use Continue after a pause or Cancel to discard unfinished work. The initial scan, database dump and final ZIP check can each need a long PHP execution window.
- Choose an existing local file or full snapshot for incremental processing. Matching entry hashes reuse compressed data. Each completed ZIP is a new self-contained archive. Changed files and new files are included, removed paths are omitted. Rows are freshly collected. Identical table exports reuse the corresponding compressed entries. Budget space for several archive copies plus the database export.
- Select a recovery point, verify it, then download or restore. Download tickets are tied to the current user, expire after 120 seconds and are consumed once. Full snapshots allow a file-only or database-only restore. Restore overwrites matching files and replaces rows in included tables. Extra files remain. Concurrent writes must be paused. A safety copy is created before mutation. Recoverable errors attempt to reverse file writes and roll back uncommitted SQL. Hard crashes require manual recovery.
- Activity stores the last 100 results. Storage totals count ZIP bytes. Timestamps follow the browser. Deactivation clears scheduled events. Uninstall removes local schedule settings without touching private archives, history or keys.

## Distribution review

Run `python review.py /absolute/path/to/wp-cli.phar` with PHP and WP-CLI i18n available. The outer review ZIP contains the independently built plugin and recovery ZIPs, directory assets, translation drafts, operator notes and a SHA-256 manifest. Install only the inner plugin ZIP. Keep recovery tools outside the site. No release action runs.

## Compare recovery points

Select two verified snapshots of the same scope in the dashboard. Review additions, modifications and removals by content hash. A changed filter can look like a deletion. A changed table represents a whole export. Use [the API](docs/api.md) to page through long results.

## Scheduling

Use Schedule to save multiple named profiles with independent filters, scope, retention and optional administrator mail. Select the local time for daily, weekly and monthly events and the weekday for weekly events. Check the WordPress timezone and the next event before leaving the screen. Hourly and custom hours use elapsed time. Monthly runs on the first day in site time. WP-Cron requires traffic or a server cron invoking `wp cron event run --due-now`. Rotation runs only after a successful scheduled backup. Zero keeps all. Manual and safety snapshots are retained. Scheduled backups run in a single cron invocation.

## Migration and staging

1. Prepare a clean, isolated destination with compatible WordPress and plugin tables, correct destination home/site URLs and database credentials. Keep a separate backup. A staging destination must have a separate database or prefix, vault, configuration and server-level access control for static and dynamic content.
2. Download a new ZIP and obtain its SHA-256 separately from the trusted source dashboard. Never trust a checksum delivered by an unknown sender. Set DUSK_BACKUP_IMPORT_SHA256 on the destination host to that lowercase digest. Use the source password for encrypted packages. A single password is used throughout a vault.
3. Choose Migration. Drop the file or select it. Uploading and checking the file does not restore it. Review the source and destination and confirm Restore. The importer keeps target wp-config.php, .htaccess, .user.ini, web.config and php.ini. It maps URLs, paths, table prefixes and role keys in supported database values. Post GUIDs stay unchanged. Source PHP, users and access settings can replace local ones. Keep independent administrator access.
4. Remove the import authorization and temporary transfers. Clear persistent caches. Verify URLs, login, media, permalinks and mail before opening access. Custom serialized encodings and embedded configuration files require separate review.
5. Optional staging clone on a provisioned target requires WP_ENVIRONMENT_TYPE set to staging, DUSK_BACKUP_STAGE set to boolean true, DISABLE_WP_CRON true, server authentication setting REMOTE_USER, and HTTPS. Run `wp dusk-backup stage --archive=/private/source.zip` on that target with the pinned digest. Confirm the prompt. While the plugin is active, guarded WordPress requests require server authentication and TLS, discourage indexing and block WP mail and HTTP API calls. Enforce egress isolation separately. Follow the [selective deployment procedure](docs/operations.md#selective-asset-deployment) on a disposable destination first. No automated DNS, host creation, teardown or production deployment is performed.

## Command line and recovery kit

Use `wp dusk-backup status`, `wp dusk-backup create --mode=database`, `wp dusk-backup verify --id=ID`, `wp dusk-backup restore --id=ID --mode=files` or `wp dusk-backup delete --id=ID`. Queue with `wp dusk-backup queue --mode=full --parent=ID`. The parent is optional. Invoke `wp dusk-backup step` until complete or `wp dusk-backup cancel`. CLI queue commands are operator-driven.

For offline disaster recovery extract the separately built recovery ZIP in a trusted directory outside the web root. No web installer is exposed. With the original vault and key, run `php recovery.php SITE_ROOT PRIVATE_DIRECTORY` to list snapshots. Append `ID files`, `ID database` or `ID full`. Enter the ID again at confirmation. Use only a matching original installation, never an imported migration snapshot. For database recovery use PDO MySQL with DUSK_DB_NAME, DUSK_DB_USER, DUSK_DB_PASSWORD, DUSK_DB_PREFIX and optionally DUSK_DB_PORT in the restricted shell environment. It connects to 127.0.0.1, defaults to port 3306 and requires existing InnoDB tables. Clear secrets from the session afterwards. Restore an independent backup if automatic rollback cannot complete.

## Optional offsite copies

See [cloud accounts and host workers](docs/cloud.md) for native OAuth, object stores and dashboard transfers. The standalone [storage helper](storage.py) uses Python 3.11+ and the operator's separately installed rclone (MIT). No third-party binary or credential is bundled. Configure a named remote outside the web root with personal credentials and provider-authorized scopes. Require trusted TLS or a pinned SSH host key. Use a dedicated namespace. The helper accepts encrypted archives only. Store auth.key separately. Use the same key on a recovery host.

    python storage.py push /private/vault myremote:backups/site ID
    python storage.py verify /private/vault myremote:backups/site ID
    python storage.py fetch /private/vault myremote:backups/site ID
    python storage.py delete /private/vault myremote:backups/site ID --confirm ID

Push includes authenticated readback. Fetch refuses to overwrite a local archive and requires a filesystem supporting hard links. Do not run during rotation or writes to the same snapshot. Delete affects the selected remote pair only. A dedicated server cron can run the helper. Managed cloud account acceptance remains open.

## Development

See [developer notes](docs/api.md), [release gates](QA.md), [change log](CHANGELOG.md) and [artwork](../../directory-assets/dusk-backup/). Follow root AGENTS.md, coordinate via issue #5 and PR #6, keep fixtures synthetic, add regression tests and rerun checks. Keep the [source notices](docs/provenance.md). No private archives, customer data, real archives, credentials or private history in Git. Review source and license changes before submission.

## Review material

See the [operations guide](docs/operations.md) for managed staging, selective settings, native database exports, draft imports and offline rotation. See [supervised storage](docs/cloud.md) for OAuth, the [coverage matrix](docs/coverage.md) for limitations and the [submission checklist](docs/submission.md) for the private review kit. No stable release is authorized.
