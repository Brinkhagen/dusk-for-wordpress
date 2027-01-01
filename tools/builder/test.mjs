import { bulkCommand, command, insert, create, Timeline } from "./engine.ts";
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

test("bulk duplication deduplicates selected children and preserves distinct subtrees", () => {
  const ids = new Set([base.rows[0].id, base.rows[1].id, base.rows[3].id]);
  const next = bulkCommand(frame, ids, "duplicate");
  assert.equal(next.doc.rows.length, 8);
  assert.deepEqual(
    next.doc.rows.map((r) => r.depth),
    [0, 1, 1, 0, 1, 1, 0, 0],
  );
  assert.equal(new Set(next.doc.rows.map((r) => r.id)).size, 8);
  assert.deepEqual(
    next.doc.rows.slice(3, 6).map(({ id, ...row }) => row),
    base.rows.slice(0, 3).map(({ id, ...row }) => row),
  );
  assert.equal(next.selected, next.doc.rows[3].id);
  assert.equal(frame.doc.rows.length, 4);
});

test("bulk deletion is atomic, ignores stale IDs and supports one-step undo and redo", () => {
  const h = new Timeline(base);
  const ids = new Set([base.rows[0].id, base.rows[2].id, "missing"]);
  const next = bulkCommand(h.current, ids, "delete");
  h.commit(next);
  assert.deepEqual(next.doc.rows, [base.rows[3]]);
  assert.equal(next.selected, base.rows[3].id);
  h.travel();
  assert.deepEqual(h.current, frame);
  h.travel(true);
  assert.deepEqual(h.current, next);
  assert.equal(bulkCommand(next, new Set(["missing"]), "delete"), next);
  const empty = bulkCommand(next, new Set([base.rows[3].id]), "delete");
  assert.equal(empty.selected, "");
  assert.equal(empty.doc.rows.length, 0);
});

test("bulk operations honor the document cap without partial duplication", () => {
  const rows = Array.from({ length: 2999 }, () => create("text", ""));
  const f = { doc: { ...base, rows }, selected: rows[0].id };
  assert.equal(
    bulkCommand(f, new Set([rows[0].id, rows[1].id]), "duplicate"),
    f,
  );
  assert.equal(
    bulkCommand(f, new Set([rows[0].id]), "duplicate").doc.rows.length,
    3000,
  );
  const all = new Set(rows.map((r) => r.id));
  assert.equal(bulkCommand(f, all, "delete").doc.rows.length, 0);
  assert.equal(rows.length, 2999);
});

test("bulk duplication rejects costly output, oversized payloads and native store slots", () => {
  const costly = Array.from({ length: 4 }, () => create("component", ""));
  const costFrame = { doc: { ...base, rows: costly }, selected: costly[0].id };
  assert.equal(
    bulkCommand(costFrame, new Set([costFrame.selected]), "duplicate"),
    costFrame,
  );
  const slot = create("checkout", "");
  const shop = { doc: { ...base, rows: [slot] }, selected: slot.id };
  assert.equal(bulkCommand(shop, new Set([slot.id]), "duplicate"), shop);
  const long = Array.from({ length: 100 }, () =>
    create("text", "é".repeat(3000)),
  );
  const textFrame = { doc: { ...base, rows: long }, selected: long[0].id };
  assert.equal(
    bulkCommand(textFrame, new Set(long.map((r) => r.id)), "duplicate"),
    textFrame,
  );
});

import { convert } from "./migration.ts";
test("Bound foreign content and never trust attachment IDs", () => {
  const img = {
    elType: "widget",
    widgetType: "image",
    settings: { image: { id: 99, url: "https://remote.invalid/x?secret" } },
  };
  const parse = (content) => convert({ content }, base.accent);
  const result = parse([img]);
  assert.equal(result.doc.rows[0].extra, "");
  assert.doesNotMatch(JSON.stringify(result), /secret|remote.invalid/);
  let elements = [img];
  for (let i = 0; i < 9; i++) elements = [{ elType: "container", elements }];
  for (const invalid of [
    elements,
    Array(3001).fill(img),
    [null],
    {},
    [{ elType: "section" }],
  ])
    assert.throws(() => parse(invalid));
});

test("Portable static widgets preserve units, reject lossy numbers and disclose omitted fields", () => {
  const node = (widgetType, settings) => ({
    elType: "widget",
    widgetType,
    settings,
  });
  const data = convert(
    {
      content: [
        node("divider", { color: "private" }),
        node("spacer", { space: { size: 38, unit: "px" } }),
        node("blockquote", {
          blockquote_content: "<em>North</em> &amp; South",
          author: "omitted",
        }),
        node("progress", { title: "Done", percent: { size: 82, unit: "%" } }),
        node("star-rating", { title: "Score", rating: { size: 4 } }),
        node("star-rating", { rating: { size: 4.5 } }),
        node("spacer", { space: { size: 32, unit: "rem" } }),
        node("progress", { percent: { size: 101 } }),
        node("star-rating", { rating: { size: 4 }, rating_scale: "10" }),
        node("divider", { __dynamic__: { color: "private" } }),
      ],
    },
    base.accent,
  );
  assert.deepEqual(
    data.doc.rows.map((r) => [r.type, r.text, r.extra]),
    [
      ["rule", "", ""],
      ["spacer", "", "38"],
      ["quote", "North & South", ""],
      ["progress", "Done", "82"],
      ["stars", "Score", "4"],
    ],
  );
  assert.deepEqual(
    data.skipped.map((x) => x.reason),
    ["unsupported", "unsupported", "unsupported", "unsupported", "dynamic"],
  );
  assert.deepEqual(data.mapped[2].ignored, ["author"]);
  assert.doesNotMatch(JSON.stringify(data), /private|omitted/);
});
