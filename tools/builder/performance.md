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

Run node benchmark.mjs, wp eval-file benchmark.php and BENCH mode in browser.mjs as described in QA.md. Raw samples are in engine-results.json, server-results.json and browser-results.json. Server tuples contain milliseconds and output bytes. Engine tuples contain batch milliseconds, JSON milliseconds and JSON length.
