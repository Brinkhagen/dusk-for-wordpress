=== DUSK Builder ===
Contributors: brinkhagen
Tags: page builder, layout, design
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0-alpha.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compose responsive page layouts with a visual editor and local revisions.

== Description ==

Development preview for isolated test sites. Open DUSK Builder, choose a page and insert elements or a studio layout. Save a private draft, preview it and apply it to the page. Applying a layout on a published page changes the public view immediately. WordPress page status and original content stay unchanged. Restore original content in Library.

Layouts are local to the site. Deactivation restores theme output and retains layouts. Permanent page deletion removes its layouts while the plugin is active. Export JSON before removal. Media references use local attachment IDs. No telemetry or account required.

For reuse, insert [dusk_layout id="123"] with a public source page ID. Theme editors can pin a published snapshot above or below the theme. Remove it separately in Library. Site sections exclude contact forms.

Contact forms pass answers to the site administrator via WordPress mail by default. A trusted local forms adapter can take over delivery. Review its privacy and retention policy before activation. A site-keyed hash of the connection address limits requests for ten minutes. Configure privacy notices and mail handling before collecting information. Optional local inbox delivery stores messages and an optional JPEG, PNG or PDF up to 1 MiB in the site database. Administrators can filter by status and attachment, mark up to 20 messages at once, download attachments and delete entries. The inbox hides messages after 30 days. Scheduled deletion requires WordPress cron. Backups can retain older copies.

[Website](https://duskcms.org/) | [Source and build tools](https://github.com/Brinkhagen/dusk-for-wordpress)

The Preview without saving role setting permits local layout experiments and server previews while blocking draft saves and publication. It does not remove access to the underlying WordPress page or prevent local JSON export.

Save selections in your personal site library. Copies remain in a per-user site option until removed. Linked layouts use published source pages. Theme editors can replace single post, archive, search, missing page and product templates with standalone layouts. Turn off each assignment to restore the theme. Test changes on staging first.

Administrators can restrict existing roles and set shared design values. Product elements require WooCommerce. Modal dialogs can optionally store a frequency flag in the visitor's tab using sessionStorage. Review privacy requirements before enabling this option.

For cart, checkout and account layouts, keep the native WooCommerce content on each assigned page. Add one matching element at the top level, visible on all devices. WooCommerce owns the transaction, validation and payment. Column controls target classic checkout. Missing or duplicate slots preserve the original content.

== External services ==

Google Maps accepts a Google Maps embed URL from the iframe src attribute. Facebook page, post and video elements accept public www.facebook.com URLs without query strings. The browser requests the selected content only after the visitor activates its load button. The provider then receives the requested address, network address and browser data and may receive cookies. Closing the frame does not undo that request. Check the site privacy notice and consent requirements before use. The Facebook share link opens a share page with the public permalink.

* Google [Terms](https://policies.google.com/terms) and [Privacy](https://policies.google.com/privacy)
* Facebook [Terms](https://www.facebook.com/terms.php) and [Privacy](https://www.facebook.com/privacy/policy/)

== Installation ==

1. Upload the dusk-builder ZIP through Plugins.
2. Activate DUSK Builder and open its menu as a page editor.

== Changelog ==

= 1.0.0-alpha.4 =
* Additional interactive and store elements, conditional fields, display filters and shared fonts.
* Local forms integration, editable component copies, animation timing and three new starter layouts.

= 1.0.0-alpha.3 =
* Movable panels, layer filtering, spacing handles, personal templates and linked layouts.
* Role restrictions, design settings, typed form fields, modal triggers, route layouts and product elements.

= 1.0.0-alpha.2 =
* Full-screen editor, grouped element palette, direct text editing, focus mode and Aurora surface.

= 1.0.0-alpha.1 =
* First test build with a private editing workflow, responsive layouts and server rendering.
