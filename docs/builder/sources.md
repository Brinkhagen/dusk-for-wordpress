# Research register

Research date: 2026-12-28. Supplementary primary-source and open-source research, not implementation or a dependency decision. All external version, service, license and compatibility claims must be rechecked before adopting dependencies. Do not copy upstream source or UI merely because it is available. Materially AI-assisted research; independent review pending.

| Reference | DUSK engineering implication |
|---|---|
| [Elementor website builder](https://elementor.com/resources/website-builder/) | Scope includes full-site visual design on WordPress; standalone CMS independence is DUSK's future separate goal. |
| [Elementor developer document format](https://developers.elementor.com/docs/data-structure/general-structure) and [widget element](https://developers.elementor.com/docs/data-structure/widget-element.html) | Documented structural concepts assist data-only migration analysis; DUSK defines own versioned schema and implementation. |
| [Elementor terms](https://elementor.com/terms/tos/) | Software and hosted services are separate; review actual authorized rights, assets and third-party notices. |
| [Elementor issue #38772](https://github.com/elementor/elementor/issues/38772) | One user-reported large-page delay and repeated container lookup hypothesis; not verified general behavior. Create synthetic deep/wide tree, lookup and load benchmarks. |
| [WordPress block editor performance](https://developer.wordpress.org/block-editor/explanations/architecture/performance/) | Existing ecosystem uses state subscription/render priority; profile and keep typing/selection responsive. |
| [Puck open-source React visual editor](https://github.com/puckeditor/puck) | Real modular component-driven editor reference; evaluate architecture and license, not a selected dependency. |
| [GrapesJS React integration](https://github.com/GrapesJS/react) | Example of separated canvas/editor shell; evaluate complexity and accessibility rather than copying UX. |
| [React hooks](https://react.dev/reference/react/hooks), [memo](https://react.dev/reference/react/memo), [useDeferredValue](https://react.dev/reference/react/useDeferredValue) | Use measured selector/render optimizations and scheduling; memoization is not a guarantee. |
| [web.dev optimize INP](https://web.dev/articles/optimize-inp/) | Diagnose input delays, long tasks and presentation delays; use real traces and matching workloads. |
| [MDN Web Workers](https://developer.mozilla.org/en-US/docs/Web/API/Web_Workers_API/Using_web_workers) | Move pure calculations, not DOM interactions, off main thread when profiling warrants it. |
| [MDN postMessage](https://developer.mozilla.org/en-US/docs/Web/API/Window/postMessage) | Validate origin, sender and message shape for cross-frame preview communication. |
| [WP REST endpoints](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/) and [authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/) | Explicit permission callbacks, server validation and correct nonce handling. |
| [WordPress common plugin issues](https://developer.wordpress.org/plugins/wordpress-org/common-issues/) and [directory detailed guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/) | Review escaping, licensing, human-readable source, external calls and publication gates. |
| [WP internationalization](https://developer.wordpress.org/apis/internationalization/) and [WP-CLI i18n](https://developer.wordpress.org/cli/commands/i18n/) | Native PHP/JS translations, extract POT and generate JSON; actual per-locale evidence. |
| [WCAG 2.2 dragging movements](https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements) | Include non-drag single-pointer and keyboard alternatives; manual accessibility test. |
| [OWASP file upload](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html) and [SSRF prevention](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html) | Layered upload and network boundaries; prove negative tests in owned fixtures. |

## Open research checkpoints

- Confirm clean compatible reference packages and actual rights, including source, asset, service and notice terms. No executing untrusted/mutated files or proprietary services without authorization.
- Prototype state and renderer alternatives against real workloads; determine build/runtime support, exact dependency versions and licenses. No performance gain asserted.
- Inventory advanced capability/user flows from authorized references, measure actual host/resource limits and identify external service blockers separately.
- Evaluate real themes, WordPress/DB/PHP matrix, device/accessibility and translations in isolated sites. No external runtime test performed for this planning change.
