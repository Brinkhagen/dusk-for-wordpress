# DUSK Backup coverage and release gates

0.2.0 is a development milestone in the single free edition. See [current evidence](../QA.md). No reference source, license mechanism, template, graphic or private development history is included. Two previously inventoried distributions contained 3,588 and 2,426 entries. Their static module inventory informed the target areas below. Filenames cannot establish runtime parity.

| Area | Tested or implemented scope | Remaining gate for 1.0 |
|---|---|---|
| Local backups | Full WordPress root and site rows, files only, database only, path exclusions and table selections | Nonstandard layouts, custom tables, out-of-root content and missing-schema reconstruction |
| Incremental processing | File hash reuse, removals, new entries, independent ZIP recovery after deleting base | Incremental database processing and performance across large histories |
| Encryption and integrity | AES-256 ZIP entries, HMAC catalog, SHA-256 archive and member checks, private vault, permissions, lock and capacity preflight | Key rotation, actual filesystem exhaustion during write, independent review |
| Jobs | WP-Cron file batches, continuation, retry watchdog, cancel, dashboard counters and CLI steps | Resumable initial scan, database export, final verification, transfer after page reload and interrupted restores |
| Recovery | Scope selection, safety backup, transactional SQL rollback, file reversal on handled errors, shell recovery for files and existing InnoDB schemas | Crash recovery journal, fresh-server installer, browser recovery with expiring authentication, fine-grained restore |
| Portable migration | Host-approved chunked drop upload, domain/path/prefix mapping, nested values, retained target credentials, compatible target clone | Direct server pairing, custom serializers, new schema creation, configuration automation, network topology migration |
| Scheduling | Hourly, daily, weekly, monthly and custom hours, one saved profile, server cron, retention and admin notification code | Verify all recurrences through timezone transitions and mail delivery, multiple reusable profiles and retry policy for scheduled backups |
| Storage | Local vault. Optional Python/rclone operator utility tested with loopback S3, FTP, FTPS, SFTP and WebDAV | Integrated provider management, remote rotation and authenticated checks against Amazon S3, R2, Backblaze B2, Wasabi, Spaces, Google Drive, Dropbox, OneDrive, FTPS and third-party hosts |
| Staging | Clone into a separate preprovisioned staging target. WordPress noindex, HTTPS and server identity checks, mail and HTTP API restrictions | Provision subdirectory and subdomain hosts, verify web-server password boundaries and static content, manage lifecycle, delete instances, controlled promotion and conflict handling |
| Network and roles | Main network super administrator, whole-network database recovery, denied site administrator, operator restriction filter | Site extraction, cross-network migration, role-management UI and independent capability audit |
| Developer APIs | REST, CLI, hooks, restricted status ability when available | Broader ability catalog, compatibility matrix, white-label settings consistent with brand policy |
| Admin and identity | Original mark, responsive dashboard, activity, filters, recovery points, light/dark/system, German and English core flows, actual installed-plugin links | Full language review including system and CLI messages, keyboard and screen-reader audit, timeline usability on long histories |
| Quality and distribution | Deterministic independent ZIPs, known hashes, hosted checks, separate directory assets | Review directory metadata, official submission requirements and name availability. No automatic release. Owner must authorize release |

The [developer guide](api.md) describes the format, execution boundaries and reproduction commands. Keep provider credentials and production data outside this repository.
