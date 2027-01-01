# Source provenance and regression boundary

The design and application remain DUSK. The following specific code paths are adaptations from the supplied Duplicator Pro 5.3.1 distribution, copyright 2011-2026 Snapcreek LLC. Its main plugin header identifies GPL-2.0-or-later. The root license and the DUSK LICENSE match after normalizing line endings and trimming surrounding whitespace. No reliance on additional nonpublic contract terms is necessary for the recorded ports. The contents of the supplied ZIP and private entitlement material are not part of this repository.

| Upstream relative path | Original file SHA-256 | DUSK source and changes on 2026-12-28 |
|---|---|---|
| src/Libs/Index/AbstractIndexComparator.php | 7467ea39fe9004451eda045c44b1f6e5d2c22db5355efbcfdc30b66ab2ed4b65 | src/class-changes.php merges two iterators, using byte-sorted member names and full content hashes instead of timestamp changes. |
| addons/incrementaladdon/src/ChangeDetails/FileChangeCollector.php | f9fb042edba3dc0d78dfb2d745fd102b048c9de732ef759efcba20bc4882fd12 | src/class-changes.php counts all differences, tracks file and table sizes and returns a window of 50 entries. The API can page past that window. No watched-path category. |
| addons/scheduleaddon/src/ScheduleProcessor.php | 9b2808ccb35c94d3ecf9f001f23ce51c111c0fcb05090e8f9933bbca3d55c5f2 | src/class-schedules.php selects the earliest active event from the host scheduler. DUSK uses per-profile cron arguments, explicit local calendar arithmetic and no global current-schedule state. |

The full GPL license and [modification and warranty notices](../NOTICE.txt) are packaged in both archives. Keep those files with all derived distributions and provide the corresponding source. No upstream cloud service identifiers, credentials, activation code, commercial entitlements, bundled SDKs, templates, graphics or executable installer were imported. Separate tools use Python's standard library and optionally an operator-installed rclone executable. No rclone binary is redistributed.

## Review and validation

The static inventory used PHP tokenization on all 2,653 PHP entries (18,436,308 bytes) in the 5.3.1 distribution. There were 15,967 function tokens including closures. 1,251 PHP paths contain a vendor segment. These counts describe the scan scope, not a manual or runtime audit of every method. See [functional matrix](benchmark.md).

For a local differential check, the two original comparison classes were loaded individually from the operator-supplied ZIP. Synthetic nodes and constants fulfilled their interfaces. The harness compared the files grouped under added, modified and removed with both pages of DUSK results across 120 seeded pairs using equal timestamps. All classifications and paths matched. The test did not bootstrap the upstream plugin. Timestamp-only changes are deliberately ignored for content comparisons. No upstream source is needed for the repository's self-contained regression suite.

The scheduler port is covered by independently computed calendar examples, actual WordPress event registration and retention tests. There is no claim of equivalence for every upstream scheduling rule. The original software and custom service rights were not redistributed.
