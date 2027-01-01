"use strict";
(() => {
  var __defProp = Object.defineProperty;
  var __defNormalProp = (obj, key, value) => key in obj ? __defProp(obj, key, { enumerable: true, configurable: true, writable: true, value }) : obj[key] = value;
  var __publicField = (obj, key, value) => __defNormalProp(obj, typeof key !== "symbol" ? key + "" : key, value);

  // engine.ts
  var kinds = [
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
    "attributes"
  ];
  var container = (r) => r.type === "stack" || r.type === "grid";
  function create(type, text, depth = 0) {
    const large = type === "heading" || type === "title";
    return {
      id: crypto.randomUUID(),
      type,
      depth,
      text,
      extra: type === "counter" ? "100" : type === "spacer" ? "32" : type === "stars" ? "5" : type === "iconbox" ? "\u2726" : type === "field" ? "subtitle" : type === "button" ? "/" : type === "progress" ? "60" : "",
      size: large ? 48 : 18,
      tablet: large ? 38 : 17,
      phone: large ? 30 : 16,
      space: container({ type }) ? 24 : 12,
      align: "start",
      tone: "plain",
      show: "all"
    };
  }
  function end(rows, i) {
    let j = i + 1;
    while (j < rows.length && rows[j].depth > rows[i].depth) j++;
    return j;
  }
  function command(frame, action, destination) {
    const { doc, selected } = frame, rows = doc.rows.slice(), i = rows.findIndex((r) => r.id === selected);
    if (i < 0) return frame;
    const j = end(rows, i), d = rows[i].depth, chunk = rows.slice(i, j);
    let target = i, change = 0;
    if (action === "delete") {
      rows.splice(i, j - i);
      return {
        doc: { ...doc, rows },
        selected: rows[Math.min(i, rows.length - 1)]?.id ?? ""
      };
    }
    if (action === "duplicate") {
      if (rows.length + chunk.length > 3e3) return frame;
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
      if (target < 0 || target >= i && target < j) return frame;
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
      ...chunk.map((r) => change ? { ...r, depth: r.depth + change } : r)
    );
    return { doc: { ...doc, rows }, selected };
  }
  var dynamicKinds = /* @__PURE__ */ new Set([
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
    "excerpt"
  ]);
  var nativeStoreSlots = /* @__PURE__ */ new Set(["cart", "checkout", "myaccount"]);
  var rowCost = (r) => r.type === "component" ? 50 : dynamicKinds.has(r.type) ? 10 : ["image", "video", "audio"].includes(r.type) ? 1 : 0;
  function bulkCommand(frame, ids, action) {
    const { doc } = frame;
    const rows = doc.rows;
    const ranges = [];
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
    if (!count || action === "duplicate" && (rows.length + count > 3e3 || rows.reduce((cost, row) => cost + rowCost(row), 0) + additionalCost > 200))
      return frame;
    const result = [];
    let cursor = 0;
    let selected = "";
    for (const { start, stop } of ranges) {
      result.push(...rows.slice(cursor, start));
      if (action === "duplicate") {
        const copy = rows.slice(start, stop).map((r) => ({
          ...r,
          id: crypto.randomUUID()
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
    if (action === "duplicate" && new TextEncoder().encode(
      JSON.stringify({
        op: "draft",
        doc: next,
        rev: Number.MAX_SAFE_INTEGER
      })
    ).length > 1048576)
      return frame;
    return { doc: next, selected };
  }
  function insert(f, row) {
    const rows = f.doc.rows.slice(), index = rows.findIndex((r) => r.id === f.selected);
    if (rows.length >= 3e3) return f;
    const parent = rows[index];
    const depth = parent ? Math.min(8, parent.depth + Number(container(parent))) : 0;
    rows.splice(index < 0 ? rows.length : end(rows, index), 0, { ...row, depth });
    return { doc: { ...f.doc, rows }, selected: row.id };
  }
  var Timeline = class {
    constructor(doc) {
      __publicField(this, "past", []);
      __publicField(this, "future", []);
      __publicField(this, "key", "");
      __publicField(this, "stamp", 0);
      __publicField(this, "current");
      this.current = { doc, selected: doc.rows[0]?.id ?? "" };
    }
    commit(next, key = "") {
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
  };
  function padding(row, mode) {
    return (mode === "phone" ? row.opts?.phoneSpace : mode === "tablet" ? row.opts?.tabletSpace : void 0) ?? row.space;
  }
  function fragment(f) {
    const rows = f.doc.rows, i = rows.findIndex((r) => r.id === f.selected);
    if (i < 0) return { ...f.doc, rows: [] };
    return {
      ...f.doc,
      rows: rows.slice(i, end(rows, i)).map((r) => ({ ...r, depth: r.depth - rows[i].depth }))
    };
  }
  function paste(f, doc) {
    const rows = f.doc.rows.slice(), i = rows.findIndex((r) => r.id === f.selected);
    const depth = i < 0 ? 0 : rows[i].depth + Number(container(rows[i]));
    if (!doc.rows.length || rows.length + doc.rows.length > 3e3 || doc.rows.some((r) => r.depth + depth > 8))
      return f;
    const copy = doc.rows.map((r) => ({
      ...r,
      id: crypto.randomUUID(),
      depth: r.depth + depth
    }));
    rows.splice(i < 0 ? rows.length : end(rows, i), 0, ...copy);
    return { doc: { ...f.doc, rows }, selected: copy[0].id };
  }

  // migration.ts
  function record(v) {
    if (!v || typeof v !== "object" || Array.isArray(v)) throw Error();
    return v;
  }
  function plain(v) {
    if (typeof v !== "string") return "";
    const entities = {
      amp: "&",
      lt: "<",
      gt: ">",
      quot: '"',
      nbsp: " ",
      "#39": "'"
    };
    return v.replace(
      /<[^<>]*>/g,
      (tag) => /^<(br\b|\/p\b|\/li\b)/i.test(tag) ? "\n" : ""
    ).replace(/&(amp|lt|gt|quot|nbsp|#39);/g, (_, k) => entities[k]).trim();
  }
  function convert(input, accent) {
    const rows = [], skipped = [], mapped = [], images = [];
    let count = 0;
    function walk(list, depth, parent) {
      if (!Array.isArray(list)) throw Error();
      list.forEach((value, i) => {
        if (++count > 3e3 || depth > 8) throw Error();
        const node = record(value), path2 = parent + (i + 1), type = node.elType;
        const source = typeof node.id === "string" && /^[a-zA-Z0-9_-]{1,64}$/.test(node.id) ? node.id : path2;
        if (type === "section" || type === "column" || type === "container") {
          const start = rows.length;
          rows.push(create(type === "section" ? "grid" : "stack", "", depth));
          walk(node.elements, depth + 1, path2 + ".");
          if (rows.length === start + 1) rows.pop();
          else
            mapped.push({
              path: path2,
              source,
              row: rows[start].id,
              ignored: Object.keys(node.settings ?? {})
            });
          return;
        }
        if (type !== "widget" || typeof node.widgetType !== "string")
          throw Error();
        const kind = node.widgetType;
        const omit = (reason) => skipped.push({ path: path2, source, kind: kind.slice(0, 80), reason });
        if (![
          "heading",
          "text-editor",
          "button",
          "image",
          "divider",
          "spacer",
          "blockquote",
          "star-rating",
          "progress"
        ].includes(kind))
          return omit("unsupported");
        const s = record(
          Array.isArray(node.settings) && !node.settings.length ? {} : node.settings ?? {}
        );
        if (s.__dynamic__ && Object.keys(s.__dynamic__).length)
          return omit("dynamic");
        function add(row, keys) {
          const used = new Set(keys);
          if (s.align === "center" || s.align === "start" || s.align === "end") {
            row.align = s.align;
            used.add("align");
          }
          if (kind !== "image") {
            for (const [suffix, prop] of [
              ["", "size"],
              ["_tablet", "tablet"],
              ["_mobile", "phone"]
            ]) {
              const key = "typography_font_size" + suffix, v = s[key];
              if (!v || typeof v !== "object" || Array.isArray(v)) continue;
              const { unit, size } = record(v);
              if (unit === "px" && typeof size === "number" && Number.isInteger(size) && size >= 10 && size <= 128) {
                row[prop] = size;
                used.add(key);
              }
            }
          }
          mapped.push({
            path: path2,
            source,
            row: row.id,
            ignored: Object.keys(s).filter((k) => !used.has(k))
          });
          rows.push(row);
        }
        if (kind === "divider") {
          add(create("rule", "", depth), []);
          return;
        }
        if (kind === "blockquote") {
          const quote = plain(s.blockquote_content);
          if (!quote) return omit("empty");
          add(create("quote", quote, depth), ["blockquote_content"]);
          return;
        }
        if (kind === "spacer" || kind === "progress" || kind === "star-rating") {
          const key = kind === "spacer" ? "space" : kind === "progress" ? "percent" : "rating";
          const setting = s[key];
          const control = typeof setting === "object" && setting !== null && !Array.isArray(setting) ? record(setting) : {};
          const amount = control.size;
          const max = kind === "spacer" ? 500 : kind === "progress" ? 100 : 5;
          if (typeof amount !== "number" || !Number.isInteger(amount) || amount < 0 || amount > max || kind === "spacer" && control.unit !== "px" || kind === "progress" && control.unit !== void 0 && control.unit !== "%" || kind === "star-rating" && s.rating_scale !== void 0 && String(s.rating_scale) !== "5")
            return omit("unsupported");
          const row = create(
            kind === "star-rating" ? "stars" : kind,
            kind === "spacer" ? "" : plain(s.title),
            depth
          );
          row.extra = String(amount);
          add(row, kind === "spacer" ? [key] : [key, "title"]);
          return;
        }
        if (kind === "image") {
          const image = record(s.image), row = create("image", plain(image.alt), depth);
          images.push({
            id: row.id,
            label: path2 + " \xB7 " + (typeof image.url === "string" ? image.url.split(/[?#]/)[0].split("/").pop()?.slice(0, 100) || kind : kind)
          });
          add(row, ["image"]);
          return;
        }
        const text = plain(
          kind === "heading" ? s.title : kind === "button" ? s.text : s.editor
        );
        if (!text) return omit("empty");
        if (kind === "button") {
          const url = s.link ? record(s.link).url : null;
          if (typeof url !== "string" || !/^(https:\/\/[^\s\\]+|\/(?![\/\\])[^\s\\]*|#[\w-]+)$/i.test(url))
            return omit("link");
          add({ ...create("button", text, depth), extra: url }, ["text", "link"]);
        } else
          add(create(kind === "heading" ? "heading" : "text", text, depth), [
            kind === "heading" ? "title" : "editor"
          ]);
      });
    }
    walk(record(input).content, 0, "");
    const doc = { version: 1, accent, rows };
    return { doc, skipped, images, mapped };
  }

  // query.tsx
  var React = wp.element;
  var { __ } = wp.i18n;
  function QueryDesigner({
    row,
    change
  }) {
    const opt = row.opts ?? {}, shop = row.type === "products";
    const fields = opt.cardFields ?? (row.type === "portfolio" ? ["image", "title"] : ["title"]);
    const labels2 = {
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
      stock: __("Stock", "dusk-builder")
    };
    const allowed = shop ? [
      "title",
      "image",
      "excerpt",
      "price",
      "stock",
      "purchase",
      "sku",
      "rating",
      "categories",
      "tags"
    ] : ["title", "image", "excerpt", "author", "date", "categories", "tags"];
    function move(i, by) {
      const next = fields.slice();
      next.splice(i + by, 0, ...next.splice(i, 1));
      change({ cardFields: next });
    }
    return /* @__PURE__ */ React.createElement("section", { className: "db-options" }, /* @__PURE__ */ React.createElement("h3", null, __("Query designer", "dusk-builder")), row.type === "posts" && /* @__PURE__ */ React.createElement("label", null, __("Content source", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "select",
      {
        value: opt.querySource ?? "post",
        onChange: (e) => change({ querySource: e.target.value })
      },
      /* @__PURE__ */ React.createElement("option", { value: "post" }, __("Posts", "dusk-builder")),
      /* @__PURE__ */ React.createElement("option", { value: "page" }, __("Pages", "dusk-builder"))
    )), shop && /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("label", null, __("Tag slug", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "text",
        maxLength: 100,
        value: opt.queryTag ?? "",
        onChange: (e) => change({ queryTag: e.target.value })
      }
    )), /* @__PURE__ */ React.createElement("label", null, /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.onlyFeatured,
        onChange: (e) => change({ onlyFeatured: e.target.checked })
      }
    ), __("Featured products only", "dusk-builder")), /* @__PURE__ */ React.createElement("label", null, /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.onlyAvailable,
        onChange: (e) => change({ onlyAvailable: e.target.checked })
      }
    ), __("In-stock products only", "dusk-builder"))), !shop && /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("label", null, __("Search phrase", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "text",
        maxLength: 100,
        value: opt.querySearch ?? "",
        onChange: (e) => change({ querySearch: e.target.value })
      }
    )), /* @__PURE__ */ React.createElement("label", null, __("Author ID", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "number",
        min: 0,
        max: 2147483647,
        value: opt.queryAuthor || "",
        onChange: (e) => change({
          queryAuthor: Math.max(
            0,
            Math.min(2147483647, Math.trunc(Number(e.target.value)))
          )
        })
      }
    )), (row.type === "portfolio" || opt.querySource !== "page") && /* @__PURE__ */ React.createElement("label", null, __("Tag slug", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "text",
        maxLength: 100,
        value: opt.queryTag ?? "",
        onChange: (e) => change({ queryTag: e.target.value })
      }
    ))), /* @__PURE__ */ React.createElement("label", null, __("Skip results", "dusk-builder"), /* @__PURE__ */ React.createElement(
      "input",
      {
        type: "number",
        min: 0,
        max: 500,
        value: opt.queryOffset || "",
        onChange: (e) => change({
          queryOffset: Math.max(
            0,
            Math.min(500, Math.trunc(Number(e.target.value)))
          )
        })
      }
    )), /* @__PURE__ */ React.createElement("h3", null, __("Result template", "dusk-builder")), fields.map((field, i) => /* @__PURE__ */ React.createElement("fieldset", { key: field }, /* @__PURE__ */ React.createElement("legend", null, i + 1, " \xB7 ", labels2[field]), /* @__PURE__ */ React.createElement(
      "button",
      {
        "aria-label": __("Move up", "dusk-builder") + " " + labels2[field],
        disabled: !i,
        onClick: () => move(i, -1)
      },
      "\u2191"
    ), /* @__PURE__ */ React.createElement(
      "button",
      {
        "aria-label": __("Move down", "dusk-builder") + " " + labels2[field],
        disabled: i === fields.length - 1,
        onClick: () => move(i, 1)
      },
      "\u2193"
    ), field !== "title" && /* @__PURE__ */ React.createElement(
      "button",
      {
        "aria-label": __("Remove", "dusk-builder") + " " + labels2[field],
        onClick: () => change({ cardFields: fields.filter((f) => f !== field) })
      },
      "\xD7"
    ))), allowed.filter((key) => !fields.includes(key)).map((key) => /* @__PURE__ */ React.createElement(
      "button",
      {
        key,
        onClick: () => change({ cardFields: [...fields, key] })
      },
      "+ ",
      labels2[key]
    )));
  }

  // workspace.tsx
  var React2 = wp.element;
  var { useState, useRef, useEffect } = React2;
  var { __: __2 } = wp.i18n;
  function Design({
    initial,
    roles,
    updated
  }) {
    const [state, set] = useState(initial), [msg, say] = useState("");
    async function save() {
      if (!confirm(
        __2(
          "Apply site styles and role limits across this site?",
          "dusk-builder"
        )
      ))
        return;
      try {
        const result = await wp.apiFetch({
          path: "/dusk-builder/v1/policy",
          method: "POST",
          data: state
        });
        updated(result);
        set(result);
        say(__2("Site settings saved", "dusk-builder"));
      } catch {
        say(
          __2("Cannot save. Check your permissions and reload.", "dusk-builder")
        );
      }
    }
    return /* @__PURE__ */ React2.createElement("details", { className: "db-options" }, /* @__PURE__ */ React2.createElement("summary", null, __2("Site design and roles", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, __2("Global accent", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "color",
        value: state.color,
        onChange: (e) => set({ ...state, color: e.target.value })
      }
    )), /* @__PURE__ */ React2.createElement("label", null, __2("Site typeface", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: state.font ?? "inherit",
        onChange: (e) => set({ ...state, font: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "inherit" }, __2("Theme default", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "serif" }, __2("Serif", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "system-ui" }, __2("System font", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "monospace" }, __2("Monospace", "dusk-builder"))
    )), ["radius", "gap"].map((key) => /* @__PURE__ */ React2.createElement("label", { key }, key === "gap" ? __2("Grid gap", "dusk-builder") : __2("Corner radius", "dusk-builder"), " ", "\xB7 ", state[key], /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "0",
        max: "64",
        value: state[key],
        onChange: (e) => set({ ...state, [key]: Number(e.target.value) })
      }
    ))), /* @__PURE__ */ React2.createElement("p", null, __2(
      "Restrictions only. Site administrators retain access.",
      "dusk-builder"
    )), Object.entries(roles).filter(([role]) => role !== "administrator").map(([role, label]) => /* @__PURE__ */ React2.createElement("fieldset", { key: role }, /* @__PURE__ */ React2.createElement("legend", null, label), /* @__PURE__ */ React2.createElement("label", null, label, /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: state.roles[role] ?? "native",
        onChange: (e) => set({
          ...state,
          roles: { ...state.roles, [role]: e.target.value }
        })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "native" }, __2("WordPress permissions", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "draft" }, __2("Draft only", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "preview" }, __2("Preview without saving", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "off" }, __2("No builder access", "dusk-builder"))
    )), state.roles[role] !== "off" && state.roles[role] !== "preview" && Object.entries({
      library: __2("Block personal library", "dusk-builder"),
      copy: __2("Block copying linked layouts", "dusk-builder"),
      versions: __2("Block creating pinned versions", "dusk-builder"),
      detach: __2("Block removing live layouts", "dusk-builder"),
      sections: __2("Block template assignments", "dusk-builder")
    }).map(([key, title]) => /* @__PURE__ */ React2.createElement("label", { key }, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: state.denied?.[role]?.includes(key) ?? false,
        onChange: (e) => {
          const next = new Set(state.denied?.[role] ?? []);
          if (e.target.checked) next.add(key);
          else next.delete(key);
          set({
            ...state,
            denied: { ...state.denied, [role]: [...next] }
          });
        }
      }
    ), title)))), /* @__PURE__ */ React2.createElement("button", { onClick: save }, __2("Save site settings", "dusk-builder")), /* @__PURE__ */ React2.createElement("p", { role: "status" }, msg));
  }
  function Library({
    frame,
    commit
  }) {
    const [items, set] = useState([]), [name, rename] = useState(""), [msg, say] = useState(""), [busy, wait] = useState(false);
    const current = useRef(frame);
    current.current = frame;
    async function request(action, id = "", doc) {
      wait(true);
      say("");
      try {
        const opts = {
          path: "/dusk-builder/v1/library",
          ...action === "list" ? {} : { method: "POST", data: { action, id, name, doc } }
        };
        if (action === "read") {
          const layout = await wp.apiFetch(opts);
          const next = paste(current.current, layout);
          if (next === current.current) throw Error();
          commit(next);
        } else {
          set(await wp.apiFetch(opts));
          if (action === "store") rename("");
        }
      } catch {
        say(
          __2(
            "Library operation failed. Check layout limits and access.",
            "dusk-builder"
          )
        );
      } finally {
        wait(false);
      }
    }
    useEffect(() => {
      request("list");
    }, []);
    return /* @__PURE__ */ React2.createElement("section", { className: "db-options" }, /* @__PURE__ */ React2.createElement("h2", null, __2("My templates", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, __2("Template name", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        value: name,
        onChange: (e) => rename(e.target.value),
        maxLength: 70
      }
    )), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: busy || !name.trim() || !frame.doc.rows.length,
        onClick: () => request("store", "", frame.doc)
      },
      __2("Save layout", "dusk-builder")
    ), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: busy || !name.trim() || !frame.selected,
        onClick: () => request("store", "", fragment(frame))
      },
      __2("Save selection", "dusk-builder")
    ), items.map((item) => /* @__PURE__ */ React2.createElement("div", { key: item.id, className: "db-snapshot" }, /* @__PURE__ */ React2.createElement("b", null, item.name, " \xB7 ", item.count), /* @__PURE__ */ React2.createElement("button", { disabled: busy, onClick: () => request("read", item.id) }, __2("Insert copy", "dusk-builder")), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: busy,
        onClick: () => confirm(__2("Delete this private template?", "dusk-builder")) && request("remove", item.id)
      },
      __2("Delete", "dusk-builder")
    ))), /* @__PURE__ */ React2.createElement("span", { role: "status" }, msg));
  }
  function ImageNotes({
    row,
    change
  }) {
    const [src, setSrc] = useState("");
    const pins = row.opts?.pins ?? [];
    useEffect(() => {
      let live = true;
      setSrc("");
      if (/^[1-9]\d*$/.test(row.extra))
        wp.apiFetch({
          path: "/wp/v2/media/" + row.extra + "?_fields=source_url"
        }).then((data) => {
          if (live) setSrc(data.source_url);
        }).catch(() => {
          if (live) setSrc("");
        });
      return () => {
        live = false;
      };
    }, [row.extra]);
    const adjust = (index, patch) => change({
      pins: pins.map((pin, i) => index === i ? { ...pin, ...patch } : pin)
    });
    const add = (x, y) => {
      if (pins.length < 12)
        change({
          pins: [...pins, { x, y, note: __2("Image note", "dusk-builder") }]
        });
    };
    return /* @__PURE__ */ React2.createElement("section", { className: "db-options" }, /* @__PURE__ */ React2.createElement("h3", null, __2("Image hotspots", "dusk-builder")), src && /* @__PURE__ */ React2.createElement("div", { style: { position: "relative" } }, /* @__PURE__ */ React2.createElement(
      "img",
      {
        src,
        alt: row.text,
        style: { width: "100%", display: "block", cursor: "crosshair" },
        onClick: (e) => {
          const box = e.currentTarget.getBoundingClientRect();
          add(
            Math.round(100 * (e.clientX - box.left) / box.width),
            Math.round(100 * (e.clientY - box.top) / box.height)
          );
        }
      }
    ), pins.map((pin, i) => /* @__PURE__ */ React2.createElement(
      "span",
      {
        key: i,
        style: {
          position: "absolute",
          left: pin.x + "%",
          top: pin.y + "%",
          transform: "translate(-50%,-50%)",
          background: "var(--db-brand,#5943cb)",
          color: "white",
          borderRadius: "50%",
          padding: "4px",
          pointerEvents: "none"
        }
      },
      i + 1
    ))), pins.map((pin, i) => /* @__PURE__ */ React2.createElement("fieldset", { key: i }, /* @__PURE__ */ React2.createElement("legend", null, i + 1), ["x", "y"].map((axis) => /* @__PURE__ */ React2.createElement("label", { key: axis }, axis.toUpperCase(), " \xB7 ", pin[axis], "%", /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "0",
        max: "100",
        value: pin[axis],
        onChange: (e) => adjust(i, { [axis]: Number(e.target.value) })
      }
    ))), /* @__PURE__ */ React2.createElement("label", null, __2("Image note", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "textarea",
      {
        value: pin.note,
        maxLength: 240,
        onChange: (e) => adjust(i, { note: e.target.value })
      }
    )), /* @__PURE__ */ React2.createElement(
      "button",
      {
        onClick: () => change({ pins: pins.filter((_, j) => i !== j) })
      },
      __2("Remove hotspot", "dusk-builder")
    ))), /* @__PURE__ */ React2.createElement("button", { disabled: pins.length >= 12 || !src, onClick: () => add(50, 50) }, __2("Add hotspot", "dusk-builder")));
  }
  function Inspector({
    row,
    change
  }) {
    const opt = row.opts ?? {};
    const fields = opt.fields ?? row.extra.split("\n").map((s) => s.trim()).filter(Boolean).map((label) => ({
      label,
      kind: "text",
      choices: "",
      required: false
    }));
    function update(i, patch) {
      change({
        fields: fields.map((f, j) => j === i ? { ...f, ...patch } : f)
      });
    }
    return /* @__PURE__ */ React2.createElement(React2.Fragment, null, row.type === "image" && /* @__PURE__ */ React2.createElement(ImageNotes, { row, change }), row.type === "grid" && ["columns", "tabletColumns", "phoneColumns"].map((key) => /* @__PURE__ */ React2.createElement("label", { key }, __2("Columns", "dusk-builder"), " \xB7", " ", key === "columns" ? __2("Desktop", "dusk-builder") : key === "tabletColumns" ? __2("Tablet", "dusk-builder") : __2("Phone", "dusk-builder"), " ", "\xB7 ", opt[key] ?? (key === "phoneColumns" ? 1 : 2), /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "1",
        max: "6",
        value: opt[key] ?? (key === "phoneColumns" ? 1 : 2),
        onChange: (e) => change({
          columns: opt.columns ?? 2,
          [key]: Number(e.target.value)
        })
      }
    ))), ["posts", "portfolio", "products"].includes(row.type) && /* @__PURE__ */ React2.createElement(QueryDesigner, { row, change }), row.type === "portfolio" && /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.filterCategories,
        onChange: (e) => change({ filterCategories: e.target.checked })
      }
    ), __2("Filter displayed posts by category", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.cyclePosts,
        onChange: (e) => change({ cyclePosts: e.target.checked })
      }
    ), __2("Show one post at a time", "dusk-builder"))), ["products", "posts", "portfolio", "nav"].includes(row.type) && /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("label", null, __2("Item limit", "dusk-builder"), " \xB7 ", opt.limit ?? 6, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "1",
        max: "24",
        value: opt.limit ?? 6,
        onChange: (e) => change({ limit: Number(e.target.value) })
      }
    )), /* @__PURE__ */ React2.createElement("label", null, __2("Sort by", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.sort ?? "newest",
        onChange: (e) => change({ sort: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "newest" }, __2("Newest first", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "oldest" }, __2("Oldest first", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "title" }, __2("Page title", "dusk-builder"))
    ))), row.type === "checkout" && /* @__PURE__ */ React2.createElement("label", null, __2("Order summary", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.checkout ?? "default",
        onChange: (e) => change({ checkout: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "default" }, __2("Theme default", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "split" }, __2("Beside billing details", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "stack" }, __2("Below billing details", "dusk-builder"))
    )), ["checkout", "cart", "myaccount"].includes(row.type) && /* @__PURE__ */ React2.createElement("p", null, __2(
      "Use one top-level slot on its assigned WooCommerce page. Keep the original store content.",
      "dusk-builder"
    )), row.type === "contact" && /* @__PURE__ */ React2.createElement("section", { className: "db-options" }, /* @__PURE__ */ React2.createElement("h3", null, __2("Form fields", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.inbox,
        onChange: (e) => change({
          inbox: e.target.checked,
          webhook: "",
          attachment: "off"
        })
      }
    ), __2("Deliver to the local inbox only", "dusk-builder")), !opt.inbox && (duskConfig.webhooks.length > 0 || opt.webhook) && /* @__PURE__ */ React2.createElement("label", null, __2("Form webhook", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.webhook ?? "",
        onChange: (e) => change({ webhook: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "" }, __2("Default delivery", "dusk-builder")),
      opt.webhook && !duskConfig.webhooks.includes(opt.webhook) && /* @__PURE__ */ React2.createElement("option", { value: opt.webhook, disabled: true }, __2("Unavailable destination", "dusk-builder")),
      duskConfig.webhooks.map((name) => /* @__PURE__ */ React2.createElement("option", { key: name, value: name }, name))
    )), opt.inbox && /* @__PURE__ */ React2.createElement("label", null, __2("Private attachment", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.attachment ?? "off",
        onChange: (e) => change({
          attachment: e.target.value
        })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "off" }, __2("Off", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "optional" }, __2("Optional", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "required" }, __2("Required", "dusk-builder"))
    )), opt.inbox && /* @__PURE__ */ React2.createElement("small", null, __2(
      "Administrators can read messages for 30 days. Email and external delivery are disabled.",
      "dusk-builder"
    )), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.steps,
        onChange: (e) => change({ steps: e.target.checked })
      }
    ), __2("One question per step", "dusk-builder")), fields.map((field, i) => /* @__PURE__ */ React2.createElement("fieldset", { key: i }, /* @__PURE__ */ React2.createElement("legend", null, i + 1), /* @__PURE__ */ React2.createElement("label", null, __2("Label", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        value: field.label,
        onChange: (e) => update(i, { label: e.target.value })
      }
    )), /* @__PURE__ */ React2.createElement("label", null, __2("Field type", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: field.kind,
        onChange: (e) => update(i, { kind: e.target.value })
      },
      Object.entries({
        text: __2("Text", "dusk-builder"),
        email: __2("Email address", "dusk-builder"),
        tel: __2("Telephone", "dusk-builder"),
        number: __2("Number", "dusk-builder"),
        date: __2("Date", "dusk-builder"),
        select: __2("Dropdown", "dusk-builder"),
        checkbox: __2("Checkbox", "dusk-builder"),
        textarea: __2("Long text", "dusk-builder")
      }).map(([k, v]) => /* @__PURE__ */ React2.createElement("option", { key: k, value: k }, v))
    )), field.kind === "select" && /* @__PURE__ */ React2.createElement("label", null, __2("Choices separated by commas", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        value: field.choices,
        onChange: (e) => update(i, { choices: e.target.value })
      }
    )), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: field.required,
        onChange: (e) => update(i, { required: e.target.checked })
      }
    ), __2("Required", "dusk-builder")), i > 0 && /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("label", null, __2("Show when", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: field.when?.source ?? -1,
        onChange: (e) => update(i, {
          when: e.target.value === "-1" ? void 0 : {
            source: Number(e.target.value),
            op: "filled",
            value: ""
          }
        })
      },
      /* @__PURE__ */ React2.createElement("option", { value: -1 }, __2("Always", "dusk-builder")),
      fields.slice(0, i).map((prior, j) => /* @__PURE__ */ React2.createElement("option", { key: j, value: j }, j + 1, " \xB7 ", prior.label))
    )), field.when && /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("label", null, __2("Comparison", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: field.when.op,
        onChange: (e) => update(i, {
          when: {
            ...field.when,
            op: e.target.value
          }
        })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "filled" }, __2("Has a value", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "empty" }, __2("Is empty", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "equals" }, __2("Equals", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "differs" }, __2("Does not equal", "dusk-builder"))
    )), ["equals", "differs"].includes(field.when.op) && /* @__PURE__ */ React2.createElement("label", null, __2("Value", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        value: field.when.value,
        maxLength: 150,
        onChange: (e) => update(i, {
          when: { ...field.when, value: e.target.value }
        })
      }
    )))), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: fields.some((f) => f.when?.source === i),
        onClick: () => change({
          fields: fields.filter((_, j) => i !== j).map(
            (f) => f.when && f.when.source > i ? {
              ...f,
              when: { ...f.when, source: f.when.source - 1 }
            } : f
          )
        })
      },
      __2("Remove field", "dusk-builder")
    ), i > 0 && /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: field.when?.source === i - 1,
        onClick: () => {
          const copy = fields.map(
            (f) => f.when ? {
              ...f,
              when: {
                ...f.when,
                source: f.when.source === i ? i - 1 : f.when.source === i - 1 ? i : f.when.source
              }
            } : f
          );
          copy.splice(i - 1, 0, ...copy.splice(i, 1));
          change({ fields: copy });
        }
      },
      __2("Move field up", "dusk-builder")
    ))), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: fields.length >= 12,
        onClick: () => change({
          fields: [
            ...fields,
            {
              label: __2("Question", "dusk-builder"),
              kind: "text",
              required: false,
              choices: ""
            }
          ]
        })
      },
      __2("Add field", "dusk-builder")
    )), row.type === "modal" && /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("label", null, __2("Open dialog", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.trigger ?? "click",
        onChange: (e) => change({ trigger: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "click" }, __2("On click", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "delay" }, __2("After three seconds", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "exit" }, __2("When the pointer leaves the top edge", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "scroll" }, __2("Halfway down the page", "dusk-builder"))
    )), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.once,
        onChange: (e) => change({ once: e.target.checked })
      }
    ), __2("Auto-open once per tab", "dusk-builder"))), /* @__PURE__ */ React2.createElement("details", { className: "db-options" }, /* @__PURE__ */ React2.createElement("summary", null, __2("Design and motion", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "checkbox",
        checked: !!opt.global,
        onChange: (e) => change({ global: e.target.checked })
      }
    ), __2("Use site design", "dusk-builder")), /* @__PURE__ */ React2.createElement("label", null, __2("Animation", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "select",
      {
        value: opt.motion ?? "none",
        onChange: (e) => change({ motion: e.target.value })
      },
      /* @__PURE__ */ React2.createElement("option", { value: "none" }, __2("Off", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "fade" }, __2("Fade in", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "rise" }, __2("Rise", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "zoom" }, __2("Zoom in", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "reveal" }, __2("Reveal on scroll", "dusk-builder")),
      /* @__PURE__ */ React2.createElement("option", { value: "lift" }, __2("Lift on hover", "dusk-builder"))
    )), /* @__PURE__ */ React2.createElement("label", null, __2("Duration in milliseconds", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "100",
        max: "2000",
        step: "50",
        value: opt.duration ?? 450,
        onChange: (e) => change({ duration: Number(e.target.value) })
      }
    ), opt.duration ?? 450), /* @__PURE__ */ React2.createElement("label", null, __2("Delay in milliseconds", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "range",
        min: "0",
        max: "3000",
        step: "50",
        value: opt.delay ?? 0,
        onChange: (e) => change({ delay: Number(e.target.value) })
      }
    ), opt.delay ?? 0), /* @__PURE__ */ React2.createElement("label", null, __2("Layer name", "dusk-builder"), /* @__PURE__ */ React2.createElement(
      "input",
      {
        maxLength: 60,
        value: opt.name ?? "",
        onChange: (e) => change({ name: e.target.value })
      }
    ))));
  }
  function visibleLayers(rows, names2, query, fold) {
    let hidden = Infinity;
    const searchTerm = query.toLowerCase();
    return rows.filter((r) => {
      if (searchTerm)
        return [names2[r.type], r.text, r.opts?.name].join(" ").toLowerCase().includes(searchTerm);
      if (r.depth > hidden) return false;
      hidden = fold.has(r.id) ? r.depth : Infinity;
      return true;
    });
  }
  function Layers({
    frame,
    names: names2,
    pick,
    bulk
  }) {
    const [query, search] = useState(""), [fold, set] = useState(/* @__PURE__ */ new Set()), [page, go] = useState(0), [marked, mark] = useState(/* @__PURE__ */ new Set()), [focusId, setFocusId] = useState(frame.selected), [notice, setNotice] = useState(""), [multi, setMulti] = useState(false);
    const anchor = useRef(frame.selected);
    const pending = useRef("");
    const tree = useRef(null);
    const ids = React2.useMemo(
      () => new Set(frame.doc.rows.map((r) => r.id)),
      [frame.doc.rows]
    );
    const selected = React2.useMemo(
      () => new Set(
        marked.has(frame.selected) ? [...marked].filter((id) => ids.has(id)) : ids.has(frame.selected) ? [frame.selected] : []
      ),
      [marked, frame.selected, ids]
    );
    const rows = React2.useMemo(
      () => visibleLayers(frame.doc.rows, names2, query, fold),
      [frame.doc.rows, query, fold, names2]
    );
    const visibleIds = React2.useMemo(
      () => new Set(rows.map((r) => r.id)),
      [rows]
    );
    const offset = Math.min(page, Math.max(0, Math.ceil(rows.length / 60) - 1));
    const visible = rows.slice(offset * 60, offset * 60 + 60);
    const tabbable = visible.find((r) => r.id === focusId)?.id ?? visible.find((r) => r.id === frame.selected)?.id ?? visible[0]?.id;
    const hiddenSelection = [...selected].some((id) => !visibleIds.has(id));
    useEffect(() => {
      if (!pending.current) return;
      const item = Array.from(
        tree.current?.querySelectorAll("[data-layer-id]") ?? []
      ).find((button) => button.dataset.layerId === pending.current);
      if (item) {
        pending.current = "";
        item.focus();
      }
    }, [offset, focusId, rows]);
    function focusAt(index) {
      const row = rows[index];
      if (!row) return;
      pending.current = row.id;
      setFocusId(row.id);
      go(Math.floor(index / 60));
      const item = Array.from(
        tree.current?.querySelectorAll("[data-layer-id]") ?? []
      ).find((button) => button.dataset.layerId === row.id);
      if (item) {
        pending.current = "";
        item.focus();
      }
    }
    function choose(id, extend = false, toggle = false) {
      setNotice("");
      let next = /* @__PURE__ */ new Set([id]);
      if (extend) {
        const start = rows.findIndex((r) => r.id === anchor.current);
        const stop = rows.findIndex((r) => r.id === id);
        if (start >= 0 && stop >= 0)
          next = new Set(
            rows.slice(Math.min(start, stop), Math.max(start, stop) + 1).map((r) => r.id)
          );
        else anchor.current = id;
      } else {
        anchor.current = id;
        if (toggle) {
          next = new Set(selected);
          if (next.has(id) && next.size > 1) next.delete(id);
          else next.add(id);
        }
      }
      mark(next);
      pick(next.has(id) ? id : [...next][next.size - 1]);
    }
    function toggleGroup(r) {
      const next = new Set(fold);
      if (next.has(r.id)) next.delete(r.id);
      else next.add(r.id);
      set(next);
    }
    function operate(action, keyboard2 = false) {
      if (!selected.size) return;
      const next = bulk(selected, action);
      if (next === frame) {
        setNotice(
          __2(
            "Cannot duplicate these layers. Check document limits and store slots.",
            "dusk-builder"
          )
        );
        return;
      }
      mark(new Set(next.selected ? [next.selected] : []));
      anchor.current = next.selected;
      setNotice("");
      if (keyboard2) {
        const survivors = visibleLayers(next.doc.rows, names2, query, fold);
        const position = survivors.findIndex((r) => r.id === next.selected);
        const target = survivors[position < 0 ? Math.min(offset * 60, survivors.length - 1) : position];
        if (target) {
          pending.current = target.id;
          setFocusId(target.id);
          go(Math.floor(survivors.indexOf(target) / 60));
        } else tree.current?.focus();
      }
    }
    function keyboard(e, r) {
      const modifier = e.ctrlKey || e.metaKey;
      const index = rows.findIndex((row) => row.id === r.id);
      let next = index;
      switch (e.key) {
        case "ArrowUp":
        case "ArrowDown":
          if (e.altKey || modifier) return;
          next += e.key === "ArrowUp" ? -1 : 1;
          break;
        case "Home":
        case "End":
          if (modifier || e.altKey) return;
          next = e.key === "Home" ? 0 : rows.length - 1;
          break;
        case "ArrowRight":
        case "ArrowLeft":
          if (modifier || e.altKey || query) return;
          if (e.key === "ArrowRight") {
            if (container(r) && fold.has(r.id)) toggleGroup(r);
            else if (rows[index + 1]?.depth > r.depth) next++;
          } else if (container(r) && !fold.has(r.id)) toggleGroup(r);
          else {
            for (let i = index - 1; i >= 0; i--)
              if (rows[i].depth < r.depth) {
                next = i;
                break;
              }
          }
          break;
        case " ":
          choose(r.id, e.shiftKey, !e.shiftKey);
          break;
        case "Enter":
          choose(r.id);
          break;
        case "Escape":
          choose(r.id);
          setMulti(false);
          break;
        case "Delete":
          if (modifier || e.altKey) return;
          operate("delete", true);
          break;
        case "a":
        case "A":
          if (!modifier) return;
          mark(new Set(rows.map((row) => row.id)));
          anchor.current = r.id;
          pick(r.id);
          break;
        case "d":
        case "D":
          if (!modifier) return;
          operate("duplicate", true);
          break;
        default:
          return;
      }
      e.preventDefault();
      e.stopPropagation();
      if (next !== index && rows[next]) {
        focusAt(next);
        if (e.shiftKey) choose(rows[next].id, true);
      }
    }
    return /* @__PURE__ */ React2.createElement(React2.Fragment, null, /* @__PURE__ */ React2.createElement("h2", null, __2("Outline", "dusk-builder")), /* @__PURE__ */ React2.createElement(
      "input",
      {
        type: "search",
        "aria-label": __2("Search layers", "dusk-builder"),
        placeholder: __2("Search layers", "dusk-builder"),
        value: query,
        onChange: (e) => {
          search(e.target.value);
          go(0);
        }
      }
    ), /* @__PURE__ */ React2.createElement("div", { className: "db-layer-tools" }, /* @__PURE__ */ React2.createElement("p", { role: "status" }, __2("Selected layers", "dusk-builder"), ": ", selected.size, hiddenSelection && /* @__PURE__ */ React2.createElement(React2.Fragment, null, " \xB7 ", __2("Selection includes hidden layers.", "dusk-builder"))), /* @__PURE__ */ React2.createElement("div", null, /* @__PURE__ */ React2.createElement(
      "button",
      {
        "aria-pressed": multi,
        onClick: () => {
          setMulti(!multi);
          if (multi) {
            mark(new Set(frame.selected ? [frame.selected] : []));
            anchor.current = frame.selected;
          }
        }
      },
      __2("Multi-select", "dusk-builder")
    ), /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: !selected.size,
        onClick: () => operate("duplicate")
      },
      __2("Duplicate", "dusk-builder")
    ), /* @__PURE__ */ React2.createElement("button", { disabled: !selected.size, onClick: () => operate("delete") }, __2("Delete", "dusk-builder"))), /* @__PURE__ */ React2.createElement("p", { className: "db-layer-hint" }, __2("Group operations include child layers.", "dusk-builder")), notice && /* @__PURE__ */ React2.createElement("p", { role: "alert" }, notice)), /* @__PURE__ */ React2.createElement(
      "div",
      {
        ref: tree,
        role: "tree",
        "aria-label": __2("Outline", "dusk-builder"),
        "aria-multiselectable": "true",
        tabIndex: visible.length ? -1 : 0
      },
      visible.map((r) => /* @__PURE__ */ React2.createElement(
        "div",
        {
          className: "db-layer",
          key: r.id,
          role: "presentation",
          style: { paddingInlineStart: query ? 0 : r.depth * 10 }
        },
        container(r) && !query && /* @__PURE__ */ React2.createElement(
          "button",
          {
            "aria-label": __2("Toggle group", "dusk-builder"),
            "aria-hidden": "true",
            tabIndex: -1,
            onMouseDown: (e) => e.preventDefault(),
            onClick: () => {
              toggleGroup(r);
              focusAt(rows.findIndex((row) => row.id === r.id));
            }
          },
          fold.has(r.id) ? "\u25B8" : "\u25BE"
        ),
        /* @__PURE__ */ React2.createElement(
          "div",
          {
            className: "db-layer-choice",
            role: "treeitem",
            "data-layer-id": r.id,
            tabIndex: r.id === tabbable ? 0 : -1,
            "aria-level": query ? 1 : r.depth + 1,
            "aria-expanded": container(r) && !query ? !fold.has(r.id) : void 0,
            "aria-selected": selected.has(r.id),
            onFocus: () => setFocusId(r.id),
            onClick: (e) => {
              e.currentTarget.focus();
              choose(r.id, e.shiftKey, multi || e.ctrlKey || e.metaKey);
            },
            onKeyDown: (e) => {
              if (selected.size > 1 && (e.altKey && e.key.startsWith("Arrow") || (e.ctrlKey || e.metaKey) && ["c", "v"].includes(e.key.toLowerCase()))) {
                e.preventDefault();
                e.stopPropagation();
                setNotice(
                  __2(
                    "Select one layer to move, copy or paste.",
                    "dusk-builder"
                  )
                );
                return;
              }
              keyboard(e, r);
            }
          },
          r.opts?.name || names2[r.type],
          " ",
          /* @__PURE__ */ React2.createElement("small", null, r.text.slice(0, 26))
        )
      ))
    ), rows.length > 60 && /* @__PURE__ */ React2.createElement("div", null, /* @__PURE__ */ React2.createElement("button", { disabled: !offset, onClick: () => go(offset - 1) }, __2("Previous", "dusk-builder")), " ", offset + 1, " / ", Math.ceil(rows.length / 60), " ", /* @__PURE__ */ React2.createElement(
      "button",
      {
        disabled: offset * 60 + 60 >= rows.length,
        onClick: () => go(offset + 1)
      },
      __2("Next", "dusk-builder")
    )));
  }
  function Dock({
    children,
    side,
    name,
    panel
  }) {
    const ref = useRef(null);
    const storageKey = "dusk-panel-1-" + side;
    const [saved] = useState(() => {
      try {
        if (innerWidth >= 1131) {
          const value = JSON.parse(sessionStorage.getItem(storageKey) || "null");
          if (value && [value.x, value.y, value.w, value.h].every(Number.isFinite)) {
            return {
              ...clamp(
                value.x,
                value.y,
                Math.min(innerWidth, Math.max(260, value.w)),
                Math.min(innerHeight - 80, Math.max(160, value.h))
              ),
              floating: value.floating === true,
              folded: value.folded === true
            };
          }
        }
      } catch {
      }
      return { x: 0, y: 0, w: 280, h: 560, floating: false, folded: false };
    });
    const [floating, float] = useState(saved.floating), [folded, fold] = useState(saved.folded);
    const [box, set] = useState({
      x: saved.x,
      y: saved.y,
      w: saved.w,
      h: saved.h
    });
    useEffect(() => {
      const el = ref.current;
      if (!el || innerWidth < 1131) return;
      function remember() {
        try {
          const rect = el.getBoundingClientRect();
          const dims = floating && !folded ? { w: rect.width, h: rect.height } : {};
          sessionStorage.setItem(
            storageKey,
            JSON.stringify({ ...box, ...dims, floating, folded })
          );
        } catch {
        }
      }
      const timer = setTimeout(remember, 150);
      const watcher = new ResizeObserver(remember);
      if (floating && !folded) watcher.observe(el);
      return () => {
        clearTimeout(timer);
        watcher.disconnect();
      };
    }, [floating, folded, box]);
    const start = useRef(null);
    function clamp(x, y, w, h) {
      return {
        x: Math.max(0, Math.min(x, innerWidth - w)),
        y: Math.max(66, Math.min(y, innerHeight - 90)),
        w,
        h
      };
    }
    function toggle() {
      const rect = ref.current.getBoundingClientRect();
      set(
        clamp(
          rect.left,
          90,
          Math.max(265, rect.width),
          Math.min(620, innerHeight - 130)
        )
      );
      float(!floating);
      fold(false);
    }
    useEffect(() => {
      const reset = () => {
        float(false);
        fold(false);
      };
      window.addEventListener("resize", reset);
      return () => window.removeEventListener("resize", reset);
    }, []);
    return /* @__PURE__ */ React2.createElement(
      "aside",
      {
        ref,
        "aria-label": name,
        className: side + " " + panel + (floating ? " db-float" : "") + (folded ? " db-folded" : ""),
        style: floating ? {
          left: box.x,
          top: box.y,
          width: box.w,
          height: folded ? "auto" : box.h
        } : void 0
      },
      /* @__PURE__ */ React2.createElement("div", { className: "db-dock" }, /* @__PURE__ */ React2.createElement(
        "button",
        {
          className: "db-handle",
          title: __2("Move panel", "dusk-builder"),
          "aria-label": name + " \xB7 " + __2("Move panel", "dusk-builder"),
          onPointerDown: (e) => {
            if (e.button !== 0) return;
            e.currentTarget.setPointerCapture(e.pointerId);
            start.current = {
              x: e.clientX,
              y: e.clientY,
              rect: ref.current.getBoundingClientRect()
            };
          },
          onPointerMove: (e) => {
            const origin = start.current;
            if (!origin) return;
            const { rect, x, y } = origin;
            if (Math.abs(e.clientX - x) + Math.abs(e.clientY - y) < 5) return;
            float(true);
            set(
              clamp(
                rect.left + e.clientX - x,
                rect.top + e.clientY - y,
                Math.max(260, rect.width),
                Math.min(rect.height, innerHeight - 100)
              )
            );
          },
          onLostPointerCapture: () => {
            start.current = null;
          },
          onKeyDown: (e) => {
            if (!e.key.startsWith("Arrow")) return;
            e.preventDefault();
            float(true);
            set(
              clamp(
                box.x + (e.key === "ArrowRight" ? 16 : e.key === "ArrowLeft" ? -16 : 0),
                box.y + (e.key === "ArrowDown" ? 16 : e.key === "ArrowUp" ? -16 : 0),
                box.w,
                box.h
              )
            );
          }
        },
        /* @__PURE__ */ React2.createElement("span", { "aria-hidden": "true" }, "\u283F"),
        " ",
        name
      ), /* @__PURE__ */ React2.createElement(
        "button",
        {
          onClick: toggle,
          "aria-label": floating ? __2("Dock panel", "dusk-builder") : __2("Float panel", "dusk-builder"),
          title: floating ? __2("Dock panel", "dusk-builder") : __2("Float panel", "dusk-builder")
        },
        floating ? "\u2199" : "\u2197"
      ), /* @__PURE__ */ React2.createElement(
        "button",
        {
          onClick: () => fold(!folded),
          "aria-expanded": !folded,
          "aria-label": __2("Collapse panel", "dusk-builder")
        },
        folded ? "+" : "\u2212"
      )),
      children
    );
  }
  function SpaceGrip({
    value,
    apply
  }) {
    const [next, set] = useState(null);
    const origin = useRef(0);
    return /* @__PURE__ */ React2.createElement(
      "button",
      {
        className: "db-grip",
        title: __2("Drag to adjust padding", "dusk-builder"),
        "aria-label": __2("Drag to adjust padding", "dusk-builder"),
        onPointerDown: (e) => {
          e.preventDefault();
          origin.current = e.clientY;
          e.currentTarget.setPointerCapture(e.pointerId);
          set(value);
        },
        onPointerMove: (e) => {
          if (e.currentTarget.hasPointerCapture(e.pointerId))
            set(
              Math.min(
                128,
                Math.max(0, Math.round(value + e.clientY - origin.current))
              )
            );
        },
        onPointerUp: () => {
          if (next !== null && next !== value) apply(next);
          set(null);
        },
        onPointerCancel: () => set(null),
        onKeyDown: (e) => {
          if (e.key === "ArrowUp" || e.key === "ArrowDown") {
            e.preventDefault();
            e.stopPropagation();
            apply(
              Math.min(128, Math.max(0, value + (e.key === "ArrowUp" ? -1 : 1)))
            );
          }
        }
      },
      next === null ? "\u2195" : next + " px"
    );
  }

  // editor.tsx
  var React3 = wp.element;
  var { useState: useState2, useRef: useRef2, useEffect: useEffect2 } = React3;
  var { __: __3 } = wp.i18n;
  var c = duskConfig;
  var path = "/dusk-builder/v1/pages/" + c.id;
  var names = {
    drawer: __3("Side navigation", "dusk-builder"),
    profilelinks: __3("Profile links", "dusk-builder"),
    contactlinks: __3("Contact buttons", "dusk-builder"),
    contents: __3("Table of contents", "dusk-builder"),
    reading: __3("Reading progress", "dusk-builder"),
    social: __3("Social links", "dusk-builder"),
    announcement: __3("Sticky announcement", "dusk-builder"),
    tabs: __3("Tabs", "dusk-builder"),
    slides: __3("Text slides", "dusk-builder"),
    pricing: __3("Price list", "dusk-builder"),
    playlist: __3("Video playlist", "dusk-builder"),
    megamenu: __3("Mega menu", "dusk-builder"),
    sidebar: __3("Widget area", "dusk-builder"),
    shortcode: __3("Approved shortcode", "dusk-builder"),
    portfolio: __3("Post portfolio", "dusk-builder"),
    readmore: __3("Read more", "dusk-builder"),
    sharelinks: __3("Share this post", "dusk-builder"),
    maplink: __3("Open map", "dusk-builder"),
    lottie: __3("Lottie solids", "dusk-builder"),
    googlemap: __3("Google Maps", "dusk-builder"),
    fbpage: __3("Facebook page", "dusk-builder"),
    fbpost: __3("Facebook post", "dusk-builder"),
    fbvideo: __3("Facebook video", "dusk-builder"),
    fbshare: __3("Share on Facebook", "dusk-builder"),
    categoryimage: __3("Product category image", "dusk-builder"),
    paylink: __3("Hosted payment link", "dusk-builder"),
    carousel: __3("Image carousel", "dusk-builder"),
    spacer: __3("Spacer", "dusk-builder"),
    stars: __3("Star rating", "dusk-builder"),
    counter: __3("Counter", "dusk-builder"),
    countdown: __3("Countdown", "dusk-builder"),
    logo: __3("Site logo", "dusk-builder"),
    archiveheading: __3("Archive title", "dusk-builder"),
    archivetext: __3("Archive description", "dusk-builder"),
    postnav: __3("Post navigation", "dusk-builder"),
    sitemap: __3("Sitemap", "dusk-builder"),
    anchor: __3("Menu anchor", "dusk-builder"),
    flip: __3("Flip card", "dusk-builder"),
    curve: __3("Curved text", "dusk-builder"),
    markup: __3("Safe HTML", "dusk-builder"),
    iconbox: __3("Icon box", "dusk-builder"),
    cart: __3("Shopping cart", "dusk-builder"),
    checkout: __3("Checkout", "dusk-builder"),
    myaccount: __3("Customer account", "dusk-builder"),
    related: __3("Related products", "dusk-builder"),
    upsells: __3("Upsells", "dusk-builder"),
    productexcerpt: __3("Short description", "dusk-builder"),
    attributes: __3("Product attributes", "dusk-builder"),
    author: __3("Author", "dusk-builder"),
    excerpt: __3("Excerpt", "dusk-builder"),
    featured: __3("Featured image", "dusk-builder"),
    body: __3("Post text", "dusk-builder"),
    results: __3("Query results", "dusk-builder"),
    modal: __3("Modal dialog", "dusk-builder"),
    price: __3("Product price", "dusk-builder"),
    stock: __3("Availability", "dusk-builder"),
    productimage: __3("Product image", "dusk-builder"),
    rating: __3("Product rating", "dusk-builder"),
    sku: __3("SKU", "dusk-builder"),
    buy: __3("Purchase button", "dusk-builder"),
    producttabs: __3("Product details and reviews", "dusk-builder"),
    cartlink: __3("Cart link", "dusk-builder"),
    accordion: __3("Accordion", "dusk-builder"),
    testimonial: __3("Testimonial", "dusk-builder"),
    notice: __3("Notice", "dusk-builder"),
    table: __3("Table", "dusk-builder"),
    breadcrumb: __3("Breadcrumbs", "dusk-builder"),
    tags: __3("Tags", "dusk-builder"),
    categories: __3("Categories", "dusk-builder"),
    gallery: __3("Gallery", "dusk-builder"),
    component: __3("Linked layout", "dusk-builder"),
    stack: __3("Stack", "dusk-builder"),
    grid: __3("Two columns", "dusk-builder"),
    heading: __3("Heading", "dusk-builder"),
    text: __3("Paragraph", "dusk-builder"),
    quote: __3("Quote", "dusk-builder"),
    button: __3("Button", "dusk-builder"),
    image: __3("Image", "dusk-builder"),
    list: __3("List", "dusk-builder"),
    details: __3("Disclosure", "dusk-builder"),
    popup: __3("Popover", "dusk-builder"),
    rule: __3("Divider", "dusk-builder"),
    title: __3("Page title", "dusk-builder"),
    site: __3("Site name", "dusk-builder"),
    posts: __3("Recent posts", "dusk-builder"),
    products: __3("Products", "dusk-builder"),
    search: __3("Search", "dusk-builder"),
    video: __3("Video", "dusk-builder"),
    audio: __3("Audio", "dusk-builder"),
    progress: __3("Progress", "dusk-builder"),
    code: __3("Code sample", "dusk-builder"),
    date: __3("Page date", "dusk-builder"),
    nav: __3("Page navigation", "dusk-builder"),
    contact: __3("Contact form", "dusk-builder"),
    field: __3("Public field", "dusk-builder"),
    rich: __3("Formatted text", "dusk-builder")
  };
  var labels = {
    up: __3("Move up", "dusk-builder"),
    down: __3("Move down", "dusk-builder"),
    in: __3("Nest", "dusk-builder"),
    out: __3("Unnest", "dusk-builder"),
    duplicate: __3("Duplicate", "dusk-builder"),
    delete: __3("Delete", "dusk-builder")
  };
  var modes = {
    size: __3("Desktop", "dusk-builder"),
    tablet: __3("Tablet", "dusk-builder"),
    phone: __3("Phone", "dusk-builder")
  };
  var empty = { version: 1, accent: "#6742cd", rows: [] };
  function starter() {
    return {
      ...empty,
      rows: [
        { ...create("stack", ""), tone: "aurora", space: 44 },
        { ...create("site", "", 1), size: 15 },
        {
          ...create("heading", __3("A space for new ideas", "dusk-builder"), 1),
          size: 62
        },
        {
          ...create(
            "text",
            __3(
              "Discover our latest projects and the people behind them.",
              "dusk-builder"
            ),
            1
          ),
          size: 20
        },
        create("button", __3("Explore projects", "dusk-builder"), 1),
        { ...create("grid", ""), tone: "tint" },
        create("heading", __3("Our studio", "dusk-builder"), 1),
        create(
          "text",
          __3("We bring design and technology together.", "dusk-builder"),
          1
        )
      ]
    };
  }
  function saveFile(doc, prefix = "dusk-") {
    const a = document.createElement("a");
    a.href = URL.createObjectURL(
      new Blob([JSON.stringify(doc)], { type: "application/json" })
    );
    a.download = prefix + c.id + ".json";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1e3);
  }
  var glyphs = {
    add: "M12 5v14M5 12h14",
    layers: "m3 8 9-5 9 5-9 5zM3 12l9 5 9-5M3 16l9 5 9-5",
    files: "M3 6h7l2 2h9v12H3zM4 3h7l2 2h7",
    edit: "M4 6h7m4 0h5M4 18h3m4 0h9M4 12h11m4 0h1M11 4v4m4 2v4m-8 2v4",
    up: "m6 11 6-6 6 6m-6-6v15",
    down: "m6 13 6 6 6-6m-6 6V4",
    in: "M4 5h16M4 19h16M4 12h10M10 8l4 4-4 4",
    out: "M4 5h16M4 19h16M14 12H4M8 8l-4 4 4 4",
    duplicate: "M9 9h11v11H9zM5 15H3V3h12v2",
    delete: "M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7",
    size: "M2 4h20v13H2zM12 17v3M8 20h8",
    tablet: "M5 2h14v20H5zM11 19h2",
    phone: "M7 2h10v20H7zM11 19h2",
    undo: "M9 5 3 11l6 6M3 11h11a6 6 0 0 1 6 6v2",
    redo: "m15 5 6 6-6 6m6-6H10a6 6 0 0 0-6 6v2",
    eye: "M2 12Q12-3 22 12 12 27 2 12ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
    focus: "M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6",
    save: "M4 3h12l4 4v14H4zM8 3v6h7V3M8 21v-7h8v7",
    stack: "M3 4h18v6H3zM3 14h18v6H3z",
    grid: "M3 4h7v16H3zM14 4h7v16h-7z",
    heading: "M5 4v16M19 4v16M5 12h14",
    text: "M3 5h18M3 10h14M3 15h18M3 20h10",
    quote: "M4 8h6v6H4zM10 14q0 5-5 5M14 8h6v6h-6zM20 14q0 5-5 5",
    button: "M10 18H3V6h18v8m-9-2 2 9 2-4 5-1z",
    image: "M3 3h18v18H3zM3 18l6-6 4 4 3-3 5 5M10 8a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0",
    list: "M3 6h1m4 0h13M3 12h1m4 0h13M3 18h1m4 0h13",
    details: "M3 4h18v16H3zM3 11h18M15 7l2 2 2-2",
    popup: "M4 5h16v14H4zM9 9h12v12H9z",
    rule: "M2 12h20M12 5v2m0 10v2",
    title: "M5 8V4h14v4M12 4v16M8 20h8",
    site: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M3 12h18M12 3q-8 9 0 18 8-9 0-18",
    posts: "M3 4h18v16H3zM7 8h4v4H7zM14 8h3m-3 4h3M7 16h10",
    products: "M3 8h18l-1 13H4zM8 9V6a4 4 0 1 1 8 0v3",
    search: "M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6",
    video: "M3 4h18v16H3zM10 9l5 3-5 3z",
    audio: "M9 17V6l10-3v12M9 17a3 3 0 1 1-6 0 3 3 0 1 1 6 0M19 15a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
    progress: "M2 8h20v8H2zM6 12h8",
    code: "M8 6l-6 6 6 6m8-12 6 6-6 6M14 4l-4 16",
    date: "M4 5h16v16H4zM4 10h16M8 3v4m8-4v4",
    nav: "M4 6h16M4 12h16M4 18h16",
    contact: "M3 5h18v14H3zM3 6l9 7 9-7",
    field: "M3 6h18v12H3zM8 10v4",
    rich: "M6 4h8a4 4 0 0 1 0 8H6h9a4 4 0 0 1 0 8H6z"
  };
  function Icon({ name }) {
    return /* @__PURE__ */ React3.createElement(
      "svg",
      {
        "aria-hidden": "true",
        width: "19",
        height: "19",
        viewBox: "0 0 24 24",
        fill: "none",
        stroke: "currentColor",
        strokeWidth: "1.7",
        strokeLinejoin: "round",
        strokeLinecap: "round"
      },
      /* @__PURE__ */ React3.createElement(
        "path",
        {
          d: glyphs[name] ?? glyphs[{
            author: "site",
            excerpt: "text",
            featured: "image",
            body: "text",
            results: "list",
            modal: "popup",
            productimage: "image",
            accordion: "details",
            testimonial: "quote",
            notice: "contact",
            table: "grid",
            breadcrumb: "nav",
            tags: "field",
            categories: "layers",
            gallery: "grid",
            buy: "button",
            drawer: "nav",
            profilelinks: "list",
            contactlinks: "contact",
            social: "site",
            contents: "list",
            reading: "progress",
            announcement: "heading",
            tabs: "layers",
            producttabs: "layers",
            playlist: "video",
            megamenu: "nav",
            portfolio: "grid",
            sidebar: "list",
            shortcode: "code",
            readmore: "details",
            sharelinks: "site",
            maplink: "site",
            lottie: "image",
            googlemap: "site",
            fbpage: "site",
            fbpost: "site",
            fbvideo: "site",
            fbshare: "site",
            categoryimage: "image",
            paylink: "button",
            carousel: "image",
            slides: "video",
            pricing: "list",
            spacer: "rule",
            stars: "progress",
            counter: "heading",
            countdown: "date",
            logo: "image",
            archiveheading: "title",
            archivetext: "text",
            postnav: "nav",
            sitemap: "list",
            anchor: "field",
            flip: "grid",
            curve: "title",
            markup: "code",
            iconbox: "grid",
            myaccount: "site",
            productexcerpt: "text",
            attributes: "list"
          }[name] ?? "products"]
        }
      )
    );
  }
  function Inline({
    row,
    update,
    close,
    mode
  }) {
    const ref = useRef2(null);
    React3.useLayoutEffect(() => {
      const el = ref.current;
      el.style.height = "auto";
      el.style.height = el.scrollHeight + 3 + "px";
    }, [row.text, mode]);
    return /* @__PURE__ */ React3.createElement(
      "textarea",
      {
        autoFocus: true,
        ref,
        "aria-label": __3("Edit on canvas", "dusk-builder"),
        className: "db-inline " + row.type,
        style: {
          padding: padding(row, mode),
          fontSize: row[mode],
          textAlign: row.align
        },
        value: row.text,
        onChange: (e) => update(e.target.value),
        onBlur: close,
        onKeyDown: (e) => {
          if (e.key === "Escape" || e.key === "Enter" && (e.ctrlKey || e.metaKey))
            close();
        }
      }
    );
  }
  var LeafFrame = CSS.supports("top", "anchor(bottom)") ? React3.Fragment : ({ children }) => /* @__PURE__ */ React3.createElement("div", { className: "db-selected" }, children);
  function Sample({ r, label }) {
    if (r.type === "curve")
      return /* @__PURE__ */ React3.createElement("svg", { viewBox: "0 0 400 130", role: "img", "aria-label": label }, /* @__PURE__ */ React3.createElement("path", { id: "curve-" + r.id, d: "M10 110 Q200 -45 390 110", fill: "none" }), /* @__PURE__ */ React3.createElement("text", { fill: "currentColor" }, /* @__PURE__ */ React3.createElement(
        "textPath",
        {
          href: "#curve-" + r.id,
          startOffset: "50%",
          textAnchor: "middle"
        },
        label
      )));
    if (r.type === "flip")
      return /* @__PURE__ */ React3.createElement("span", { className: "db-field-preview" }, /* @__PURE__ */ React3.createElement("strong", null, label), /* @__PURE__ */ React3.createElement("span", null, r.extra));
    if (r.type === "playlist")
      return /* @__PURE__ */ React3.createElement("span", { className: "db-field-preview" }, /* @__PURE__ */ React3.createElement("strong", null, label), r.extra.split("\n").filter(Boolean).map((line, i) => /* @__PURE__ */ React3.createElement("span", { key: i }, "\u25B7 ", line.split("|")[1] || line.split("|")[0])));
    if (r.type === "contact") {
      const fields = r.opts?.fields ?? r.extra.split("\n").filter(Boolean).map((label2) => ({ label: label2, kind: "text", required: false }));
      return /* @__PURE__ */ React3.createElement("span", { className: "db-field-preview" }, r.opts?.steps && /* @__PURE__ */ React3.createElement("small", null, __3("One question per step", "dusk-builder")), /* @__PURE__ */ React3.createElement("strong", null, label), /* @__PURE__ */ React3.createElement("span", null, __3("Email address", "dusk-builder"), " *"), /* @__PURE__ */ React3.createElement("span", { className: "db-input" }), fields.map((field, i) => /* @__PURE__ */ React3.createElement("span", { key: i }, field.label, field.required && " *", /* @__PURE__ */ React3.createElement("span", { className: "db-input db-input-" + field.kind }, field.kind === "select" && "\u2304"))), /* @__PURE__ */ React3.createElement("span", null, __3("Message", "dusk-builder"), " *"), /* @__PURE__ */ React3.createElement("span", { className: "db-input db-input-textarea" }), /* @__PURE__ */ React3.createElement("span", { className: "db-send" }, __3("Send message", "dusk-builder")));
    }
    if (r.type === "table" || r.type === "accordion")
      return /* @__PURE__ */ React3.createElement("span", { className: "db-field-preview" }, /* @__PURE__ */ React3.createElement("strong", null, label), r.extra.split("\n").slice(0, 30).map((line, i) => {
        const [a, ...b] = line.split("|");
        return /* @__PURE__ */ React3.createElement("span", { className: "db-pair", key: i }, /* @__PURE__ */ React3.createElement("b", null, a), r.type === "table" ? b.join("|") : "+");
      }));
    if (r.type === "progress")
      return /* @__PURE__ */ React3.createElement("span", { className: "db-field-preview" }, label, /* @__PURE__ */ React3.createElement(
        "progress",
        {
          max: "100",
          value: Math.min(100, Math.abs(parseInt(r.extra) || 0))
        }
      ));
    return /* @__PURE__ */ React3.createElement("span", null, label);
  }
  var Block = React3.memo(function Block2({
    row: r,
    active,
    mode,
    select,
    drop,
    edit
  }) {
    const label = r.type === "title" ? c.title : r.type === "site" ? c.site : r.text || names[r.type];
    return /* @__PURE__ */ React3.createElement(
      "button",
      {
        type: "button",
        className: "db-block " + (container(r) ? "handle" : r.tone) + " " + (r.type === "button" ? "db-cta" : r.type === "notice" ? "db-notice" : r.type),
        "data-site": !container(r) && r.opts?.global || void 0,
        "data-row": r.id,
        "aria-pressed": active,
        draggable: true,
        onDragStart: (e) => e.dataTransfer.setData("application/dusk", r.id),
        onDragOver: (e) => {
          e.preventDefault();
          e.currentTarget.classList.add("db-target");
        },
        onDragLeave: (e) => e.currentTarget.classList.remove("db-target"),
        onDrop: (e) => {
          e.preventDefault();
          e.currentTarget.classList.remove("db-target");
          e.stopPropagation();
          drop(
            e.dataTransfer.getData("application/dusk"),
            r.id,
            e.dataTransfer.getData("application/dusk-kind")
          );
        },
        onClick: () => select(r.id),
        onDoubleClick: () => edit(r.id),
        onKeyDown: (e) => {
          if (e.key === "F2") {
            e.preventDefault();
            edit(r.id);
          }
        },
        style: {
          textAlign: r.align,
          fontSize: "min(" + r[mode] + "px,12vw)",
          padding: container(r) ? 4 : padding(r, mode),
          width: "100%"
        }
      },
      container(r) ? /* @__PURE__ */ React3.createElement("small", null, names[r.type]) : r.type === "rule" ? /* @__PURE__ */ React3.createElement("span", { "aria-label": names.rule }, "\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500") : [
        "contact",
        "table",
        "accordion",
        "progress",
        "curve",
        "flip",
        "playlist"
      ].includes(r.type) ? /* @__PURE__ */ React3.createElement(Sample, { r, label }) : r.type === "button" ? /* @__PURE__ */ React3.createElement("span", null, label) : label
    );
  });
  function Sections({ rev, dirty }) {
    const options = {
      off: __3("Off", "dusk-builder"),
      all: __3("Everywhere", "dusk-builder"),
      front: __3("Front page", "dusk-builder"),
      page: __3("Pages", "dusk-builder"),
      single: __3("Single posts", "dusk-builder"),
      archive: __3("Archives", "dusk-builder"),
      search: __3("Search", "dusk-builder"),
      error: __3("Not found", "dusk-builder"),
      product: __3("Product", "dusk-builder")
    };
    const [slots, setSlots] = useState2(c.sections), [message, setMessage] = useState2("");
    async function assign(slot) {
      const scope = slots[slot].scope;
      if (!confirm(__3("Change the site template for this route?", "dusk-builder")))
        return;
      try {
        await wp.apiFetch({
          path: "/dusk-builder/v1/sections/" + slot,
          method: "POST",
          data: { scope, page: c.id, rev, filters: slots[slot].filters }
        });
        c.sections[slot] = {
          scope,
          filters: slots[slot].filters,
          page: scope === "off" ? 0 : c.id
        };
        setSlots({ ...c.sections });
        setMessage(__3("Site section updated.", "dusk-builder"));
      } catch {
        setMessage(
          __3("Apply the layout to a public page first.", "dusk-builder")
        );
      }
    }
    return /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("h2", null, __3("Site sections", "dusk-builder")), /* @__PURE__ */ React3.createElement("p", null, __3(
      "Header and footer add sections. Other routes replace the theme layout. Apply again to refresh a copy.",
      "dusk-builder"
    )), [
      "header",
      "footer",
      "single",
      "archive",
      "search",
      "error",
      "product"
    ].map((slot) => /* @__PURE__ */ React3.createElement("div", { key: slot }, /* @__PURE__ */ React3.createElement("label", null, slot === "header" ? __3("Header", "dusk-builder") : slot === "footer" ? __3("Footer", "dusk-builder") : options[slot], " ", "\xB7 ", c.sections[slot].page || "\u2013", /* @__PURE__ */ React3.createElement(
      "select",
      {
        value: slots[slot].scope,
        onChange: (e) => setSlots({
          ...slots,
          [slot]: { ...slots[slot], scope: e.target.value }
        })
      },
      Object.entries(options).filter(
        ([v]) => ["header", "footer"].includes(slot) || v === "off" || v === slot
      ).map(([v, n]) => /* @__PURE__ */ React3.createElement("option", { key: v, value: v }, n))
    )), slots[slot].scope !== "off" && /* @__PURE__ */ React3.createElement("details", null, /* @__PURE__ */ React3.createElement("summary", null, __3("Display conditions", "dusk-builder")), Object.entries({
      include: __3("Include post or page IDs", "dusk-builder"),
      exclude: __3("Exclude post or page IDs", "dusk-builder"),
      categories: __3("Category IDs", "dusk-builder"),
      tags: __3("Tag IDs", "dusk-builder"),
      authors: __3("Author IDs", "dusk-builder"),
      excludeAuthors: __3("Exclude author IDs", "dusk-builder"),
      excludeCategories: __3("Exclude category IDs", "dusk-builder"),
      excludeTags: __3("Exclude tag IDs", "dusk-builder")
    }).map(([key, title]) => /* @__PURE__ */ React3.createElement("label", { key }, title, /* @__PURE__ */ React3.createElement(
      "input",
      {
        dir: "ltr",
        maxLength: 512,
        placeholder: "1, 23, 45",
        value: slots[slot].filters?.[key] ?? "",
        onChange: (e) => setSlots({
          ...slots,
          [slot]: {
            ...slots[slot],
            filters: {
              ...slots[slot].filters,
              [key]: e.target.value
            }
          }
        })
      }
    )))), /* @__PURE__ */ React3.createElement(
      "button",
      {
        disabled: dirty && slots[slot].scope !== "off",
        onClick: () => assign(slot)
      },
      __3("Update section", "dusk-builder")
    ))), /* @__PURE__ */ React3.createElement("p", { role: "status" }, message));
  }
  function App({ data }) {
    const [demo, setDemo] = useState2(null);
    const [tokens, setTokens] = useState2(c.tokens);
    const [menu, openMenu] = useState2(null);
    const copied = useRef2(null);
    const [timeline] = useState2(() => new Timeline(data.draft ?? empty));
    const [f, setFrame] = useState2(timeline.current), { doc, selected } = f;
    const [mode, setMode] = useState2("size"), [appearance, setAppearance] = useState2("system"), [query, setQuery] = useState2(""), [status, setStatus] = useState2(
      c.canSave ? __3("Ready", "dusk-builder") : __3("Preview without saving", "dusk-builder")
    ), [busy, setBusy] = useState2(false), [history, setHistory] = useState2(data.history), [attached, setAttached] = useState2(data.attached), [preview, setPreview] = useState2(""), [panel, setPanel] = useState2("add");
    const modal = useRef2(null), base = useRef2(data.rev), saved = useRef2(doc), working = useRef2(false), blocked = useRef2(false), firstEdit = useRef2(0);
    const [reschedule, setReschedule] = useState2(0);
    const [typing, setTyping] = useState2(""), [focus, setFocus] = useState2(false);
    const edit = React3.useCallback(
      (id) => {
        const r = timeline.current.doc.rows.find((row2) => row2.id === id);
        if (r && ["text", "heading", "quote", "button", "list"].includes(r.type)) {
          select(id);
          setTyping(id);
        }
      },
      [timeline]
    );
    const index = React3.useMemo(
      () => new Map(doc.rows.map((r, i) => [r.id, i])),
      [doc.rows]
    );
    const row = doc.rows[index.get(selected) ?? -1];
    async function freezeComponent() {
      if (!row || row.type !== "component" || !/^[1-9]\d*$/.test(row.extra) || Number(row.extra) === c.id)
        return;
      try {
        const data2 = await wp.apiFetch({
          path: "/dusk-builder/v1/components/" + row.extra + "/versions",
          method: "POST"
        });
        if (timeline.current === f) option({ revisionKey: data2.version });
      } catch {
        setStatus(
          __3(
            "Could not pin this layout. Check publishing rights and the public source.",
            "dusk-builder"
          )
        );
      }
    }
    async function localizeComponent() {
      if (!row || row.type !== "component" || !/^\d+$/.test(row.extra) || Number(row.extra) === c.id)
        return;
      try {
        const source = await wp.apiFetch({
          path: "/dusk-builder/v1/components/" + row.extra + (row.opts?.revisionKey ? "?version=" + row.opts.revisionKey : "")
        });
        if (timeline.current !== f) return;
        const next = paste(f, source);
        if (next === f) throw Error();
        commit({
          ...next,
          doc: {
            ...next.doc,
            rows: next.doc.rows.filter((r) => r.id !== row.id)
          }
        });
      } catch {
        setStatus(
          __3(
            "Cannot copy this component. Check source permissions and layout limits.",
            "dusk-builder"
          )
        );
      }
    }
    function option(o) {
      patch({ opts: { ...row?.opts, ...o } });
    }
    function space(n) {
      if (mode === "size") patch({ space: n });
      else option(mode === "tablet" ? { tabletSpace: n } : { phoneSpace: n });
    }
    function act(key) {
      const frame = timeline.current;
      if (key === "copy") copied.current = fragment(frame);
      else if (key === "paste") {
        if (copied.current) commit(paste(frame, copied.current));
      } else commit(command(frame, key));
      openMenu(null);
    }
    function context(e) {
      const button = e.target.closest("[data-row]");
      if (!button?.dataset.row) return;
      e.preventDefault();
      select(button.dataset.row);
      openMenu({
        x: Math.min(innerWidth - 190, e.clientX),
        y: Math.max(0, Math.min(innerHeight - 354, e.clientY))
      });
    }
    function commit(next, key = "") {
      timeline.commit(next, key);
      setFrame(timeline.current);
    }
    const select = React3.useCallback(
      (id) => {
        timeline.current = { ...timeline.current, selected: id };
        setFrame(timeline.current);
        setPanel("edit");
      },
      [timeline]
    );
    const drop = React3.useCallback(
      (id, target, kind) => {
        if (kinds.includes(kind)) {
          const frame = timeline.current;
          const index2 = frame.doc.rows.findIndex((r) => r.id === target);
          const k = kind;
          if (index2 === -1 || container(frame.doc.rows[index2]))
            commit(insert({ ...frame, selected: target }, create(k, names[k])));
          else if (frame.doc.rows.length < 3e3) {
            const rows = frame.doc.rows.slice(), item = create(k, names[k], rows[index2].depth);
            rows.splice(index2, 0, item);
            commit({ doc: { ...frame.doc, rows }, selected: item.id });
          }
          setPanel("edit");
          return;
        }
        if (id)
          commit(command({ ...timeline.current, selected: id }, "drop", target));
      },
      [timeline]
    );
    function patch(p) {
      commit(
        {
          ...f,
          doc: {
            ...doc,
            rows: doc.rows.map((r) => r.id === selected ? { ...r, ...p } : r)
          }
        },
        selected + Object.keys(p)[0]
      );
    }
    function travel(redo = false) {
      timeline.travel(redo);
      setFrame(timeline.current);
    }
    function replace(d) {
      commit({ doc: d, selected: d.rows[0]?.id ?? "" });
    }
    async function send(op) {
      if (!c.canSave || working.current || blocked.current) return;
      working.current = true;
      setBusy(true);
      setStatus(__3("Saving\u2026", "dusk-builder"));
      try {
        const result = await wp.apiFetch({
          path,
          method: "POST",
          data: { op, doc, rev: base.current }
        });
        base.current = result.rev;
        saved.current = doc;
        firstEdit.current = 0;
        setAttached(result.attached);
        if (result.history) setHistory(result.history);
        setStatus(
          op === "draft" ? __3("Draft saved", "dusk-builder") : op === "detach" ? __3("Original content active", "dusk-builder") : __3("Layout applied", "dusk-builder")
        );
      } catch (error) {
        const conflict = error?.data?.status === 409;
        blocked.current = conflict;
        setStatus(
          conflict ? __3(
            "Newer version found. Export your work and reload.",
            "dusk-builder"
          ) : error?.data?.status === 422 ? __3(
            "Use one top-level slot on its assigned WooCommerce page. Keep the original store content.",
            "dusk-builder"
          ) : __3("Save failed. Check the layout and retry.", "dusk-builder")
        );
      } finally {
        working.current = false;
        setBusy(false);
        if (doc !== timeline.current.doc) setReschedule((n) => n + 1);
      }
    }
    useEffect2(() => {
      if (!c.canSave || saved.current === doc || blocked.current || working.current)
        return;
      if (!firstEdit.current) firstEdit.current = Date.now();
      const timer = setTimeout(
        () => {
          if (saved.current !== doc) send("draft");
        },
        Math.max(0, Math.min(2200, firstEdit.current + 15e3 - Date.now()))
      );
      return () => clearTimeout(timer);
    }, [doc, reschedule]);
    useEffect2(() => {
      function leave(e) {
        if (saved.current !== timeline.current.doc) {
          e.preventDefault();
          e.returnValue = true;
        }
      }
      function key(e) {
        if (e.key === "Escape") {
          openMenu(null);
          if (!modal.current?.open) setFocus(false);
        }
        if (modal.current?.open || e.target instanceof HTMLSelectElement || e.target instanceof HTMLTextAreaElement || e.target instanceof HTMLInputElement)
          return;
        if (e.target instanceof HTMLElement && e.target.closest(".db-work,.db-layer")) {
          const key2 = e.key.toLowerCase(), shortcut = e.ctrlKey || e.metaKey ? { d: "duplicate", c: "copy", v: "paste" }[key2] : e.altKey ? {
            arrowup: "up",
            arrowdown: "down",
            arrowleft: "out",
            arrowright: "in"
          }[key2] : key2 === "delete" ? "delete" : "";
          if (shortcut) {
            e.preventDefault();
            act(shortcut);
            return;
          }
        }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "z" && !(e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement)) {
          e.preventDefault();
          travel(e.shiftKey);
        }
      }
      window.addEventListener("beforeunload", leave);
      window.addEventListener("keydown", key);
      return () => {
        window.removeEventListener("beforeunload", leave);
        window.removeEventListener("keydown", key);
      };
    }, []);
    async function check(d) {
      return wp.apiFetch({
        path,
        method: "POST",
        data: { op: "preview", doc: d }
      });
    }
    async function show() {
      try {
        const result = await check(doc);
        setPreview(result.html);
        modal.current?.showModal();
      } catch {
        setStatus(__3("Invalid layout or unavailable preview.", "dusk-builder"));
      }
    }
    const [review, setReview] = useState2(null);
    useEffect2(() => setReview(null), [f]);
    function assign(id) {
      if (!wp.media || !review) return;
      const frame = wp.media({ library: { type: "image" }, multiple: false });
      frame.on("select", () => {
        const extra = String(frame.state().get("selection").first().id);
        setReview(
          (current) => current === review ? {
            ...review,
            doc: {
              ...review.doc,
              rows: review.doc.rows.map(
                (r) => r.id === id ? { ...r, extra } : r
              )
            }
          } : current
        );
      });
      frame.open();
    }
    async function load(file, converted = false) {
      if (!converted) setReview(null);
      const original = timeline.current;
      try {
        if (file.size > 1e6) throw Error();
        const parsed = JSON.parse(await file.text());
        if (!("rows" in parsed)) {
          const result = convert(parsed, original.doc.accent);
          if (original === timeline.current) setReview(result);
          return;
        }
        if (!Array.isArray(parsed.rows)) throw Error();
        await check(parsed);
        if (original === timeline.current && confirm(__3("Replace the draft with this layout?", "dusk-builder")))
          replace(parsed);
      } catch {
        setStatus(
          __3(
            "Import rejected. Check file size, version and fields.",
            "dusk-builder"
          )
        );
      }
    }
    function media() {
      if (!row || !wp.media) return;
      const multiple = ["gallery", "carousel", "playlist"].includes(row.type);
      const frame = wp.media({
        library: {
          type: row.type === "playlist" ? "video" : multiple ? "image" : row.type
        },
        multiple
      });
      frame.on("select", () => {
        if (timeline.current !== f) return;
        const selection = frame.state().get("selection");
        if (!multiple) return patch({ extra: String(selection.first().id) });
        const photos = selection.toJSON();
        if (row.type === "playlist" && photos.length > 20)
          return setStatus(__3("Select up to 20 videos.", "dusk-builder"));
        if (photos.length > (row.type === "gallery" ? 10 : 20))
          return setStatus(
            __3(
              "Too many images. Select up to 10 for galleries or 20 for carousels.",
              "dusk-builder"
            )
          );
        const extra = row.type === "gallery" ? photos.map((p) => p.id).join(",") : photos.map(
          (p) => p.id + "|" + (p.caption || p.alt || "").replace(/[\n\r]/g, " ")
        ).join("\n");
        if (new TextEncoder().encode(extra).length > 8192)
          return setStatus(
            row.type === "playlist" ? __3("Shorten the video captions.", "dusk-builder") : __3("Shorten the image captions.", "dusk-builder")
          );
        patch({ extra });
      });
      frame.open();
    }
    const views = {
      add: __3("Elements", "dusk-builder"),
      layers: __3("Outline", "dusk-builder"),
      edit: __3("Settings", "dusk-builder"),
      files: __3("Library", "dusk-builder")
    };
    const ranges = React3.useMemo(() => {
      const list = [];
      for (let i = 0; i < doc.rows.length; ) {
        const stop = end(doc.rows, i);
        list.push({ start: i, stop });
        i = stop;
      }
      return list;
    }, [doc.rows]);
    const cache = useRef2(
      /* @__PURE__ */ new Map()
    );
    const selectedIndex = index.get(selected) ?? -1;
    let cursor = 0;
    function roots() {
      const next = /* @__PURE__ */ new Map();
      const result = ranges.map(({ start, stop }) => {
        const active = selectedIndex >= start && selectedIndex < stop ? selected : "";
        const prev = cache.current.get(start);
        if (prev && prev.doc === doc && prev.mode === mode && prev.selected === active && prev.typing === typing && active === "") {
          next.set(start, prev);
          return prev.tree;
        }
        cursor = start;
        const tree = canvas(0, stop)[0];
        next.set(start, { selected: active, mode, typing, doc, tree });
        return tree;
      });
      cache.current = next;
      return result;
    }
    function canvas(depth, limit = doc.rows.length) {
      const output = [];
      while (cursor < limit && doc.rows[cursor].depth === depth) {
        const r = doc.rows[cursor++];
        const item = typing === r.id && selected === r.id ? /* @__PURE__ */ React3.createElement(
          Inline,
          {
            key: r.id,
            row: r,
            mode,
            update: (text) => patch({ text }),
            close: () => setTyping("")
          }
        ) : /* @__PURE__ */ React3.createElement(
          Block,
          {
            key: r.id,
            row: r,
            active: selected === r.id,
            mode,
            select,
            drop,
            edit
          }
        );
        output.push(
          container(r) ? /* @__PURE__ */ React3.createElement(
            "div",
            {
              key: r.id,
              className: "db-group " + r.tone + (selected === r.id ? " chosen" : ""),
              style: { padding: padding(r, mode) },
              "data-site": r.opts?.global || void 0
            },
            item,
            selected === r.id && /* @__PURE__ */ React3.createElement(SpaceGrip, { value: padding(r, mode), apply: space }),
            /* @__PURE__ */ React3.createElement(
              "div",
              {
                className: "db-children " + r.type,
                style: r.type === "grid" && r.opts?.columns ? {
                  display: "grid",
                  gridTemplateColumns: "repeat(" + (mode === "phone" ? r.opts.phoneColumns ?? 1 : mode === "tablet" ? r.opts.tabletColumns ?? 2 : r.opts.columns) + ",minmax(0,1fr))"
                } : void 0,
                onDragOver: (e) => {
                  if (e.currentTarget === e.target) e.preventDefault();
                },
                onDrop: (e) => {
                  e.preventDefault();
                  e.stopPropagation();
                  drop(
                    e.dataTransfer.getData("application/dusk"),
                    r.id,
                    e.dataTransfer.getData("application/dusk-kind")
                  );
                }
              },
              canvas(depth + 1)
            )
          ) : /* @__PURE__ */ React3.createElement(LeafFrame, { key: r.id }, item, selected === r.id && !typing && /* @__PURE__ */ React3.createElement(SpaceGrip, { value: padding(r, mode), apply: space }))
        );
      }
      return output;
    }
    return /* @__PURE__ */ React3.createElement(
      "div",
      {
        className: "db-app " + appearance + (focus ? " db-focus" : ""),
        onPointerDown: (e) => {
          if (menu && !e.target.closest(".db-context"))
            openMenu(null);
        },
        style: {
          "--site": tokens.color,
          "--db-font": tokens.font ?? "inherit",
          "--radius": tokens.radius + "px",
          "--gap": tokens.gap + "px"
        }
      },
      menu && /* @__PURE__ */ React3.createElement(
        "div",
        {
          className: "db-context",
          role: "group",
          "aria-label": __3("Element actions", "dusk-builder"),
          style: { top: menu.y, left: menu.x }
        },
        Object.entries({
          ...labels,
          copy: __3("Copy", "dusk-builder"),
          paste: __3("Paste", "dusk-builder")
        }).map(([k, label], i) => /* @__PURE__ */ React3.createElement(
          "button",
          {
            autoFocus: !i,
            key: k,
            disabled: k === "paste" && !copied.current,
            onClick: () => act(k)
          },
          label
        ))
      ),
      /* @__PURE__ */ React3.createElement("header", { role: "group", "aria-label": "DUSK Builder" }, /* @__PURE__ */ React3.createElement("a", { href: c.home, "aria-label": __3("Pages", "dusk-builder") }, /* @__PURE__ */ React3.createElement("img", { width: "34", height: "34", alt: "", src: c.logo })), /* @__PURE__ */ React3.createElement("strong", null, "DUSK Builder"), /* @__PURE__ */ React3.createElement("span", { className: "db-docname" }, c.title), /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-tool undo",
          title: __3("Undo", "dusk-builder"),
          "aria-label": __3("Undo", "dusk-builder"),
          disabled: !timeline.past.length,
          onClick: () => travel()
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: "undo" }),
        /* @__PURE__ */ React3.createElement("span", null, __3("Undo", "dusk-builder"))
      ), /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-tool redo",
          title: __3("Redo", "dusk-builder"),
          "aria-label": __3("Redo", "dusk-builder"),
          disabled: !timeline.future.length,
          onClick: () => travel(true)
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: "redo" }),
        /* @__PURE__ */ React3.createElement("span", null, __3("Redo", "dusk-builder"))
      ), /* @__PURE__ */ React3.createElement(
        "select",
        {
          "aria-label": __3("Appearance", "dusk-builder"),
          value: appearance,
          onChange: (e) => setAppearance(e.target.value)
        },
        /* @__PURE__ */ React3.createElement("option", { value: "system" }, __3("System", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "light" }, __3("Light", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "dark" }, __3("Dark", "dusk-builder"))
      ), /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-tool eye",
          title: __3("Preview", "dusk-builder"),
          "aria-label": __3("Preview", "dusk-builder"),
          onClick: show
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: "eye" }),
        /* @__PURE__ */ React3.createElement("span", null, __3("Preview", "dusk-builder"))
      ), /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-tool save",
          title: __3("Save draft", "dusk-builder"),
          "aria-label": __3("Save draft", "dusk-builder"),
          disabled: !c.canSave || busy || blocked.current,
          onClick: () => send("draft")
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: "save" }),
        /* @__PURE__ */ React3.createElement("span", null, __3("Save draft", "dusk-builder"))
      ), c.publish && /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-primary",
          disabled: busy || blocked.current || !doc.rows.length,
          onClick: () => {
            if (confirm(
              __3(
                "Use this layout instead of the original page content? The page status stays unchanged.",
                "dusk-builder"
              )
            ))
              send("publish");
          }
        },
        __3("Apply layout", "dusk-builder")
      )),
      /* @__PURE__ */ React3.createElement("div", { className: "db-meta" }, /* @__PURE__ */ React3.createElement("span", { className: "db-breadcrumb" }, c.title, " ", row && /* @__PURE__ */ React3.createElement(React3.Fragment, null, " ", "/ ", /* @__PURE__ */ React3.createElement("strong", null, names[row.type]))), /* @__PURE__ */ React3.createElement("span", { role: "status" }, status), attached && c.publicPage && /* @__PURE__ */ React3.createElement("a", { href: c.view }, __3("View page", "dusk-builder"))),
      /* @__PURE__ */ React3.createElement("div", { className: "db-grid-ui" }, /* @__PURE__ */ React3.createElement("div", { className: "db-tabs" }, Object.entries(views).map(([v, label]) => /* @__PURE__ */ React3.createElement(
        "button",
        {
          key: v,
          "aria-pressed": panel === v,
          onClick: () => setPanel(v)
        },
        label
      ))), /* @__PURE__ */ React3.createElement(Dock, { side: "left", name: __3("Elements", "dusk-builder"), panel }, /* @__PURE__ */ React3.createElement("div", { className: "db-switch" }, ["add", "layers", "files"].map((v) => /* @__PURE__ */ React3.createElement(
        "button",
        {
          key: v,
          "aria-pressed": v === (panel === "edit" ? "add" : panel),
          onClick: () => setPanel(v)
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: v }),
        views[v]
      ))), panel === "files" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, c.permissions.library && /* @__PURE__ */ React3.createElement(Library, { frame: f, commit }), c.policy && /* @__PURE__ */ React3.createElement(
        Design,
        {
          initial: c.policy,
          roles: c.roles,
          updated: (p) => {
            c.policy = p;
            setTokens(p);
          }
        }
      ), /* @__PURE__ */ React3.createElement("h2", null, __3("Templates", "dusk-builder")), /* @__PURE__ */ React3.createElement(
        "button",
        {
          onClick: () => {
            if (!doc.rows.length || confirm(
              __3("Replace the draft with this layout?", "dusk-builder")
            ))
              replace(starter());
          }
        },
        __3("Studio layout", "dusk-builder")
      ), [
        "journal",
        "store",
        "support",
        "atelier",
        "retail",
        "payment"
      ].map((type) => /* @__PURE__ */ React3.createElement(
        "button",
        {
          key: type,
          onClick: () => {
            if (doc.rows.length && !confirm(
              __3(
                "Replace the draft with this layout?",
                "dusk-builder"
              )
            ))
              return;
            const top = create("stack", "");
            const make = (k, d = 1) => create(k, names[k], d);
            const groups = {
              journal: [
                make("site"),
                make("title"),
                make("date"),
                make("featured"),
                make("body"),
                make("tags")
              ],
              store: [
                make("productimage"),
                make("title"),
                make("price"),
                make("stock"),
                make("buy"),
                make("producttabs")
              ],
              support: [make("heading"), make("contact")],
              atelier: [
                {
                  ...make("heading"),
                  text: __3("Objects in light", "dusk-builder"),
                  size: 64,
                  opts: { motion: "rise" }
                },
                {
                  ...make("text"),
                  text: __3("Independent design studio", "dusk-builder")
                },
                { ...make("grid"), tone: "tint" },
                {
                  ...create(
                    "counter",
                    __3("Projects", "dusk-builder"),
                    2
                  ),
                  extra: "128"
                },
                {
                  ...create("counter", __3("Cities", "dusk-builder"), 2),
                  extra: "14"
                },
                {
                  ...make("pricing"),
                  extra: __3("Consultation | 60 min", "dusk-builder")
                }
              ],
              retail: [
                {
                  ...make("heading"),
                  text: __3("The seasonal edit", "dusk-builder"),
                  size: 58
                },
                make("products"),
                make("cartlink")
              ],
              payment: [
                {
                  ...make("heading"),
                  text: __3("Review your order", "dusk-builder")
                },
                {
                  ...make("checkout", 0),
                  opts: { checkout: "split" }
                }
              ]
            };
            replace({
              ...empty,
              rows: [
                {
                  ...top,
                  tone: type === "atelier" ? "aurora" : type === "retail" ? "ink" : type === "support" || type === "payment" ? "tint" : "plain",
                  space: 36
                },
                ...groups[type]
              ]
            });
          }
        },
        type === "journal" ? __3("Article layout", "dusk-builder") : type === "store" ? __3("Product layout", "dusk-builder") : type === "atelier" ? __3("Studio portfolio", "dusk-builder") : type === "retail" ? __3("Seasonal collection", "dusk-builder") : type === "payment" ? __3("Checkout layout", "dusk-builder") : __3("Contact layout", "dusk-builder")
      )), /* @__PURE__ */ React3.createElement("button", { onClick: () => saveFile(doc) }, __3("Export JSON", "dusk-builder")), /* @__PURE__ */ React3.createElement("label", null, __3("Import JSON", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "file",
          accept: ".json",
          onChange: (e) => {
            const file = e.target.files?.[0];
            if (file) load(file);
            e.target.value = "";
          }
        }
      )), review && /* @__PURE__ */ React3.createElement("section", { "aria-live": "polite" }, /* @__PURE__ */ React3.createElement("h3", null, __3("Migration review", "dusk-builder")), /* @__PURE__ */ React3.createElement("p", null, __3(
        "Structure, plain text, buttons, reassigned images, logical alignment and supported pixel sizes transfer. Other styles, actions and dynamic content are omitted.",
        "dusk-builder"
      )), /* @__PURE__ */ React3.createElement("details", null, /* @__PURE__ */ React3.createElement("summary", null, __3("Imported rows", "dusk-builder"), " (", review.doc.rows.length, ")"), /* @__PURE__ */ React3.createElement("ol", null, review.doc.rows.map((r) => /* @__PURE__ */ React3.createElement("li", { key: r.id }, r.type, " ", r.text.slice(0, 100), " ", r.type === "button" && r.extra)))), /* @__PURE__ */ React3.createElement("p", null, __3("Skipped widgets", "dusk-builder"), " (", review.skipped.length, ")"), review.skipped.map((item) => /* @__PURE__ */ React3.createElement("div", { key: item.path }, item.source, " \xB7 ", item.kind, " \xB7", " ", {
        unsupported: __3("Unsupported widget", "dusk-builder"),
        link: __3("Invalid destination", "dusk-builder"),
        empty: __3("Missing text", "dusk-builder"),
        dynamic: __3("Dynamic binding", "dusk-builder")
      }[item.reason])), /* @__PURE__ */ React3.createElement(
        "button",
        {
          onClick: () => saveFile(
            {
              version: 1,
              mapped: review.mapped,
              skipped: review.skipped
            },
            "dusk-review-"
          )
        },
        __3("Download migration report", "dusk-builder")
      ), review.images.map(({ id, label }) => /* @__PURE__ */ React3.createElement("button", { key: id, onClick: () => assign(id) }, __3("Assign local image", "dusk-builder"), " ", label, " ", review.doc.rows.find((r) => r.id === id)?.extra)), /* @__PURE__ */ React3.createElement(
        "button",
        {
          disabled: !review.doc.rows.length || review.doc.rows.some(
            (r) => r.type === "image" && !r.extra
          ),
          onClick: () => load(
            new File([JSON.stringify(review.doc)], "layout.json"),
            true
          )
        },
        __3("Use converted layout", "dusk-builder")
      ), /* @__PURE__ */ React3.createElement("button", { onClick: () => setReview(null) }, __3("Cancel", "dusk-builder"))), /* @__PURE__ */ React3.createElement("h2", null, __3("Previous layouts", "dusk-builder")), history.map((item, i) => /* @__PURE__ */ React3.createElement("button", { key: i, onClick: () => replace(item.doc) }, new Date(item.time * 1e3).toLocaleString(
        document.documentElement.lang
      ))), attached && c.publish && c.permissions.detach && /* @__PURE__ */ React3.createElement(
        "button",
        {
          disabled: busy,
          onClick: () => {
            if (confirm(
              __3(
                "Restore original WordPress content?",
                "dusk-builder"
              )
            ))
              send("detach");
          }
        },
        __3("Restore original content", "dusk-builder")
      ), /* @__PURE__ */ React3.createElement("p", null, __3("Reuse the active public layout", "dusk-builder")), /* @__PURE__ */ React3.createElement("code", null, '[dusk_layout id="', c.id, '"]'), c.sections && !doc.rows.some((r) => r.type === "contact") && /* @__PURE__ */ React3.createElement(
        Sections,
        {
          rev: base.current,
          dirty: saved.current !== doc || busy
        }
      ), /* @__PURE__ */ React3.createElement("a", { href: "https://duskcms.org/" }, "DUSK"), " \xB7", " ", /* @__PURE__ */ React3.createElement("a", { href: "https://github.com/Brinkhagen/dusk-for-wordpress" }, "GitHub")) : panel === "layers" ? /* @__PURE__ */ React3.createElement(
        Layers,
        {
          frame: f,
          names,
          bulk: (ids, action) => {
            const next = bulkCommand(timeline.current, ids, action);
            commit(next);
            return next;
          },
          pick: (id) => {
            timeline.current = { ...timeline.current, selected: id };
            setFrame(timeline.current);
            requestAnimationFrame(
              () => document.querySelector('[data-row="' + id + '"]')?.scrollIntoView({ block: "center" })
            );
          }
        }
      ) : /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "search",
          "aria-label": __3("Find an element", "dusk-builder"),
          placeholder: __3("Find an element", "dusk-builder"),
          value: query,
          onChange: (e) => setQuery(e.target.value)
        }
      ), [
        [__3("Layout", "dusk-builder"), ["stack", "grid"]],
        [
          __3("Content", "dusk-builder"),
          [
            "heading",
            "text",
            "image",
            "button",
            "video",
            "list",
            "quote",
            "rule",
            "rich",
            "audio",
            "code",
            "progress",
            "notice",
            "table",
            "testimonial",
            "gallery"
          ]
        ],
        [
          __3("Interactive", "dusk-builder"),
          [
            "contact",
            "details",
            "popup",
            "search",
            "modal",
            "accordion",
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
            "anchor",
            "flip",
            "curve",
            "markup",
            "iconbox"
          ]
        ],
        [
          __3("Dynamic", "dusk-builder"),
          [
            "title",
            "site",
            "date",
            "field",
            "posts",
            "products",
            "nav",
            "author",
            "featured",
            "body",
            "excerpt",
            "breadcrumb",
            "tags",
            "categories",
            "results",
            "logo",
            "archiveheading",
            "archivetext",
            "postnav",
            "sitemap",
            "component"
          ]
        ],
        [
          __3("Commerce", "dusk-builder"),
          [
            "price",
            "stock",
            "productimage",
            "rating",
            "sku",
            "buy",
            "cartlink",
            "producttabs",
            "cart",
            "checkout",
            "myaccount",
            "related",
            "upsells",
            "productexcerpt",
            "attributes"
          ]
        ]
      ].map(([name, group]) => {
        const items = group.filter(
          (k) => names[k].toLowerCase().includes(query.toLowerCase())
        );
        return items.length ? /* @__PURE__ */ React3.createElement("section", { className: "db-category", key: name }, /* @__PURE__ */ React3.createElement("h3", null, name), /* @__PURE__ */ React3.createElement("div", { className: "db-palette" }, items.map((k) => /* @__PURE__ */ React3.createElement(
          "button",
          {
            key: k,
            onMouseEnter: () => setDemo(k),
            onMouseLeave: () => setDemo(null),
            onFocus: () => setDemo(k),
            onBlur: () => setDemo(null),
            draggable: true,
            onDragStart: (e) => e.dataTransfer.setData("application/dusk-kind", k),
            disabled: doc.rows.length >= 3e3,
            onClick: () => {
              setDemo(null);
              commit(insert(f, create(k, names[k])));
              setPanel("edit");
            }
          },
          /* @__PURE__ */ React3.createElement(Icon, { name: k }),
          names[k]
        )))) : null;
      }))), /* @__PURE__ */ React3.createElement("section", { className: "db-work", onContextMenu: context }, demo && /* @__PURE__ */ React3.createElement("div", { className: "db-demo", "aria-hidden": "true" }, /* @__PURE__ */ React3.createElement("div", { className: "db-sample sample-" + demo }, demo === "grid" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null)) : demo === "stack" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null)) : demo === "heading" ? /* @__PURE__ */ React3.createElement("strong", null, "Aa") : demo === "text" || demo === "list" || demo === "body" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null)) : demo === "button" ? /* @__PURE__ */ React3.createElement("b", null, names.button) : demo === "contact" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("i", null), /* @__PURE__ */ React3.createElement("b", null, names.contact)) : demo === "progress" ? /* @__PURE__ */ React3.createElement("progress", { value: 65, max: 100 }) : /* @__PURE__ */ React3.createElement(Icon, { name: demo })), names[demo]), /* @__PURE__ */ React3.createElement("div", { className: "db-canvas-tools" }, /* @__PURE__ */ React3.createElement("div", { className: "db-devices" }, Object.keys(modes).map((k) => /* @__PURE__ */ React3.createElement(
        "button",
        {
          key: k,
          title: modes[k],
          "aria-label": modes[k],
          "aria-pressed": mode === k,
          onClick: () => setMode(k)
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: k }),
        /* @__PURE__ */ React3.createElement("span", null, modes[k])
      ))), /* @__PURE__ */ React3.createElement(
        "button",
        {
          title: __3("Focus mode", "dusk-builder"),
          "aria-label": __3("Focus mode", "dusk-builder"),
          "aria-pressed": focus,
          onClick: () => setFocus(!focus)
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: "focus" })
      )), /* @__PURE__ */ React3.createElement(
        "div",
        {
          className: "db-paper " + mode,
          onDragOver: (e) => {
            if (e.dataTransfer.types.includes("application/dusk-kind"))
              e.preventDefault();
          },
          onDrop: (e) => {
            e.preventDefault();
            drop("", "", e.dataTransfer.getData("application/dusk-kind"));
          },
          style: { "--accent": doc.accent }
        },
        !doc.rows.length && /* @__PURE__ */ React3.createElement("div", { className: "db-start" }, /* @__PURE__ */ React3.createElement("h2", null, __3("Start with a layout", "dusk-builder")), /* @__PURE__ */ React3.createElement("p", null, __3(
          "Choose an element or explore the studio template.",
          "dusk-builder"
        )), /* @__PURE__ */ React3.createElement(
          "button",
          {
            className: "db-primary",
            onClick: () => replace(starter())
          },
          __3("Use studio template", "dusk-builder")
        )),
        roots()
      )), /* @__PURE__ */ React3.createElement(Dock, { side: "right", name: __3("Settings", "dusk-builder"), panel }, /* @__PURE__ */ React3.createElement("h2", null, /* @__PURE__ */ React3.createElement(Icon, { name: row?.type ?? "edit" }), row ? names[row.type] : __3("Design", "dusk-builder")), row && /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement("div", { className: "db-actions" }, Object.keys(labels).map((k) => /* @__PURE__ */ React3.createElement(
        "button",
        {
          key: k,
          "aria-label": labels[k],
          title: labels[k],
          onClick: () => commit(command(f, k))
        },
        /* @__PURE__ */ React3.createElement(Icon, { name: k })
      ))), ["text", "heading", "quote", "button", "list"].includes(
        row.type
      ) && /* @__PURE__ */ React3.createElement(
        "button",
        {
          className: "db-edit-now",
          onClick: () => {
            edit(row.id);
            requestAnimationFrame(
              () => document.querySelector(".db-inline")?.scrollIntoView({ block: "nearest" })
            );
          }
        },
        __3("Edit on canvas", "dusk-builder")
      ), ![
        "stack",
        "grid",
        "title",
        "site",
        "date",
        "posts",
        "products",
        "search",
        "rule",
        "audio",
        "video",
        "field",
        "component",
        "price",
        "rating",
        "productimage",
        "stock",
        "buy",
        "cartlink",
        "producttabs",
        "logo",
        "archiveheading",
        "archivetext",
        "postnav",
        "sitemap",
        "sidebar",
        "shortcode",
        "cart",
        "checkout",
        "myaccount",
        "related",
        "upsells",
        "productexcerpt",
        "attributes",
        "sku",
        "body",
        "excerpt",
        "author",
        "featured",
        "breadcrumb",
        "categories",
        "tags",
        "results",
        "gallery"
      ].includes(row.type) && /* @__PURE__ */ React3.createElement("label", null, row.type === "rich" ? __3(
        "Formatting tags only (strong, em, u, s, br, mark)",
        "dusk-builder"
      ) : row.type === "image" ? __3("Alternative text", "dusk-builder") : __3("Content", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "textarea",
        {
          value: row.text,
          onChange: (e) => patch({ text: e.target.value })
        }
      )), [
        "image",
        "video",
        "audio",
        "gallery",
        "carousel",
        "playlist"
      ].includes(row.type) && typeof wp.media === "function" && /* @__PURE__ */ React3.createElement("button", { onClick: media }, __3("Choose media", "dusk-builder"), " ", row.extra), [
        "button",
        "posts",
        "products",
        "progress",
        "details",
        "popup",
        "field",
        "component",
        "modal",
        "tabs",
        "slides",
        "pricing",
        "playlist",
        "megamenu",
        "flip",
        "readmore",
        "maplink",
        "lottie",
        "googlemap",
        "fbpage",
        "fbpost",
        "fbvideo",
        "categoryimage",
        "paylink",
        "portfolio",
        "carousel",
        "spacer",
        "stars",
        "counter",
        "countdown",
        "anchor",
        "iconbox",
        "related",
        "upsells",
        "productexcerpt",
        "attributes",
        "gallery",
        "drawer",
        "profilelinks",
        "contactlinks",
        "social",
        "announcement",
        "accordion",
        "table",
        "notice",
        "testimonial",
        "price",
        "stock",
        "productimage",
        "rating",
        "sku",
        "buy"
      ].includes(row.type) && /* @__PURE__ */ React3.createElement("label", null, row.type === "component" ? __3(
        "Public source page ID (up to 150 elements, no nested layouts, results or forms)",
        "dusk-builder"
      ) : [
        "price",
        "related",
        "upsells",
        "productexcerpt",
        "attributes",
        "stock",
        "productimage",
        "rating",
        "sku",
        "buy"
      ].includes(row.type) ? __3("Product ID (empty for current product)", "dusk-builder") : [
        "drawer",
        "profilelinks",
        "contactlinks",
        "social",
        "announcement"
      ].includes(row.type) ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, __3(
        "Label | destination, one per line (up to 12)",
        "dusk-builder"
      ), row.type === "contactlinks" && /* @__PURE__ */ React3.createElement("small", null, __3(
        "Contact links also accept tel: and mailto:",
        "dusk-builder"
      ))) : row.type === "playlist" ? __3(
        "Video ID | caption, one per line (up to 20)",
        "dusk-builder"
      ) : row.type === "flip" ? __3("Back of card", "dusk-builder") : row.type === "megamenu" ? __3(
        "Group | label | destination, one per line (up to 12)",
        "dusk-builder"
      ) : row.type === "readmore" ? __3(
        "Additional text or post:ID for a public entry",
        "dusk-builder"
      ) : row.type === "lottie" ? __3(
        "Local Lottie JSON (solid layers, linear or hold keys)",
        "dusk-builder"
      ) : row.type === "googlemap" ? __3("Google Maps embed URL (src only)", "dusk-builder") : ["fbpage", "fbpost", "fbvideo"].includes(row.type) ? __3(
        "Public Facebook URL without tracking parameters",
        "dusk-builder"
      ) : row.type === "maplink" ? __3("Address for OpenStreetMap", "dusk-builder") : row.type === "categoryimage" ? __3("Product category ID", "dusk-builder") : row.type === "paylink" ? __3(
        "HTTPS payment link from Stripe or PayPal",
        "dusk-builder"
      ) : row.type === "carousel" ? __3("Image ID | caption, one per line", "dusk-builder") : row.type === "countdown" ? __3("Site time (YYYY-MM-DD HH:mm)", "dusk-builder") : row.type === "anchor" ? __3("Anchor suffix for #db-anchor-", "dusk-builder") : row.type === "stars" ? __3("Stars (0\u20135)", "dusk-builder") : row.type === "spacer" ? __3("Height in pixels (0\u2013500)", "dusk-builder") : row.type === "counter" ? __3("Target number", "dusk-builder") : row.type === "iconbox" ? __3("Symbol", "dusk-builder") : row.type === "gallery" ? __3("Image IDs separated by commas", "dusk-builder") : [
        "accordion",
        "table",
        "slides",
        "pricing",
        "tabs"
      ].includes(row.type) ? __3("One pair per line, separated by |", "dusk-builder") : row.type === "contact" ? __3(
        "Optional questions, one per line (up to six)",
        "dusk-builder"
      ) : row.type === "field" ? __3("Public key allowed by the site", "dusk-builder") : row.type === "button" ? __3("Link (HTTPS or /path)", "dusk-builder") : row.type === "posts" || row.type === "portfolio" || row.type === "products" ? __3("Category slug", "dusk-builder") : row.type === "progress" ? __3("Percentage", "dusk-builder") : __3("Details", "dusk-builder"), row.type === "field" ? /* @__PURE__ */ React3.createElement(React3.Fragment, null, /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "text",
          list: "db-public-keys",
          value: row.extra,
          onChange: (e) => patch({ extra: e.target.value })
        }
      ), /* @__PURE__ */ React3.createElement("datalist", { id: "db-public-keys" }, c.fieldKeys.map((key) => /* @__PURE__ */ React3.createElement("option", { key, value: key })))) : /* @__PURE__ */ React3.createElement(
        "textarea",
        {
          value: row.extra,
          onChange: (e) => patch(
            row.type === "component" ? {
              extra: e.target.value,
              opts: { ...row.opts, revisionKey: "" }
            } : { extra: e.target.value }
          )
        }
      )), row.type === "component" && /* @__PURE__ */ React3.createElement("section", { className: "db-options" }, row.opts?.revisionKey && /* @__PURE__ */ React3.createElement("p", null, __3("Pinned version", "dusk-builder"), " \xB7", " ", /* @__PURE__ */ React3.createElement("code", null, row.opts.revisionKey.slice(0, 12))), c.publish && c.permissions.versions && /* @__PURE__ */ React3.createElement(
        "button",
        {
          disabled: !/^[1-9]\d*$/.test(row.extra) || Number(row.extra) === c.id,
          onClick: freezeComponent
        },
        row.opts?.revisionKey ? __3("Update pinned version", "dusk-builder") : __3("Pin published version", "dusk-builder")
      ), row.opts?.revisionKey && /* @__PURE__ */ React3.createElement("button", { onClick: () => option({ revisionKey: "" }) }, __3("Follow live changes", "dusk-builder")), c.permissions.copy && /* @__PURE__ */ React3.createElement("button", { onClick: localizeComponent }, __3("Detach as editable copy", "dusk-builder"))), (row.type === "sidebar" || row.type === "shortcode") && /* @__PURE__ */ React3.createElement("label", null, names[row.type], /* @__PURE__ */ React3.createElement(
        "select",
        {
          value: row.extra,
          onChange: (e) => patch({ extra: e.target.value })
        },
        /* @__PURE__ */ React3.createElement("option", { value: "" }, __3("Select a public source", "dusk-builder")),
        c.sources[row.type].map((key) => /* @__PURE__ */ React3.createElement("option", { key, value: key }, key))
      ), !c.sources[row.type].includes(row.extra) && /* @__PURE__ */ React3.createElement("small", null, __3(
        "Only sources approved by this site can be displayed.",
        "dusk-builder"
      ))), /* @__PURE__ */ React3.createElement(Inspector, { row, change: option }), !container(row) && /* @__PURE__ */ React3.createElement("label", null, __3("Font size", "dusk-builder"), " \xB7 ", modes[mode], " \xB7", " ", row[mode], /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "range",
          min: "10",
          max: "128",
          value: row[mode],
          onChange: (e) => patch({ [mode]: Number(e.target.value) })
        }
      )), /* @__PURE__ */ React3.createElement("label", null, __3("Padding", "dusk-builder"), " \xB7 ", modes[mode], " \xB7", " ", padding(row, mode), /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "range",
          min: "0",
          max: "128",
          value: padding(row, mode),
          onChange: (e) => space(Number(e.target.value))
        }
      )), /* @__PURE__ */ React3.createElement("label", null, __3("Alignment", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "select",
        {
          value: row.align,
          onChange: (e) => patch({ align: e.target.value })
        },
        /* @__PURE__ */ React3.createElement("option", { value: "start" }, __3("Start", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "center" }, __3("Center", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "end" }, __3("End", "dusk-builder"))
      )), /* @__PURE__ */ React3.createElement("label", null, __3("Surface", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "select",
        {
          value: row.tone,
          onChange: (e) => patch({ tone: e.target.value })
        },
        /* @__PURE__ */ React3.createElement("option", { value: "plain" }, __3("Transparent", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "aurora" }, __3("Aurora", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "ink" }, __3("Midnight", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "tint" }, __3("Lavender", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "accent" }, __3("Accent", "dusk-builder"))
      )), /* @__PURE__ */ React3.createElement("details", null, /* @__PURE__ */ React3.createElement("summary", null, __3("Custom CSS", "dusk-builder")), /* @__PURE__ */ React3.createElement("label", null, __3("Allowed declarations", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "textarea",
        {
          value: row.css ?? "",
          maxLength: 256,
          placeholder: "color: #654321; border-radius: 8px",
          onChange: (e) => patch({ css: e.target.value })
        }
      )), /* @__PURE__ */ React3.createElement("code", null, "color, background-color (#RRGGBB), border-radius (0\u201399px), font-weight (100\u2013900), letter-spacing (0\u20139px)")), /* @__PURE__ */ React3.createElement("label", null, __3("Visibility", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "select",
        {
          value: row.show,
          onChange: (e) => patch({ show: e.target.value })
        },
        /* @__PURE__ */ React3.createElement("option", { value: "all" }, __3("Always", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "wide" }, __3("Above 540 px", "dusk-builder")),
        /* @__PURE__ */ React3.createElement("option", { value: "small" }, __3("Up to 540 px", "dusk-builder"))
      ))), /* @__PURE__ */ React3.createElement("label", null, __3("Layout accent", "dusk-builder"), /* @__PURE__ */ React3.createElement(
        "input",
        {
          type: "color",
          value: doc.accent,
          onChange: (e) => commit(
            { ...f, doc: { ...doc, accent: e.target.value } },
            "accent"
          )
        }
      )))),
      /* @__PURE__ */ React3.createElement("dialog", { ref: modal, "aria-label": __3("Preview", "dusk-builder") }, /* @__PURE__ */ React3.createElement("button", { onClick: () => modal.current?.close() }, __3("Close", "dusk-builder")), /* @__PURE__ */ React3.createElement(
        "iframe",
        {
          sandbox: "",
          title: __3("Preview", "dusk-builder"),
          style: {
            width: mode === "phone" ? 390 : mode === "tablet" ? 768 : "100%"
          },
          srcDoc: '<!doctype html><meta charset="utf-8"><style>body{font-family:system-ui;margin:0}</style>' + preview
        }
      ))
    );
  }
  var root = React3.createRoot(document.getElementById("dusk-root"));
  wp.apiFetch({ path }).then((data) => root.render(/* @__PURE__ */ React3.createElement(App, { data }))).catch(
    () => root.render(
      /* @__PURE__ */ React3.createElement("p", { role: "alert" }, __3("Could not load this page. Reload to retry.", "dusk-builder"))
    )
  );
})();
