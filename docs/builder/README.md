# DUSK Builder engineering specification

Research and implementation handoff, 2026-12-28. Planning only: no code, release or runtime evidence. [Product](../products/dusk-builder.md), [issue #21](https://github.com/Brinkhagen/dusk-for-wordpress/issues/21), [repository rules](../../AGENTS.md). Follow this blueprint and update actual evidence as work progresses.

## Final product direction

Ship one independently installable WordPress plugin with comparable local visual-builder capabilities to both core and advanced reference products; there is no Lite/Pro distinction. Implement independently against behavior and documented interfaces, not source similarity, proprietary UI or private licensed assets. Static inventory of authorized reference archives is useful; do not execute modified/untrusted packages or reproduce license emulation, unauthorized remote access or unsafe network settings. Never commit archives or private agreements. If using independently licensed dependencies, preserve required attribution and review their provenance. The native DUSK CMS implementation remains separate; share project-owned portable contracts and verified components only after review.

### What Codex must read before coding

1. [Architecture and contracts](architecture.md): document, revision, editor, rendering, adapter, history and jobs.
2. [Capability matrix](capabilities.md): complete feature inventory, parity fixtures and external-service policy.
3. [Performance plan](performance.md): targets, profiling, benchmark workloads and budgets.
4. [Security and privacy](security.md): trust boundaries, threat tests and supply chain.
5. [Original UI and localization](experience.md): design, accessibility and multilingual standards.
6. [Implementation and release gates](testing-release.md): vertical slices, test matrix, evidence and release.
7. [Research register](sources.md): primary documentation, real OSS examples, community issue and open risks.

## Execution rules

- Start by examining the repository, exact archive digests and manifest versions, dependency graph, feature availability, reference-specific external dependencies and DUSK brand source. Keep private files out of GitHub. Resolve unclear permissions before reuse.
- Construct a feature-by-feature matrix before implementation; update status per capability (inventory, planned, implemented, tested, blocked, unsupported). Never equate presence of a PHP file with a working feature. Build complete vertical slices without placeholder UI or needless scaffolding. Adapt existing independently owned DUSK components only if justified.
- PHP/WordPress adapter + strict TypeScript editor + React where appropriate is the proposed baseline. Build tooling Node only; no Node process, Go service, Rust runtime or external SaaS required by installed plugin. Performance work must be measured, not language marketing.
- Honor WordPress admin/site locale, canonical asset branding and product metadata. Link website https://duskcms.org/ and public repository https://github.com/Brinkhagen/dusk-for-wordpress. Check links/branding against canonical repo and site before publishing.
- One issue and scoped PR; no changes to other plugins, no publication or merge without maintainer authorization. Report genuine blockers but continue all independent permitted work. Do not declare feature-complete without tested evidence. Do not remove required notices, hide provenance or bypass external service controls.
- Deliver single slug dusk-builder, reviewed source, compiled assets, license notices, test results, README/readme.txt, screenshots from installed UI, changelog, deterministic ZIP and checksum. 1.0.0 only after gates; intermediate builds clearly labeled test candidates. No arbitrary live website access.

Scope boundaries: native CMS or standalone hosting service is not part of this WordPress implementation. Native app contract can be proposed for future DUSK CMS Step 09 (visual builder) in [the separate CMS repository](https://github.com/Brinkhagen/dusk-cms). Do not alter its active plan.
