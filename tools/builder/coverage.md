# Capability tracking for issue 21

See [initial discovery](discovery.md) for reference families. “Tested” below refers to a specific local fixture, without a behavioral comparison to any vendor. “Implemented” indicates source with incomplete test evidence.

| Area | Candidate behavior | Evidence and remaining work |
|---|---|---|
| Structure | Stack, two-column grid, depth 0–8, reorder, drop, duplicate, delete | Engine tests cover subtree moves, fresh IDs and undo. Palette drop and subtree reorder exercised in Chrome. Touch and screen reader matrix incomplete. |
| Editing | Palette, outline, inspector, shortcuts, undo/redo, responsive type, alignment, padding and visibility | Installed studio layout and typing tested. Direct editing of five text types tested. Cross-document clipboard and arbitrary breakpoints pending. |
| Content | Heading, paragraph, quote, list, divider, button, code sample, formatted text | Heading, paragraph and button in browser fixture. Limited formatting tags. Rich editing, icons, tabs, galleries, counters, ratings and pricing pending. |
| Media | Native image, video and audio attachment selection | Implemented. No portable asset remapping, captions editor, carousel or upload processor. |
| Interaction | Disclosure, click popover, progress, reduced-motion link transition | Implemented. Trigger rules, frequency, advanced motion, modals and off-canvas still open. |
| Data | Site name, page title, page date, public scalar field | Field grant, default deny and escaped value tested. No arbitrary expressions or relationship queries. |
| Loop and navigation | Latest six posts, optional category, page navigation and native search | Implemented. No query designer, nested mega menu, taxonomy UI or pagination editor. |
| Commerce | Published visible product links through WooCommerce with optional category | Optional branch unverified with WooCommerce. No product template, cart, checkout, account or payments. |
| Forms | Contact form, email and message, six optional text questions, mail to admin | Mocked delivery, invalid email, missing nonce and throttle tested. No submission inbox, uploads, webhooks, conditional logic or real delivery test. |
| Design | Layout accent, four surfaces and five constrained CSS properties | CSS tests cover rejection and valid syntax. Site tokens, inheritance controls and open CSS or JS execution absent. |
| Templates | Studio starter, DUSK JSON, live public shortcode, versioned previous layouts | Shortcode, rollback and visibility tested. No pinned component dependencies, overrides, migration or third-party imports. |
| Site | Header and footer snapshots, one rule per slot, seven scopes | Additional footer on pages tested. No theme replacement, priority chains, content slots or full archive designer. |
| Persistence | Private REST, shared draft, preview, publication, original restoration, stale response | Browser and CLI tests. No offline recovery, automatic merge, multi-user presence or WordPress revision browser. |
| Roles | Native page, publishing and theme permissions | Subscriber rejection tested. Granular role editor and all delegated combinations open. |
| Integrations | WordPress action and field filter contracts | AI Bridge, Backup, Doctor, Forms, Fields, SEO, Media and Hub reserved. Provider negotiation, MCP and AI execution pending. |
| Languages | English source, German catalog, native language packs and RTL CSS | See QA. All other translation and human approvals open. |

The 25 editor choices include structural containers and dynamic sources. No claim of widget parity. Advanced items from discovery without evidence here remain unsupported or untested.
