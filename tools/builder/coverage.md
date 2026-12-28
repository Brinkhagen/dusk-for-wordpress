# Functional matrix for 1.0.0-alpha.3

The palette contains 47 element types, including containers and data sources. Each row describes the current implementation and its limits. See [QA](QA.md) for the subset exercised on installed sites. [Discovery](discovery.md) records the static scope of both archives. Counts of files, literal controls and PHP methods cannot establish behavioral equivalence.

| Area | Available in this build | Remaining work |
|---|---|---|
| Editor | Full screen, focus mode, device toolbar, system/light/dark, floating desktop panels with move, resize and collapse, selection, padding grip, direct text editing, context menu, shortcuts, palette drop, subtree move and undo | Touch parity, saved panel workspaces, multi-select, independent margin and side handles, live rendering of all dynamic widgets |
| Outline | Filter, fold groups, label layers, select, page through 60 entries at a time | Tree keyboard model, bulk operations, assistive technology review |
| Structure | stack, grid. Depth 0–8 and up to 3,000 rows subject to cost and byte limits | Custom grids, breakpoints, container conditions and large-document virtualization |
| Content | heading, text, quote, button, list, rule, code, rich, testimonial, notice, table | Rich toolbar, icons, tabs, counters, pricing plans, carousel and additional reference families |
| Media | image, audio, video, gallery with up to ten local IDs | Gallery picker, asset remapping, captions and media processing |
| Interaction | details, popup, modal, accordion, progress. Native popovers and dialogs, click, three-second delay or half-scroll for modal, optional tab flag, rise, fade and hover lift | Nested modal layouts, audience rules, campaign schedules, exit intent, off-canvas and motion timelines |
| Data | site, title, date, author, excerpt, featured, body, tags, categories, field. Public scalar allowlist, body uses stripped text | Membership filters, relationships, richer bindings, taxonomy templates |
| Queries | posts, nav, search, results, breadcrumb. Latest posts and current query | Query designer, filters, mega menus and loop item designer |
| WooCommerce | products, price, stock, productimage, rating, sku, buy, cartlink. Public product data and native URLs, product template slot | Variation controls, archive designer, cart, checkout and account layouts, actual order and payments |
| Form | contact. Required email and message, up to 12 reorderable text, email, number, date, phone, checkbox, select or textarea fields. WordPress mail to administrator | Real delivery, conditional steps, submissions inbox, integrations, uploads and abuse review |
| Design | Site color, radius and gap on opted-in elements, layout accent, surfaces, responsive typography, padding and visibility, constrained CSS | Typography tokens, aliases, inheritance UI, breakpoint editor and global style migration |
| Reuse | component. Live reference to public layout, max four per document before other costs, max 150 rows per source, excludes forms, results and further references. Personal selection snapshots, four starter layouts, public shortcode | Parameter overrides, dependency index, synced component versions, bulk and third-party import |
| Theme | Additional header and footer with scopes. Replacement shell for single post, home/archive, search, 404 and product. One snapshot per slot, public source required | Header and footer replacement, priority chains, arbitrary post types, conflict handling and theme compatibility |
| Persistence | Shared page draft, autosave, scriptless preview, apply, detach, three prior layouts, revision conflicts, schema 1 JSON exchange | Offline recovery, merge, presence, portable media and migration |
| Access | WordPress permissions plus administrator role policy for native, draft-only or disabled access | Delegation matrix, per-action policies, simultaneous settings edits |
| Integrations | Local ready and publication actions, public-field filter and object-scoped API 1 manifest, WordPress media and mail, optional WooCommerce | Companion compatibility, AI Bridge, Backup, Doctor, Forms, Fields, SEO, Media, Hub and MCP workflows |
| Extension SDK | Versioned field manifest and local hooks | Widget and asset registration, conflict handling and compatibility tests |
| Migration | Schema 1 validation and draft import | Authorized third-party format adapters, loss reports and inert review of unsupported types |
| Languages | English source, German catalog, RTL layout smoke test | Human approval, other locales and full accessibility evaluation |

No production approval. Each untested path and every blueprint requirement without corresponding evidence remains open.
