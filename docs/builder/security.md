# Security, privacy and source integrity

This is a threat model and acceptance plan, not an audit or certification. Follow [repository policy](../../AGENTS.md). Use only authorized references, static analysis for untrusted archives and independent functional implementation. Never upload supplied archives, private licensing terms, secrets or proprietary assets. Detect externally modified bootstrap, forged entitlement responses, unapproved destinations and disabled transport verification; quarantine and do not execute. Implement local functionality directly; no third-party service bypass. Review all dependencies and license notices, maintain SPDX/SBOM and dependency locks, provide human-readable build source and commands.

| Boundary | Required controls and negative tests |
|---|---|
| REST/AJAX | per-route permission callback, current user and object-level capability, nonce for cookie CSRF protection (not auth), strict types/ranges/size, bound DB, contextual escaping, rate limits; test anonymous, subscriber, cross-object, invalid nonce, role revoke, IDOR |
| Document | validated node/widget schema, no arbitrary code or unknown expression execution, bounded tree/depth, cycle/reference checks, allowlisted typed style props; reject hostile JSON, replay and stale revisions |
| Rendering | context-specific HTML/attr/URL/JS/CSS escaping; rich text allowlist; safe link schemes, no unsafe raw HTML by default; test stored XSS via text, dynamic fields, link/style, import and form |
| Preview frame | strict origin/source/session and schema for message bridge; private no-cache preview; no admin credentials passed to untrusted preview; test forged messages, XSS and public draft leak |
| Custom code | explicit high privilege (honor unfiltered_html/site policy), clear trust warning, review and opt-in; no PHP execution; separate preview handling, no executing untrusted uploads, no fake sandbox guarantees |
| Assets/XML/ZIP | private temporary names, MIME/signature/decode checks, size/pixel/depth/count/ratio limits, deny traversal, links, duplicate paths, executable files, unsafe SVG (reject or reviewed sanitizer); no remote fetch unless explicit; test malformed archives and cancellation |
| Outbound | local first; explicit provider consent, TLS verification, allowlisted destinations, redirect/IP/DNS SSRF controls, byte/time limits; deny loopback/private/link-local/metadata and arbitrary URL proxy; no hidden tracking, remote executable code or credentials in logs |
| Dynamic and cache | typed allowed fields, public projections and explicit user-specific cache keys; no private revisions, hidden metadata or cross-role/user values exposed; bounded query/pagination |
| Forms/commerce | server validation, spam/rate controls, restricted submission list/export, private uploads/retention, authorized notifications; WooCommerce existing APIs own payments and cart; no card data stored; no arbitrary email relay |
| Integration | versioned capability handshake; absent/revoked/failed provider safe; least scopes, never transfer drafts or user data to AI without explicit consent and preview |
| Storage/recovery | backup before destructive change/migration, revision checks, durable checkpoints; incomplete save or failed render retains live output, restore and rollback tested; no destructive uninstall by default |
| CI/build | pin dependencies and actions, no untrusted PR secrets, license/secret/vulnerability scans and verified artifact hash, separate build/prod credentials, reviewed release |

## Privacy

No compulsory SaaS account, tracking pixels, analytics or data sharing. Use local fonts/assets and local templates. Optional cloud/AI integrations opt-in with clear destination, purpose, scope, credentials, cost and revocation. Keep secrets server-side in reviewed configuration and redact logs; no provider secrets in editor JS, input archives or Git history. Define retention/delete/export and WordPress privacy integration for data owned by Builder. Document actual behavior, not universal compliance claims.

## Abuse and recovery gates

Create adversarial synthetic fixtures, never test against real customer or unauthorized sites. Cover privilege escalation, preview origin abuse, stored/reflected XSS, SQL injection, SSRF, unsafe import, ZIP bombs, malicious SVG, file deletion scope, concurrent editor conflict, failed autosave, disk full, missing dependency and uninstall. Use code review plus WordPress Plugin Check, PHPCS and static/dependency analysis; automated tests alone do not prove security. Independently attributable review, no unresolved high/critical exploitable findings, actual tested recovery and explicit maintainer approval before stable release. See [release plan](testing-release.md).
