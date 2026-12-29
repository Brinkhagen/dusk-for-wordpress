# Deployment and recovery · 1.0.0-dev development build

Run these procedures only on isolated, disposable hosts with independent backups. Do not expose a site during provisioning or recovery. Test access at the web server, including static content. Keep visitors, scheduled tasks and other writers out. Never run two transfers, restores or key changes against the same location concurrently.

## Guided encrypted storage

On a POSIX single site with WordPress at the actual document root, no explicit DUSK paths or password and a private, writable parent on the same filesystem, open Settings as an authorized administrator. The proposed sibling path must be outside **every** publicly served directory and alias. Verify that with the host before confirming. DUSK creates a mode-0700 directory, a random archive.secret for ZIP encryption and auth.key for catalog authentication. Store separate, protected copies off-host. An attacker reading the whole directory can read the keys too. Never upload the entire directory to a provider. The automatic path depends on the canonical document root. Keep a record of the path before moving the site.

If the location is unsuitable or the web server does not supply DOCUMENT_ROOT, use the [manual settings](../README.md). To use existing managed archives with manual settings, point both constants at the correct paths and provide the unchanged contents of archive.secret via DUSK_BACKUP_PASSWORD. Never rotate by silently changing this variable. Use a separate vault when importing archives protected by another password.

## Restart a restore

A restore records its archive ID, site root fingerprint, selected scope and original safety archive in an authenticated restore.intent before replacing files. Pending recovery blocks ordinary vault mutations. A live operation still holds its own lock. Verify that the worker has stopped before retrying. Keep this site inaccessible.

- In Settings check both IDs, resolve the underlying fault and confirm restart. The request repeats the original operation from the beginning. It verifies both archives and preserves the first safety copy.
- With WordPress available run `wp dusk-backup restore --id=ID --mode=full --resume` using the exact recorded mode. For an imported network use an authorized super administrator with `--user`.
- For a local archive with broken WordPress, run `php recovery.php SITE_ROOT VAULT` from the external recovery kit. Repeat with the displayed ID and exact scope. Supply the original encryption and database settings. Imported archives need their WordPress destination mapping and cannot use standalone replay.
- If an intent or either archive is damaged, stop and preserve the complete directory. Use an isolated copy for expert recovery. Never remove the intent simply to bypass verification. A failed operation can leave the vault locked pending replay, even after a handled error. This is not a filesystem transaction or a power-loss guarantee. Extra files outside the archive remain.

## Fresh single-site deployment

Use the verified, extracted recovery kit on a POSIX host with Python 3.11+, WP-CLI, PHP with PDO MySQL, ZIP and Sodium, a dedicated empty local database, an independently verified digest and a full 1.0.0-dev source archive. Prepare the two parent folders with restrictive permissions. The site and vault paths must not yet exist. Use an isolated account and a trusted WP-CLI installation without inherited project hooks. The installer downloads the matching WordPress release. It requires the twelve core tables and a single HTTPS origin. New archives can carry custom InnoDB table definitions. See the reconstruction limits below.

Set DUSK_DB_NAME, DUSK_DB_USER and optionally DUSK_DB_PORT. Supply the password at the prompt or through a protected DUSK_DB_PASSWORD environment variable. Supply DUSK_BACKUP_PASSWORD for encrypted archives. Do not place secrets in the command line.

```sh
python3 install.py /private/source.zip "$TRUSTED_SHA256" /srv/isolated/site /srv/private/vault https://target.example --confirm-host target.example
```

A failed run can leave a partial site and database. Preserve them for diagnosis. Start again with fresh locations after resolving the error. Keep source credentials available. The destination uses its own wp-config.php. Review plugins, administrator accounts, ownership, permissions, cache, outbound mail, server rules, TLS and private key storage. WP-Cron is deliberately disabled in the new config. Configure a server cron before enabling schedules. Restore using the original password on all target workers.

## Reconstruct missing tables

New MySQL and MariaDB snapshots carry a server definition beside the column map in each row stream. Keep this recovery kit with those snapshots. Earlier readers expect a plain column map. The new reader also accepts those older backups when the tables already exist. Only matching site prefixes are eligible. SQLite still requires existing tables.

