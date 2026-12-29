import { command, insert, create, Timeline } from "./engine.ts";
import assert from "node:assert/strict";
import test from "node:test";
const base = {
  version: 1,
  accent: "#654321",
  rows: [
    create("grid", ""),
    create("text", "A", 1),
    create("text", "B", 1),
    create("heading", "C"),
  ],
};
const frame = { doc: base, selected: base.rows[0].id };
test("duplicate whole group with distinct identifiers", () => {
  const copy = command(frame, "duplicate");
  assert.equal(new Set(copy.doc.rows.map((r) => r.id)).size, 7);
  assert.deepEqual(
    copy.doc.rows.map((r) => r.depth),
    [0, 1, 1, 0, 1, 1, 0],
  );
  assert.deepEqual(command(copy, "delete").doc, base);
});
test("reject self nesting and preserve subtree ordering", () => {
  assert.equal(command(frame, "drop", base.rows[2].id), frame);
  assert.deepEqual(command(command(frame, "down"), "up").doc, base);
});
test("keyboard and drag use the same parent rules", () => {
  const c = { ...frame, selected: base.rows[3].id };
  assert.deepEqual(command(c, "in"), command(c, "drop", frame.selected));
  assert.deepEqual(command(command(c, "in"), "out"), c);
  assert.equal(insert(frame, create("text", "D")).doc.rows[3].depth, 1);
});
test("undo, redo, branch and typing coalescing", () => {
  const h = new Timeline(base);
  h.commit(command(h.current, "duplicate"), "key");
  h.commit(command(h.current, "duplicate"), "key");
  h.travel();
  assert.deepEqual(h.current, frame);
  h.travel(true);
  assert.equal(h.current.doc.rows.length, 10);
  h.travel();
  h.commit(command(h.current, "delete"));
  assert.equal(h.future.length, 0);
});
test("stress limit", () => {
  const rows = Array.from({ length: 3000 }, () => create("text", ""));
  const full = { doc: { ...base, rows }, selected: rows[1].id };
  assert.equal(insert(full, create("text", "")), full);
  assert.equal(command(full, "duplicate"), full);
});
import { fragment, paste, padding } from "./engine.ts";
test("selection templates rebase descendants and preserve immutable options", () => {
  const rows = [
    create("stack", ""),
    create("grid", "", 1),
    {
      ...create("heading", "Title", 2),
      opts: { phoneSpace: 0, tabletSpace: 25 },
    },
  ];
  const f = { doc: { ...base, rows }, selected: rows[1].id };
  const sample = fragment(f);
  assert.deepEqual(
    sample.rows.map((r) => r.depth),
    [0, 1],
  );
  const inserted = paste(f, sample);
  assert.deepEqual(
    inserted.doc.rows.map((r) => r.depth),
    [0, 1, 2, 2, 3],
  );
  assert.equal(new Set(inserted.doc.rows.map((r) => r.id)).size, 5);
  assert.equal(padding(rows[2], "phone"), 0);
  assert.equal(padding(rows[2], "tablet"), 25);
  assert.equal(padding(rows[2], "size"), 12);
});
test("over-depth copies leave the original document unchanged", () => {
  const rows = Array.from({ length: 9 }, (_, i) => create("stack", "", i));
  const f = { doc: { ...base, rows }, selected: rows[8].id };
  assert.equal(paste(f, base), f);
});
import { container, kinds } from "./engine.ts";
test("seeded command sequence preserves tree shape, history and IDs", () => {
  let seed = 0x4455534b;
  function choose(list) {
    seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
    return list[Math.floor((seed / 4294967296) * list.length)];
  }
  const timeline = new Timeline(base);
  for (let n = 0; n < 2500; n++) {
    const rows = timeline.current.doc.rows;
    const prev = { ...timeline.current, selected: choose(rows)?.id ?? "" };
    timeline.current = prev;
    const op =
      rows.length > 180
        ? "delete"
        : rows.length < 4
          ? "insert"
          : choose([
              "up",
              "down",
              "in",
              "out",
              "drop",
              "duplicate",
              "delete",
              "insert",
              "paste",
            ]);
    const next =
      op === "insert"
        ? insert(
            prev,
            create(choose(["stack", "grid", choose(kinds)]), "sample"),
          )
        : op === "paste"
          ? paste(prev, fragment(prev))
          : command(prev, op, choose(rows).id);
    timeline.commit(next);
    if (next !== prev) {
      timeline.travel();
      assert.equal(timeline.current, prev);
      timeline.travel(true);
      assert.equal(timeline.current, next);
    }
    const items = timeline.current.doc.rows;
    assert.equal(new Set(items.map((item) => item.id)).size, items.length);
    assert.ok(timeline.past.length <= 80);
    assert.ok(
      items.length === 0 || items.some((item) => item.id === next.selected),
    );
    let limit = 0;
    for (const item of items) {
      assert.ok(item.depth >= 0 && item.depth <= Math.min(limit, 8));
      limit = item.depth + Number(container(item));
    }
  }
});
