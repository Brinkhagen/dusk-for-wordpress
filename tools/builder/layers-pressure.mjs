import { bulkCommand, create } from "./engine.ts";
import assert from "node:assert/strict";
import { performance } from "node:perf_hooks";

const rows = Array.from({ length: 1500 }, (_, i) =>
  create(i % 5 === 0 ? "stack" : "text", "Layer " + i, i % 5 ? 1 : 0),
);
const frame = {
  doc: { version: 1, accent: "#654321", rows },
  selected: rows[0].id,
};
const ids = new Set(rows.map((r) => r.id));
const samples = { duplicate: [], delete: [] };
for (let i = 0; i < 100; i++) {
  for (const action of ["duplicate", "delete"]) {
    const start = performance.now();
    const next = bulkCommand(frame, ids, action);
    samples[action].push(performance.now() - start);
    assert.equal(next.doc.rows.length, action === "duplicate" ? 3000 : 0);
    assert.equal(
      new Set(next.doc.rows.map((r) => r.id)).size,
      next.doc.rows.length,
    );
    assert.equal(frame.doc.rows.length, 1500);
  }
}
function stats(values) {
  values.sort((a, b) => a - b);
  return {
    runs: values.length,
    medianMs: +values[49].toFixed(3),
    p95Ms: +values[94].toFixed(3),
    maxMs: +values[99].toFixed(3),
  };
}
console.log(
  JSON.stringify(
    {
      node: process.version,
      document:
        "1500 layers in 300 five-row subtrees; duplicate all to 3000, delete all; immutable original",
      duplicate: stats(samples.duplicate),
      delete: stats(samples.delete),
    },
    null,
    2,
  ),
);
