# DUSK Backup development API

Use the WordPress REST root provided by the target installation. For logged-in dashboard requests send the WordPress wp_rest nonce as X-WP-Nonce with same-origin cookies. REST authorization requires manage_options, install_plugins, edit_users and file modification permission. Multisite additionally requires the main site, primary network, super administrator status and manage_network_options. Network import over REST is denied. The dusk_backup_allow_operator filter receives true and the user ID after these checks. It can narrow access without overriding the preceding checks. Cron and local shell operations are separate trusted contexts.

## Routes

GET /dusk-backup/v1/vault returns authenticated recovery point metadata, activity, job progress, pending flag, retry count, free bytes, schedule, profiles, worker status, encryption setting, allowed import digest and software versions. The recovery field describes an outstanding authenticated restore. Before setup a supported installation returns only the proposed setup path. Keep responses private. POST to the same path with a JSON object.

| action | Request fields |
|---|---|
| setup | confirm equal to the exact proposed path returned by GET. Creates host-local keys and never accepts a caller-selected location |
| create | mode (full, files, database), exclude and tables as newline-separated strings |
| queue | full or files, same filters, optional parent archive ID |
| step, cancel | Advance one batch or discard the unfinished snapshot |
| plan | Same profile as create plus interval (off, hourly, daily, weekly, monthly, custom), hours, keep and mail. Use profile new for creation, the returned profile ID to update or an empty string for the default. Include name, local at (HH:MM) and weekday (Monday 1 through Sunday 7) |
| remove_plan | profile and identical confirm. Archives are retained |
| compare | parent, id and optional offset. Returns a page of up to 50 differences and aggregate counts |
| uploaded | size in bytes. Returns the current operator's offset for the pinned import. Re-select the identical file after a reload |
| account | alias and operation (authorize, connect, pause, enable, disconnect). Use the same HTTPS dashboard session for the returned consent URL and callback state and code |
| dispatch | alias, operation (push, verify, fetch) and archive id. Queues a signed worker request. Remote deletion is unavailable here |
| verify | id |
| download | id. Returns a short-lived URL for the current authenticated browser |
| restore | id, confirm equal to id, mode. To replay a pending restore repeat the original selection with resume set to JSON true |
| delete | id and confirm equal to id |

Except for account, uploaded, download and compare, successful operations return the current status. Conflicts use HTTP 409 with a dusk_backup_ prefixed code. A 401 or 403 requires renewed authentication or permission review. A failed operation must be checked in Activity before retrying.

POST /dusk-backup/v1/transfer takes application/octet-stream with X-Dusk-Offset (zero-based bytes) and X-Dusk-Size (total bytes). Send contiguous chunks, up to 2 MiB each. The dashboard uses 1 MiB. Offset zero restarts the operator's partial file. Responses return the next offset and the final recovery point ID after digest authentication and complete ZIP verification. It never restores automatically. A source must be trusted to supply executable code.

## Hooks and architecture

- dusk_backup_completed receives the operation name and archive metadata for successful dashboard operations and worker completion. Do not send sensitive metadata to untrusted services.
- dusk_backup_worker_error receives the current attempt number.
- On supported WordPress versions, dusk-backup/status is a read-only ability returning count and pending. It uses the same permission callback as the dashboard.
- The plugin entry file autoloads an explicit class allowlist. Composer provides the development class map. Plugin handles WordPress integration. Vault serializes writers and owns the private catalog, progress checkpoints, inventory, archive checks and rollback. Database streams rows in pages. Migration rewrites supported serialized strings by byte count without object instantiation.
- For new SQL dumps the first line is an object containing columns and definition. Older plain type maps remain readable. The definition is used only for absent tables after grammar validation. Keep the matching recovery kit.
- Format 1 uses site/ and rows/ entries, SHA-256 entry comments, a ZIP metadata comment for portable snapshots, and a separate HMAC-SHA-256 authenticated local catalog. ZIP and metadata filenames use a UTC timestamp plus a random suffix. The incremental worker checkpoints its cursor inside its private working ZIP. The authenticated task manifest and the working ZIP are both needed to resume.
- The recovery kit uses separate shell-only filesystem and PDO adapters. Keep it outside the web root. The optional Python transport is a separate operator tool. No service access credentials are included.

Use `wp dusk-backup compare --parent=OLD --id=NEW --offset=0` for the first page. Increment offset by 50. Both archives must have matching modes and network scope. See [promotion](operations.md#selective-asset-deployment) and [cloud workers](cloud.md).

## Reproduction

Run php tests/files.php, php tests/migration.php, php tests/queue.php, php -d memory_limit=48M tests/limits.php, phpunit tests/VaultTest.php, node --check assets/admin.js and python build.py. Run python tests/editor.py on a desktop with Tk. Run python tests/cloud.py for OAuth and worker integration. For local protocol tests use python tests/buckets.py and python tests/storage.py with rclone, PHP, OpenSSL and ssh-keygen on PATH. Only run tests/integration.sh on an ephemeral CI runner. The integration scripts mutate entire disposable sites. Never target a real deployment.
