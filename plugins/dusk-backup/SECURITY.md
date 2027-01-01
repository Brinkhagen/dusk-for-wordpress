# DUSK Backup security

Follow the [repository disclosure policy](../../SECURITY.md). Keep reports private and use synthetic reproduction data. Do not upload archives, keys, credentials, site contents or internal logs.

## Trust boundaries

- A backup is executable site code plus personal and secret data. Never use an untrusted source. Only authorize a digest independently obtained from the trusted operator. Remove authorization after transfer. A matching digest does not establish that the source is safe.
- PHP, the host operator and the private vault are one trust boundary. Use one outside-web-root directory per site or network, no public aliases or shared writers. A person controlling the key can authenticate changes. The recovery shell relies on operating-system access. Keep independent tested backups and preserve keys separately.
- Optional ZIP encryption leaves filenames and sizes visible. Database exports and restore staging can exist in plaintext within the private directory. Use disk encryption and inspect interrupted tasks before cleanup. Do not delete the vault key or working files of a live operation.
- Stop concurrent writes and isolate visitors during recovery. InnoDB snapshot isolation does not cover the file tree, nontransactional tables, schema changes or other connections. Recoverable exceptions trigger file rollback. Hard process exits, out-of-space errors and machine failure may require manual intervention. Do not assume one atomic transaction across SQL and files.
- Keep host access controls for staging active independently of WordPress. Protect static files, direct PHP entry points and alternate hostnames. WordPress hooks do not block all third-party network traffic. Do not use production API credentials or shared caches on staging.
- Remote transfers require trusted operator profiles. Keep secrets out of the web root and logs. Verify host identity and provider scopes. Never send live credentials using unencrypted FTP. Plain HTTP and FTP protocol tests use loopback and generated data only.

## Update and release policy

No custom update endpoint or automatic deployment. Distribution is restricted to reviewed test packages. Keep automatic updates disabled until directory slug ownership is confirmed. Verify a digest from an independent trusted channel. Checksums do not prove authorship. A third-party update channel would require pinned signature verification, version and identity checks, expiry, rollback prevention and owner authorization. No update signing keys are included.

## Host workers

Use a separate restricted account and encrypted storage for refresh tokens. Grant files are secrets. Protect them with filesystem permissions and keep them outside the site and vault. Avoid command-line secrets, shared logs and inherited credentials. Pin worker configuration and dedicate each alias to one provider and namespace. A compromised vault signing key can authorize transfers. Stop workers and revoke grants on suspected compromise. Never reuse an alias for a different destination. Require TLS or pinned host keys and disable plain FTP outside isolated tests. Read the [worker guide](docs/cloud.md) before enabling transfers.
