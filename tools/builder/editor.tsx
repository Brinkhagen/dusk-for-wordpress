import {
  create,
  container,
  command,
  insert,
  kinds,
  Timeline,
  type Kind,
  type Layout,
  type Row,
  type Action,
  type Frame,
} from "./engine.ts";
type Revision = { time: number; doc: Layout };
type State = {
  draft: Layout | null;
  rev: number;
  history: Revision[];
  attached: boolean;
};
type Media = {
  on: (event: string, callback: () => void) => void;
  open: () => void;
  state: () => { get: (key: string) => { first: () => { id: number } } };
};
declare const wp: {
  element: typeof import("react") & {
    createRoot: (node: HTMLElement) => {
      render: (ui: React.ReactNode) => void;
    };
  };
  i18n: { __: (s: string, d: string) => string };
  apiFetch: <T>(opts: {
    path: string;
    method?: string;
    data?: unknown;
  }) => Promise<T>;
  media: (opts: unknown) => Media;
};
declare const duskConfig: {
  title: string;
  home: string;
  logo: string;
  view: string;
  site: string;
  id: number;
  publish: boolean;
  publicPage: boolean;
  sections: Record<"header" | "footer", { scope: string; page: number }> | null;
};
const React = wp.element,
  { useState, useRef, useEffect } = React,
  { __ } = wp.i18n,
  c = duskConfig;
