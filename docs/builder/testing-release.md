# Codex implementation sequence and release gates

Status: not started; this specifies work, not completion. Track [issue #21](https://github.com/Brinkhagen/dusk-for-wordpress/issues/21). Work on one scoped feature branch based on current main after maintainer authorizes implementation. Do not fork ongoing Backup/Doctor branches or alter unrelated plugins. Build real complete vertical slices, not placeholder menus. Continue independent work when external provider access is blocked; report actual blockers, never label untested results as complete.

## Sequence (each slice includes tests and docs)

1. **Discovery and contracts:** inventory private reference module/features, source provenance and untrusted input handling; lock WP/PHP/DB target, compare clean authorized fixture where possible, record feature and service classifications. Document architecture ADR, storage/validation, dependency and branding decisions.
2. **Foundation and vertical slice:** independent plugin activation (no Elementor required), editor/REST typed document, capability, revision/preview/publish, simple accessible text/container/image and server renderer; verify save, conflict, private scope, actual page output, deterministic build.
3. **Editor depth:** nested drag/keyboard commands, navigator, responsive controls, styles, undo/redo, autosave, recovery, asset lifecycle. Large-doc benchmark before and after each meaningful optimization.
4. **Design and whole-site templates:** original widgets, reusable component tokens, templates, route rules, dynamic data/loops, conditional display, theme fallback and import/export with loss report.
5. **Advanced local features:** forms, popups, navigation, motion, custom-code controlled role, WooCommerce interoperability, optional DUSK integrations and API/SDK; track each item individually. No feature gate or dependency on third-party entitlement.
6. **Hardening and release:** complete parity matrix, actual benchmarks, malicious input/upgrade/recovery tests, translation/accessibility reviews, WordPress.org rules, reproducible artifact and independent security/code review. Resolve blocking issues; if external services/test access missing, mark those as blocked and don't overstate coverage.

## CI test matrix

- PHP versions and supported WordPress releases selected from clean manifest and official support; test agreed min/latest with MySQL and MariaDB, multisite and representative single site, different themes and optional WooCommerce. Record exact versions, environment and supported limits; no unverified version claim.
- Unit/property tests for tree/commands/serialization/schema/migrations/styles/history; shared fixtures verify PHP/TS semantic conformance. PHPStan, PHPCS WordPress standards, PHPUnit, TypeScript strict, lint, Vitest or equivalent; no blanket warning suppressions. Verify asset versions, deterministic build, source and notices.
- Playwright actual installed editor: build, save, reopen, undo, publish, responsive, permissions, theme rules, form submission, optional plugins absent/present, migration, error recovery; Chromium/Firefox/WebKit where supported and representative device; screenshot/trace on failure. Axe + manual keyboard/screen-reader review, RTL and localization checks. No dummy data in release screenshots other than clear synthetic demo content.
- Integration/recovery: cold install, deactivate/reactivate, upgrade prior candidate, failed migration, concurrency, stale/save, backup/restore, uninstall no data loss by default, corrupt input, network/provider outage, capability/CSRF/XSS/SSRF/ZIP/security negative tests. Test multi-user and slow network; isolate filesystem and DB.
- [Performance](performance.md): reference fixture results, p50/p95/p99, raw traces, compare matched workload and correct output; fail scoped regression budget; record no reference benchmark if clean source unavailable.

## Release artifacts and gates

| Item | Required evidence |
|---|---|
| Functional | full per-widget/control parity matrix with pass/blocked/unsupported and test links; independent DUSK UI |
| Safety | reviewed source/provenance, dependency lock/SBOM/notices, secure transport, no hidden tracking or unauthorized service calls; negative tests and independent review |
| Compatibility | actual exact version matrix, supported host limits, install/upgrade/uninstall |
| UX | actual browser screenshots, original logo/links, keyboard/RTL, accessibility review, complete EN + reviewed DE; actual coverage other locales |
| Speed | reproducible benchmark and comparison methodology; measured results not unsupported percentages |
| Package | single dusk-builder ZIP, no reference archives/secrets, compiled assets, human-readable source and reproducible build instructions; readme.txt, version/changelog, license/NOTICE, checksums; WordPress Plugin Check findings disposition |
| Authorization | exact head green CI, reviewed diff, stable version only after all scoped gates; no merge or publication without maintainer approval |

Record actual commands, exit codes, test counts, failed/skipped cases, commit SHA, CI run, package digest, browser screenshots and limits in QA.md, coverage.md and RELEASE.md. Report distinction implementation vs tested vs approved vs released. A release candidate is not 1.0 production-ready if scoped critical gaps remain. No automatic release to GitHub or WordPress.org. See [repository rules](../../AGENTS.md).
