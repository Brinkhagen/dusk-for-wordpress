# Local measurements for 1.0.0-alpha.4

## Parallel rendering with 88 registered types

[Raw samples](evidence/pressure.json) cover four simultaneous WP-CLI processes. Each validates and renders the same 3,000-element document after three warmups. All 400 measured responses contained 3,000 wrappers and had the same SHA-256 and 450,145 bytes. Wall time including bootstrap was 3,479 ms. Median 24.18 ms, p95 33.40 ms, p99 37.07 ms and maximum 39.35 ms. Each process used 33,880 additional PHP bytes from first to last measured sample, including retained observations. This measures bounded renderer pressure, excluding HTTP, concurrent saves and persistent worker soak.

From tools/builder set PHP, WP and WP_ROOT to the PHP executable, WP-CLI phar and loopback installation paths, then run node pressure.mjs.

## Earlier single-process measurements

Chrome 159.0.8154.113 headless, PHP 8.3.38, local WordPress 7.2, SQLite and the same Windows host as alpha.3. Groups of one stack and nine text leaves. The browser selects nearby elements cyclically and waits two animation frames, checking the selected state. PHP measures document validation and HTML generation after bootstrap. Each distribution contains 20 observations with nearest rank percentiles. PHP discards three warmups. The p99 here is the maximum. Draft and reload are single observations. Used JS heap follows forced collection via CDP. Native allocations and total process memory are excluded.

| Rows | Selection p50 / p95 / p99 ms | PHP p50 / p95 / p99 ms | Draft ms | Reload ms | Heap MiB | DOM | HTML bytes |
|---:|---|---|---:|---:|---:|---:|---:|
| 30 | 13.90 / 14.10 / 68.80 | 0.17 / 0.18 / 0.19 | 262.7 | 879 | 23.59 | 1054 | 9396 |
| 250 | 13.90 / 14.10 / 31.90 | 1.36 / 1.74 / 1.88 | 267.0 | 888 | 23.78 | 1340 | 41827 |
| 1000 | 13.80 / 14.10 / 14.40 | 5.36 / 5.55 / 5.86 | 270.5 | 933 | 24.70 | 2315 | 152602 |
| 3000 | 15.70 / 17.40 / 18.40 | 15.85 / 16.21 / 16.72 | 306.3 | 1088 | 27.14 | 4915 | 449802 |

Selection p95 at 3,000 rows was 17.4 ms against 23.9 ms in the recorded optimized alpha.3 run. JS heap rose from 26.97 MiB to 27.14 MiB. The document had 96 more DOM nodes. Timing variation across development runs was substantial. These observations cannot establish a causal speedup. They exclude real-user INP, payments, populated media, deep trees, thermal throttling and concurrent writers. The full canvas still mounts all elements.

See [raw samples](alpha4-results.json), [browser script](browser.mjs), [PHP script](benchmark.php) and [QA](QA.md). No reference archives were executed.

---

# Local measurements for 1.0.0-alpha.3

Chrome 159 headless, PHP 8.3.38, WordPress 7.2, SQLite and loopback on the Windows host described below. Each row uses groups of one stack and nine text leaves. Selection clicks eight nearby rows cyclically and checks the selected state after two animation frames. PHP measures validation and HTML generation together. Times are milliseconds. Nearest rank over 20 samples, with three PHP warmups. Each reload and draft write has one observation. Heap is used JavaScript memory after forced garbage collection via CDP, excluding native allocations. DOM counts include the WordPress shell.

| Build | Rows | Selection p50 / p95 | Heap MiB | DOM | Reload | Draft | PHP p50 / p95 | HTML bytes |
|---|---:|---|---:|---:|---:|---:|---|---:|
| alpha.2 | 30 | 13.9 / 20.2 | 23.41 | 866 | 1131 | 318.1 | 0.19 / 0.29 | 6989 |
| alpha.2 | 250 | 13.9 / 14.0 | 23.36 | 1152 | 1068 | 277.8 | 1.23 / 1.70 | 39860 |
| alpha.2 | 1000 | 24.9 / 41.4 | 24.49 | 2127 | 1875 | 425.0 | 6.77 / 9.89 | 152135 |
| alpha.2 | 3000 | 41.7 / 55.7 | 27.00 | 4727 | 2115 | 570.6 | 20.22 / 40.36 | 453335 |
| alpha.3 initial | 30 | 13.9 / 28.0 | 23.65 | 985 | 1656 | 280.4 | 0.29 / 0.42 | 8638 |
| alpha.3 initial | 250 | 14.0 / 21.0 | 23.64 | 1469 | 1668 | 335.2 | 1.97 / 3.10 | 48109 |
| alpha.3 initial | 1000 | 21.2 / 55.4 | 24.62 | 3119 | 1299 | 407.0 | 8.17 / 12.38 | 182884 |
| alpha.3 initial | 3000 | 23.7 / 56.3 | 27.20 | 7519 | 1291 | 314.7 | 22.40 / 33.99 | 544084 |
| alpha.3 optimized | 30 | 13.9 / 14.0 | 23.60 | 958 | 1065 | 279.4 | 0.15 / 0.16 | 7732 |
| alpha.3 optimized | 250 | 13.8 / 15.9 | 23.63 | 1244 | 1100 | 299.8 | 1.18 / 1.67 | 40163 |
| alpha.3 optimized | 1000 | 13.9 / 15.4 | 24.55 | 2219 | 1231 | 345.1 | 4.66 / 4.75 | 150938 |
| alpha.3 optimized | 3000 | 17.6 / 23.9 | 26.97 | 4819 | 1357 | 353.5 | 14.79 / 31.09 | 448138 |