On missing tables the compiler validates table names, ordinary columns, literal defaults, supported primary, unique and secondary indexes, optional prefix lengths, auto-increment and collation. The destination prefix replaces the original. Existing table definitions are never dropped or rewritten. Verify them independently, including indexes, before migrating. Unsupported syntax such as foreign keys, generated columns and partition clauses prevents creation. Triggers, routines, events and views require independent export. DDL commits separately. A failure can leave empty tables behind. Preserve the intent and inspect the isolated target before retrying.

## Automatic staging installation

Append `--stage` to the fresh installation command with a separate empty database, private vault, unused document root and different HTTPS hostname. The kit configures staging mode and disabled cron, imports the verified archive and records the promotion baseline. Use a protected host with external authentication, blocked egress and separate caches before starting. The installer cannot configure DNS, TLS or host authentication. Verify those protections independently for both public files and PHP. Remove a stage through the host after verifying exact paths, database ownership and independent backups.

## Matching networks

Use two isolated networks with the same core version, site IDs, child slugs, primary site and network ID 1, same set of compatible tables and no mapped domains. Each must use one root domain and no archived or deleted sites. Activate for the network, disable cron and block external access first. Use a complete network snapshot, set DUSK_BACKUP_IMPORT_SHA256 on the destination from an independent source and provide the archive password. Run the following as a target super administrator.

```sh
wp --user=operator dusk-backup network-migrate --archive=/private/network.zip
```

Check each child URL, roles, uploads, network administration and external integrations. Remove the import authorization. For directory to subdomain conversion create the matching child in advance, for example /child/ on the source and child.example.org on the destination. Use a new snapshot for reverse conversion. Verify routes and certificates independently. For draft content transfer see below. Mapped domains and whole-network merging remain outside this conversion.

## Selective asset deployment

Keep the full source snapshot used to create the stage in the destination vault. Keep an independent backup as well. After the stage clone, create a files snapshot there with `wp dusk-backup create --mode=files`. Transfer it privately and independently verify its digest and contents. Scripts and HTML may execute in visitors' browsers. Review every proposed change. Pause writers on the disposable destination and temporarily pin DUSK_BACKUP_IMPORT_SHA256 there to the reviewed staging ZIP.

```sh
wp dusk-backup import --archive=/private/reviewed.zip
wp --user=operator dusk-backup promote --id=ID --paths=wp-content/themes/example/screen.css --preview
wp --user=operator dusk-backup promote --id=ID --paths=wp-content/themes/example/screen.css
```

Replace ID with the imported snapshot ID and operator with an authorized account. Use comma-separated relative paths. Confirm only after reviewing the preview. DUSK checks the live file against the original baseline and takes a safety copy before replacement. Resolve conflicting edits on an isolated clone and repeat the review. For interrupted deployment use the same selection and ID with --resume. Verify selected and unselected files, clear the temporary pin and test the site before reopening it.

Only existing theme and plugin assets with restricted filenames and extensions (css, js, json, html, png, jpg, webp, woff2) are eligible. No arbitrary database merge, file addition, deletion, PHP deployment or general filesystem synchronization.

## Remote replication

Configure a dedicated rclone remote per vault, with trusted certificates or pinned host keys and protected configuration outside WordPress. For storage.py the operator configures authentication in rclone. The [native OAuth and object store tools](cloud.md) use separate worker credentials. Use encrypted snapshots only. Run after the scheduled job has finished and before local rotation. The following commands show independent alternatives.

```sh
python3 storage.py replicate /srv/private/vault storage:backups/site
python3 storage.py replicate /srv/private/vault storage:backups/site --keep 7 --confirm storage:backups/site
```

The first command uploads and verifies the newest scheduled archive. It does not backfill a backlog. The second explicitly authorizes remote deletion. It validates signed catalogs and downloads retained pairs for verification before rotating older scheduled pairs. Manual snapshots stay untouched. Allow space and bandwidth for full readback. Interrupted remote pair deletion may need manual repair. No cloud account was used to test provider-specific retention or OAuth.

## Managed stage

Use the POSIX recovery tools from outside the site. Keep the staging host isolated behind web-server authentication including static assets. Stop traffic, cron, workers and writers during management. Provision the host, empty dedicated database and private sibling vault on the same filesystem before running install.py with --stage. Preserve wp-config.php and the signed stage.owner. The stage must continue to point to its own database and vault. Do not copy the registry or marker into another deployment.

