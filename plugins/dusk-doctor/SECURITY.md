# Security and privacy

Follow the repository SECURITY.md for confidential reporting. Never attach credentials, customer exports, site archives or raw logs to public issues.

This staging build uses a per-site journal. Only event keys, timestamps, component identifiers and numeric metrics are intended for storage. PHP and WordPress may have their own logging policies. The plugin cannot redact server logs. Protect the database and diagnostic exports. No message bodies, stack arguments, user names, browser URLs or SQL text belong in the journal.

Test the optional MU helper on disposable, non-production single sites only. Remove it manually after testing, before deactivation or uninstall. It has no separate web entry point. The login-bound ticket is checked before normal plugin loading, followed by core authentication, capability and nonce checks at dispatch. Audit early bootstrap interactions, object cache races, session revocation and newly installed plugins before expanding coverage. Site checks use safe HTTP requests with redirects disabled. A trusted host operator can change the active plugin list on a non-production single site with the CLI rescue tool. A separate CLI-only package checkpoint requires an operator-provided private path, saved digest and explicit restore confirmation. Keep operators and concurrent writers out during moves. Private snapshots contain executable code and can contain sensitive data. Never place them under a web root. No AI execution is enabled.

Known limits include missing early fatal errors, synchronous journal writes during error handling, best-effort retention dependent on cron, possible concurrent alert duplication and no guarantees of rollback. Do not rely on this preview for incident response.
