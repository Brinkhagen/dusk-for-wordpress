# DUSK Backup

**Backup. Migrate. Restore.**

Status: 1.0.0-dev for isolated testing only. No approved release.

[Development source](../../plugins/dusk-backup/) · [Development issue](https://github.com/Brinkhagen/dusk-for-wordpress/issues/5) · [DUSK CMS website](https://duskcms.org/).

An independent WordPress backup and migration suite with a premium, accessible admin experience and no paid feature gates.

See [validation results](../../plugins/dusk-backup/QA.md) and [open requirements](../../plugins/dusk-backup/docs/coverage.md).

## Target scope
- Full, selective, database and incremental backups; integrity verification and encryption.
- Resumable backup, migration and restore jobs; large-site workflows without artificial commercial limits.
- Schedules, retention, recovery points, local and authorized remote storage.
- Serialization-safe URL and path migration; isolated staging; multisite support.
- Standalone emergency recovery with strong authentication and safe archive extraction.
- Clear progress, actionable diagnostics, activity logs and accessible management screens.

## Release gates
Demonstrate file/database backup and restore round-trips, migration correctness, interrupted-job recovery, access control, hostile-archive handling, WordPress Plugin Check and isolated activation/upgrade/uninstall tests. Review third-party dependencies and preserve required notices. Only verified features will be described as available.
