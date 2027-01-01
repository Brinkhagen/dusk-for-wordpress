import { create, command, Timeline } from "./engine.ts";
import os from "node:os";
import { writeFileSync } from "node:fs";
import assert from "node:assert/strict";
const result = {
  node: process.version,
  cpu: os.cpus()[0].model,
  os: os.release(),
  memory: os.totalmem(),
  runs: {},
};
for (const size of [30, 250, 1000, 3000]) {
  const rows = Array.from({ length: size }, (_, i) =>
    create(i % 10 ? "text" : "stack", "Sample " + i, i % 10 ? 1 : 0),
  );
  const doc = { version: 1, accent: "#6040cd", rows };
  const samples = [];
  for (let i = 0; i < 23; i++) {
    const h = new Timeline(doc);
    const start = performance.now();
    for (let j = 0; j < 100; j++) {
      h.commit(command(h.current, "down"));
      h.travel();
    }
    const moves = performance.now() - start;
    assert.equal(h.current.doc, doc);
    const encode = performance.now();
    const json = JSON.stringify(doc);
    const ms = performance.now() - encode;
    if (i > 2) samples.push([moves, ms, json.length]);
  }
  result.runs[size] = samples;
  console.log(
    size,
    [0, 1].map((k) =>
      [0.5, 0.95, 0.99].map((q) =>
        samples
          .map((a) => a[k])
          .sort((a, b) => a - b)
          [Math.ceil(q * 20) - 1].toFixed(3),
      ),
    ),
    samples[0][2],
  );
}
writeFileSync("engine-results.json", JSON.stringify(result, null, 2));
