# Change log

## 0.2.0 — Unreleased

- Added ZIP checkpoints, incremental reuse of unchanged file entries, retries, cancellation and scoped scheduling controls.
- Added digest-authorized chunked transfer, serialized URL and path migration, prefix mapping and guarded staging clones.
- Added InnoDB snapshots, SQL rollback tests, reversible file replacement and shell-only database recovery.
- Added whole-network recovery, a restricted status ability, operator filtering and time-limited single-use downloads.
- Added an optional rclone-based encrypted transfer helper and local protocol tests.
- Added system theme, accessible progress labels, English and German screens, directory artwork and tested plugin-list links.
- Switched to WordPress class filenames and separate recovery packaging. Deactivate 0.1.0 before replacement. ZIP and Sodium are required.
- Release gates and unresolved limits are tracked in QA.md.

## 0.1.0 — Development baseline

- Original local ZIP format, authenticated metadata, optional encryption, schedule, activity, REST and WP-CLI.
- Initial public development snapshot with canonical DUSK mark. No public release.