const path = "/dusk-builder/v1/pages/" + c.id;
const names: Record<Kind, string> = {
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
  rich: __("Formatted text", "dusk-builder"),
};
const labels: Record<Exclude<Action, "drop">, string> = {
  up: __("Move up", "dusk-builder"),
  down: __("Move down", "dusk-builder"),
  in: __("Nest", "dusk-builder"),
  out: __("Unnest", "dusk-builder"),
  duplicate: __("Duplicate", "dusk-builder"),
  delete: __("Delete", "dusk-builder"),
};
const modes = {
  size: __("Desktop", "dusk-builder"),
  tablet: __("Tablet", "dusk-builder"),
  phone: __("Phone", "dusk-builder"),
};
type Mode = keyof typeof modes;
const empty: Layout = { version: 1, accent: "#6742cd", rows: [] };
function starter(): Layout {
  return {
    ...empty,
    rows: [
      { ...create("stack", ""), tone: "ink", space: 36 },
      { ...create("site", "", 1), size: 15 },
      {
        ...create("heading", __("A space for new ideas", "dusk-builder"), 1),
        size: 56,
      },
      {
        ...create(
          "text",
          __(
            "Discover our latest projects and the people behind them.",
            "dusk-builder",
          ),
          1,
        ),
        size: 20,
      },
      create("button", __("Explore projects", "dusk-builder"), 1),
      { ...create("grid", ""), tone: "tint" },
      create("heading", __("Our studio", "dusk-builder"), 1),
      create(
        "text",
        __("We bring design and technology together.", "dusk-builder"),
        1,
      ),
    ],
  };
}
function saveFile(doc: Layout) {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(
    new Blob([JSON.stringify(doc)], { type: "application/json" }),
  );
  a.download = "dusk-" + c.id + ".json";
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
const Block = React.memo(function Block({
  row: r,
  active,
  mode,
  select,
  drop,
}: {
  row: Row;
  active: boolean;
  mode: Mode;
  select: (id: string) => void;
  drop: (id: string, target: string) => void;
}) {
  const label =
    r.type === "title"
      ? c.title
      : r.type === "site"
        ? c.site
        : r.text || names[r.type];
  return (
    <button
      type="button"
      className={
        "db-block " + r.tone + " " + (r.type === "button" ? "db-cta" : r.type)
      }
      aria-pressed={active}
      draggable
      onDragStart={(e) => e.dataTransfer.setData("application/dusk", r.id)}
      onDragOver={(e) => e.preventDefault()}
      onDrop={(e) => {
        e.preventDefault();
        drop(e.dataTransfer.getData("application/dusk"), r.id);
      }}
      onClick={() => select(r.id)}
      style={{
        textAlign: r.align,
        fontSize: "min(" + r[mode] + "px,12vw)",
        padding: container(r) ? 4 : r.space,
        width: "100%",
      }}
    >
      {container(r) ? (
        <small>{names[r.type]}</small>
      ) : r.type === "rule" ? (
        <span aria-label={names.rule}>────────</span>
      ) : r.type === "button" ? (
        <span>{label}</span>
      ) : (
        label
      )}
    </button>
  );
});
function Sections({ rev, dirty }: { rev: number; dirty: boolean }) {
  const options: Record<string, string> = {
    off: __("Off", "dusk-builder"),
    all: __("Everywhere", "dusk-builder"),
    front: __("Front page", "dusk-builder"),
    page: __("Pages", "dusk-builder"),
    single: __("Single posts", "dusk-builder"),
    archive: __("Archives", "dusk-builder"),
    search: __("Search", "dusk-builder"),
    error: __("Not found", "dusk-builder"),
  };
  const [slots, setSlots] = useState(c.sections!),
    [message, setMessage] = useState("");
  async function assign(slot: "header" | "footer") {
    const scope = slots[slot].scope;
    if (
      !confirm(
        __(
          "Replace this site section? The theme stays active.",
          "dusk-builder",
        ),
      )
    )
      return;
    try {
      await wp.apiFetch({
        path: "/dusk-builder/v1/sections/" + slot,
        method: "POST",
        data: { scope, page: c.id, rev },
      });
      c.sections![slot] = { scope, page: scope === "off" ? 0 : c.id };
      setSlots({ ...c.sections! });
      setMessage(__("Site section updated.", "dusk-builder"));
    } catch {
      setMessage(
        __("Apply the layout to a public page first.", "dusk-builder"),
      );
    }
  }
  return (
    <>
      <h2>{__("Site sections", "dusk-builder")}</h2>
      <p>
        {__(
          "Add a copy above or below the theme. Apply again to refresh it.",
          "dusk-builder",
        )}
      </p>
      {(["header", "footer"] as const).map((slot) => (
        <div key={slot}>
          <label>
            {slot === "header"
              ? __("Header", "dusk-builder")
              : __("Footer", "dusk-builder")}{" "}
            · {c.sections![slot].page || "–"}
            <select
              value={slots[slot].scope}
              onChange={(e) =>
                setSlots({
                  ...slots,
                  [slot]: { ...slots[slot], scope: e.target.value },
                })
              }
            >
              {Object.entries(options).map(([v, n]) => (
                <option key={v} value={v}>
                  {n}
                </option>
              ))}
            </select>
          </label>
          <button
            disabled={dirty && slots[slot].scope !== "off"}
            onClick={() => assign(slot)}
          >
            {__("Update section", "dusk-builder")}
          </button>
        </div>
      ))}
      <p role="status">{message}</p>
    </>
  );
}
function App({ data }: { data: State }) {
  const [timeline] = useState(() => new Timeline(data.draft ?? empty));
  const [f, setFrame] = useState(timeline.current),
    { doc, selected } = f;
  const [mode, setMode] = useState<Mode>("size"),
    [appearance, setAppearance] = useState("system"),
    [query, setQuery] = useState(""),
    [status, setStatus] = useState(__("Ready", "dusk-builder")),
    [busy, setBusy] = useState(false),
    [history, setHistory] = useState(data.history),
    [attached, setAttached] = useState(data.attached),
    [preview, setPreview] = useState(""),
    [panel, setPanel] = useState("add");
  const modal = useRef<HTMLDialogElement>(null),
    base = useRef(data.rev),
    saved = useRef(doc),
    working = useRef(false),
    blocked = useRef(false),
    firstEdit = useRef(0);
  const [reschedule, setReschedule] = useState(0);
  const row = doc.rows.find((r) => r.id === selected);
  function commit(next: Frame, key = "") {
    timeline.commit(next, key);
    setFrame(timeline.current);
  }
  const select = React.useCallback(
    (id: string) => {
      timeline.current = { ...timeline.current, selected: id };
      setFrame(timeline.current);
      setPanel("edit");
    },
    [timeline],
  );
  const drop = React.useCallback(
    (id: string, target: string) => {
      if (id)
        commit(command({ ...timeline.current, selected: id }, "drop", target));
    },
    [timeline],
  );
  function patch(p: Partial<Row>) {
    commit(
      {
        ...f,
        doc: {
          ...doc,
          rows: doc.rows.map((r) => (r.id === selected ? { ...r, ...p } : r)),
        },
      },
      selected + Object.keys(p)[0],
    );
  }
  function travel(redo = false) {
    timeline.travel(redo);
    setFrame(timeline.current);
  }
  function replace(d: Layout) {
    commit({ doc: d, selected: d.rows[0]?.id ?? "" });
  }
  async function send(op: string) {
    if (working.current || blocked.current) return;
    working.current = true;
    setBusy(true);
    setStatus(__("Saving…", "dusk-builder"));
    try {
      const result = await wp.apiFetch<State>({
        path,
        method: "POST",
        data: { op, doc, rev: base.current },
      });
      base.current = result.rev;
      saved.current = doc;
      firstEdit.current = 0;
      setAttached(result.attached);
      if (result.history) setHistory(result.history);
      setStatus(
        op === "draft"
          ? __("Draft saved", "dusk-builder")
          : op === "detach"
            ? __("Original content active", "dusk-builder")
            : __("Layout applied", "dusk-builder"),
      );
    } catch (error) {
      const conflict =
        (error as { data?: { status: number } })?.data?.status === 409;
      blocked.current = conflict;
      setStatus(
        conflict
          ? __(
              "Newer version found. Export your work and reload.",
              "dusk-builder",
            )
          : __("Save failed. Check the layout and retry.", "dusk-builder"),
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
      Math.max(0, Math.min(2200, firstEdit.current + 15000 - Date.now())),
    );
    return () => clearTimeout(timer);
  }, [doc, reschedule]);
  useEffect(() => {
    function leave(e: BeforeUnloadEvent) {
      if (saved.current !== timeline.current.doc) {
        e.preventDefault();
        e.returnValue = true;
      }
    }
    function key(e: KeyboardEvent) {
      if (
        (e.ctrlKey || e.metaKey) &&
        e.key.toLowerCase() === "z" &&
        !(
          e.target instanceof HTMLInputElement ||
          e.target instanceof HTMLTextAreaElement
        )
      ) {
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
  async function check(d: Layout) {
    return wp.apiFetch<{ html: string }>({
      path,
      method: "POST",
      data: { op: "preview", doc: d },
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
  async function load(file: File) {
    const original = timeline.current;
    try {
      if (file.size > 1000000) throw Error();
      const parsed: Layout = JSON.parse(await file.text());
      if (!Array.isArray(parsed.rows)) throw Error();
      await check(parsed);
      if (
        original === timeline.current &&
        confirm(__("Replace the draft with this layout?", "dusk-builder"))
      )
        replace(parsed);
    } catch {
      setStatus(
        __(
          "Import rejected. Check file size, version and fields.",
          "dusk-builder",
        ),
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
    files: __("Library", "dusk-builder"),
  };
  const selectedIndex = doc.rows.findIndex((r) => r.id === selected);
  let cursor = 0;
  function canvas(depth: number): React.ReactNode[] {
    const output: React.ReactNode[] = [];
    while (cursor < doc.rows.length && doc.rows[cursor].depth === depth) {
      const r = doc.rows[cursor++];
      const item = (
        <Block
          key={r.id}
          row={r}
          active={selected === r.id}
          mode={mode}
          select={select}
          drop={drop}
        />
      );
      output.push(
        container(r) ? (
          <div
            key={r.id}
            className={"db-group " + r.tone}
            style={{ padding: r.space }}
          >
            {item}
            <div className={"db-children " + r.type}>{canvas(depth + 1)}</div>
          </div>
        ) : (
          item
        ),
      );
    }
    return output;
  }
  return (
    <div className={"db-app " + appearance}>
      <header role="group" aria-label="DUSK Builder">
        <a href={c.home} aria-label={__("Pages", "dusk-builder")}>
          <img width="34" height="34" alt="" src={c.logo} />
        </a>
        <strong>DUSK Builder</strong>
        <button disabled={!timeline.past.length} onClick={() => travel()}>
          {__("Undo", "dusk-builder")}
        </button>
        <button disabled={!timeline.future.length} onClick={() => travel(true)}>
          {__("Redo", "dusk-builder")}
        </button>
        <select
          aria-label={__("Appearance", "dusk-builder")}
          value={appearance}
          onChange={(e) => setAppearance(e.target.value)}
        >
          <option value="system">{__("System", "dusk-builder")}</option>
          <option value="light">{__("Light", "dusk-builder")}</option>
          <option value="dark">{__("Dark", "dusk-builder")}</option>
        </select>
        <button onClick={show}>{__("Preview", "dusk-builder")}</button>
        <button
          disabled={busy || blocked.current}
          onClick={() => send("draft")}
        >
          {__("Save draft", "dusk-builder")}
        </button>
        {c.publish && (
          <button
            className="db-primary"
            disabled={busy || blocked.current || !doc.rows.length}
            onClick={() => {
              if (
                confirm(
                  __(
                    "Use this layout instead of the original page content? The page status stays unchanged.",
                    "dusk-builder",
                  ),
                )
              )
                send("publish");
            }}
          >
            {__("Apply layout", "dusk-builder")}
          </button>
        )}
      </header>
      <div className="db-meta">
        <b>{c.title}</b>
        <span role="status">{status}</span>
        {attached && c.publicPage && (
          <a href={c.view}>{__("View page", "dusk-builder")}</a>
        )}
      </div>
      <div className="db-grid-ui">
        <div className="db-tabs">
          {Object.entries(views).map(([v, label]) => (
            <button
              key={v}
              aria-pressed={panel === v}
              onClick={() => setPanel(v)}
            >
              {label}
            </button>
          ))}
        </div>
        <aside
          aria-label={__("Elements", "dusk-builder")}
          className={"left " + panel}
        >
          <div className="db-switch">
            {(["add", "layers", "files"] as const).map((v) => (
              <button
                key={v}
                aria-pressed={v === (panel === "edit" ? "add" : panel)}
                onClick={() => setPanel(v)}
              >
                {views[v]}
              </button>
            ))}
          </div>
          {panel === "files" ? (
            <>
              <h2>{__("Templates", "dusk-builder")}</h2>
              <button
                onClick={() => {
                  if (
                    !doc.rows.length ||
                    confirm(
                      __("Replace the draft with this layout?", "dusk-builder"),
                    )
                  )
                    replace(starter());
                }}
              >
                {__("Studio layout", "dusk-builder")}
              </button>
              <button onClick={() => saveFile(doc)}>
                {__("Export JSON", "dusk-builder")}
              </button>
              <label>
                {__("Import JSON", "dusk-builder")}
                <input
                  type="file"
                  accept=".json"
                  onChange={(e) => {
                    const file = e.target.files?.[0];
                    if (file) load(file);
                    e.target.value = "";
                  }}
                />
              </label>
              <h2>{__("Previous layouts", "dusk-builder")}</h2>
              {history.map((item, i) => (
                <button key={i} onClick={() => replace(item.doc)}>
                  {new Date(item.time * 1000).toLocaleString(
                    document.documentElement.lang,
                  )}
                </button>
              ))}
              {attached && c.publish && (
                <button
                  disabled={busy}
                  onClick={() => {
                    if (
                      confirm(
                        __(
                          "Restore original WordPress content?",
                          "dusk-builder",
                        ),
                      )
                    )
                      send("detach");
                  }}
                >
                  {__("Restore original content", "dusk-builder")}
                </button>
              )}
              <p>{__("Reuse the active public layout", "dusk-builder")}</p>
              <code>[dusk_layout id="{c.id}"]</code>
              {c.sections && !doc.rows.some((r) => r.type === "contact") && (
                <Sections
                  rev={base.current}
                  dirty={saved.current !== doc || busy}
                />
              )}
              <a href="https://duskcms.org/">DUSK</a> ·{" "}
              <a href="https://github.com/Brinkhagen/dusk-for-wordpress">
                GitHub
              </a>
            </>
          ) : panel === "layers" ? (
            <>
              <h2>{__("Outline", "dusk-builder")}</h2>
              {doc.rows
                .slice(
                  Math.max(0, selectedIndex - 35),
                  Math.max(0, selectedIndex - 35) + 80,
                )
                .map((r) => (
                  <button
                    key={r.id}
                    style={{ paddingInlineStart: 8 + r.depth * 10 }}
                    aria-pressed={selected === r.id}
                    onClick={() => {
                      timeline.current = { ...f, selected: r.id };
                      setFrame(timeline.current);
                    }}
                  >
                    {names[r.type]} {r.text.slice(0, 20)}
                  </button>
                ))}
            </>
          ) : (
            <>
              <input
                type="search"
                aria-label={__("Find an element", "dusk-builder")}
                placeholder={__("Find an element", "dusk-builder")}
                value={query}
                onChange={(e) => setQuery(e.target.value)}
              />
              <div className="db-palette">
                {kinds
                  .filter((k) =>
                    names[k].toLowerCase().includes(query.toLowerCase()),
                  )
                  .map((k, i) => (
                    <button
                      key={k}
                      disabled={doc.rows.length >= 3000}
                      onClick={() => {
                        commit(insert(f, create(k, names[k])));
                        setPanel("edit");
                      }}
                    >
                      <span aria-hidden="true">
                        {
                          [
                            "▤",
                            "◫",
                            "H",
                            "¶",
                            "“",
                            "↗",
                            "▧",
                            "☷",
                            "⌄",
                            "◱",
                            "—",
                            "T",
                            "◎",
                            "≡",
                            "◇",
                            "⌕",
                            "▷",
                            "♫",
                            "◒",
                            "{}",
                            "◷",
                            "☰",
                            "✉",
                            "Aa",
                            "B",
                          ][kinds.indexOf(k)]
                        }
                      </span>
                      {names[k]}
                    </button>
                  ))}
              </div>
            </>
          )}
        </aside>
        <section className="db-work">
          <div className="db-devices">
            {(Object.keys(modes) as Mode[]).map((k) => (
              <button
                key={k}
                aria-pressed={mode === k}
                onClick={() => setMode(k)}
              >
                {modes[k]}
              </button>
            ))}
          </div>
          <div
            className={"db-paper " + mode}
            style={{ "--accent": doc.accent } as React.CSSProperties}
          >
            {!doc.rows.length && (
              <div className="db-start">
                <h2>{__("Start with a layout", "dusk-builder")}</h2>
                <p>
                  {__(
                    "Choose an element or explore the studio template.",
                    "dusk-builder",
                  )}
                </p>
                <button
                  className="db-primary"
                  onClick={() => replace(starter())}
                >
                  {__("Use studio template", "dusk-builder")}
                </button>
              </div>
            )}
            {canvas(0)}
          </div>
        </section>
        <aside
          aria-label={__("Settings", "dusk-builder")}
          className={"right " + panel}
        >
          <h2>{row ? names[row.type] : __("Design", "dusk-builder")}</h2>
          {row && (
            <>
              <div className="db-actions">
                {(Object.keys(labels) as (keyof typeof labels)[]).map((k) => (
                  <button key={k} onClick={() => commit(command(f, k))}>
                    {labels[k]}
                  </button>
                ))}
              </div>
              {![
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
              ].includes(row.type) && (
                <label>
                  {row.type === "rich"
                    ? __(
                        "Formatting tags only (strong, em, u, s, br, mark)",
                        "dusk-builder",
                      )
                    : row.type === "image"
                      ? __("Alternative text", "dusk-builder")
                      : __("Content", "dusk-builder")}
                  <textarea
                    value={row.text}
                    onChange={(e) => patch({ text: e.target.value })}
                  />
                </label>
              )}
              {["image", "video", "audio"].includes(row.type) &&
                typeof wp.media === "function" && (
                  <button onClick={media}>
                    {__("Choose media", "dusk-builder")} {row.extra}
                  </button>
                )}
              {[
                "button",
                "posts",
                "products",
                "progress",
                "details",
                "popup",
                "field",
                "contact",
              ].includes(row.type) && (
                <label>
                  {row.type === "contact"
                    ? __(
                        "Optional questions, one per line (up to six)",
                        "dusk-builder",
                      )
                    : row.type === "field"
                      ? __("Public key allowed by the site", "dusk-builder")
                      : row.type === "button"
                        ? __("Link (HTTPS or /path)", "dusk-builder")
                        : row.type === "posts" || row.type === "products"
                          ? __("Category slug", "dusk-builder")
                          : row.type === "progress"
                            ? __("Percentage", "dusk-builder")
                            : __("Details", "dusk-builder")}
                  <textarea
                    value={row.extra}
                    onChange={(e) => patch({ extra: e.target.value })}
                  />
                </label>
              )}
              {!container(row) && (
                <label>
                  {__("Font size", "dusk-builder")} · {modes[mode]} ·{" "}
                  {row[mode]}
                  <input
                    type="range"
                    min="10"
                    max="128"
                    value={row[mode]}
                    onChange={(e) => patch({ [mode]: Number(e.target.value) })}
                  />
                </label>
              )}
              <label>
                {__("Padding", "dusk-builder")} · {row.space}
                <input
                  type="range"
                  min="0"
                  max="128"
                  value={row.space}
                  onChange={(e) => patch({ space: Number(e.target.value) })}
                />
              </label>
              <label>
                {__("Alignment", "dusk-builder")}
                <select
                  value={row.align}
                  onChange={(e) =>
                    patch({ align: e.target.value as Row["align"] })
                  }
                >
                  <option value="start">{__("Start", "dusk-builder")}</option>
                  <option value="center">{__("Center", "dusk-builder")}</option>
                  <option value="end">{__("End", "dusk-builder")}</option>
                </select>
              </label>
              <label>
                {__("Surface", "dusk-builder")}
                <select
                  value={row.tone}
                  onChange={(e) =>
                    patch({ tone: e.target.value as Row["tone"] })
                  }
                >
                  <option value="plain">
                    {__("Transparent", "dusk-builder")}
                  </option>
                  <option value="ink">{__("Midnight", "dusk-builder")}</option>
                  <option value="tint">{__("Lavender", "dusk-builder")}</option>
                  <option value="accent">{__("Accent", "dusk-builder")}</option>
                </select>
              </label>
              <details>
                <summary>{__("Custom CSS", "dusk-builder")}</summary>
                <label>
                  {__("Allowed declarations", "dusk-builder")}
                  <textarea
                    value={row.css ?? ""}
                    maxLength={256}
                    placeholder="color: #654321; border-radius: 8px"
                    onChange={(e) => patch({ css: e.target.value })}
                  />
                </label>
                <code>
                  color, background-color (#RRGGBB), border-radius (0–99px),
                  font-weight (100–900), letter-spacing (0–9px)
                </code>
              </details>
              <label>
                {__("Visibility", "dusk-builder")}
                <select
                  value={row.show}
                  onChange={(e) =>
                    patch({ show: e.target.value as Row["show"] })
                  }
                >
                  <option value="all">{__("Always", "dusk-builder")}</option>
                  <option value="wide">
                    {__("Above 540 px", "dusk-builder")}
                  </option>
                  <option value="small">
                    {__("Up to 540 px", "dusk-builder")}
                  </option>
                </select>
              </label>
            </>
          )}
          <label>
            {__("Layout accent", "dusk-builder")}
            <input
              type="color"
              value={doc.accent}
              onChange={(e) =>
                commit(
                  { ...f, doc: { ...doc, accent: e.target.value } },
                  "accent",
                )
              }
            />
          </label>
        </aside>
      </div>
      <dialog ref={modal} aria-label={__("Preview", "dusk-builder")}>
        <button onClick={() => modal.current?.close()}>
          {__("Close", "dusk-builder")}
        </button>
        <iframe
          sandbox=""
          title={__("Preview", "dusk-builder")}
          style={{
            width: mode === "phone" ? 390 : mode === "tablet" ? 768 : "100%",
          }}
          srcDoc={
            '<!doctype html><meta charset="utf-8"><style>body{font-family:system-ui;margin:0}</style>' +
            preview
          }
        />
      </dialog>
    </div>
  );
}
const root = React.createRoot(document.getElementById("dusk-root")!);
wp.apiFetch<State>({ path })
  .then((data) => root.render(<App data={data} />))
  .catch(() =>
    root.render(
      <p role="alert">
        {__("Could not load this page. Reload to retry.", "dusk-builder")}
      </p>,
    ),
  );
