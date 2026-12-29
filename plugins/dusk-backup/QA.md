# Validation report · 1.0.0-dev development build

Status: isolated testing only. No release, live data, customer credentials or submission. [Issue #5](https://github.com/Brinkhagen/dusk-for-wordpress/issues/5) and [draft PR #6](https://github.com/Brinkhagen/dusk-for-wordpress/pull/6) track the work.

## Current review scope

[Compatibility evidence at 20dd128](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52617547075/job/162823392876) used WordPress 7.2, MySQL 8.4 and PHP 8.4 with checksum-checked WooCommerce 11.4.2, Contact Form 7 6.2.7, Yoast SEO 29.1 and Classic Editor 1.7.0. The suite seeded synthetic records, made an encrypted 101,588-byte database archive, changed the product, deleted the order and metadata, changed the editor option, restored and verified, then imported into a second installation. The target changed from qa7_ to wp_ and HTTP to HTTPS while retaining its wp-config.php. Fresh CLI processes checked Unicode title, SKU, price, order quantity and total, form definition, SEO URL and option. Timings inside the commands were 0.205 s backup, 0.507 s restore and 0.600 s migration, with 148.6 MiB peak PHP memory including active plugins. This small database test excludes startup, checkout, mail delivery, live traffic and large stores.


- Installed the development ZIP in disposable WordPress and ran Plugin Check. Chrome exercised the setup commands and credential separation for 13 profiles at 320 and 1440 pixels. axe reported zero WCAG 2.0/2.1 A/AA rule violations within the dashboard for the Amazon and Azure views. Manual assistive technology review is pending.
- Local TLS tests on Windows used Azurite Blob 3.38.0 and rclone 1.76.1 serving S3 with a dotted bucket. Both refused wrong credentials, preserved an encrypted 2 MiB random payload through upload, fetch and PHP restore, and rejected equal-length corruption with no local pair left behind. Transfer through restore took 1.95 s and 1.67 s respectively in one loopback run. These figures exclude setup and credential failure tests. They do not predict hosted performance.


[Previous database and staging regression run](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52557601141) and [PR checks](https://github.com/Brinkhagen/dusk-for-wordpress/pull/6/checks) provide per-job evidence. For an offline kit use COMMIT.txt, FINAL-QA.md when included and SHA256SUMS.txt. Do not transfer a result across different package hashes.

| Review package | SHA-256 |
|---|---|
| dusk-backup-1.0.0-dev.zip | `3c08a6534478e78f6c7f5462f0b4007dde4f6528ca51437ebfd663122e262e35` |
| dusk-recovery-1.0.0-dev.zip | `7c35f98b0745474f2bc0c119d6abe424ca24985f6dc02abd1255567fabf4f67b` |

- tests/native.py covers native checkpoint reuse, source drift, target occupancy, altered dump rejection, a stored generated column, a foreign key, a trigger, a view, a procedure and a disabled scheduled event.
- tests/stage-https.sh runs Nginx with read-only mounts and a disposable certificate on loopback. It requires a Basic challenge, byte-identical authenticated access, cache and robot controls, and rejection of the wrong host, wrong credentials, configuration requests and a symbolic link. No live DNS or end-to-end PHP-FPM deployment is implied.
- tests/database.php and tests/integration.sh cover an 8 MiB tmpfs write failure, verification of the previous backup, termination of the database daemon inside a restore, InnoDB rollback and explicit replay. These are isolated failure tests. Physical power loss remains untested.
- Queued exports are checked for damaged encrypted pages, fresh reads of changed rows and reuse of unchanged pages. Queue cancellation must preserve unrelated files and completed ZIPs.
- Staging checks include restricted database provisioning, interrupted refresh and retirement, selected post conflicts and explicit new asset promotion. Extended network tests include wrong author maps, damaged images, an injected comment failure and linked media and comment recovery.
- tests/integration.sh covers staged database identity mismatch, origin mismatch, inventory drift, pause, resume, refresh, confirmed table removal, settings conflicts and draft content import to an existing network and a single site.
- tests/interruption.py covers file replay and rotation with an unchanged old generation. tests/cloud.py uses synthetic OAuth responses, segmented upload failure and a fresh client to resume. These checks provide no live provider evidence.
- tests/wordpress.php exercises authenticated dashboard requests on a disposable installation. tests/catalog.py and tests/locales.py report extraction and local translations. Neither measures linguistic correctness.

## Historical baseline

The following observations refer to earlier builds including [run 52387625406](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52387625406), not acceptance of the current commit.

| Environment | Result |
|---|---|
| [MySQL 8.4.13, WP 7.2, PHP 8.4](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52387625406/job/162043799096) | Pass. 4,157 entries restored, 17 cron batches, 4,145 entries reused. Status ability authorization passed. Plugin Check 2.2.0 and WordPress PHPCS on installed ZIP passed |
| [MariaDB 11.4.14, WP 6.5.5, PHP 8.2](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52387625406/job/162043799510) | Pass. 3,027 entries restored, 12 cron batches, 3,015 entries reused |
| Ubuntu 24.04, PHP 8.2, 8.3, 8.4, 8.5 | Lint, file tests, migration tests, queue, resource bounds, PHPUnit 11 (5 tests, 6 assertions), JavaScript syntax, logo equality and deterministic builds passed |
| Windows, PHP 8.3.38, WP 7.2, SQLite integration 3.2.1 | Installed ZIP, authorized and denied REST requests, status ability, nested option restore, Plugin Check 2.2.0 and PHPCS WordPress on installed PHP passed. Zero errors and warnings on the installable WordPress code. PHPStan level 4 passed for src with WordPress, WP-CLI and offline definitions |

### Feature regression evidence

- Headless Chrome exercised the updated dashboard, system theme changes, manual theme selection, storage provider switch and keyboard chart detail. axe-core WCAG 2.0 and 2.1 A/AA tags reported no violations on the dashboard in both modes, storage, schedules and migration. These scans do not certify conformance. Synthetic RTL with two long Arabic labels exercised all six views at 320, 390, 768, 1024 and 1440 pixels. The WordPress shell remained LTR. A test that changed the whole document direction without loading RTL admin styles caused the WordPress menu to overlap. A native RTL installation and assistive technology review remain necessary.
- The Tk smoke test exercised 13 provider forms in both English and German with a stubbed save. Loopback tests separately checked private profile persistence and worker dispatch. No real credentials or hosted service were used.
- Both [initial SQL conversion jobs](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52387248578) passed round trips between directory and subdomain networks. The fixture used identical child IDs and slugs. No network merge was attempted.

- On both SQL engines the disposable WP-CLI restore process received SIGKILL just before its tenth options insert. The test required exit 137, a pending recovery record, the pre-restore marker in a new connection and rejection of an unconfirmed restart. An explicit --resume restored the archived value and cleared the intent. A second test committed through the underlying connection and stopped PHP before the restore could acknowledge the commit. The recovered marker persisted through explicit replay. Loss of the session variable during insertion was tested separately. Physical database server failure, power loss and an indeterminate commit response remain untested.

- Both SQL jobs passed authenticated comparison and guest denial, independent schedule registration, validation, rotation and removal. Calendar fixtures covered both DST transitions, weekdays, leap day and the year boundary. A separate [local comparison](docs/provenance.md) matched the original classifications on 120 pairs.
- Both jobs tested a staged clone and selective asset deployment. Unauthorized preview and wp-config.php selection failed. A change to the live file blocked deployment. After restoring the baseline only the selected asset changed.
- [PHP and Python checks](https://github.com/Brinkhagen/dusk-for-wordpress/actions/runs/52387625406/job/162043799455) tested Drive, Dropbox and OneDrive with actual loopback callbacks and simulated provider responses. Cases included PKCE and state, replay, refresh rotation after 401, paging, segmented uploads, conflicts, failed service responses, readback, fetch and deletion. Signed dispatch rejected tampered jobs and replay.
- Windows tests/buckets.py used a single local TLS S3 service for AWS, R2, Spaces, DreamObjects, Google Cloud Storage, Wasabi, B2, Vultr and generic S3 configurations. All nine completed encrypted upload, authenticated readback, listing, fetch and deletion. These tests do not establish live interoperability. See [external prerequisites](docs/cloud.md).
- Chrome tested [comparison](docs/screenshots/compare-de.png) and [named weekly schedules](docs/screenshots/schedules-de.png) including reload and removal on a disposable site. The storage panel sent an encrypted snapshot through a host worker to a local test namespace, verified it, then fetched a matching copy after removal of the local test pair.
- During a rapid German login redirect one run logged an undefined setLocaleData reference. Waiting for login navigation to finish gave a clean rerun. Cause unconfirmed.

### Additional regression coverage

Some scenarios below originated in earlier development builds. The linked jobs identify exactly which tests ran against those packages.

- Both engines reused eleven unchanged table exports, deleted the original encrypted full backup, then restored the changed option from the independent incremental archive. The table scan itself is still complete.

- Confirmed private setup created restricted directories and keys, rejected an unauthorized request, a mismatched path and an ancestor document root, and verified an encrypted readback. The setup screen still needs a usability pass on real shared hosts.
- A separate PHP process was killed after it started replacing 600 files. Deletion, an unconfirmed replay, an incorrect archive and a changed intent failed closed. Restart restored all 600 files and the original safety archive then restored their previous contents. No power loss or database server crash was simulated.
- The fresh-site tool rejected a populated database and installed into an empty database with a new root. Checked the new HTTPS origin, administrator and binary content. A custom InnoDB table was recreated with a new prefix, two indexes and the expected value. The staging installer created a new site, recorded the baseline and disabled indexing. The directory to subdomain and reverse network test rejected a topology mismatch and a missing operator, then checked child data, URLs and administrator roles on a second network.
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

The [locale report](docs/locales.csv) records all 140 targets returned by WP-CLI on the test site. en_US is the source. de_DE has a development catalog and a [draft translated readme](languages/readme-de_DE.txt). The other 138 lack local translations. See the [complete work file inventory](docs/catalogs.md) for additional WordPress.org locales. This does not measure community language packs.

WP-CLI extracted 183 entries, including metadata and a plural. The development de_DE catalog supplies all 183, compiles to MO and remains outside the installable ZIP. English is the source. German and English browser flows passed, including German user locale on an English site. A browser smoke test with RTL direction and two long Arabic strings found no dashboard overflow at 320, 390, 768 and 1440 pixels. This is extraction and layout evidence only. A complete audit of untranslated output, screen readers, RTL, long labels, readme translation review and all other locales remains outstanding.

## Release blockers

[Coverage matrix](docs/coverage.md) lists the remaining functionality. Independent security and accessibility review, real hosting, provider-account acceptance, physical server failure, arbitrary tenant fusion, infrastructure management, retention under server failure and broader scale testing remain open. No signed update channel, unattended production promotion or release approval. Do not treat successful checks as WordPress.org approval.
