# Performance engineering

Proposed targets, not measurements. Prioritize user-visible speed with same output and functionality. Do not claim Rust/WASM or a rewrite automatically improves speed; profile first. A real community report in [Elementor issue #38772](https://github.com/elementor/elementor/issues/38772) describes repeated container lookups correlating with severe large-page editor delays; this is one unverified report, not general prevalence. Test analogous synthetic lookup, rerender and nesting patterns.

## Benchmark protocol

Run on pinned WordPress/PHP/DB, theme, browser, OS, CPU allocation, RAM, network latency and cache state. Use equivalent independently authored pages, same assets and features, with authorized reference on isolated test installation if clean and permission allows; otherwise compare DUSK baseline versions only. No modified reference execution. Capture cold/warm runs, repeated samples (at least 15 for early comparison; report sample size and dispersion), p50/p95/p99, raw traces, heap and browser version. Separate editor and public frontend; measure low-power mobile and ordinary desktop; never report arbitrary percentage improvements.

| Fixture | Workload |
|---|---|
| Small | 30 nodes, 1 responsive layout, 5 images |
| Business | 250 nodes, reusable components, global tokens, forms, dynamic query |
| Large | 1,000 nested nodes, globals, 50 component references, many media; bounded depth |
| Stress | 3,000 nodes, repeated move/undo, high history pressure and slow network; document supported limits |

Scenarios: cold load until first editable selection, warm reopen, typing, property slider, drag 50 nodes, duplicate subtree, global token update, search widget list, scroll outline, breakpoint switch, autosave and server conflict, 100 edits/undo, reload/recovery, idle 10 min, navigate between documents. Record long tasks, input-to-next-paint proxy, dropped frames, DOM nodes, heap after GC observation, network requests/bytes, server p95/memory/queries, asset size and frontend CWV lab results. Profile public SSR and no-JS static widget rendering; no forced editor bundle on public page.

## Initial candidate budgets (review after measurement)

| Metric | Proposed target |
|---|---|
| UI responsiveness | p95 common typing/select/move <=100 ms on business desktop fixture; clear progress on expensive tasks |
| Main thread | avoid >50 ms tasks in steady-state interactions; measure all exceptions |
| Normal editor | interactive <=3 s warm on defined reference desktop; cold/large separately reported |
| Public site | LCP <=2.5 s, INP <=200 ms, CLS <=0.1 p75 field targets; lab proxy clearly labeled |
| Browser heap | no unbounded growth across repeated open/edit/close; quantify baseline and retained objects |
| Payloads | only per-widget public assets; initial editor gzip/brotli and per-route budget set after baseline |
| Server | bounded queries, streaming/paged imports and no full database scan on normal edits; report PHP peak and p95 |

Aspirational stretch goal: lower editor load, heap and JS payload versus equivalent clean reference where tested. Do not advertise 50% reduction or 60 FPS until measured. Very large documents may require intentional virtualization/degradation; never hide content or silently truncate.

## Optimization implementation

- Normalize nodes and cache parent/child/dependency lookup by revision. Invalidate affected entries only. Observe selector subscriptions and render counts; memoize only proven hot paths. Avoid quadratic tree traversal, repeated JSON serialization and deep clone per pointer event.
- Track drag state in isolated ephemeral store with requestAnimationFrame; apply final command once; use compositor-friendly transforms where appropriate, avoid layout read/write thrash. Batch measurement and separate critical typing/selection from deferrable expensive view updates. React memo/deferred work are tools, not guarantees; use Profiler.
- Window the navigator and large widget list, preserving keyboard focus, screen-reader semantics and item identity. Canvas virtualization only if proof that geometry/selection/preview fidelity remains correct. Use viewport gating for offscreen expensive previews rather than deleting editable data.
- Split editor chunks by functionality; load heavy inspector/widget libraries on demand. Preload only measured bottlenecks. WP enqueue handles and per-widget dependency graph; compiled public HTML/CSS and minimal JS. Cache generated assets by document/layout/theme/version; invalidate exact dependencies. No render-blocking external fonts; use local licensed fonts.
- Use Web Workers for pure expensive parsing, dependency search/indexing, schema validation assistance, CSS compilation or import analysis only after profiling; cannot access DOM directly, so avoid moving layout work blindly. Versioned message contract, request ID, cancellation, stale response drop, structured clone/transfer costs measured, fail-safe main-thread bounded fallback. Never put secrets into worker payloads.
- Consider Rust-to-WASM only for measured CPU-bound pure functions where TS optimizations insufficient. Prototype throughput, memory, JS/WASM boundary, startup and portability before ADR; ship optional artifact with source/build instructions and license, no runtime requirement. PHP backend remains WordPress-compatible; no Go/Node/Rust daemon for normal plugin.
- Network: smallest validated draft patch, debounced autosave, cancellation, indexed lookup and bounded pagination, no polling when idle or hidden, explicit retry caps. Server authorization and revision integrity never traded for speed.

Record trace path, before/after metrics, regression tests and tradeoffs per optimization. Regression gate relative to measured pinned baseline; update budgets only through reviewed rationale. See [testing](testing-release.md) and [sources](sources.md).
