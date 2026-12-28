# Offline core and database recovery

The separate GPL host utility lives in [tools/recover.py](https://github.com/Brinkhagen/dusk-for-wordpress/blob/4e486b53ac7563355f65002324bd388c66d5f183/plugins/dusk-doctor/tools/recover.py). Keep a reviewed copy and the release checksum outside the web root before an incident. It operates independently of PHP and never executes the source site. No web endpoint or automatic cutover is provided.

## Prepare a checkpoint

1. Use a disposable, isolated single-site clone. Pause web, cron, queues, schema changes and other writers. Verify an independent host backup including content, uploads, configuration, secrets and server rules. Check free space for multiple database copies. Use a trusted Linux host, Python 3.11+, matching mysql and mysqldump clients and a local dedicated database. The test matrix uses MySQL 8.4 and MariaDB 11.4 with the Ubuntu MySQL client. Use a separate account restricted to reading the source and creating and loading the new recovery schema. Never run as a web process.
2. Require an unmodified official core distribution matching the installed version and locale. Check it with wp core verify-checksums and investigate extra files before capture. The tool copies standard root files, wp-admin and wp-includes. It excludes wp-config.php, wp-content and custom root files. It cannot certify a compromised source. Use a clean distribution and independently verified data after a compromise.
3. Use a dedicated schema containing only WordPress InnoDB tables. No views, triggers, routines, events or cross-schema dependencies. Verify this with a DBA including objects hidden from your account. Database names use lowercase ASCII letters, digits and underscore and start with a letter. Keep client versions fixed. Provision a new absolute directory outside every served path, owned by the operator with mode 0700. Create its client.cnf with mode 0600 and only a [client] section containing connection settings. Do not pass passwords on the command line.
4. Run from a private shell. Replace sample paths and database names. Save the printed SHA-256 separately in trusted storage. Protect the vault with encrypted storage. The SQL file includes personal information and authentication data.

~~~sh
vault=/private/doctor/run01
python3 recover.py capture --private "$vault" --core /srv/verified-core --database example
python3 recover.py verify --private "$vault" --sha256 "$saved_digest"
~~~

## Restore and validate

Use a fresh schema name on an isolated host. Restore checks the manifest and every file before import. An exclusive vault lock prevents two Doctor operations from racing. An existing target schema, directory or mismatched confirmation stops the operation. Only use trusted archives produced by this utility.

~~~sh
python3 recover.py restore --private "$vault" --sha256 "$saved_digest" --database drill01 --confirm drill01
~~~

Require exit status zero and recovered-drill01/VERIFIED containing the saved digest. Core hashes, column metadata and a second database export must match. The comparison permits MySQL to repeat the character set already specified by a column collation. Row data must match byte for byte. On failure keep partial targets offline, check server logs privately and retry with new names. Never promote incomplete data. No command drops a database or replaces the running installation.

Copy the recovered site directory to an isolated staging root. Restore the matching trusted wp-content separately and create a fresh wp-config.php pointing only to the new schema with the original prefix. Keep outbound email, cron and external integrations disabled. Review permissions, salts, cache prefixes, domain mapping and server rules. Check wp core verify-checksums, wp db check, the home page, REST, admin login, sample posts, media, users, settings and Doctor checks. Inspect pending migrations before running any. Preserve the old root and database as a pair. Switch traffic only under a separately approved host procedure. Revert both together if checks fail. Securely retire temporary copies under your retention policy.

Failure codes identify the stage. DIGEST and INTEGRITY reject invalid snapshots. TARGET and EXISTS reject unsafe destinations. ROUNDTRIP indicates a different re-export. STOP includes lock contention, I/O, client failure and timeouts. Never bypass these checks. Package-only rollback and rescue.php are separate non-production tools documented in README.md.
