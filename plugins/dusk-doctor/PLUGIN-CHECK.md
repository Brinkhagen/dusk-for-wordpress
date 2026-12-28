# Plugin Check review · 1.0.0

Baseline commit 2e69828, Plugin Check 2.2.0. Each row accounts for every finding on the listed original lines. Totals are 48 before and 27 after. No check exclusions or inline scanner suppressions were introduced. The 21 input and nonce findings were resolved. The 27 remaining advisory findings cover specific operations reviewed below. An automated pass does not imply directory approval.

|File and baseline lines|Findings|Decision and evidence|
|---|---:|---|
|lib/console.php 69|2|Unslash and sanitize the request method, then enforce POST, capability and admin nonce. Browser deletion without a nonce returns 403.|
|lib/console.php 134,139|2|Take an array of string selections only, intersect with the site's actual plugin list. Bind the opaque session cookie and verified AJAX nonce to a hash. No cookie contents are stored.|
|tools/dusk-doctor-probe.php 14|2|Normalize the script basename and require admin AJAX before any isolation.|
|tools/dusk-doctor-probe.php 21|9|Constrain the action, ticket format, request field count, empty query string and nonce shape. Read original SAPI inputs before WordPress applies magic quotes.|
|tools/dusk-doctor-probe.php 27|1|Require exactly the three redemption fields. Unknown shapes fail closed.|
|tools/dusk-doctor-probe.php 30|3|Use the validated 64-character ticket only as a hashed transient identifier. Reject missing or expired grants.|
|tools/dusk-doctor-probe.php 32|2|Check the cookie and nonce proof in constant time and consume the grant. Core checks user privileges and the nonce at dispatch. Browser tests reject replay and anonymous probes.|
|lib/journal.php 27|1|Keep the structured insert into the plugin's own table. Uses wpdb insert with fixed columns, a recursion guard, ordinary event budget and a finally block to restore error handling. Skip switched multisite contexts.|
|lib/journal.php 41|2|Keep the prepared latest 300 read uncached. A persistent result could expose erased records or hide new faults.|
|lib/journal.php 68|1|A PHP error handler is part of the monitor. Chain the previous handler and discard message text.|
|lib/journal.php 70|2|The zero-argument reporting call reads the current mask to honor suppression. It neither changes the mask nor prints paths.|
|lib/journal.php 130,131,133|6|Retention requires current state. Prepared time deletion, live cutoff lookup and row pruning on the custom table cannot use a cached result.|
|lib/journal.php 143|2|The digest query uses a prepared cursor, integer escalation value and literal allowlist. Use fresh rows to avoid repeated or missed mail.|
|lib/checks.php 18|2|The constant SELECT 1 must exercise a real connection. A cache hit would invalidate the test.|
|lib/checks.php 129|1|SAVEQUERIES is WordPress's required constant. It is defined only for the explicit sampling request when absent. Existing false is honored and no configuration file is modified.|
|lib/checks.php 141|1|Bounded backtrace with arguments excluded for attribution only. No raw frames are stored.|
|lib/console.php 96|2|Prepared deletion after an authenticated POST and confirmation. Also remove the last query profile. Writes must take effect immediately.|
|package.php 91|1|CLI-only custom-table audit insert for a package operation. No shell inputs are interpolated in SQL.|
|rescue.php 26,70|3|Read the latest 20 records without cached results and insert a structured recovery event. Host shell only.|
|uninstall.php 13|3|Drop only the prefixed Doctor table using a prepared identifier when WordPress invokes uninstall. Schema removal is intentional.|

Reproduce on a clean synthetic site with wp plugin check dusk-doctor --format=json. Verify both the standalone and directory archives. Re-evaluate the exceptions when changing the storage layer, capability model, CLI or bootstrap sequence.

## Final 1.0.0 review

Plugin Check 2.2.0 returned identical findings for both installed packages. The final CLI pass included the runtime bootstrap with wp plugin check dusk-doctor --require=./wp-content/plugins/plugin-check/cli.php --format=json from the test WordPress root. No rule was disabled. The original issue counts and decisions above remain traceable to their baseline lines. Current locations follow.

|File|Lines|Count|Disposition|
|---|---|---:|---|
|lib/journal.php|44, 67, 105, 107, 191, 192, 194, 204|14|Fresh reads and bounded writes on a private custom table. Keep the error handler and mask read. Test the ordinary event budget and a single fatal reserve after saturation.|
|lib/checks.php|23, 195, 207|4|Keep the live connection check, core-defined query collection switch and argument-free trace. Verify redaction and request-only sampling.|
|lib/console.php|134|2|Authenticated prepared deletion now requires separate confirmation. Stop on failure before clearing the profile. Test denial without nonce and without confirmation.|
|package.php|96|1|Retain the fixed audit insert. Require the site recovery lock and verified package before completion.|
|rescue.php|31, 75|3|Host-side fresh journal read and audit insert. The staging rescue tool shares the recovery lock.|
|uninstall.php|18|3|Keep the prepared site-specific drop only during WordPress uninstall. Test cleanup on multisite.|

The 22 database findings consist of 12 direct operations, nine cache advisories and one schema change. Four instrumentation findings and one reserved core constant account for the remainder. These are engineering decisions for reviewer assessment, not WordPress.org exceptions.
