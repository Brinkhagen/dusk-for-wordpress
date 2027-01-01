export const kinds = [
  "stack",
  "grid",
  "heading",
  "text",
  "quote",
  "button",
  "image",
  "list",
  "details",
  "popup",
  "rule",
  "title",
  "site",
  "posts",
  "products",
  "search",
  "video",
  "audio",
  "progress",
  "code",
  "date",
  "nav",
  "contact",
  "field",
  "rich",
  "author",
  "excerpt",
  "featured",
  "body",
  "results",
  "modal",
  "price",
  "stock",
  "productimage",
  "rating",
  "sku",
  "buy",
  "cartlink",
  "accordion",
  "testimonial",
  "notice",
  "table",
  "breadcrumb",
  "tags",
  "categories",
  "gallery",
  "component",
  "drawer",
  "profilelinks",
  "contactlinks",
  "contents",
  "reading",
  "social",
  "announcement",
  "tabs",
  "slides",
  "pricing",
  "playlist",
  "megamenu",
  "portfolio",
  "sidebar",
  "shortcode",
  "readmore",
  "sharelinks",
  "maplink",
  "lottie",
  "googlemap",
  "fbpage",
  "fbpost",
  "fbvideo",
  "fbshare",
  "categoryimage",
  "paylink",
  "carousel",
  "spacer",
  "stars",
  "counter",
  "countdown",
  "logo",
  "archiveheading",
  "archivetext",
  "postnav",
  "sitemap",
  "anchor",
  "iconbox",
  "flip",
  "curve",
  "markup",
  "cart",
  "checkout",
  "producttabs",
  "myaccount",
  "related",
  "upsells",
  "productexcerpt",
  "attributes",
] as const;
export type Kind = (typeof kinds)[number];
export type Row = {
  id: string;
  type: Kind;
  depth: number;
  text: string;
  css?: string;
  opts?: Options;
  extra: string;
  size: number;
  tablet: number;
  phone: number;
  space: number;
  align: "start" | "center" | "end";
  tone: "aurora" | "plain" | "ink" | "tint" | "accent";
  show: "all" | "wide" | "small";
};
export type Layout = { version: 1; accent: string; rows: Row[] };
export type Frame = { doc: Layout; selected: string };
export type Action =
  "up" | "down" | "in" | "out" | "duplicate" | "delete" | "drop";
