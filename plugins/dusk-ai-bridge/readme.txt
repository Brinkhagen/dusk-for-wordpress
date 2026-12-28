=== DUSK AI Bridge ===
Contributors: brinkhagen
Tags: mcp, ai, elementor, content, automation
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.9.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Connect a compatible AI assistant directly to WordPress with scoped access to content, builder data and recovery snapshots.

== Description ==

DUSK AI Bridge makes your WordPress site a direct HTTPS endpoint for a compatible AI client. It provides local connections, scoped REST and MCP operations, native Elementor editing, a limited WPBakery adapter and per-document snapshots.

* Local OAuth Authorization Code with PKCE, scoped bearer tokens and explicitly authorized WordPress application passwords.
* Native Elementor containers, supported widgets, element editing and guarded WordPress revision restores.
* Discovery for WPBakery, Beaver Builder, Bricks and Breakdance when available, including native Breakdance layout readback for authorized editors.
* A local activity log, scoped access and an administrator emergency switch.

== Privacy ==

The plugin stores credential digests, activity records and recovery snapshots in your WordPress database. The activity log omits secrets and client request bodies. Authorized operations return site data to the client you choose. During OAuth consent, approval redirects your browser to the exact callback registered by your site administrator. The plugin does not send telemetry or make requests to a central service.

Optional adapters depend on their locally installed page builders. Any subscription or license for those builders is managed by their publishers. DUSK AI Bridge does not require a separate license key or paid service. See the included NOTICE and LICENSE files for authorship and license information.

== Installation ==

1. Upload dusk-ai-bridge.zip in Plugins > Add New Plugin > Upload Plugin.
2. Activate DUSK AI Bridge on an HTTPS test installation and open its dashboard.
3. Create a scoped credential and configure the MCP URL in a compatible client. Request site.info to verify access.
4. Use the activity log to review changes.

== Frequently Asked Questions ==

= Do I need Node.js or a separate server? =

No. The PHP plugin runs on your WordPress installation. A compatible AI client is a separate choice.

= Which builders can the plugin edit? =

The Elementor adapter saves supported native elements through Elementor’s document API. The WPBakery adapter implements a limited native shortcode tree, with licensed-editor verification pending. Discovery in other builders does not imply write support.

= Where are credentials and snapshots stored? =

Credential digests, audit records and recovery snapshots reside in the WordPress database. The activity log omits secrets and client request bodies.

= What happens when I deactivate or uninstall the plugin? =

Deactivation leaves the plugin's data in place. Export any audit records you need before deleting the plugin. Uninstall deletes DUSK AI Bridge connections, snapshots, audit records and settings. It preserves WordPress content, builder data and WordPress application passwords. If the previous DUSK Connect plugin is still installed, the shared data is retained for migration safety.

== Screenshots ==

1. DUSK AI Bridge overview in the WordPress dashboard.
2. Activity log for authorized operations.
3. A DUSK AI Bridge page in the native Elementor editor.

== Changelog ==

= 0.9.5 =

* Restrict administrative browser requests to the WordPress origin.
* Validate optional builder integration responses and remove legacy diagnostics.

= 0.9.4 =

* Restore saved native Elementor revisions with scope checks, an optimistic revision check, and a recovery snapshot.
* Read existing Breakdance layouts with checks for WordPress and native builder permissions.
* Harden JSON requests and reduce snapshot pruning to one prepared database query.

= 0.9.3 =
* Renamed the plugin to DUSK AI Bridge and updated its slug and translation domain.

= 0.9.2 =
* Initial fork. See the included NOTICE for upstream attribution.
* Local authorization, permission-scoped REST and MCP.
* WordPress-native light dashboard and unmodified DUSK logo.
* Native Elementor editing, WPBakery adapter and local snapshots.
