# External prerequisites and operator guide

Provider acceptance is deferred. Never publish application secrets, grants, backup keys, configuration files or customer data. No external storage is mandatory. The WordPress ZIP does not launch a shell or store OAuth credentials. The separate recovery kit contains the Python 3.11+ tools. Extract it outside all public paths. Restrict its owner and permissions. Review [security boundaries](../SECURITY.md).

## Connection editor

From Storage & system choose a provider. Run the displayed command from the recovery kit on a trusted workstation with Python 3.11+ and Tk, using a dedicated private directory outside the site and vault. For example, `python3 configure.py /private/profiles --provider drive --lang en`. Use de for German. Use a new lower-case alias starting with a letter, a single folder name and the provider settings below. OAuth launches the browser. S3-compatible and Azure profiles require rclone. The editor tests listing before saving the profile. A failed connection may leave a grant. Revoke unused grants with the provider.

Profile JSON and grant files contain plaintext secrets. Use an encrypted disk, directory mode 0700 or restrictive Windows ACLs and a secure channel to provision the worker. Never send these files to WordPress. Run `python3 configure.py /private/profiles --worker example --vault /private/vault` on the host for each scheduled invocation. Replace example with your alias. Stop the worker before changing settings. Use a fresh alias for an account change. Check the first upload, verify it and rehearse recovery before trusting a destination.

A self-hosted S3-compatible service or WebDAV server provides an independent destination without a DUSK account. File server remotes use the existing rclone workflow.

## Host worker and dashboard

Use a dedicated encrypted vault and separate remote namespace for each site. Enable encryption before sending the first archive. Set up one operator-owned command per destination using the examples below. Run the exact dispatch command once to register the destination, then regularly with the host scheduler, e.g. every minute. Run only one process at a time for the same vault. Use the same OS identity and local filesystem as the backup process. Keep a private local copy of auth.key and the encryption password outside the destination.

Open Storage & system. The worker advertises its alias, item IDs and last result. Select an encrypted local ZIP to send. Verify checks a remote pair by downloading it. Fetch recreates a missing local pair without applying it to WordPress. An existing pair cannot be overwritten. Listing two filenames does not prove validity. Verification uses authenticated catalog data and SHA-256. A fresh-site import from a different vault needs the original key or the separate trusted import workflow.

The host binds a single alias to one configured destination. Use a new alias for any change of provider, account or endpoint. The worker accepts only a signed push, verify or fetch operation, checks the current nonce, takes the vault lock and rejects expired or replayed requests. One operation can wait per destination. Stale workers cannot accept new jobs after an hour. Requests expire after a day. Restart a stopped worker with the same configuration. If a signed request is invalid, preserve the records for investigation before operator cleanup. Background transfers can block new local work while the lock is held. Do not mix shell transfers with ongoing writes. Shell deletion and rotation have separate confirmation requirements.

## Google Drive, Dropbox and OneDrive

Register a native client with the provider. Use the loopback redirect `http://127.0.0.1:53687/callback` with authorization code and PKCE. Use a new directory with mode 0700 or equivalent Windows ACL for grants. Supply DUSK_CLIENT_ID and, where required, DUSK_CLIENT_SECRET via the host's secret manager. Keep the grant file, client secrets and refresh tokens out of every site, repository, archive and backup directory.

| CLI name | Account prerequisites | Storage scope |
|---|---|---|
| drive | Google desktop client, Drive API enabled, approved account and consent | drive.appdata, hidden application data |
| dropbox | Dropbox app with app-folder access, registered redirect, offline consent, file metadata read and content read/write | Application folder, namespaced objects |
| onedrive | Microsoft native-client registration accepting the common tenant authority, delegated Files.ReadWrite.AppFolder and offline_access | OneDrive application root |

Run connect interactively on the workstation where the browser is running. The local callback accepts a single state-bound grant. Move the protected grant to the server through an authorized secure channel if necessary. Reuse the same client configuration there. Do not run multiple workers against one grant. For example, with Google Drive, substitute your own paths and namespace.

```sh
python3 cloud.py drive connect /private/grants/site
python3 cloud.py drive list /private/grants/site --namespace example
python3 cloud.py drive dispatch /private/grants/site --namespace example --vault /private/vault --worker drive-main
python3 cloud.py drive replicate /private/grants/site --namespace example --vault /private/vault --profile PROFILE_ID
python3 cloud.py drive verify /private/grants/site --namespace example --vault /private/vault --archive ID
```

Replace drive with dropbox or onedrive. Use push, fetch or delete in place of verify. Deletion requires --confirm ID. To rotate scheduled copies use --keep N --confirm drive:example on replicate. Skip --profile for the default schedule. When disconnecting, stop the worker and revoke access in the provider account. The forget command with --confirm PROVIDER removes only the local grant. It cannot revoke provider access. Provider revocation, actual quota and tenant policy, MFA, application review and long-lived refresh behavior need real-account testing.

