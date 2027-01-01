import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { writeFileSync } from "node:fs";
import assert from "node:assert/strict";
const { PHP, WP, WP_ROOT } = process.env;
const start = performance.now();
const results = await Promise.all(
  Array.from({ length: 4 }, async () => {
    const { stdout, stderr } = await promisify(execFile)(
      PHP,
      [WP, "--path=" + WP_ROOT, "eval-file", "benchmark.php"],
      { timeout: 120000, env: { ...process.env, DUSK_RENDER_PRESSURE: "yes" } },
    );
    assert.equal(stderr.trim(), "");
    const observations = JSON.parse(stdout)[3000];
    assert.equal(observations.length, 100);
    return observations;
  }),
);
const all = results.flat();
assert.equal(new Set(all.map((x) => x[3])).size, 1);
const sorted = all.map((x) => x[0]).sort((a, b) => a - b);
const summary = {
  workers: 4,
  rows: 3000,
  samples: all.length,
  wallMs: Math.round(performance.now() - start),
  bytes: all[0][1],
  p50: sorted[199],
  p95: sorted[379],
  p99: sorted[395],
  max: sorted.at(-1),
  phpUsedGrowthBytes: results.map((x) => x.at(-1)[2] - x[0][2]),
};
console.log(summary);
writeFileSync(
  "evidence/pressure.json",
  JSON.stringify({ summary, results }, null, 2) + "\n",
);
