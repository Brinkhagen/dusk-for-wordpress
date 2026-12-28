# Changelog

## 1.0.0 · unreleased

Issue #11. Includes modified GPL query and environment diagnostics credited in NOTICE, request-scoped theme selection, multisite data isolation and local ecosystem adapters. Adds local health checks, bounded event recording, one-request query sampling, an optional admin-only probe, update observations, a CLI emergency hold, controlled staging package rollback, grouped email, a REST report and WP-CLI commands. The redesigned dashboard includes a health ring, an interactive seven-day chart of the latest 300 events, a system summary, grouped navigation, a collapsible mobile menu and light, dark and system controls. Approval for publication is pending.

- Fixed mobile focus loss and keyboard form submission, removed a duplicate main landmark and clarified spoken chart and update results. Documented companion limitations.

- Added a separate Linux host utility for verified core and database restoration to new targets. Added contention, tamper, failed bootstrap, theme restore and concurrent journal tests.
- Bound probe grants to the active plugin list, checked loaded entry files and parent themes, added server-side deletion confirmation and bounded fatal writes.
- Serialized staging rescue and rollback with the WordPress upgrader lock. Blocked duplicate pending backup requests and checked queue responses.
- Expanded German localization and keyboard, long-label, RTL and integration coverage.
