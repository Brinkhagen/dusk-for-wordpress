# Validation report · 1.0.0-dev development build

Status: isolated testing only. No release, live data, customer credentials or submission. [Issue #5](https://github.com/Brinkhagen/dusk-for-wordpress/issues/5) and [draft PR #6](https://github.com/Brinkhagen/dusk-for-wordpress/pull/6) track the work.

## Exact package evidence

[GitHub Actions run 52375292277](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52375292277) tested commit 11842a5. The Windows build and Linux integration jobs generated the same plugin SHA-256. Two separate local builds of each ZIP were byte-identical and passed ZIP CRC checks.

| Package | SHA-256 |
|---|---|
| dusk-backup-1.0.0-dev.zip | `ab59cecaf3f3dd347593fe80597da5e68fff43662e01bfe3872fc80deb6e4aa3` |
| dusk-recovery-1.0.0-dev.zip | `ad2e78c7ac5bce80e3857fc755315cc1cfbfa55457061f1bc11bf51638b1ecc5` |

| Environment | Result |
|---|---|
| [MySQL 8.4.13, WP 7.2, PHP 8.4](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52375292277/job/162001622722) | Pass. 4,156 entries restored, 17 cron batches, 4,144 entries reused. Status ability authorization passed. Plugin Check 2.2.0 and WordPress PHPCS on installed ZIP passed |
| [MariaDB 11.4.14, WP 6.5.5, PHP 8.2](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52375292277/job/162001622329) | Pass. 3,026 entries restored, 12 cron batches, 3,014 entries reused |
| Ubuntu 24.04, PHP 8.2, 8.3, 8.4, 8.5 | Lint, file tests, migration tests, queue, resource bounds, PHPUnit 11 (5 tests, 6 assertions), JavaScript syntax, logo equality and deterministic builds passed |
| Windows, PHP 8.3.38, WP 7.2, SQLite integration 3.2.1 | Installed ZIP, authorized and denied REST requests, status ability, nested option restore, Plugin Check 2.2.0 and PHPCS WordPress on installed PHP passed. Zero errors and warnings on the installable WordPress code. PHPStan level 4 passed for src with WordPress, WP-CLI and offline definitions |

## Feature regression evidence

- On both SQL engines the disposable WP-CLI restore process received SIGKILL just before its tenth options insert. The test required exit 137, a pending recovery record, the pre-restore marker in a new connection and rejection of an unconfirmed restart. An explicit --resume restored the archived value and cleared the intent. This covers client loss before commit. Database server failure, power loss and a crash at the commit boundary remain untested.

- Both SQL jobs passed authenticated comparison and guest denial, independent schedule registration, validation, rotation and removal. Calendar fixtures covered both DST transitions, weekdays, leap day and the year boundary. A separate [local comparison](docs/provenance.md) matched the original classifications on 120 pairs.
- Both jobs tested a staged clone and selective asset deployment. Unauthorized preview and wp-config.php selection failed. A change to the live file blocked deployment. After restoring the baseline only the selected asset changed.
- [PHP and Python checks](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52375292277/job/162001622710) tested Drive, Dropbox and OneDrive with actual loopback callbacks and simulated provider responses. Cases included PKCE and state, replay, refresh rotation after 401, paging, segmented uploads, conflicts, failed service responses, readback, fetch and deletion. Signed dispatch rejected tampered jobs and replay.
- Windows tests/buckets.py used a single local TLS S3 service for AWS, R2, Spaces, DreamObjects, Google Cloud Storage, Wasabi, B2, Vultr and generic S3 configurations. All nine completed encrypted upload, authenticated readback, listing, fetch and deletion. These tests do not establish live interoperability. See [external prerequisites](docs/cloud.md).
- Chrome tested [comparison](docs/screenshots/compare-de.png) and [named weekly schedules](docs/screenshots/schedules-de.png) including reload and removal on a disposable site. The storage panel sent an encrypted snapshot through a host worker to a local test namespace, verified it, then fetched a matching copy after removal of the local test pair.
- During a rapid German login redirect one run logged an undefined setLocaleData reference. Waiting for login navigation to finish gave a clean rerun. Cause unconfirmed.

## Additional regression coverage

Some scenarios below originated in earlier development builds. The linked jobs identify exactly which tests ran against the current package.

- Both engines reused eleven unchanged table exports, deleted the original encrypted full backup, then restored the changed option from the independent incremental archive. The table scan itself is still complete.

- Confirmed private setup created restricted directories and keys, rejected an unauthorized request, a mismatched path and an ancestor document root, and verified an encrypted readback. The setup screen still needs a usability pass on real shared hosts.
- A separate PHP process was killed after it started replacing 600 files. Deletion, an unconfirmed replay, an incorrect archive and a changed intent failed closed. Restart restored all 600 files and the original safety archive then restored their previous contents. No power loss or database server crash was simulated.
- The fresh-site tool rejected a populated database and installed into an empty database with a new root. Checked the new HTTPS origin, administrator and binary content. This only covers standard core schemas. The matching network test rejected a topology mismatch and a missing operator, then checked child data, URLs and administrator roles on a second network.
- A separate Windows test using SQLite selected two tables from a full encrypted base. Exactly one unchanged table was reused. The new archive contained one file and two tables. Restoring the database after deleting the base recovered the changed option.
- Local S3-compatible replication verified both scheduled archives. Rotation rejected a mismatched destination confirmation and retained the newest scheduled pair and an independent manual archive and a separate named schedule.

- Both SQL jobs installed a fresh package on a disposable site, deactivated, reactivated, uninstalled and verified schedule removal and key retention. They restored an actual binary file and option after mutation. The test checks representative values and entry hashes, not every possible plugin's behavior.
- Both SQL engines restored 10,000 rows with 2 KiB payloads, observed a consistent read during a concurrent writer and rolled back after an intentionally invalid row. The separately extracted CLI kit restored a database with wp-load.php temporarily unavailable.
- Both transferred a 16 MiB binary file in a full package to a second site. Changed the domain, HTTP to HTTPS, root path and prefix. Checked target configuration, serialized and JSON values, page boundaries and role keys. Rejected guest requests and an unapproved digest. Exercised an operator-provisioned staging clone, noindex flag and WordPress HTTP/mail hooks. Network jobs restored a child-site option and denied the child administrator.
- A PHP worker stopped after 256 entries. A separate process resumed, reusing 318 entries. The encrypted archive remained independently valid after deleting the base. Tests included safety copies, a destination conflict with file rollback, altered metadata, missing key, missing encryption secret, altered ZIP bytes, lock contention, symbolic links, invalid path components and scheduled rotation.
- Restored a 128 MiB file under a 48 MiB PHP memory limit. Linux rejected an unreadable input and an oversized sparse-file preflight. This does not test a real disk filling during the last write.
- During development an encrypted ZIP replacement caused a Linux worker crash. Explicit ZIP password setup and removal of the old member before replacement resolved the test. A domain migration also lost HTTPS under WP-CLI. Canonical stored URLs now determine mapping and the regression test checks HTTPS.
- On the isolated Windows host, an active 0.1.0 replacement in a single WP-CLI process attempted to reload an old class filename. Deactivation first, then replacement and activation succeeded. The upgrade procedure documents this requirement.
- Chrome against a local installation verified the Settings action, author, plugin website, DUSK CMS and GitHub URLs, German WordPress locale, English and German screens, light and dark system changes, 390 px mobile layout, manual database creation and DOM drop-event upload. Download digest matched the source and replay returned 403. Repeated browser checks after enabling WordPress language packs. One browser run reported an unrelated-looking JavaScript store error without a stack. It did not recur on the German rerun. Attribution remains unverified.
- Optional storage helper tested with rclone 1.76.1 against authenticated temporary loopback SFTP, FTP, explicit FTPS with certificate validation, WebDAV and S3-compatible servers. Uploaded encrypted fixture, verified readback, fetched after local removal, deleted remote snapshot. No managed provider or external customer account was used.
- Preserved the exact repository logo and verified PNG dimensions of 128 × 128, 256 × 256, 772 × 250 and 1544 × 500. Directory artwork and screenshots are review material. No submission is implied.

## Language coverage

The [locale report](docs/locales.csv) records all 140 targets returned by WP-CLI on the test site. en_US is the source. de_DE has a development catalog and a [draft translated readme](languages/readme-de_DE.txt). The other 138 targets have no project catalog. This does not measure community language packs.

WP-CLI extracted 166 entries, including metadata and a plural. The development de_DE catalog supplies all 166, compiles to MO and remains outside the installable ZIP. English is the source. German and English browser flows passed, including German user locale on an English site. A browser smoke test with RTL direction and two long Arabic strings found no dashboard overflow at 320, 390, 768 and 1440 pixels. This is extraction and layout evidence only. A complete audit of untranslated output, screen readers, RTL, long labels, readme translation review and all other locales remains outstanding.

## Release blockers

[Coverage matrix](docs/coverage.md) lists the remaining functionality. Independent security and accessibility review, real hosting, provider-account acceptance, database server failure and commit-boundary interruption, custom schema reconstruction, mixed-topology migration, staging provisioning and cleanup, retention under server failure and broader scale testing remain open. No signed update channel, unattended production promotion or release approval. Do not treat successful checks as WordPress.org approval.
