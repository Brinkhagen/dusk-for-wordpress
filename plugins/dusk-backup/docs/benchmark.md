# Functional matrix and adaptation scope

## Scope and method

Three supplied ZIP distributions passed a local CRC scan. Their plugin headers identify two 5.2.0 builds and one professional 5.3.1 build. The static inventory covered 2,426, 3,588 and 3,619 entries respectively, including directories. The professional builds had the same top-level add-on groups. The text inventory inspected PHP, JavaScript, JSON, Markdown and text resources across 1,772, 2,664 and 2,690 entries respectively. Shared code also references features outside the active module set. A mention, menu item or file count cannot establish availability, performance or behavior. No reference installation, account, endpoint, activation attempt or proprietary format conversion was used. The [provenance record](provenance.md) describes the separate differential comparison of two classes. Full end-to-end equivalence is unverified.

The headers and root license files identify GPL version 2 or later for the plugin. Brand assets, service access and separately licensed components require their own review. The development branch combines DUSK code and artwork with three attributed GPL adaptations. No upstream templates, translations, binaries, artwork, ZIPs or customer records are distributed. The optional operator tools require separately installed software. No license key, subscription, analytics endpoint or edition split is needed.

## Capability inventory

| Functional area observed in professional builds | DUSK approach and remaining differences |
|---|---|
| Backup profiles, named templates, exclusions, scanning and environment diagnostics | Named schedule profiles, path and table filters, capacity and permission checks. Reusable templates and detailed preflight diagnostics remain open. |
| Multiple archive engines, large packages, compression and protected content | Independent ZIP format with entry checks, optional AES encryption and separate catalog authentication. No proprietary reader, engine switching, split volumes or automatic throughput tuning. |
| Database discovery, selective dumps and replacement | Paginated row export and schema checks. Rebuild absent supported InnoDB tables using validated definitions. Separate native exports preserve foreign keys, views, generated columns, triggers, routines and events. No arbitrary schema reconciliation or row-level change tracking. |
| Incremental file and table changes, run history, synchronization and stale transfer cleanup | Independent completed archives, hash comparison, changed member replacement, job history and external scheduled replication. Each selected table still needs a consistent read. Remote delta transfer and orphan lifecycle remain open. |
| Queue, worker selection, progress, failure, cancellation and retry | Background file batches, checkpoints, cancellation, retry and a signed restore restart record. Queued primary-key pages can resume with revalidation. Final archive checks remain synchronous. |
| Calendar schedules, retention, email summaries and status widgets | Per-profile calendar recurrence and local retention, administrator notification and independently configured remote retention. Concurrent edits, timezone acceptance, summary mail and delivery verification remain open. |
| Local, FTP, FTPS, SFTP, object storage and OAuth | Tested signed dispatch, Azure Blob on Azurite, nine S3 profiles, local protocol endpoints, WebDAV and simulated native OAuth flows. Account-assisted Azure, S3, R2, B2, Spaces, Wasabi, Vultr, Google Cloud, DreamObjects, Drive, OneDrive and Dropbox flows require provider tests. Private desktop editor and supervised dashboard consent. No hosted account brokerage. |
| Download, drag-and-drop upload, remote URL transfer, server pairing and import | Authenticated one-time downloads, host-approved digest, chunked upload and offline import. Direct paired transfer and remote URL ingestion remain open. |
| Fresh install, archive deployment, configuration edits, URL and path rewriting | Separate shell kit bootstraps a vanilla single site from an approved snapshot. Destination configuration retained. Nested serialized values handled without restoring arbitrary objects during rewriting. No general hosting panel integration or web installer. |
| Recovery dashboard, emergency records and protected restoration | Signed catalog, replay intent, safety archive, transaction rollback, private shell kit. Recovery needs the keys and compatible schemas. No browser rescue link or guarantee of automatic recovery from power loss. |
| Network scans, site selection and site conversion | Whole-network recovery and conversion between directory and subdomain routes with matching IDs and slugs. Selected site content transfers as drafts. Mapped domains and arbitrary network fusion remain open. |
| Staging, isolation, site management and deployment | Automatic private staging clone on a provisioned host. Web host protection is mandatory. CLI preview and selected asset promotion use a pinned baseline. Pause, refresh, resume, retirement and selected setting changes are supported on managed installations. Infrastructure provisioning and arbitrary database merge remain open. |
| Audit events, tools, role delegation, capabilities, command line and administrative automation | Bounded local activity, restricted status ability, operator filter, REST and WP-CLI. Configuration diffs, full role editor, remote monitoring and broader capability catalog remain open. |
| Setup, help, brand customization, service integration, updates and analytics | DUSK-only identity and accessible setup target. Commercial activation, product telemetry and white-label substitution are intentionally excluded. Independent update authorization and full accessibility review remain open. |

The newer professional inventory adds detail around incremental history, storage status, cancellation, settings changes, usage metrics and archive reading. These observations informed coverage and error handling. They do not imply that every module is available under every upstream plan. See [release gates](coverage.md), [test evidence](../QA.md) and [operating procedures](operations.md).

## Professional add-on inventory

Every add-on directory with PHP in the 5.3.1 scan is listed below. Counts include dependencies. Each row maps a functional family to its closest DUSK implementation. No row certifies full feature parity. The installer and shared application features are covered above. See [protocol tests](../QA.md) and [account prerequisites](cloud.md).

| Module | PHP files | Current coverage | Open or excluded |
|---|---:|---|---|
| aireadyaddon | 13 | Status ability with permission checks | Additional abilities |
| amazons3addon | 364 | Nine S3 configurations via rclone | Real provider policies and multipart limits |
| brandaddon | 18 | Canonical DUSK branding | White labeling excluded |
| capabilitiesaddon | 9 | Restricted operators and narrowing filter | Role editor and independent review |
| dropboxaddon | 15 | App folder, PKCE and transfer lifecycle | Live consent and quota |
| dupcloudaddon | 12 | Independent S3-compatible and WebDAV destinations | Upstream hosted service excluded by design |
| ftpaddon | 13 | FTP and explicit FTPS on loopback | Hosting interoperability |
| gdriveaddon | 263 | Drive app data, PKCE and transfer lifecycle | Live consent and quota |
| importaddon | 29 | Digest-pinned transfer and import | Direct pairing and URL transfer |
| incrementaladdon | 69 | Adapted comparison, independent archives | Delta transfer and row changes |
| multisiteaddon | 8 | Directory and subdomain conversion, draft import with selected fields, images, comments and mapped authors | Arbitrary tenant fusion |
| onedriveaddon | 7 | App folder, PKCE and transfer lifecycle | Tenant policies |
| probase | 40 | DUSK host integration and event hooks | No upstream licensing or analytics by design |
| prolegacy | 10 | Current DUSK catalog and jobs | Legacy format interoperability |
| recoveryaddon | 38 | Safety copy, restart intent and offline kit | Power loss and browser rescue |
| scheduleaddon | 37 | Adapted selection, separate calendars and retention | Mail delivery and concurrent scheduling |
| stagingaddon | 18 | Installer, guarded lifecycle, TLS host configuration, selected asset and editorial promotion | Live DNS and arbitrary database merge |
| templateaddon | 13 | Per-profile filters | Standalone template library |
| wpcliaddon | 16 | Operator CLI and REST | Command equivalence unverified |
