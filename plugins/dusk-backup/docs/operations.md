# Deployment and recovery · 0.3.0 development build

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

Use the verified, extracted recovery kit on a POSIX host with Python 3.11+, WP-CLI, PHP with PDO MySQL, ZIP and Sodium, a dedicated empty local database, an independently verified digest and a full 0.3.0 source archive. Prepare the two parent folders with restrictive permissions. The site and vault paths must not yet exist. Use an isolated account and a trusted WP-CLI installation without inherited project hooks. The installer downloads the matching WordPress release. It supports the standard twelve core tables and a single HTTPS origin. It cannot infer custom tables or server configuration.

Set DUSK_DB_NAME, DUSK_DB_USER and optionally DUSK_DB_PORT. Supply the password at the prompt or through a protected DUSK_DB_PASSWORD environment variable. Supply DUSK_BACKUP_PASSWORD for encrypted archives. Do not place secrets in the command line.

```sh
python3 install.py /private/source.zip "$TRUSTED_SHA256" /srv/isolated/site /srv/private/vault https://target.example --confirm-host target.example
```

A failed run can leave a partial site and database. Preserve them for diagnosis. Start again with fresh locations after resolving the error. Keep source credentials available. The destination uses its own wp-config.php. Review plugins, administrator accounts, ownership, permissions, cache, outbound mail, server rules, TLS and private key storage. WP-Cron is deliberately disabled in the new config. Configure a server cron before enabling schedules. Restore using the original password on all target workers.

## Matching subdirectory networks

Use two isolated networks with the same core version, site IDs, paths, primary site and network ID 1, same set of compatible tables and no mapped domains. Each must use one root domain and no archived or deleted sites. Activate for the network, disable cron and block external access first. Use a complete network snapshot, set DUSK_BACKUP_IMPORT_SHA256 on the destination from an independent source and provide the archive password. Run the following as a target super administrator.

```sh
wp --user=operator dusk-backup network-migrate --archive=/private/network.zip
```

Check each child URL, roles, uploads, network administration and external integrations. Remove the import authorization. Subdomain networks, extracting one site and combining unrelated networks are out of scope.

## Remote replication

Configure a dedicated rclone remote per vault, with trusted certificates or pinned host keys and protected configuration outside WordPress. Provider authentication including OAuth remains with the operator's rclone installation. DUSK never asks for OAuth client secrets. Use encrypted snapshots only. Run after the scheduled job has finished and before local rotation. The following commands show independent alternatives.

```sh
python3 storage.py replicate /srv/private/vault storage:backups/site
python3 storage.py replicate /srv/private/vault storage:backups/site --keep 7 --confirm storage:backups/site
```

The first command uploads and verifies the newest scheduled archive. It does not backfill a backlog. The second explicitly authorizes remote deletion. It validates signed catalogs and downloads retained pairs for verification before rotating older scheduled pairs. Manual snapshots stay untouched. Allow space and bandwidth for full readback. Interrupted remote pair deletion may need manual repair. No cloud account was used to test provider-specific retention or OAuth.