```sh
python3 stage.py /private/stage-vault status
python3 stage.py /private/stage-vault pause --confirm-origin https://stage.example
python3 stage.py /private/stage-vault resume --confirm-origin https://stage.example
python3 stage.py /private/stage-vault refresh --confirm-origin https://stage.example --archive /private/full.zip --sha256 "$PIN"
```

Pause moves the site into the vault. Resume requires the original path to be free. Refresh replaces stage data from a trusted snapshot. Save edits separately first. Never reopen traffic after an interrupted refresh or retirement until verified. A changed identity or configuration requires manual reconciliation.

To retire, first take a verified independent backup and pause. Run `python3 stage.py /private/stage-vault retire --confirm-origin https://stage.example` to remove the paused files permanently while retaining the database. Only on a newly registered clone, append `--remove-tables EXACT_STAGE_DATABASE` to the **same command** to drop the verified inventory as well. Altered inventories block table removal. The private vault, database container, user, DNS and server configuration remain under operator control. After any cleanup error inspect both database and filesystem before proceeding. Never bypass an ownership failure.

For settings, export a database snapshot from the stage and import it as above into the original site, retaining the original full baseline. Run `wp --user=operator dusk-backup promote-data --id=ID --options=blogname,posts_per_page --preview`. Review the selection and repeat without --preview to confirm. Only blogname, blogdescription, posts_per_page, posts_per_rss and rss_use_excerpt are eligible. Resolve concurrent live changes separately. Keep the safety snapshot and clear the import pin.

## Native SQL outside WordPress

Use matching trusted clients, a dedicated quiescent source and a private empty directory on encrypted storage. Native SQL is executable plaintext, outside the encrypted WordPress archive. Protect the client settings file (0600) and folder (0700). Verify privileges including SHOW VIEW and TRIGGER and check source objects independently. Never accept third-party SQL or a pin from the same untrusted channel.

```sh
python3 database.py mysql export site_db /private/sql --settings /private/source.cnf
python3 database.py mysql restore site_db /private/sql --settings /private/isolated-target.cnf --confirm site_db --sha256 "$PIN"
```

Substitute mariadb for mysql on MariaDB. Record the printed manifest SHA-256 separately. Repeating export against the unchanged source reuses completed objects. A changed source requires a fresh directory. Restore only on an isolated empty database with the same name, engine and compatible definers. Run no competing writers. DDL may commit in parts. After any failure quarantine the target, provision another empty target and repeat. Check content, grants, triggers, views, application health and recovery independently. Procedures, events, external dependencies and cross-engine conversion are outside this workflow.

## Offline key rotation

Stop the site and workers and finish pending jobs. Secure an independent verified copy. Supply DUSK_BACKUP_PASSWORD and a fresh random DUSK_NEW_PASSWORD (at least 24 characters) via a private process environment. Run `php rotate.php /absolute/site /private/vault /private/new-vault` with an absent destination outside the site on a protected volume. Allow space for both generations and temporary plaintext. Secure failed working directories. The command creates a new catalog key and encrypted generation. Confirm independent restore before switching DUSK_BACKUP_DIR, credentials and worker configuration together. Reissue pins, use new remote namespaces and recreate staging baselines. Do not rotate a managed stage in place. Retain the old credentials securely until retirement of every dependent archive. Revert configuration as a unit if verification fails.

## Selected site content

Use private encrypted storage, an authorized network operator, disabled WP cron and stopped writers. Extract from a source site using `wp --user=operator eval-file /private/kit/sites.php extract SOURCE_ID /private/content.json`. Protect private and unpublished content. Verify the printed digest independently, then set DUSK_BACKUP_IMPORT_SHA256 in the destination process. Run `wp --user=operator eval-file /private/kit/sites.php preview TARGET_ID /private/content.json`. Set DUSK_CONFIRM_SITE to the exact preview URL and repeat with merge instead of preview. Use 1 for a single site. Clear both variables immediately. Inspect drafts, page relationships, term names and URLs before publication. Conflicting slugs require editorial resolution. Existing accounts, media, comments, custom fields and complete network settings are outside this transfer. Retain a separate backup for rollback and inspect plugin hooks before running.
