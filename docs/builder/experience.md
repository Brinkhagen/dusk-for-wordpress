# Original DUSK editor experience and localization

Use original canonical DUSK mark and brand assets from public DUSK projects, after verifying the current canonical source and license. No reskinned Elementor interface, copied artwork, identical proprietary arrangement or synthetic marketing claims. Match repository identity; use restrained surface hierarchy, violet accent, accessible focus and actual functionality. Check [DUSK CMS](https://github.com/Brinkhagen/dusk-cms) DESIGN guidance and current DUSK site https://duskcms.org/ without copying an existing proprietary UI.

## Screen specification

- Project overview: pages/templates, last edited, status, quick create/import, actual compatibility notices and template impact. No decorative filler.
- Editor: useful flexible canvas, searchable component palette, outline and properties inspector, keyboard-reachable toolbar for viewport, undo/redo, save/preview/publish and clear save status. Original layout and navigation; panels collapse/resize, keyboard focus stays predictable. Avoid forced full screen if accessibility suffers. Native CSS tokens, no remote assets.
- Global styles: token editor with clear contrast checks, preview affected components and cancel/version. Template routing: route conditions, priority/conflicts, impact preview, fallback and test route.
- Library: local original templates and components, real previews and allowed license metadata, import review with unsupported content report. Forms/popups: meaningful editor/preview and permission-aware settings. Integration screens: actual connection status, explicit consent and tested supported versions. Diagnostics: actionable error with retry/recover, no private logs in public view.
- Desktop, tablet, phone: responsive layout and independently adjustable preview breakpoints; device viewport preview is not a guarantee of actual device rendering. Provide meaningful navigation and touch controls; distinguish builder design mode from editor UI theme.
- Appearance modes Light/Dark/System and reduced motion. All actionable controls have hover/focus/disabled/working/error/success states, reachable primary actions, visible non-color status and safe confirm/undo for destructive changes.

## Accessibility

Target WCAG 2.2 AA: keyboard and single-pointer alternatives to dragging, visible focus, screen-reader announcements for new location/selection/validation, focus restore after dialogs and delete, accessible names, contrast, reduced motion, zoom/reflow, logical tab order and no trap outside modal. Test actual keyboard-only and assistive technology tasks, not just automated axe. Popups need correct focus management, label, dismiss, Escape, reduced motion. Public widgets need semantic HTML and accessible forms/validation/nav; do not generate inaccessible defaults. No claim of certification.

## All WordPress languages

Follow [AGENTS.md](../../AGENTS.md). Use slug/text domain dusk-builder in native PHP gettext and wp-i18n plus wp_set_script_translations for JS; stable keys, contexts, plurals, positional placeholders; no concatenated sentences. Respect admin user locale and site content locale, Intl/native dates/numbers, BCP47/locales as appropriate, RTL logical CSS, Unicode and long translations. Product names and protocol identifiers stay stable. English source and manually reviewed German baseline; target all WordPress locales including RTL; do not imply unreviewed translation coverage. Generate POT and correct JS JSON mapping reproducibly; separate stable readme and UI catalogs. Track locale coverage, test locale fallback and untranslated strings, pseudo-localization, Arabic/Hebrew RTL, DE and EN in browser.

Design acceptance: installed real UI screenshots/motion videos desktop and phone, both light/dark/system, keyboard and screen-reader checklist, no clip/overflow on long labels or 200% zoom. Use assets only from authorized canonical sources; no copied proprietary demo templates.