export const container = (r: Row) => r.type === "stack" || r.type === "grid";
export function create(type: Kind, text: string, depth = 0): Row {
  const large = type === "heading" || type === "title";
  return {
    id: crypto.randomUUID(),
    type,
    depth,
    text,
    extra:
      type === "counter"
        ? "100"
        : type === "spacer"
          ? "32"
          : type === "stars"
            ? "5"
            : type === "iconbox"
              ? "✦"
              : type === "field"
                ? "subtitle"
                : type === "button"
                  ? "/"
                  : type === "progress"
                    ? "60"
                    : "",
    size: large ? 48 : 18,
    tablet: large ? 38 : 17,
    phone: large ? 30 : 16,
    space: container({ type } as Row) ? 24 : 12,
    align: "start",
    tone: "plain",
    show: "all",
  };
}
export function end(rows: Row[], i: number) {
  let j = i + 1;
  while (j < rows.length && rows[j].depth > rows[i].depth) j++;
  return j;
}
export function command(
  frame: Frame,
  action: Action,
  destination?: string,
): Frame {
  const { doc, selected } = frame,
    rows = doc.rows.slice(),
    i = rows.findIndex((r) => r.id === selected);
  if (i < 0) return frame;
  const j = end(rows, i),
    d = rows[i].depth,
    chunk = rows.slice(i, j);
  let target = i,
    change = 0;
  if (action === "delete") {
    rows.splice(i, j - i);
    return {
      doc: { ...doc, rows },
      selected: rows[Math.min(i, rows.length - 1)]?.id ?? "",
    };
  }
  if (action === "duplicate") {
    if (rows.length + chunk.length > 3000) return frame;
    const copied = chunk.map((r) => ({ ...r, id: crypto.randomUUID() }));
    rows.splice(j, 0, ...copied);
    return { doc: { ...doc, rows }, selected: copied[0].id };
  }
  if (action === "up" || action === "in") {
    target = i - 1;
    while (target >= 0 && rows[target].depth > d) target--;
    if (target < 0 || rows[target].depth !== d) return frame;
    if (action === "in") {
      if (!container(rows[target])) return frame;
      target = i;
      change = 1;
    }
  } else if (action === "out") {
    if (!d) return frame;
    target = j;
    while (target < rows.length && rows[target].depth >= d) target++;
    change = -1;
  } else if (action === "down") {
    if (!rows[j] || rows[j].depth !== d) return frame;
    target = end(rows, j);
  } else {
    target = rows.findIndex((r) => r.id === destination);
    if (target < 0 || (target >= i && target < j)) return frame;
    change = rows[target].depth - d;
    if (container(rows[target])) {
      target = end(rows, target);
      change++;
    }
  }
  if (chunk.some((r) => r.depth + change > 8)) return frame;
  rows.splice(i, j - i);
  rows.splice(
    target > i ? target - chunk.length : target,
    0,
    ...chunk.map((r) => (change ? { ...r, depth: r.depth + change } : r)),
  );
  return { doc: { ...doc, rows }, selected };
}
// Mirror the document cost ceiling in document.php for bulk editing.
const dynamicKinds = new Set<Kind>([
  "drawer",
  "profilelinks",
  "contactlinks",
  "contents",
  "reading",
  "social",
  "announcement",
  "tabs",
  "slides",
  "pricing",
  "sidebar",
  "shortcode",
  "flip",
  "curve",
  "markup",
  "playlist",
  "megamenu",
  "portfolio",
  "readmore",
  "sharelinks",
  "maplink",
  "lottie",
  "googlemap",
  "fbpage",
  "fbpost",
  "fbvideo",
  "fbshare",
  "categoryimage",
  "paylink",
  "carousel",
  "sitemap",
  "postnav",
  "archivetext",
  "archiveheading",
  "logo",
  "countdown",
  "counter",
  "related",
  "upsells",
  "productexcerpt",
  "producttabs",
  "attributes",
  "posts",
  "products",
  "nav",
  "search",
  "contact",
  "modal",
  "results",
  "gallery",
  "body",
  "price",
  "stock",
  "productimage",
  "rating",
  "sku",
  "buy",
  "featured",
  "author",
  "categories",
  "tags",
  "breadcrumb",
  "excerpt",
]);
const nativeStoreSlots = new Set<Kind>(["cart", "checkout", "myaccount"]);
const rowCost = (r: Row) =>
  r.type === "component"
    ? 50
    : dynamicKinds.has(r.type)
      ? 10
      : ["image", "video", "audio"].includes(r.type)
        ? 1
        : 0;

