# Doctor 1.0.0 design requirements · #11

Static inventory from archive paths and public service signatures only. No reference execution, bundle extraction or imported implementation. This is a target specification, see QA.md for delivery status.

|Observed responsibility|Independent design and acceptance test|
|---|---|
|Debug configuration and health snapshots|Read effective limits, filesystem, HTTP, REST and scheduler state. Explain remediation without rewriting configuration.|
|Error handler, log rotation and notifications|Keep bounded structured events with source category and severity only. Group repeat incidents. Verify secrets never reach disk or mail.|
|Query drop-in, recording links and statistics|Restrict sampling to an authorized request. Retain timings, duplicate and pattern counts without SQL. No public recording links.|
|Standalone viewer and fatal mail enhancements|Use authenticated host shell recovery with normal plugins skipped. Do not expose a second web login or arbitrary file access.|
|API discovery, annotations, CLI and settings|Versioned read API, command line inspection, local exports and retention controls. No executable imports or source rewriting.|
|Email customization and history|Localized digest, configurable threshold, interval and delivery status.|
|Licensing and update services|Excluded. Use ordinary WordPress lifecycle hooks.|

Additional product requirements: isolate plugin and theme probes to a single administrator test, compare pre/post update signals, support authorized rollback, optional backup checkpoints and per-request consent for AI. Track activity without user identifiers. Test visitor invariance, crash recovery, concurrent writes, accessibility, localization and the full database/runtime matrix before release. No external analysis by default.
