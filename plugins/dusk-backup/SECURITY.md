# Security and update policy

Report suspected vulnerabilities privately to the repository owner. Include a synthetic reproduction, environment and affected version. Do not post archives, credentials or customer information in public issues.

The local process, its private directory and host account form one trust boundary. Keep one directory per site, inaccessible through aliases, HTTP, untrusted users, links and network shares. An attacker who controls the vault key can authenticate changes. HMAC-SHA-256 covers catalog metadata including the ZIP digest. SHA-256 per-entry hashes are checked by streaming each member. Encrypted ZIP filenames and sizes remain visible. Intermediate row files are plaintext in the private directory. Use encrypted disks and inspect interrupted tasks for leftover data.

Do not copy arbitrary ZIPs into the directory. Recovery uses only an authenticated local catalog. No downloaded executable, remote update endpoint or inbound archive upload is enabled. Do not run during simultaneous writes, upgrades or plugin changes. A crash can leave a partial restore. Keep an independent tested backup and stop writes before manual rollback. Do not assume transactional consistency across files and tables.

The development header blocks automatic directory substitution. Remove the development update override only after confirming slug ownership for a directory release. Future independent updates require a pinned public verification key, signed metadata binding package digest, version, slug and expiry, rollback prevention, safe HTTPS transport and explicit approval. Current checksums detect differences only when compared with an independently trusted digest. No signature or automatic updater is shipped.
