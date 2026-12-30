import { create, type Layout, type Row } from "./engine.ts";
function record(v: unknown): Record<string, unknown> {
  if (!v || typeof v !== "object" || Array.isArray(v)) throw Error();
  return v as Record<string, unknown>;
}
function plain(v: unknown) {
  if (typeof v !== "string") return "";
  const entities: Record<string, string> = {
    amp: "&",
    lt: "<",
    gt: ">",
    quot: '"',
    nbsp: " ",
    "#39": "'",
  };
  return v
    .replace(/<[^<>]*>/g, (tag) =>
      /^<(br\b|\/p\b|\/li\b)/i.test(tag) ? "\n" : "",
    )
    .replace(/&(amp|lt|gt|quot|nbsp|#39);/g, (_, k) => entities[k])
    .trim();
}
export function convert(input: unknown, accent: string) {
  const rows: Row[] = [],
    skipped: {
      path: string;
      source: string;
      kind: string;
      reason: "unsupported" | "empty" | "link" | "dynamic";
    }[] = [],
    mapped: { path: string; source: string; row: string; ignored: string[] }[] =
      [],
    images: { id: string; label: string }[] = [];
  let count = 0;
  function walk(list: unknown, depth: number, parent: string) {
    if (!Array.isArray(list)) throw Error();
    list.forEach((value, i) => {
      if (++count > 3000 || depth > 8) throw Error();
      const node = record(value),
        path = parent + (i + 1),
        type = node.elType;
      const source =
        typeof node.id === "string" && /^[a-zA-Z0-9_-]{1,64}$/.test(node.id)
          ? node.id
          : path;
      if (type === "section" || type === "column" || type === "container") {
        const start = rows.length;
        rows.push(create(type === "section" ? "grid" : "stack", "", depth));
        walk(node.elements, depth + 1, path + ".");
        if (rows.length === start + 1) rows.pop();
        else
          mapped.push({
            path,
            source,
            row: rows[start].id,
            ignored: Object.keys(node.settings ?? {}),
          });
        return;
      }
      if (type !== "widget" || typeof node.widgetType !== "string")
        throw Error();
      const kind = node.widgetType;
      const omit = (reason: (typeof skipped)[number]["reason"]) =>
        skipped.push({ path, source, kind: kind.slice(0, 80), reason });
      if (!["heading", "text-editor", "button", "image"].includes(kind))
        return omit("unsupported");
      const s = record(
        Array.isArray(node.settings) && !node.settings.length
          ? {}
          : (node.settings ?? {}),
      );
      if (s.__dynamic__ && Object.keys(s.__dynamic__).length)
        return omit("dynamic");
      function add(row: Row) {
        const used = new Set(
          kind === "image"
            ? ["image"]
            : kind === "button"
              ? ["text", "link"]
              : kind === "heading"
                ? ["title"]
                : ["editor"],
        );
        if (s.align === "center" || s.align === "start" || s.align === "end") {
          row.align = s.align;
          used.add("align");
        }
        if (kind !== "image") {
          for (const [suffix, prop] of [
            ["", "size"],
            ["_tablet", "tablet"],
            ["_mobile", "phone"],
          ] as const) {
            const key = "typography_font_size" + suffix,
              v = s[key];
            if (!v || typeof v !== "object" || Array.isArray(v)) continue;
            const { unit, size } = record(v);
            if (
              unit === "px" &&
              typeof size === "number" &&
              Number.isInteger(size) &&
              size >= 10 &&
              size <= 128
            ) {
              row[prop] = size;
              used.add(key);
            }
          }
        }
        mapped.push({
          path,
          source,
          row: row.id,
          ignored: Object.keys(s).filter((k) => !used.has(k)),
        });
        rows.push(row);
      }
      if (kind === "image") {
        const image = record(s.image),
          row = create("image", plain(image.alt), depth);
        images.push({
          id: row.id,
          label:
            path +
            " · " +
            (typeof image.url === "string"
              ? image.url.split(/[?#]/)[0].split("/").pop()?.slice(0, 100) ||
                kind
              : kind),
        });
        add(row);
        return;
      }
      const text = plain(
        kind === "heading" ? s.title : kind === "button" ? s.text : s.editor,
      );
      if (!text) return omit("empty");
      if (kind === "button") {
        const url = s.link ? record(s.link).url : null;
        if (
          typeof url !== "string" ||
          !/^(https:\/\/[^\s\\]+|\/(?![\/\\])[^\s\\]*|#[\w-]+)$/i.test(url)
        )
          return omit("link");
        add({ ...create("button", text, depth), extra: url });
      } else add(create(kind === "heading" ? "heading" : "text", text, depth));
    });
  }
  walk(record(input).content, 0, "");
  const doc: Layout = { version: 1, accent, rows };
  return { doc, skipped, images, mapped };
}