Inactive root groups reuse their rendered trees during selection changes. The first implementation added a wrapper for every leaf. CSS anchor positioning removes those wrappers where supported. With 3,000 rows this saved 2,700 DOM nodes and about 0.22 MiB of JS heap relative to the intermediate build. PHP now omits unused spacing and animation values. The heap difference against alpha.2 is negligible. Small cases also show regressions. Host load, background tasks, warm caches and frame scheduling varied. These observations cannot isolate causality or predict field INP.

The optimized run preceded a form sample CSS class rename, PHP whitespace cleanup and local field discovery. No form or dynamic field widgets occur in the benchmark. See [raw samples](alpha3-results.json), [engine samples](engine-results.json) and [reproduction](QA.md). Further testing needs sustained editing, repeated navigation, low-end hardware, arbitrary selection, media, dynamic sources, modal and checkout workflows.

## Historical measurements

# Local performance results for 1.0.0-alpha.1

Windows 10.0.26300, Intel Core i5-11400H, 16.9 GB physical RAM, Node 24.18, Chrome 159 headless, PHP 8.3.38, WordPress 7.2, SQLite integration 3.2.1, Ipsum 1.0. Local loopback with default browser cache and no artificial throttling. No controlled CPU allocation. No vendor packages executed or comparative speed claims.

| Elements | Selection ms p50 / p95 / p99 | PHP validation and markup ms p50 / p95 / p99 | Draft round trip ms | Reopen ms | HTML bytes |
|---:|---|---|---:|---:|---:|
| 30 | 13.9 / 14.8 / 72.5 | 0.14 / 0.15 / 0.15 | 272.5 | 954 | 5,713 |
| 250 | 13.9 / 14.1 / 14.8 | 1.12 / 1.14 / 1.15 | 272.7 | 957 | 38,584 |
| 1,000 | 13.9 / 14.0 / 14.0 | 4.66 / 7.75 / 8.37 | 282.9 | 1,028 | 150,859 |
| 3,000 | 13.9 / 23.2 / 23.4 | 13.80 / 13.94 / 14.03 | 324.6 | 1,133 | 452,059 |

Each repeated group contains one stack and nine text leaves. The selection proxy clicks near the start of the actual editor DOM and waits two animation frames, checking the selected state. It is not field INP. Reopen measures reload through attachment of the last row, excluding a proof of complete painting. Draft and reopen are single observations per size. The CLI isolates validation and HTML generation after bootstrap and checks output counts. Twenty observations per percentile series, nearest rank, three warmups discarded on PHP and Node. The p99 here is the maximum. Inspect the 72.5 ms outlier on the smallest fixture before setting a regression threshold.

| Elements | 100 move and undo pairs ms p50 / p95 / p99 | JSON encoding ms p50 / p95 / p99 |
|---:|---|---|
| 30 | 0.099 / 0.194 / 0.347 | 0.011 / 0.035 / 0.049 |
| 250 | 0.072 / 0.143 / 0.207 | 0.076 / 0.094 / 0.143 |
| 1,000 | 0.133 / 0.391 / 0.488 | 0.478 / 0.517 / 0.531 |
| 3,000 | 0.333 / 0.620 / 0.640 | 1.392 / 1.461 / 1.752 |

The Node experiment moves the first ten-row group then undoes the change. It excludes React and does not measure arbitrary lookup depth. The final editor script is 33,535 bytes (8,310 gzip), stylesheet 7,488 (2,150 gzip), excluding WordPress dependencies. No public editor bundle. Decoration and per-node style attributes inflate public output. Further work includes separating shared styles, measuring long-task traces and memory after repeated navigation, testing heavier form, media, loop and reference workloads, cold starts, slow networks and real mobile field data. These are narrower fixtures than the proposed blueprint scenarios.

Run node benchmark.mjs, wp eval-file benchmark.php and BENCH mode in browser.mjs as described in QA.md. Raw samples are in alpha1-engine.json, server-results.json and browser-results.json. Server tuples contain milliseconds and output bytes. Engine tuples contain batch milliseconds, JSON milliseconds and JSON length.
