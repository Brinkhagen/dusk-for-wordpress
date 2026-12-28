# Doctor integration boundary

The reusable core under Dusk\Doctor\Core consists of Query_Profile and Runtime. The WordPress entry guard is the only host bootstrap requirement. It prevents direct script execution. Neither class uses a global WordPress service. For native DUSK CMS packaging replace the entry guard at build time with the CMS entry guard, keep the same PHPUnit fixtures and inject the runtime inputs through the host adapter.

Query_Profile accepts a SQL statement, elapsed seconds and a component category. Its summary returns count, five disjoint latency bands, exact duplicate count, suspected varying-argument pattern count and total and repeated milliseconds. Never serialize the profile object. Retain the numeric summary only. The slow-event threshold is a separate filter.

Runtime parses byte limits, distinguishes invalid from unlimited values, checks display policy against the environment and reads permissions without altering them. lib/checks.php supplies WordPress paths, live database measurements, cron and REST state. lib/journal.php owns per-site writes, expiry and mail. lib/console.php owns capabilities and HTTP actions. lib/class-ecosystem.php calls installed local REST routes after authorization. The standalone command files require a trusted WordPress CLI context.

A CMS adapter needs its own permission, session, storage, scheduler, update and translation implementations. No DUSK CMS service is called by this version. Never expose the host-side recovery scripts as HTTP handlers. The WordPress-specific checks and REST route remain versioned independently from CMS integration.
