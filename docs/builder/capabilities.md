# Capability inventory and parity gates

Planning matrix; all rows NOT_TESTED. The private Core/Pro references are useful as a behavior inventory, not as code or UI to copy. Inventory each archive module, public interface, dependencies, supported versions and external service separately; document function inputs/outputs, user journeys, edge conditions, existing data exports and reproducible expected behavior. No archive or proprietary screenshots in GitHub. Expand matrix to individual widgets and controls before coding. Similar functionality does not require identical implementation or interface.

| Family | Required comparable local capabilities | Acceptance evidence |
|---|---|---|
| Editor | drag/drop, nested flex/grid, tree, inline text, selection, clipboard, duplicate, responsive canvas, undo/redo, history, shortcuts, autosave | keyboard and pointer equivalent; reload, conflicts, large documents |
| Content widgets | headings, rich text, images/media, buttons, icons, dividers, tabs, accordions, carousels, lists, counters, pricing, video and supported interactive widgets | individual fixture for editor controls, responsive/rendered output and sanitized data |
| Design system | tokens, global typography/colors, spacing, reusable components, custom breakpoints, responsive overrides, states, global styles | token update impact, component version pinning, deterministic frontend |
| Site templates | headers/footers, single/archive, search/404, routing rules and condition priority | preview, theme fallback, conflicting rules, private/public scope |
| Templates/library | local save, import/export, portable media, reuse and preview | verified schema, loss report, safe import, no cloud dependence |
| Dynamic data | post/media/site metadata, structured fields, queries, loops/pagination, sorting/filtering | field-level grants, no sensitive data, deterministic cache separation |
| Forms | field types, validation, conditional logic, submission handling, notifications, spam controls and accessible errors | abuse limits, private records, retention, optional DUSK Forms adapter; no duplicated core ownership |
| Popups/overlays | trigger and condition engine, dismissal, frequency, keyboard, reduced motion | focus, escape, no marketing scripting by default, privacy |
| Navigation | responsive menus, anchors, nested/mega menus, off-canvas controls | keyboard/touch, accessible disclosure, no focus trap outside modal |
| Motion | transitions, sticky, scroll behavior, animation | prefers-reduced-motion, no main-thread animation loops |
| Commerce | optional WooCommerce templates/product loops, cart/menu/widget and supported checkout integrations | native WooCommerce authorization/payment/rendering; no stored payment secrets; shop works without Builder |
| Extension SDK | versioned widget/property schemas and asset declarations | dependency conflict, unknown schema, safe defaults, explicit capability checks |
| Role management | granular edit/design/publish/template/custom-code grants | role transition and object scope, no admin-only shortcut |
| Advanced code | constrained custom CSS, optional trusted custom HTML/JS | no arbitrary PHP, explicit high privilege, review, safe preview, ownership |
| Integrations | DUSK Fields, Forms, AI Bridge optional; integration discovery and version negotiation | absent, incompatible, revoked and error cases; no forced calls |
| Migration | explicitly authorized exported layout/JSON importer, unsupported type report | dry-run, draft only, stable mapping, safe asset import and no arbitrary callbacks |

## External services are not local software

Classify every feature as local, authorized external integration, independent replacement, unsupported or pending. Premium templates, cloud libraries, AI credits, remote APIs and service entitlements are not automatically granted by software source rights. Build original local templates and assets; optional provider credentials supplied through secure settings and used only with explicit grants. No emulated activation, unauthorized remote calls or copied paid library; never execute modified references. Do not mark service-dependent features as parity achieved merely because a local button exists.

## Migration and compatibility

Use documented authorized export schemas as input. Preserve supported text, layout geometry, style tokens, media and responsive rules; unsupported widgets/dynamic queries/manual content must remain in explicit inert private review with source ID and reason. No promise of automatic migration of all third-party widgets or exact visual match. Do not run original shortcode/callback or PHP from import. DUSK pages stay editable after import; preserve original page and restore point until reviewed publication. Test real representative WordPress themes, editor modes, cache plugins and WooCommerce independently; document precise version combinations and conflicts.

## Tracking

For each item record reference behavior, new design/implementation, unit/contract/browser test, result, exact commit, limitations and reviewer. Compare on matching authorized fixtures, not a copied proprietary interface. No claim of 100% parity without evidence; explicitly disclose missing local capabilities and external-service differences.
