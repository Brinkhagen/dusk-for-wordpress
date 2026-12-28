# Requirements and acceptance

Single edition. Independent implementation. Only approved source belongs here; never ship reference archives. Static inventory was used for feature requirements, without executing reference code. The two 5.2.0 distributions contained 3588 and 2426 entries. Both separate archive, database, installer and package responsibilities. The larger has dedicated incremental, storage, import, recovery, scheduling, templates, staging, Multisite and CLI modules. File names do not prove runtime behavior or completeness. The following is the target contract, including extensions requested beyond observed modules.

| Gate | Scope | Acceptance |
|---|---|---|
| Local recovery | Local full, files, database, folder, file and table selections | Compare restored bytes and rows on disposable installations, reject links and altered archives |
| Local recovery | ZIP, encryption, capacity, checksums, background jobs and progress | Fail closed on missing key, disk shortage and corruption. Observe real job counters |
| Local recovery | Dashboard, history, storage, filters, activity, diagnostics, English/German, themes | Exercise narrow and desktop views, keyboard and reduced motion |
| Local recovery | Hourly, daily, weekly, monthly, custom schedules, cron, retention, mail and profiles | Check recurrence and protected recovery points, retry after interruption |
| Migration & recovery | Incremental, bounded resumable jobs, retries, large and multipart transfers | Rebuild a chain after interruption and detect missing parents |
| Migration & recovery | Import by drop, server transfer, local/live, domain and host migration, cloning | Authenticate sources, test serialized data, URLs, paths, config, prefixes and networks |
| Migration & recovery | Dashboard and standalone selective recovery, validation, safety backup, rollback, cleanup | Exercise failure mid-restore and expiring credentials without working WordPress |
| Extended capabilities | Local, Amazon and compatible S3, R2, B2, Wasabi, Spaces, Drive, Dropbox, OneDrive, FTP/S, SFTP, WebDAV | Per-provider upload, read, verify and prune using owner credentials and authorized APIs |
| Extended capabilities | Subdomain and subdirectory staging, password, no indexing, lifecycle, promotion | Verify isolation and rollback before live writes |
| Extended capabilities | REST, CLI, Abilities, hooks, roles, white label, network admin | Test denied and permitted access including cross-site isolation |
| Extended capabilities | Release and updates | Rebuild byte-identical ZIP, test signed metadata, tampering and rollback, pass QA matrix and obtain owner approval |

## Architecture

A private local vault owns the lock, job counters, ZIP payload and authenticated catalog. Publish a catalog entry only after re-reading the archive. Keep keys outside archives. Database rows are binary-safe data, never executable SQL from an archive. Recovery is restricted to the same installation and existing schema in the first increment. Separate acquisition, verification and mutation. Use a safety snapshot before writes. Future portable imports need independent trust establishment, resource bounds and a separate migration planner.
