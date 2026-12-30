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
    skipped: string[] = [],
    images: { id: string; label: string }[] = [];
  let count = 0;
  function walk(list: unknown, depth: number, parent: string) {
    if (!Array.isArray(list)) throw Error();
    list.forEach((value, i) => {
      if (++count > 3000 || depth > 8) throw Error();
      const node = record(value),
        path = parent + (i + 1),
        type = node.elType;
      if (type === "section" || type === "column" || type === "container") {
        const start = rows.length;
        rows.push(create(type === "section" ? "grid" : "stack", "", depth));
        walk(node.elements, depth + 1, path + ".");
        if (rows.length === start + 1) rows.pop();
        return;
      }
      if (type !== "widget" || typeof node.widgetType !== "string")
        throw Error();
      const kind = node.widgetType;
      const omit = () => skipped.push(path + " · " + kind.slice(0, 80));
      if (!["heading", "text-editor", "button", "image"].includes(kind))
        return omit();
      const s = record(node.settings);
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
        rows.push(row);
        return;
      }
      const text = plain(
        kind === "heading" ? s.title : kind === "button" ? s.text : s.editor,
      );
      if (!text) return omit();
      if (kind === "button") {
        const url = s.link ? record(s.link).url : null;
        if (
          typeof url !== "string" ||
          !/^(https:\/\/[^\s\\]+|\/(?![\/\\])[^\s\\]*|#[\w-]+)$/i.test(url)
        )
          return omit();
        rows.push({ ...create("button", text, depth), extra: url });
      } else
        rows.push(create(kind === "heading" ? "heading" : "text", text, depth));
    });
  }
  walk(record(input).content, 0, "");
  const doc: Layout = { version: 1, accent, rows };
  return { doc, skipped, images };
}
