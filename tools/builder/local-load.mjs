import assert from "node:assert/strict";
import { createHash } from "node:crypto";
const { BASE, PAGE } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
assert.match(PAGE, /^[1-9]\d*$/);
const samples = [],
  hashes = new Set();
const start = performance.now();
async function worker() {
  for (let i = 0; i < 24; i++) {
    const before = performance.now();
    const response = await fetch(BASE + "/?page_id=" + PAGE, {
      redirect: "error",
      signal: AbortSignal.timeout(20000),
    });
    assert.equal(response.status, 200);
    const html = await response.text();
    assert.ok(html.includes("data-db-solid="));
    assert.doesNotMatch(html, /Fatal error:|Warning:|Parse error:/);
    const payload = html.match(/data-db-solid="([^"]+)"/)[1];
    hashes.add(createHash("sha256").update(payload).digest("hex"));
    samples.push(performance.now() - before);
  }
}
await Promise.all(Array.from({ length: 4 }, worker));
assert.equal(hashes.size, 1);
samples.sort((a, b) => a - b);
console.log(
  JSON.stringify({
    clients: 4,
    responses: samples.length,
    distinctDrawLists: hashes.size,
    wallMs: Math.round(performance.now() - start),
    p50Ms: Math.round(samples[47]),
    p95Ms: Math.round(samples[91]),
    maxMs: Math.round(samples.at(-1)),
  }),
);