Protocol references include [Google OAuth](https://developers.google.com/identity/protocols/oauth2/native-app), [Drive uploads](https://developers.google.com/workspace/drive/api/guides/manage-uploads), [Dropbox OAuth](https://developers.dropbox.com/oauth-guide), [Dropbox uploads](https://developers.dropbox.com/dbx-performance-guide), [Microsoft OAuth](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow) and [Graph uploads](https://learn.microsoft.com/en-us/graph/api/driveitem-createuploadsession?view=graph-rest-1.0).

## Azure Blob Storage

Use a dedicated public Azure Storage account with Shared Key access and a pre-created private container. The account key grants broad access. Keep it in the private operator profile, separate from the vault and WordPress. If organizational policy forbids Shared Key, do not enable it for this integration. Managed identities, SAS and sovereign endpoints are outside this profile.

Choose Azure Blob Storage in Storage & system. In the private editor supply the account name, base64 account key, container and a unique folder. Use a new alias for a different account. The worker derives the HTTPS host from the account name. For CLI inventory inject DUSK_AZURE_ACCOUNT and DUSK_AZURE_KEY through a protected process environment and run `python3 objectstore.py azure list container folder`. Do not set emulator overrides on a real worker.

## Reproducing local object storage checks

With PHP ZIP, Python 3.11+, OpenSSL, Node, rclone and a separate Azurite 3.38.0 installation, set AZURITE_BLOB_JS to the absolute path of azurite/dist/src/blob/main.js. Run `python3 tests/objects.py` from this directory. The harness binds temporary HTTPS services to loopback, uses generated credentials and removes disposable data. The AWS preset uses path addressing on a dotted test bucket. No real IAM policy, regional redirect, lifecycle, Shared Key policy or provider quota is exercised.

## S3-compatible object stores

Install [rclone with S3 support](https://rclone.org/s3/). Provision the bucket beforehand. The account needs list, read and write permissions scoped to the intended prefix. Allow deletion only for operator-approved cleanup. Use credentials for the S3-compatible API, including HMAC interoperability credentials for Google Cloud Storage. Obtain the actual HTTPS endpoint and region from the provider account. Use the provider's required virtual-host or path addressing mode. No endpoint is selected by WordPress.

| CLI name | Target |
|---|---|
| aws | Amazon S3 |
| r2 | Cloudflare R2 |
| spaces | DigitalOcean Spaces |
| dreamobjects | DreamObjects |
| gcs | Google Cloud Storage |
| wasabi | Wasabi |
| b2 | Backblaze B2 S3 API |
| vultr | Vultr Object Storage |
| s3 | Other compatible endpoint |

Supply DUSK_S3_ENDPOINT, DUSK_S3_REGION, DUSK_S3_KEY and DUSK_S3_SECRET in the worker environment. Optional settings include DUSK_S3_SESSION_TOKEN, DUSK_S3_CA_CERT and DUSK_S3_VIRTUAL_HOST=1. Use a trusted CA. Never disable TLS verification.

```sh
python3 objectstore.py aws list BUCKET site
python3 objectstore.py aws dispatch BUCKET site --vault /private/vault --worker object-main
python3 objectstore.py aws replicate BUCKET site --vault /private/vault --keep 7 --confirm aws:BUCKET/site
python3 objectstore.py aws verify BUCKET site --vault /private/vault --archive ID
```

Other actions are push, fetch and delete. Confirm deletion by repeating the ID with --confirm. A local S3 server can exercise signed requests and TLS but cannot validate each vendor's IAM, lifecycle policies, versioning, multipart limits or pricing.

## Other storage and deferred access

For an operator-configured SFTP, FTPS, WebDAV or other rclone remote, run `python3 storage.py dispatch /private/vault remote:backups/site --worker offsite`. Pin SSH host keys or require trusted TLS. Plain FTP exposes transport credentials. Keep it confined to isolated testing. See [replication procedures](operations.md). Replication uses the latest encrypted scheduled snapshot of the selected profile, with full readback before rotation. It is not a continuous bidirectional sync.

The upstream vendor's account-bound cloud service is separate from the documented protocols above. No service entitlement, compatible API contract or authorized test environment was supplied. It is not connected or emulated as a working commercial account. No upstream license or customer credentials are used.

## Dashboard account management

For supervised operation run accounts.py instead of a competing dispatch worker. The host chooses each alias and secret outside WordPress. For example, provision a private offsite.json containing alias offsite, provider drive, namespace site, client (registered client ID) and optional secret. Register the exact HTTPS dashboard callback with the provider. Run once and schedule regularly, using the same profile directory and vault each time.

```sh
python3 accounts.py /private/profiles offsite /private/vault --redirect 'https://example.org/wp-admin/admin.php?page=dusk-backup'
```

Open Storage & system, authorize in the same browser session and wait for the worker. Use pause and enable to control the profile. Disconnect removes the local OAuth grant. Revoke at the provider separately. Suppress callback query logging and protect temporary requests. Keep pending state and upload checkpoints private. A new consent invalidates earlier session bindings. Clean obsolete checkpoints only with workers stopped. A failed transfer can be retried against the same immutable source. The server may expire an upload session or lose an acknowledgement. Verify the remote pair before any retry or cleanup. This procedure also supports dropbox and onedrive. For preconfigured object storage profiles omit --redirect. Host provisioning and provider registration remain separate from WordPress.
