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
    "rich"
  ];
  var container = (r) => r.type === "stack" || r.type === "grid";
  function create(type, text, depth = 0) {
    const large = type === "heading" || type === "title";
    return {
      id: crypto.randomUUID(),
      type,
      depth,
      text,
      extra: type === "field" ? "subtitle" : type === "button" ? "/" : type === "progress" ? "60" : "",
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

  // editor.tsx
  var React = wp.element;
  var { useState, useRef, useEffect } = React;
  var { __ } = wp.i18n;
  var c = duskConfig;
  var path = "/dusk-builder/v1/pages/" + c.id;
  var names = {
    stack: __("Stack", "dusk-builder"),
    grid: __("Two columns", "dusk-builder"),
    heading: __("Heading", "dusk-builder"),
    text: __("Paragraph", "dusk-builder"),
    quote: __("Quote", "dusk-builder"),
    button: __("Button", "dusk-builder"),
    image: __("Image", "dusk-builder"),
    list: __("List", "dusk-builder"),
    details: __("Disclosure", "dusk-builder"),
    popup: __("Popover", "dusk-builder"),
    rule: __("Divider", "dusk-builder"),
    title: __("Page title", "dusk-builder"),
    site: __("Site name", "dusk-builder"),
    posts: __("Recent posts", "dusk-builder"),
    products: __("Products", "dusk-builder"),
    search: __("Search", "dusk-builder"),
    video: __("Video", "dusk-builder"),
    audio: __("Audio", "dusk-builder"),
    progress: __("Progress", "dusk-builder"),
    code: __("Code sample", "dusk-builder"),
    date: __("Page date", "dusk-builder"),
    nav: __("Page navigation", "dusk-builder"),
    contact: __("Contact form", "dusk-builder"),
    field: __("Public field", "dusk-builder"),
    rich: __("Formatted text", "dusk-builder")
  };
  var labels = {
    up: __("Move up", "dusk-builder"),
    down: __("Move down", "dusk-builder"),
    in: __("Nest", "dusk-builder"),
    out: __("Unnest", "dusk-builder"),
    duplicate: __("Duplicate", "dusk-builder"),
    delete: __("Delete", "dusk-builder")
  };
  var modes = {
    size: __("Desktop", "dusk-builder"),
    tablet: __("Tablet", "dusk-builder"),
    phone: __("Phone", "dusk-builder")
  };
  var empty = { version: 1, accent: "#6742cd", rows: [] };
  function starter() {
    return {
      ...empty,
      rows: [
        { ...create("stack", ""), tone: "ink", space: 36 },
        { ...create("site", "", 1), size: 15 },
        {
          ...create("heading", __("A space for new ideas", "dusk-builder"), 1),
          size: 56
        },
        {
          ...create(
            "text",
            __(
              "Discover our latest projects and the people behind them.",
              "dusk-builder"
            ),
            1
          ),
          size: 20
        },
        create("button", __("Explore projects", "dusk-builder"), 1),
        { ...create("grid", ""), tone: "tint" },
        create("heading", __("Our studio", "dusk-builder"), 1),
        create(
          "text",
          __("We bring design and technology together.", "dusk-builder"),
          1
        )
      ]
    };
  }
  function saveFile(doc) {
    const a = document.createElement("a");
    a.href = URL.createObjectURL(
      new Blob([JSON.stringify(doc)], { type: "application/json" })
    );
    a.download = "dusk-" + c.id + ".json";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1e3);
  }
  var Block = React.memo(function Block2({
    row: r,
    active,
    mode,
    select,
    drop
  }) {
    const label = r.type === "title" ? c.title : r.type === "site" ? c.site : r.text || names[r.type];
    return /* @__PURE__ */ React.createElement(
      "button",
      {
        type: "button",
        className: "db-block " + r.tone + " " + (r.type === "button" ? "db-cta" : r.type),
        "aria-pressed": active,
        draggable: true,
        onDragStart: (e) => e.dataTransfer.setData("application/dusk", r.id),
        onDragOver: (e) => e.preventDefault(),
        onDrop: (e) => {
          e.preventDefault();
          drop(e.dataTransfer.getData("application/dusk"), r.id);
        },
        onClick: () => select(r.id),
        style: {
          textAlign: r.align,
          fontSize: "min(" + r[mode] + "px,12vw)",
          padding: container(r) ? 4 : r.space,
          width: "100%"
        }
      },
      container(r) ? /* @__PURE__ */ React.createElement("small", null, names[r.type]) : r.type === "rule" ? /* @__PURE__ */ React.createElement("span", { "aria-label": names.rule }, "\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500") : r.type === "button" ? /* @__PURE__ */ React.createElement("span", null, label) : label
    );
  });
  function Sections({ rev, dirty }) {
    const options = {
      off: __("Off", "dusk-builder"),
      all: __("Everywhere", "dusk-builder"),
      front: __("Front page", "dusk-builder"),
      page: __("Pages", "dusk-builder"),
      single: __("Single posts", "dusk-builder"),
      archive: __("Archives", "dusk-builder"),
      search: __("Search", "dusk-builder"),
      error: __("Not found", "dusk-builder")
    };
    const [slots, setSlots] = useState(c.sections), [message, setMessage] = useState("");
    async function assign(slot) {
      const scope = slots[slot].scope;
      if (!confirm(
        __(
          "Replace this site section? The theme stays active.",
          "dusk-builder"
        )
      ))
        return;
      try {
        await wp.apiFetch({
          path: "/dusk-builder/v1/sections/" + slot,
          method: "POST",
          data: { scope, page: c.id, rev }
        });
        c.sections[slot] = { scope, page: scope === "off" ? 0 : c.id };
        setSlots({ ...c.sections });
        setMessage(__("Site section updated.", "dusk-builder"));
      } catch {
        setMessage(
          __("Apply the layout to a public page first.", "dusk-builder")
        );
      }
    }
    return /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("h2", null, __("Site sections", "dusk-builder")), /* @__PURE__ */ React.createElement("p", null, __(
      "Add a copy above or below the theme. Apply again to refresh it.",
      "dusk-builder"
    )), ["header", "footer"].map((slot) => /* @__PURE__ */ React.createElement("div", { key: slot }, /* @__PURE__ */ React.createElement("label", null, slot === "header" ? __("Header", "dusk-builder") : __("Footer", "dusk-builder"), " ", "\xB7 ", c.sections[slot].page || "\u2013", /* @__PURE__ */ React.createElement(
      "select",
      {
        value: slots[slot].scope,
        onChange: (e) => setSlots({
          ...slots,
          [slot]: { ...slots[slot], scope: e.target.value }
        })
      },
      Object.entries(options).map(([v, n]) => /* @__PURE__ */ React.createElement("option", { key: v, value: v }, n))
    )), /* @__PURE__ */ React.createElement(
      "button",
      {
        disabled: dirty && slots[slot].scope !== "off",
        onClick: () => assign(slot)
      },
      __("Update section", "dusk-builder")
    ))), /* @__PURE__ */ React.createElement("p", { role: "status" }, message));
  }
  function App({ data }) {
    const [timeline] = useState(() => new Timeline(data.draft ?? empty));
    const [f, setFrame] = useState(timeline.current), { doc, selected } = f;
    const [mode, setMode] = useState("size"), [appearance, setAppearance] = useState("system"), [query, setQuery] = useState(""), [status, setStatus] = useState(__("Ready", "dusk-builder")), [busy, setBusy] = useState(false), [history, setHistory] = useState(data.history), [attached, setAttached] = useState(data.attached), [preview, setPreview] = useState(""), [panel, setPanel] = useState("add");
    const modal = useRef(null), base = useRef(data.rev), saved = useRef(doc), working = useRef(false), blocked = useRef(false), firstEdit = useRef(0);
    const [reschedule, setReschedule] = useState(0);
    const row = doc.rows.find((r) => r.id === selected);
    function commit(next, key = "") {
      timeline.commit(next, key);
      setFrame(timeline.current);
    }
    const select = React.useCallback(
      (id) => {
        timeline.current = { ...timeline.current, selected: id };
        setFrame(timeline.current);
        setPanel("edit");
      },
      [timeline]
    );
    const drop = React.useCallback(
      (id, target) => {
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
      if (working.current || blocked.current) return;
      working.current = true;
      setBusy(true);
      setStatus(__("Saving\u2026", "dusk-builder"));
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
          op === "draft" ? __("Draft saved", "dusk-builder") : op === "detach" ? __("Original content active", "dusk-builder") : __("Layout applied", "dusk-builder")
        );
      } catch (error) {
        const conflict = error?.data?.status === 409;
        blocked.current = conflict;
        setStatus(
          conflict ? __(
            "Newer version found. Export your work and reload.",
            "dusk-builder"
          ) : __("Save failed. Check the layout and retry.", "dusk-builder")
        );
      } finally {
        working.current = false;
        setBusy(false);
        if (doc !== timeline.current.doc) setReschedule((n) => n + 1);
      }
    }
    useEffect(() => {
      if (saved.current === doc || blocked.current || working.current) return;
      if (!firstEdit.current) firstEdit.current = Date.now();
      const timer = setTimeout(
        () => {
          if (saved.current !== doc) send("draft");
        },
        Math.max(0, Math.min(2200, firstEdit.current + 15e3 - Date.now()))
      );
      return () => clearTimeout(timer);
    }, [doc, reschedule]);
    useEffect(() => {
      function leave(e) {
        if (saved.current !== timeline.current.doc) {
          e.preventDefault();
          e.returnValue = true;
        }
      }
      function key(e) {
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
        setStatus(__("Invalid layout or unavailable preview.", "dusk-builder"));
      }
    }
    async function load(file) {
      const original = timeline.current;
      try {
        if (file.size > 1e6) throw Error();
        const parsed = JSON.parse(await file.text());
        if (!Array.isArray(parsed.rows)) throw Error();
        await check(parsed);
        if (original === timeline.current && confirm(__("Replace the draft with this layout?", "dusk-builder")))
          replace(parsed);
      } catch {
        setStatus(
          __(
            "Import rejected. Check file size, version and fields.",
            "dusk-builder"
          )
        );
      }
    }
    function media() {
      if (!row || !wp.media) return;
      const frame = wp.media({ library: { type: row.type }, multiple: false });
      frame.on("select", () => {
        if (timeline.current === f)
          patch({ extra: String(frame.state().get("selection").first().id) });
      });
      frame.open();
    }
    const views = {
      add: __("Elements", "dusk-builder"),
      layers: __("Outline", "dusk-builder"),
      edit: __("Settings", "dusk-builder"),
      files: __("Library", "dusk-builder")
    };
    const selectedIndex = doc.rows.findIndex((r) => r.id === selected);
    let cursor = 0;
    function canvas(depth) {
      const output = [];
      while (cursor < doc.rows.length && doc.rows[cursor].depth === depth) {
        const r = doc.rows[cursor++];
        const item = /* @__PURE__ */ React.createElement(
          Block,
          {
            key: r.id,
            row: r,
            active: selected === r.id,
            mode,
            select,
            drop
          }
        );
        output.push(
          container(r) ? /* @__PURE__ */ React.createElement(
            "div",
            {
              key: r.id,
              className: "db-group " + r.tone,
              style: { padding: r.space }
            },
            item,
            /* @__PURE__ */ React.createElement("div", { className: "db-children " + r.type }, canvas(depth + 1))
          ) : item
        );
      }
      return output;
    }
    return /* @__PURE__ */ React.createElement("div", { className: "db-app " + appearance }, /* @__PURE__ */ React.createElement("header", { role: "group", "aria-label": "DUSK Builder" }, /* @__PURE__ */ React.createElement("a", { href: c.home, "aria-label": __("Pages", "dusk-builder") }, /* @__PURE__ */ React.createElement("img", { width: "34", height: "34", alt: "", src: c.logo })), /* @__PURE__ */ React.createElement("strong", null, "DUSK Builder"), /* @__PURE__ */ React.createElement("button", { disabled: !timeline.past.length, onClick: () => travel() }, __("Undo", "dusk-builder")), /* @__PURE__ */ React.createElement("button", { disabled: !timeline.future.length, onClick: () => travel(true) }, __("Redo", "dusk-builder")), /* @__PURE__ */ React.createElement(
      "select",
      {
        "aria-label": __("Appearance", "dusk-builder"),
        value: appearance,
        onChange: (e) => setAppearance(e.target.value)
      },
      /* @__PURE__ */ React.createElement("option", { value: "system" }, __("System", "dusk-builder")),
      /* @__PURE__ */ React.createElement("option", { value: "light" }, __("Light", "dusk-builder")),
      /* @__PURE__ */ React.createElement("option", { value: "dark" }, __("Dark", "dusk-builder"))
    ), /* @__PURE__ */ React.createElement("button", { onClick: show }, __("Preview", "dusk-builder")), /* @__PURE__ */ React.createElement(
      "button",
      {
        disabled: busy || blocked.current,
        onClick: () => send("draft")
      },
      __("Save draft", "dusk-builder")
    ), c.publish && /* @__PURE__ */ React.createElement(
      "button",
      {
        className: "db-primary",
        disabled: busy || blocked.current || !doc.rows.length,
        onClick: () => {
          if (confirm(
            __(
              "Use this layout instead of the original page content? The page status stays unchanged.",
              "dusk-builder"
            )
          ))
            send("publish");
        }
      },
      __("Apply layout", "dusk-builder")
    )), /* @__PURE__ */ React.createElement("div", { className: "db-meta" }, /* @__PURE__ */ React.createElement("b", null, c.title), /* @__PURE__ */ React.createElement("span", { role: "status" }, status), attached && c.publicPage && /* @__PURE__ */ React.createElement("a", { href: c.view }, __("View page", "dusk-builder"))), /* @__PURE__ */ React.createElement("div", { className: "db-grid-ui" }, /* @__PURE__ */ React.createElement("div", { className: "db-tabs" }, Object.entries(views).map(([v, label]) => /* @__PURE__ */ React.createElement(
      "button",
      {
        key: v,
        "aria-pressed": panel === v,
        onClick: () => setPanel(v)
      },
      label
    ))), /* @__PURE__ */ React.createElement(
      "aside",
      {
        "aria-label": __("Elements", "dusk-builder"),
        className: "left " + panel
      },
      /* @__PURE__ */ React.createElement("div", { className: "db-switch" }, ["add", "layers", "files"].map((v) => /* @__PURE__ */ React.createElement(
        "button",
        {
          key: v,
          "aria-pressed": v === (panel === "edit" ? "add" : panel),
          onClick: () => setPanel(v)
        },
        views[v]
      ))),
      panel === "files" ? /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("h2", null, __("Templates", "dusk-builder")), /* @__PURE__ */ React.createElement(
        "button",
        {
          onClick: () => {
            if (!doc.rows.length || confirm(
              __("Replace the draft with this layout?", "dusk-builder")
            ))
              replace(starter());
          }
        },
        __("Studio layout", "dusk-builder")
      ), /* @__PURE__ */ React.createElement("button", { onClick: () => saveFile(doc) }, __("Export JSON", "dusk-builder")), /* @__PURE__ */ React.createElement("label", null, __("Import JSON", "dusk-builder"), /* @__PURE__ */ React.createElement(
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
      )), /* @__PURE__ */ React.createElement("h2", null, __("Previous layouts", "dusk-builder")), history.map((item, i) => /* @__PURE__ */ React.createElement("button", { key: i, onClick: () => replace(item.doc) }, new Date(item.time * 1e3).toLocaleString(
        document.documentElement.lang
      ))), attached && c.publish && /* @__PURE__ */ React.createElement(
        "button",
        {
          disabled: busy,
          onClick: () => {
            if (confirm(
              __(
                "Restore original WordPress content?",
                "dusk-builder"
              )
            ))
              send("detach");
          }
        },
        __("Restore original content", "dusk-builder")
      ), /* @__PURE__ */ React.createElement("p", null, __("Reuse the active public layout", "dusk-builder")), /* @__PURE__ */ React.createElement("code", null, '[dusk_layout id="', c.id, '"]'), c.sections && !doc.rows.some((r) => r.type === "contact") && /* @__PURE__ */ React.createElement(
        Sections,
        {
          rev: base.current,
          dirty: saved.current !== doc || busy
        }
      ), /* @__PURE__ */ React.createElement("a", { href: "https://duskcms.org/" }, "DUSK"), " \xB7", " ", /* @__PURE__ */ React.createElement("a", { href: "https://github.com/Brinkhagen/dusk-for-wordpress" }, "GitHub")) : panel === "layers" ? /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("h2", null, __("Outline", "dusk-builder")), doc.rows.slice(
        Math.max(0, selectedIndex - 35),
        Math.max(0, selectedIndex - 35) + 80
      ).map((r) => /* @__PURE__ */ React.createElement(
        "button",
        {
          key: r.id,
          style: { paddingInlineStart: 8 + r.depth * 10 },
          "aria-pressed": selected === r.id,
          onClick: () => {
            timeline.current = { ...f, selected: r.id };
            setFrame(timeline.current);
          }
        },
        names[r.type],
        " ",
        r.text.slice(0, 20)
      ))) : /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement(
        "input",
        {
          type: "search",
          "aria-label": __("Find an element", "dusk-builder"),
          placeholder: __("Find an element", "dusk-builder"),
          value: query,
          onChange: (e) => setQuery(e.target.value)
        }
      ), /* @__PURE__ */ React.createElement("div", { className: "db-palette" }, kinds.filter(
        (k) => names[k].toLowerCase().includes(query.toLowerCase())
      ).map((k, i) => /* @__PURE__ */ React.createElement(
        "button",
        {
          key: k,
          disabled: doc.rows.length >= 3e3,
          onClick: () => {
            commit(insert(f, create(k, names[k])));
            setPanel("edit");
          }
        },
        /* @__PURE__ */ React.createElement("span", { "aria-hidden": "true" }, [
          "\u25A4",
          "\u25EB",
          "H",
          "\xB6",
          "\u201C",
          "\u2197",
          "\u25A7",
          "\u2637",
          "\u2304",
          "\u25F1",
          "\u2014",
          "T",
          "\u25CE",
          "\u2261",
          "\u25C7",
          "\u2315",
          "\u25B7",
          "\u266B",
          "\u25D2",
          "{}",
          "\u25F7",
          "\u2630",
          "\u2709",
          "Aa",
          "B"
        ][kinds.indexOf(k)]),
        names[k]
      ))))
    ), /* @__PURE__ */ React.createElement("section", { className: "db-work" }, /* @__PURE__ */ React.createElement("div", { className: "db-devices" }, Object.keys(modes).map((k) => /* @__PURE__ */ React.createElement(
      "button",
      {
        key: k,
        "aria-pressed": mode === k,
        onClick: () => setMode(k)
      },
      modes[k]
    ))), /* @__PURE__ */ React.createElement(
      "div",
      {
        className: "db-paper " + mode,
        style: { "--accent": doc.accent }
      },
      !doc.rows.length && /* @__PURE__ */ React.createElement("div", { className: "db-start" }, /* @__PURE__ */ React.createElement("h2", null, __("Start with a layout", "dusk-builder")), /* @__PURE__ */ React.createElement("p", null, __(
        "Choose an element or explore the studio template.",
        "dusk-builder"
      )), /* @__PURE__ */ React.createElement(
        "button",
        {
          className: "db-primary",
          onClick: () => replace(starter())
        },
        __("Use studio template", "dusk-builder")
      )),
      canvas(0)
    )), /* @__PURE__ */ React.createElement(
      "aside",
      {
        "aria-label": __("Settings", "dusk-builder"),
        className: "right " + panel
      },
      /* @__PURE__ */ React.createElement("h2", null, row ? names[row.type] : __("Design", "dusk-builder")),
      row && /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("div", { className: "db-actions" }, Object.keys(labels).map((k) => /* @__PURE__ */ React.createElement("button", { key: k, onClick: () => commit(command(f, k)) }, labels[k]))), ![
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
        "field"
      ].includes(row.type) && /* @__PURE__ */ React.createElement("label", null, row.type === "rich" ? __(
        "Formatting tags only (strong, em, u, s, br, mark)",
        "dusk-builder"
      ) : row.type === "image" ? __("Alternative text", "dusk-builder") : __("Content", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "textarea",
        {
          value: row.text,
          onChange: (e) => patch({ text: e.target.value })
        }
      )), ["image", "video", "audio"].includes(row.type) && typeof wp.media === "function" && /* @__PURE__ */ React.createElement("button", { onClick: media }, __("Choose media", "dusk-builder"), " ", row.extra), [
        "button",
        "posts",
        "products",
        "progress",
        "details",
        "popup",
        "field",
        "contact"
      ].includes(row.type) && /* @__PURE__ */ React.createElement("label", null, row.type === "contact" ? __(
        "Optional questions, one per line (up to six)",
        "dusk-builder"
      ) : row.type === "field" ? __("Public key allowed by the site", "dusk-builder") : row.type === "button" ? __("Link (HTTPS or /path)", "dusk-builder") : row.type === "posts" || row.type === "products" ? __("Category slug", "dusk-builder") : row.type === "progress" ? __("Percentage", "dusk-builder") : __("Details", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "textarea",
        {
          value: row.extra,
          onChange: (e) => patch({ extra: e.target.value })
        }
      )), !container(row) && /* @__PURE__ */ React.createElement("label", null, __("Font size", "dusk-builder"), " \xB7 ", modes[mode], " \xB7", " ", row[mode], /* @__PURE__ */ React.createElement(
        "input",
        {
          type: "range",
          min: "10",
          max: "128",
          value: row[mode],
          onChange: (e) => patch({ [mode]: Number(e.target.value) })
        }
      )), /* @__PURE__ */ React.createElement("label", null, __("Padding", "dusk-builder"), " \xB7 ", row.space, /* @__PURE__ */ React.createElement(
        "input",
        {
          type: "range",
          min: "0",
          max: "128",
          value: row.space,
          onChange: (e) => patch({ space: Number(e.target.value) })
        }
      )), /* @__PURE__ */ React.createElement("label", null, __("Alignment", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "select",
        {
          value: row.align,
          onChange: (e) => patch({ align: e.target.value })
        },
        /* @__PURE__ */ React.createElement("option", { value: "start" }, __("Start", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "center" }, __("Center", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "end" }, __("End", "dusk-builder"))
      )), /* @__PURE__ */ React.createElement("label", null, __("Surface", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "select",
        {
          value: row.tone,
          onChange: (e) => patch({ tone: e.target.value })
        },
        /* @__PURE__ */ React.createElement("option", { value: "plain" }, __("Transparent", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "ink" }, __("Midnight", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "tint" }, __("Lavender", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "accent" }, __("Accent", "dusk-builder"))
      )), /* @__PURE__ */ React.createElement("details", null, /* @__PURE__ */ React.createElement("summary", null, __("Custom CSS", "dusk-builder")), /* @__PURE__ */ React.createElement("label", null, __("Allowed declarations", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "textarea",
        {
          value: row.css ?? "",
          maxLength: 256,
          placeholder: "color: #654321; border-radius: 8px",
          onChange: (e) => patch({ css: e.target.value })
        }
      )), /* @__PURE__ */ React.createElement("code", null, "color, background-color (#RRGGBB), border-radius (0\u201399px), font-weight (100\u2013900), letter-spacing (0\u20139px)")), /* @__PURE__ */ React.createElement("label", null, __("Visibility", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "select",
        {
          value: row.show,
          onChange: (e) => patch({ show: e.target.value })
        },
        /* @__PURE__ */ React.createElement("option", { value: "all" }, __("Always", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "wide" }, __("Above 540 px", "dusk-builder")),
        /* @__PURE__ */ React.createElement("option", { value: "small" }, __("Up to 540 px", "dusk-builder"))
      ))),
      /* @__PURE__ */ React.createElement("label", null, __("Layout accent", "dusk-builder"), /* @__PURE__ */ React.createElement(
        "input",
        {
          type: "color",
          value: doc.accent,
          onChange: (e) => commit(
            { ...f, doc: { ...doc, accent: e.target.value } },
            "accent"
          )
        }
      ))
    )), /* @__PURE__ */ React.createElement("dialog", { ref: modal, "aria-label": __("Preview", "dusk-builder") }, /* @__PURE__ */ React.createElement("button", { onClick: () => modal.current?.close() }, __("Close", "dusk-builder")), /* @__PURE__ */ React.createElement(
      "iframe",
      {
        sandbox: "",
        title: __("Preview", "dusk-builder"),
        style: {
          width: mode === "phone" ? 390 : mode === "tablet" ? 768 : "100%"
        },
        srcDoc: '<!doctype html><meta charset="utf-8"><style>body{font-family:system-ui;margin:0}</style>' + preview
      }
    )));
  }
  var root = React.createRoot(document.getElementById("dusk-root"));
  wp.apiFetch({ path }).then((data) => root.render(/* @__PURE__ */ React.createElement(App, { data }))).catch(
    () => root.render(
      /* @__PURE__ */ React.createElement("p", { role: "alert" }, __("Could not load this page. Reload to retry.", "dusk-builder"))
    )
  );
})();
