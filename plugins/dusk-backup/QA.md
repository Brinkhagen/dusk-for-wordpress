# Development evidence — 0.1.0

The initial independent implementation was tested on a disposable WordPress 7.2 / PHP 8.3 / SQLite site with synthetic data. Reported evidence includes an encrypted 1 MiB archive roundtrip, access checks, tamper rejection, traversal rejection and a 7,234-entry file/database backup and restore; the prior full restore preceded final text fixes. No production or customer data. Prior Linux CI reported passing PHP 8.2, 8.3 and 8.4 archive and reproducibility checks. These are historical development results, not a fresh validation of this public snapshot.

This repository is now the sole active development home. The public snapshot adds plugin metadata and plugin-list links; the final package checksum changes. Hosted development CI must rerun on this revision. WordPress integration tests require a disposable site; never run destructive tests on production.

## Release blockers
- Previous WordPress Plugin Check: 23 errors, 5 warnings. Previous PHPCS: 93 errors, 31 warnings. Resolve and retest the final release package.
- MySQL/MariaDB, concurrent writes, large sites, disk exhaustion, interrupted jobs and rollback remain unverified. No durable resume or automatic retries; database snapshots lack consistent read isolation. A crash may leave a partial restore.
- Portable imports/migration, incremental chains, remote providers, staging, Multisite, standalone database recovery and advanced permissions are not yet complete.
- No production readiness, feature parity, GitHub release or WordPress.org publication is claimed.

See [requirements and acceptance](docs/coverage.md) and [public issue #5](https://github.com/Brinkhagen/dusk-for-wordpress/issues/5).
