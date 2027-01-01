import type { Row, Options } from "./engine.ts";
declare const wp: {
  element: typeof import("react");
  i18n: { __: (s: string, d: string) => string };
};
const React = wp.element,
  { __ } = wp.i18n;
type Field = NonNullable<Options["cardFields"]>[number];
export function QueryDesigner({
  row,
  change,
}: {
  row: Row;
  change: (patch: Options) => void;
}) {
  const opt = row.opts ?? {},
    shop = row.type === "products";
  const fields: Field[] =
    opt.cardFields ??
    (row.type === "portfolio" ? ["image", "title"] : ["title"]);
  const labels: Record<Field, string> = {
    title: __("Title", "dusk-builder"),
    excerpt: __("Excerpt", "dusk-builder"),
    author: __("Author", "dusk-builder"),
    image: __("Featured image", "dusk-builder"),
    date: __("Publication date", "dusk-builder"),
    categories: __("Categories", "dusk-builder"),
    price: __("Price", "dusk-builder"),
    purchase: __("Purchase action", "dusk-builder"),
    sku: __("SKU", "dusk-builder"),
    rating: __("Product rating", "dusk-builder"),
    tags: __("Tags", "dusk-builder"),
    stock: __("Stock", "dusk-builder"),
  };
  const allowed: Field[] = shop
    ? [
        "title",
        "image",
        "excerpt",
        "price",
        "stock",
        "purchase",
        "sku",
        "rating",
        "categories",
        "tags",
      ]
    : ["title", "image", "excerpt", "author", "date", "categories", "tags"];
  function move(i: number, by: number) {
    const next = fields.slice();
    next.splice(i + by, 0, ...next.splice(i, 1));
    change({ cardFields: next });
  }
  return (
    <section className="db-options">
      <h3>{__("Query designer", "dusk-builder")}</h3>
      {row.type === "posts" && (
        <label>
          {__("Content source", "dusk-builder")}
          <select
            value={opt.querySource ?? "post"}
            onChange={(e) =>
              change({ querySource: e.target.value as Options["querySource"] })
            }
          >
            <option value="post">{__("Posts", "dusk-builder")}</option>
            <option value="page">{__("Pages", "dusk-builder")}</option>
          </select>
        </label>
      )}
      {shop && (
        <>
          <label>
            {__("Tag slug", "dusk-builder")}
            <input
              type="text"
              maxLength={100}
              value={opt.queryTag ?? ""}
              onChange={(e) => change({ queryTag: e.target.value })}
            />
          </label>
          <label>
            <input
              type="checkbox"
              checked={!!opt.onlyFeatured}
              onChange={(e) => change({ onlyFeatured: e.target.checked })}
            />
            {__("Featured products only", "dusk-builder")}
          </label>
          <label>
            <input
              type="checkbox"
              checked={!!opt.onlyAvailable}
              onChange={(e) => change({ onlyAvailable: e.target.checked })}
            />
            {__("In-stock products only", "dusk-builder")}
          </label>
        </>
      )}
      {!shop && (
        <>
          <label>
            {__("Search phrase", "dusk-builder")}
            <input
              type="text"
              maxLength={100}
              value={opt.querySearch ?? ""}
              onChange={(e) => change({ querySearch: e.target.value })}
            />
          </label>
          <label>
            {__("Author ID", "dusk-builder")}
            <input
              type="number"
              min={0}
              max={2147483647}
              value={opt.queryAuthor || ""}
              onChange={(e) =>
                change({
                  queryAuthor: Math.max(
                    0,
                    Math.min(2147483647, Math.trunc(Number(e.target.value))),
                  ),
                })
              }
            />
          </label>
          {(row.type === "portfolio" || opt.querySource !== "page") && (
            <label>
              {__("Tag slug", "dusk-builder")}
              <input
                type="text"
                maxLength={100}
                value={opt.queryTag ?? ""}
                onChange={(e) => change({ queryTag: e.target.value })}
              />
            </label>
          )}
        </>
      )}
      <label>
        {__("Skip results", "dusk-builder")}
        <input
          type="number"
          min={0}
          max={500}
          value={opt.queryOffset || ""}
          onChange={(e) =>
            change({
              queryOffset: Math.max(
                0,
                Math.min(500, Math.trunc(Number(e.target.value))),
              ),
            })
          }
        />
      </label>
      <h3>{__("Result template", "dusk-builder")}</h3>
      {fields.map((field, i) => (
        <fieldset key={field}>
          <legend>
            {i + 1} · {labels[field]}
          </legend>
          <button
            aria-label={__("Move up", "dusk-builder") + " " + labels[field]}
            disabled={!i}
            onClick={() => move(i, -1)}
          >
            ↑
          </button>
          <button
            aria-label={__("Move down", "dusk-builder") + " " + labels[field]}
            disabled={i === fields.length - 1}
            onClick={() => move(i, 1)}
          >
            ↓
          </button>
          {field !== "title" && (
            <button
              aria-label={__("Remove", "dusk-builder") + " " + labels[field]}
              onClick={() =>
                change({ cardFields: fields.filter((f) => f !== field) })
              }
            >
              ×
            </button>
          )}
        </fieldset>
      ))}
      {allowed
        .filter((key) => !fields.includes(key))
        .map((key) => (
          <button
            key={key}
            onClick={() => change({ cardFields: [...fields, key] })}
          >
            + {labels[key]}
          </button>
        ))}
    </section>
  );
}
