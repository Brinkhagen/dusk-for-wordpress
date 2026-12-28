# Architecture and data contracts

Proposed, not implemented. Choose the most maintainable approach after source/license and feature inventory. Preserve the existing project's rules; do not use a textual namespace rewrite or disguise a copied interface. WordPress-specific PHP stays at the platform edge; document semantics are project-owned.

## Module boundaries

```mermaid
flowchart TD
  Editor[React and TypeScript editor] --> Engine[Portable document and command engine]
  Engine --> Ports[Typed platform ports]
  Ports --> WP[WordPress PHP adapter and REST]
  WP --> Store[WordPress content and revision data]
  WP --> Render[Published server renderer]
  Editor --> Preview[Isolated preview and validated messages]
  Engine --> Future[Future DUSK CMS adapter]
```

- Portable TS package: versioned document schema, tree commands, operation validation, responsive/style resolution, reference indexing, typed widget metadata, deterministic serializers and test fixtures. No WP globals in pure engine. Server is authoritative for persisted validation and authorization; use a shared JSON Schema or generated types plus independent PHP validation and conformance tests. Never assume client checks protect data.
- WordPress adapter: document repository using WP post/revision APIs, registered typed metadata (private unless explicitly scoped), REST endpoints and object-level access, media queries, theme routing, dynamic tags, forms and WooCommerce opt-in adapters. Use WordPress supported APIs and bounded queries; decide custom tables only for demonstrated use cases (e.g. form submissions), use migrations and indexed keys. Avoid direct serialized string updates and broad global hooks.
- Rendering: trusted component registry with server-side renderers, escaped HTML and controlled CSS token generation, assets declared per widget; no editor runtime required for static public pages. Preview and public renderer use same validated document semantics; preview is private and not publicly cached. No arbitrary uploaded PHP. Optional frontend interactive widgets load only requisite runtime assets.
- UI: editor state segmented from document, selection, sidebar/inspector, history, viewport and network jobs. Separate pure commands from side effects; normalized ID-indexed tree plus parent/order index, memoized selectors, batch structural changes. Avoid duplicated tree clones and repeated full-tree search.
- Integration ports: content CRUD/revisions, media, dynamic fields, permissions, route selection, template repository, asset registry, forms, commerce, translations and optional AI calls. Provide WordPress implementation now; native DUSK CMS adapter later against explicit versioned contracts, not wp_posts or PHP globals. Maintain ownership of canonical content and secure import/export.

## Illustrative document format (new contract, not upstream schema)

```json
{
  "schemaVersion": 1,
  "documentId": "doc-example",
  "revision": 7,
  "locale": "en-US",
  "rootIds": ["section-1"],
  "nodes": {
    "section-1": {
      "id": "section-1",
      "type": "container",
      "typeVersion": 1,
      "props": {"layout": "grid"},
      "styles": {"base": {"gapToken": "space-4"}},
      "children": ["text-1"]
    },
    "text-1": {
      "id": "text-1",
      "type": "text",
      "typeVersion": 1,
      "props": {"text": "Example"},
      "styles": {},
      "children": []
    }
  }
}
```

Define exact property types, widget schema version, responsive overrides and immutable stable IDs. Validate all references, unique parent, allowed children, no cycles/orphans, max depth/count/bytes and bounded dynamic queries; limits explicit and tested against reference workload. Stable token names (spacing, color, typography), component instances reference versioned template with overrides and dependency graph; prevent cycles. Changes to component/template versions have impact preview and rollback, not automatic rewriting of every document. Migrate by explicit versioned functions, backup original and sample conformance; fail safely on unknown newer schema. Unknown imported widget becomes inert placeholder in *migration review* with loss report, not a published fake widget or executed code.

## Save/publish and history

- Intent commands insert/move/remove/update/duplicate with allowed target validation; structural changes are atomic; inverse operations and bounded transaction history with selection restoration, coalesce typing/drag updates. Serialize only on meaningful commit, not every pointer move. Undo/redo must survive nested nodes and component refs.
- Editor loads exact base revision, capability set and bounded data. Autosave throttled/debounced with max wait; cancellation/AbortController for stale requests. Prefer patch or incremental draft transport only after server validation with full document reconstruction. Server accepts compare-and-swap expected revision (implementation choose valid WP locking/transaction strategy and prove it); stale save returns conflict with unsaved edits preserved. No blind last-write-wins. Idempotency token for retries and publication; recheck current capabilities.
- Private autosaves and previews; publish validates schema, dependencies, assets, route conflicts and permissions, creates revision and switches live pointer/invalidates exact cache. Atomic visibility required; document WordPress transaction limitations and recovery. No partial public HTML or private content leak. Restore prior revision and compiled assets; retain previous verified artifact; no unexplained data deletion on uninstall.
- Local unsaved recovery only when approved by privacy design (same user/site scope, expiration/clear, no secrets), warn on navigation; offline edit state not a public offline sync promise. Two browser tabs, slow network, conflict, failed storage and reload tested.

## Canvas boundary

Use scoped preview or isolated frame; avoid injecting untrusted HTML or scripts into admin. If frame uses postMessage, fixed expected origin/source, nonce/session binding, explicit versioned message shapes, reject unsolicited messages and size/rate-limit; use least privileges/sandbox, never trust iframe as sole isolation proof. No sensitive tokens in preview scripts; custom code preview constrained, explicit trusted roles and off by default. Keep drag pointer fast, final move commit on drop; keyboard and single-pointer alternatives use same command. Avoid iframe full reload on every edit.

## Template resolution and assets

Deterministic priority: specific route/context rules then general rule then theme fallback; detect conflicting equal-priority rules, never override admin/REST/auth flows. Review include/exclude conditions, archive, single, search, 404, header/footer, commerce template targets; cache key includes relevant locale, theme, document revision and rule generation. Dynamic content is typed and permission-resolved; private/role-specific values never shared in public cache. Query limits, pagination and no arbitrary SQL. CSS generation uses strict property registry and stable scoped selectors; compile by revision, immutable files, garbage collection only unreferenced assets, purge on activation rollback. Provide fallback for unavailable optional plugin.

## Decisions before implementation

Lock supported WP/PHP/DB and node build tools; choose state library only after profiling, use existing WP packages where appropriate, avoid bundling duplicate React runtime where compatible; prove worker asset loading and WordPress plugin hosting/subdirectory compatibility. Record ADRs for storage, concurrency, renderer, drag/drop toolkit, sanitization and portable package. No premature WASM, microservices or runtime build server. See [performance](performance.md) and [security](security.md).