// A selection may contain both a container and its children. Operate on
// disjoint roots so each subtree is copied or removed exactly once.
export function bulkCommand(
  frame: Frame,
  ids: ReadonlySet<string>,
  action: "duplicate" | "delete",
): Frame {
  const { doc } = frame;
  const rows = doc.rows;
  const ranges: { start: number; stop: number }[] = [];
  let count = 0;
  let additionalCost = 0;
  for (let i = 0; i < rows.length; i++) {
    if (!ids.has(rows[i].id)) continue;
    const stop = end(rows, i);
    ranges.push({ start: i, stop });
    count += stop - i;
    if (action === "duplicate") {
      for (let j = i; j < stop; j++) {
        if (nativeStoreSlots.has(rows[j].type)) return frame;
        additionalCost += rowCost(rows[j]);
      }
    }
    i = stop - 1;
  }
  if (
    !count ||
    (action === "duplicate" &&
      (rows.length + count > 3000 ||
        rows.reduce((cost, row) => cost + rowCost(row), 0) + additionalCost >
          200))
  )
    return frame;

  const result: Row[] = [];
  let cursor = 0;
  let selected = "";
  for (const { start, stop } of ranges) {
    result.push(...rows.slice(cursor, start));
    if (action === "duplicate") {
      const copy = rows.slice(start, stop).map((r) => ({
        ...r,
        id: crypto.randomUUID(),
      }));
      result.push(...rows.slice(start, stop), ...copy);
      if (!selected) selected = copy[0].id;
    }
    cursor = stop;
  }
  result.push(...rows.slice(cursor));
  if (action === "delete")
    selected = result[Math.min(ranges[0].start, result.length - 1)]?.id ?? "";
  const next = { ...doc, rows: result };
  // Allow for the REST draft envelope and a safely bounded revision number.
  if (
    action === "duplicate" &&
    new TextEncoder().encode(
      JSON.stringify({
        op: "draft",
        doc: next,
        rev: Number.MAX_SAFE_INTEGER,
      }),
    ).length > 1048576
  )
    return frame;
  return { doc: next, selected };
}
export function insert(f: Frame, row: Row) {
  const rows = f.doc.rows.slice(),
    index = rows.findIndex((r) => r.id === f.selected);
  if (rows.length >= 3000) return f;
  const parent = rows[index];
  const depth = parent
    ? Math.min(8, parent.depth + Number(container(parent)))
    : 0;
  rows.splice(index < 0 ? rows.length : end(rows, index), 0, { ...row, depth });
  return { doc: { ...f.doc, rows }, selected: row.id };
}
export class Timeline {
  past: Frame[] = [];
  future: Frame[] = [];
  key = "";
  stamp = 0;
  current: Frame;
  constructor(doc: Layout) {
    this.current = { doc, selected: doc.rows[0]?.id ?? "" };
  }
  commit(next: Frame, key = "") {
    if (next === this.current) return;
    if (!key || key !== this.key || Date.now() - this.stamp > 700) {
      this.past.push(this.current);
      if (this.past.length > 80) this.past.shift();
    }
    this.key = key;
    this.stamp = Date.now();
    this.current = next;
    this.future = [];
  }
  travel(redo = false) {
    const next = (redo ? this.future : this.past).pop();
    if (next) {
      (redo ? this.past : this.future).push(this.current);
      this.current = next;
      this.key = "";
    }
  }
}
export type Field = {
  label: string;
  kind:
    | "text"
    | "email"
    | "number"
    | "date"
    | "checkbox"
    | "select"
    | "textarea"
    | "tel";
  required: boolean;
  choices: string;
  when?: {
    source: number;
    op: "equals" | "differs" | "filled" | "empty";
    value: string;
  };
};
export type Options = {
  tabletSpace?: number;
  phoneSpace?: number;
  columns?: number;
  tabletColumns?: number;
  phoneColumns?: number;
  onlyFeatured?: boolean;
  onlyAvailable?: boolean;
  querySearch?: string;
  queryTag?: string;
  queryOffset?: number;
  queryAuthor?: number;
  querySource?: "post" | "page";
  cardFields?: (
    | "title"
    | "excerpt"
    | "date"
    | "author"
    | "image"
    | "categories"
    | "price"
    | "stock"
    | "purchase"
    | "sku"
    | "rating"
    | "tags"
  )[];
  limit?: number;
  pins?: { x: number; y: number; note: string }[];
  filterCategories?: boolean;
  cyclePosts?: boolean;
  sort?: "newest" | "oldest" | "title";
  checkout?: "default" | "split" | "stack";
  duration?: number;
  delay?: number;
  motion?: "none" | "rise" | "lift" | "fade" | "zoom" | "reveal";
  trigger?: "click" | "delay" | "scroll" | "exit";
  once?: boolean;
  global?: boolean;
  revisionKey?: string;
  webhook?: string;
  attachment?: "off" | "optional" | "required";
  inbox?: boolean;
  steps?: boolean;
  fields?: Field[];
  name?: string;
};
export function padding(row: Row, mode: "size" | "tablet" | "phone") {
  return (
    (mode === "phone"
      ? row.opts?.phoneSpace
      : mode === "tablet"
        ? row.opts?.tabletSpace
        : undefined) ?? row.space
  );
}
export function fragment(f: Frame): Layout {
  const rows = f.doc.rows,
    i = rows.findIndex((r) => r.id === f.selected);
  if (i < 0) return { ...f.doc, rows: [] };
  return {
    ...f.doc,
    rows: rows
      .slice(i, end(rows, i))
      .map((r) => ({ ...r, depth: r.depth - rows[i].depth })),
  };
}
export function paste(f: Frame, doc: Layout): Frame {
  const rows = f.doc.rows.slice(),
    i = rows.findIndex((r) => r.id === f.selected);
  const depth = i < 0 ? 0 : rows[i].depth + Number(container(rows[i]));
  if (
    !doc.rows.length ||
    rows.length + doc.rows.length > 3000 ||
    doc.rows.some((r) => r.depth + depth > 8)
  )
    return f;
  const copy = doc.rows.map((r) => ({
    ...r,
    id: crypto.randomUUID(),
    depth: r.depth + depth,
  }));
  rows.splice(i < 0 ? rows.length : end(rows, i), 0, ...copy);
  return { doc: { ...f.doc, rows }, selected: copy[0].id };
}
