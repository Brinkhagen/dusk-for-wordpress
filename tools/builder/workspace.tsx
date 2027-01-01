import { QueryDesigner } from "./query.tsx";
import {
  create,
  fragment,
  paste,
  padding,
  container,
  type Kind,
  type Layout,
  type Row,
  type Options,
  type Field,
  type Frame,
} from "./engine.ts";
declare const duskConfig: { webhooks: string[] };
declare const wp: {
  element: typeof import("react");
  i18n: { __: (text: string, domain: string) => string };
  apiFetch: <T>(opts: {
    path: string;
    method?: string;
    data?: unknown;
  }) => Promise<T>;
};
const React = wp.element,
  { useState, useRef, useEffect } = React,
  { __ } = wp.i18n;
export type Policy = {
  rev: number;
  color: string;
  radius: number;
  font?: "inherit" | "serif" | "system-ui" | "monospace";
  gap: number;
  roles: Record<string, string>;
  denied?: Record<string, string[]>;
};
export type Slot =
  "header" | "footer" | "single" | "archive" | "search" | "error" | "product";
export function Design({
  initial,
  roles,
  updated,
}: {
  initial: Policy;
  roles: Record<string, string>;
  updated: (p: Policy) => void;
}) {
  const [state, set] = useState(initial),
    [msg, say] = useState("");
  async function save() {
    if (
      !confirm(
        __(
          "Apply site styles and role limits across this site?",
          "dusk-builder",
        ),
      )
    )
      return;
    try {
      const result = await wp.apiFetch<Policy>({
        path: "/dusk-builder/v1/policy",
        method: "POST",
        data: state,
      });
      updated(result);
      set(result);
      say(__("Site settings saved", "dusk-builder"));
    } catch {
      say(
        __("Cannot save. Check your permissions and reload.", "dusk-builder"),
      );
    }
  }
  return (
    <details className="db-options">
      <summary>{__("Site design and roles", "dusk-builder")}</summary>
      <label>
        {__("Global accent", "dusk-builder")}
        <input
          type="color"
          value={state.color}
          onChange={(e) => set({ ...state, color: e.target.value })}
        />
      </label>
      <label>
        {__("Site typeface", "dusk-builder")}
        <select
          value={state.font ?? "inherit"}
          onChange={(e) =>
            set({ ...state, font: e.target.value as Policy["font"] })
          }
        >
          <option value="inherit">{__("Theme default", "dusk-builder")}</option>
          <option value="serif">{__("Serif", "dusk-builder")}</option>
          <option value="system-ui">{__("System font", "dusk-builder")}</option>
          <option value="monospace">{__("Monospace", "dusk-builder")}</option>
        </select>
      </label>
      {(["radius", "gap"] as const).map((key) => (
        <label key={key}>
          {key === "gap"
            ? __("Grid gap", "dusk-builder")
            : __("Corner radius", "dusk-builder")}{" "}
          · {state[key]}
          <input
            type="range"
            min="0"
            max="64"
            value={state[key]}
            onChange={(e) => set({ ...state, [key]: Number(e.target.value) })}
          />
        </label>
      ))}
      <p>
        {__(
          "Restrictions only. Site administrators retain access.",
          "dusk-builder",
        )}
      </p>
      {Object.entries(roles)
        .filter(([role]) => role !== "administrator")
        .map(([role, label]) => (
          <fieldset key={role}>
            <legend>{label}</legend>
            <label>
              {label}
              <select
                value={state.roles[role] ?? "native"}
                onChange={(e) =>
                  set({
                    ...state,
                    roles: { ...state.roles, [role]: e.target.value },
                  })
                }
              >
                <option value="native">
                  {__("WordPress permissions", "dusk-builder")}
                </option>
                <option value="draft">
                  {__("Draft only", "dusk-builder")}
                </option>
                <option value="preview">
                  {__("Preview without saving", "dusk-builder")}
                </option>
                <option value="off">
                  {__("No builder access", "dusk-builder")}
                </option>
              </select>
            </label>
            {state.roles[role] !== "off" &&
              state.roles[role] !== "preview" &&
              Object.entries({
                library: __("Block personal library", "dusk-builder"),
                copy: __("Block copying linked layouts", "dusk-builder"),
                versions: __("Block creating pinned versions", "dusk-builder"),
                detach: __("Block removing live layouts", "dusk-builder"),
                sections: __("Block template assignments", "dusk-builder"),
              }).map(([key, title]) => (
                <label key={key}>
                  <input
                    type="checkbox"
                    checked={state.denied?.[role]?.includes(key) ?? false}
                    onChange={(e) => {
                      const next = new Set(state.denied?.[role] ?? []);
                      if (e.target.checked) next.add(key);
                      else next.delete(key);
                      set({
                        ...state,
                        denied: { ...state.denied, [role]: [...next] },
                      });
                    }}
                  />
                  {title}
                </label>
              ))}
          </fieldset>
        ))}
      <button onClick={save}>{__("Save site settings", "dusk-builder")}</button>
      <p role="status">{msg}</p>
    </details>
  );
}
type Snapshot = { id: string; name: string; count: number };
export function Library({
  frame,
  commit,
}: {
  frame: Frame;
  commit: (f: Frame) => void;
}) {
  const [items, set] = useState<Snapshot[]>([]),
    [name, rename] = useState(""),
    [msg, say] = useState(""),
    [busy, wait] = useState(false);
  const current = useRef(frame);
  current.current = frame;
  async function request(action: string, id = "", doc?: Layout) {
    wait(true);
    say("");
    try {
      const opts = {
        path: "/dusk-builder/v1/library",
        ...(action === "list"
          ? {}
          : { method: "POST", data: { action, id, name, doc } }),
      };
      if (action === "read") {
        const layout = await wp.apiFetch<Layout>(opts);
        const next = paste(current.current, layout);
        if (next === current.current) throw Error();
        commit(next);
      } else {
        set(await wp.apiFetch<Snapshot[]>(opts));
        if (action === "store") rename("");
      }
    } catch {
      say(
        __(
          "Library operation failed. Check layout limits and access.",
          "dusk-builder",
        ),
      );
    } finally {
      wait(false);
    }
  }
  useEffect(() => {
    request("list");
  }, []);
  return (
    <section className="db-options">
      <h2>{__("My templates", "dusk-builder")}</h2>
      <label>
        {__("Template name", "dusk-builder")}
        <input
          value={name}
          onChange={(e) => rename(e.target.value)}
          maxLength={70}
        />
      </label>
      <button
        disabled={busy || !name.trim() || !frame.doc.rows.length}
        onClick={() => request("store", "", frame.doc)}
      >
        {__("Save layout", "dusk-builder")}
      </button>
      <button
        disabled={busy || !name.trim() || !frame.selected}
        onClick={() => request("store", "", fragment(frame))}
      >
        {__("Save selection", "dusk-builder")}
      </button>
      {items.map((item) => (
        <div key={item.id} className="db-snapshot">
          <b>
            {item.name} · {item.count}
          </b>
          <button disabled={busy} onClick={() => request("read", item.id)}>
            {__("Insert copy", "dusk-builder")}
          </button>
          <button
            disabled={busy}
            onClick={() =>
              confirm(__("Delete this private template?", "dusk-builder")) &&
              request("remove", item.id)
            }
          >
            {__("Delete", "dusk-builder")}
          </button>
        </div>
      ))}
      <span role="status">{msg}</span>
    </section>
  );
}
function ImageNotes({
  row,
  change,
}: {
  row: Row;
  change: (p: Options) => void;
}) {
  const [src, setSrc] = useState("");
  const pins = row.opts?.pins ?? [];
  useEffect(() => {
    let live = true;
    setSrc("");
    if (/^[1-9]\d*$/.test(row.extra))
      wp.apiFetch<{ source_url: string }>({
        path: "/wp/v2/media/" + row.extra + "?_fields=source_url",
      })
        .then((data) => {
          if (live) setSrc(data.source_url);
        })
        .catch(() => {
          if (live) setSrc("");
        });
    return () => {
      live = false;
    };
  }, [row.extra]);
  const adjust = (index: number, patch: Partial<(typeof pins)[number]>) =>
    change({
      pins: pins.map((pin, i) => (index === i ? { ...pin, ...patch } : pin)),
    });
  const add = (x: number, y: number) => {
    if (pins.length < 12)
      change({
        pins: [...pins, { x, y, note: __("Image note", "dusk-builder") }],
      });
  };
  return (
    <section className="db-options">
      <h3>{__("Image hotspots", "dusk-builder")}</h3>
      {src && (
        <div style={{ position: "relative" }}>
          <img
            src={src}
            alt={row.text}
            style={{ width: "100%", display: "block", cursor: "crosshair" }}
            onClick={(e) => {
              const box = e.currentTarget.getBoundingClientRect();
              add(
                Math.round((100 * (e.clientX - box.left)) / box.width),
                Math.round((100 * (e.clientY - box.top)) / box.height),
              );
            }}
          />
          {pins.map((pin, i) => (
            <span
              key={i}
              style={{
                position: "absolute",
                left: pin.x + "%",
                top: pin.y + "%",
                transform: "translate(-50%,-50%)",
                background: "var(--db-brand,#5943cb)",
                color: "white",
                borderRadius: "50%",
                padding: "4px",
                pointerEvents: "none",
              }}
            >
              {i + 1}
            </span>
          ))}
        </div>
      )}
      {pins.map((pin, i) => (
        <fieldset key={i}>
          <legend>{i + 1}</legend>
          {(["x", "y"] as const).map((axis) => (
            <label key={axis}>
              {axis.toUpperCase()} · {pin[axis]}%
              <input
                type="range"
                min="0"
                max="100"
                value={pin[axis]}
                onChange={(e) => adjust(i, { [axis]: Number(e.target.value) })}
              />
            </label>
          ))}
          <label>
            {__("Image note", "dusk-builder")}
            <textarea
              value={pin.note}
              maxLength={240}
              onChange={(e) => adjust(i, { note: e.target.value })}
            />
          </label>
          <button
            onClick={() => change({ pins: pins.filter((_, j) => i !== j) })}
          >
            {__("Remove hotspot", "dusk-builder")}
          </button>
        </fieldset>
      ))}
      <button disabled={pins.length >= 12 || !src} onClick={() => add(50, 50)}>
        {__("Add hotspot", "dusk-builder")}
      </button>
    </section>
  );
}
export function Inspector({
  row,
  change,
}: {
  row: Row;
  change: (p: Options) => void;
}) {
  const opt = row.opts ?? {};
  const fields: Field[] =
    opt.fields ??
    row.extra
      .split("\n")
      .map((s) => s.trim())
      .filter(Boolean)
      .map((label) => ({
        label,
        kind: "text" as const,
        choices: "",
        required: false,
      }));
  function update(i: number, patch: Partial<Field>) {
    change({
      fields: fields.map((f, j) => (j === i ? { ...f, ...patch } : f)),
    });
  }
  return (
    <>
      {row.type === "image" && <ImageNotes row={row} change={change} />}
      {row.type === "grid" &&
        (["columns", "tabletColumns", "phoneColumns"] as const).map((key) => (
          <label key={key}>
            {__("Columns", "dusk-builder")} ·{" "}
            {key === "columns"
              ? __("Desktop", "dusk-builder")
              : key === "tabletColumns"
                ? __("Tablet", "dusk-builder")
                : __("Phone", "dusk-builder")}{" "}
            · {opt[key] ?? (key === "phoneColumns" ? 1 : 2)}
            <input
              type="range"
              min="1"
              max="6"
              value={opt[key] ?? (key === "phoneColumns" ? 1 : 2)}
              onChange={(e) =>
                change({
                  columns: opt.columns ?? 2,
                  [key]: Number(e.target.value),
                })
              }
            />
          </label>
        ))}
      {["posts", "portfolio", "products"].includes(row.type) && (
        <QueryDesigner row={row} change={change} />
      )}
      {row.type === "portfolio" && (
        <>
          <label>
            <input
              type="checkbox"
              checked={!!opt.filterCategories}
              onChange={(e) => change({ filterCategories: e.target.checked })}
            />
            {__("Filter displayed posts by category", "dusk-builder")}
          </label>
          <label>
            <input
              type="checkbox"
              checked={!!opt.cyclePosts}
              onChange={(e) => change({ cyclePosts: e.target.checked })}
            />
            {__("Show one post at a time", "dusk-builder")}
          </label>
        </>
      )}
      {["products", "posts", "portfolio", "nav"].includes(row.type) && (
        <>
          <label>
            {__("Item limit", "dusk-builder")} · {opt.limit ?? 6}
            <input
              type="range"
              min="1"
              max="24"
              value={opt.limit ?? 6}
              onChange={(e) => change({ limit: Number(e.target.value) })}
            />
          </label>
          <label>
            {__("Sort by", "dusk-builder")}
            <select
              value={opt.sort ?? "newest"}
              onChange={(e) =>
                change({ sort: e.target.value as Options["sort"] })
              }
            >
              <option value="newest">
                {__("Newest first", "dusk-builder")}
              </option>
              <option value="oldest">
                {__("Oldest first", "dusk-builder")}
              </option>
              <option value="title">{__("Page title", "dusk-builder")}</option>
            </select>
          </label>
        </>
      )}
      {row.type === "checkout" && (
        <label>
          {__("Order summary", "dusk-builder")}
          <select
            value={opt.checkout ?? "default"}
            onChange={(e) =>
              change({ checkout: e.target.value as Options["checkout"] })
            }
          >
            <option value="default">
              {__("Theme default", "dusk-builder")}
            </option>
            <option value="split">
              {__("Beside billing details", "dusk-builder")}
            </option>
            <option value="stack">
              {__("Below billing details", "dusk-builder")}
            </option>
          </select>
        </label>
      )}
      {["checkout", "cart", "myaccount"].includes(row.type) && (
        <p>
          {__(
            "Use one top-level slot on its assigned WooCommerce page. Keep the original store content.",
            "dusk-builder",
          )}
        </p>
      )}
      {row.type === "contact" && (
        <section className="db-options">
          <h3>{__("Form fields", "dusk-builder")}</h3>
          <label>
            <input
              type="checkbox"
              checked={!!opt.inbox}
              onChange={(e) =>
                change({
                  inbox: e.target.checked,
                  webhook: "",
                  attachment: "off",
                })
              }
            />
            {__("Deliver to the local inbox only", "dusk-builder")}
          </label>
          {!opt.inbox && (duskConfig.webhooks.length > 0 || opt.webhook) && (
            <label>
              {__("Form webhook", "dusk-builder")}
              <select
                value={opt.webhook ?? ""}
                onChange={(e) => change({ webhook: e.target.value })}
              >
                <option value="">
                  {__("Default delivery", "dusk-builder")}
                </option>
                {opt.webhook && !duskConfig.webhooks.includes(opt.webhook) && (
                  <option value={opt.webhook} disabled>
                    {__("Unavailable destination", "dusk-builder")}
                  </option>
                )}
                {duskConfig.webhooks.map((name) => (
                  <option key={name} value={name}>
                    {name}
                  </option>
                ))}
              </select>
            </label>
          )}
          {opt.inbox && (
            <label>
              {__("Private attachment", "dusk-builder")}
              <select
                value={opt.attachment ?? "off"}
                onChange={(e) =>
                  change({
                    attachment: e.target.value as Options["attachment"],
                  })
                }
              >
                <option value="off">{__("Off", "dusk-builder")}</option>
                <option value="optional">
                  {__("Optional", "dusk-builder")}
                </option>
                <option value="required">
                  {__("Required", "dusk-builder")}
                </option>
              </select>
            </label>
          )}
          {opt.inbox && (
            <small>
              {__(
                "Administrators can read messages for 30 days. Email and external delivery are disabled.",
                "dusk-builder",
              )}
            </small>
          )}
          <label>
            <input
              type="checkbox"
              checked={!!opt.steps}
              onChange={(e) => change({ steps: e.target.checked })}
            />
            {__("One question per step", "dusk-builder")}
          </label>
          {fields.map((field, i) => (
            <fieldset key={i}>
              <legend>{i + 1}</legend>
              <label>
                {__("Label", "dusk-builder")}
                <input
                  value={field.label}
                  onChange={(e) => update(i, { label: e.target.value })}
                />
              </label>
              <label>
                {__("Field type", "dusk-builder")}
                <select
                  value={field.kind}
                  onChange={(e) =>
                    update(i, { kind: e.target.value as Field["kind"] })
                  }
                >
                  {Object.entries({
                    text: __("Text", "dusk-builder"),
                    email: __("Email address", "dusk-builder"),
                    tel: __("Telephone", "dusk-builder"),
                    number: __("Number", "dusk-builder"),
                    date: __("Date", "dusk-builder"),
                    select: __("Dropdown", "dusk-builder"),
                    checkbox: __("Checkbox", "dusk-builder"),
                    textarea: __("Long text", "dusk-builder"),
                  }).map(([k, v]) => (
                    <option key={k} value={k}>
                      {v}
                    </option>
                  ))}
                </select>
              </label>
              {field.kind === "select" && (
                <label>
                  {__("Choices separated by commas", "dusk-builder")}
                  <input
                    value={field.choices}
                    onChange={(e) => update(i, { choices: e.target.value })}
                  />
                </label>
              )}
              <label>
                <input
                  type="checkbox"
                  checked={field.required}
                  onChange={(e) => update(i, { required: e.target.checked })}
                />
                {__("Required", "dusk-builder")}
              </label>
              {i > 0 && (
                <>
                  <label>
                    {__("Show when", "dusk-builder")}
                    <select
                      value={field.when?.source ?? -1}
                      onChange={(e) =>
                        update(i, {
                          when:
                            e.target.value === "-1"
                              ? undefined
                              : {
                                  source: Number(e.target.value),
                                  op: "filled",
                                  value: "",
                                },
                        })
                      }
                    >
                      <option value={-1}>{__("Always", "dusk-builder")}</option>
                      {fields.slice(0, i).map((prior, j) => (
                        <option key={j} value={j}>
                          {j + 1} · {prior.label}
                        </option>
                      ))}
                    </select>
                  </label>
                  {field.when && (
                    <>
                      <label>
                        {__("Comparison", "dusk-builder")}
                        <select
                          value={field.when.op}
                          onChange={(e) =>
                            update(i, {
                              when: {
                                ...field.when!,
                                op: e.target.value as NonNullable<
                                  Field["when"]
                                >["op"],
                              },
                            })
                          }
                        >
                          <option value="filled">
                            {__("Has a value", "dusk-builder")}
                          </option>
                          <option value="empty">
                            {__("Is empty", "dusk-builder")}
                          </option>
                          <option value="equals">
                            {__("Equals", "dusk-builder")}
                          </option>
                          <option value="differs">
                            {__("Does not equal", "dusk-builder")}
                          </option>
                        </select>
                      </label>
                      {["equals", "differs"].includes(field.when.op) && (
                        <label>
                          {__("Value", "dusk-builder")}
                          <input
                            value={field.when.value}
                            maxLength={150}
                            onChange={(e) =>
                              update(i, {
                                when: { ...field.when!, value: e.target.value },
                              })
                            }
                          />
                        </label>
                      )}
                    </>
                  )}
                </>
              )}
              <button
                disabled={fields.some((f) => f.when?.source === i)}
                onClick={() =>
                  change({
                    fields: fields
                      .filter((_, j) => i !== j)
                      .map((f) =>
                        f.when && f.when.source > i
                          ? {
                              ...f,
                              when: { ...f.when, source: f.when.source - 1 },
                            }
                          : f,
                      ),
                  })
                }
              >
                {__("Remove field", "dusk-builder")}
              </button>
              {i > 0 && (
                <button
                  disabled={field.when?.source === i - 1}
                  onClick={() => {
                    const copy = fields.map((f) =>
                      f.when
                        ? {
                            ...f,
                            when: {
                              ...f.when,
                              source:
                                f.when.source === i
                                  ? i - 1
                                  : f.when.source === i - 1
                                    ? i
                                    : f.when.source,
                            },
                          }
                        : f,
                    );
                    copy.splice(i - 1, 0, ...copy.splice(i, 1));
                    change({ fields: copy });
                  }}
                >
                  {__("Move field up", "dusk-builder")}
                </button>
              )}
            </fieldset>
          ))}
          <button
            disabled={fields.length >= 12}
            onClick={() =>
              change({
                fields: [
                  ...fields,
                  {
                    label: __("Question", "dusk-builder"),
                    kind: "text",
                    required: false,
                    choices: "",
                  },
                ],
              })
            }
          >
            {__("Add field", "dusk-builder")}
          </button>
        </section>
      )}
      {row.type === "modal" && (
        <>
          <label>
            {__("Open dialog", "dusk-builder")}
            <select
              value={opt.trigger ?? "click"}
              onChange={(e) =>
                change({ trigger: e.target.value as Options["trigger"] })
              }
            >
              <option value="click">{__("On click", "dusk-builder")}</option>
              <option value="delay">
                {__("After three seconds", "dusk-builder")}
              </option>
              <option value="exit">
                {__("When the pointer leaves the top edge", "dusk-builder")}
              </option>
              <option value="scroll">
                {__("Halfway down the page", "dusk-builder")}
              </option>
            </select>
          </label>
          <label>
            <input
              type="checkbox"
              checked={!!opt.once}
              onChange={(e) => change({ once: e.target.checked })}
            />
            {__("Auto-open once per tab", "dusk-builder")}
          </label>
        </>
      )}
      <details className="db-options">
        <summary>{__("Design and motion", "dusk-builder")}</summary>
        <label>
          <input
            type="checkbox"
            checked={!!opt.global}
            onChange={(e) => change({ global: e.target.checked })}
          />
          {__("Use site design", "dusk-builder")}
        </label>
        <label>
          {__("Animation", "dusk-builder")}
          <select
            value={opt.motion ?? "none"}
            onChange={(e) =>
              change({ motion: e.target.value as Options["motion"] })
            }
          >
            <option value="none">{__("Off", "dusk-builder")}</option>
            <option value="fade">{__("Fade in", "dusk-builder")}</option>
            <option value="rise">{__("Rise", "dusk-builder")}</option>
            <option value="zoom">{__("Zoom in", "dusk-builder")}</option>
            <option value="reveal">
              {__("Reveal on scroll", "dusk-builder")}
            </option>
            <option value="lift">{__("Lift on hover", "dusk-builder")}</option>
          </select>
        </label>
        <label>
          {__("Duration in milliseconds", "dusk-builder")}
          <input
            type="range"
            min="100"
            max="2000"
            step="50"
            value={opt.duration ?? 450}
            onChange={(e) => change({ duration: Number(e.target.value) })}
          />
          {opt.duration ?? 450}
        </label>
        <label>
          {__("Delay in milliseconds", "dusk-builder")}
          <input
            type="range"
            min="0"
            max="3000"
            step="50"
            value={opt.delay ?? 0}
            onChange={(e) => change({ delay: Number(e.target.value) })}
          />
          {opt.delay ?? 0}
        </label>
        <label>
          {__("Layer name", "dusk-builder")}
          <input
            maxLength={60}
            value={opt.name ?? ""}
            onChange={(e) => change({ name: e.target.value })}
          />
        </label>
      </details>
    </>
  );
}
function visibleLayers(
  rows: Row[],
  names: Record<Kind, string>,
  query: string,
  fold: ReadonlySet<string>,
) {
  let hidden = Infinity;
  const searchTerm = query.toLowerCase();
  return rows.filter((r) => {
    if (searchTerm)
      return [names[r.type], r.text, r.opts?.name]
        .join(" ")
        .toLowerCase()
        .includes(searchTerm);
    if (r.depth > hidden) return false;
    hidden = fold.has(r.id) ? r.depth : Infinity;
    return true;
  });
}
export function Layers({
  frame,
  names,
  pick,
  bulk,
}: {
  frame: Frame;
  names: Record<Kind, string>;
  pick: (id: string) => void;
  bulk: (ids: ReadonlySet<string>, action: "duplicate" | "delete") => Frame;
}) {
  const [query, search] = useState(""),
    [fold, set] = useState<Set<string>>(new Set()),
    [page, go] = useState(0),
    [marked, mark] = useState<Set<string>>(new Set()),
    [focusId, setFocusId] = useState(frame.selected),
    [notice, setNotice] = useState(""),
    [multi, setMulti] = useState(false);
  const anchor = useRef(frame.selected);
  const pending = useRef("");
  const tree = useRef<HTMLDivElement>(null);
  const ids = React.useMemo(
    () => new Set(frame.doc.rows.map((r) => r.id)),
    [frame.doc.rows],
  );
  // Canvas selections, history navigation and removed rows must not leave
  // invisible stale identifiers in a later destructive operation.
  const selected = React.useMemo(
    () =>
      new Set(
        marked.has(frame.selected)
          ? [...marked].filter((id) => ids.has(id))
          : ids.has(frame.selected)
            ? [frame.selected]
            : [],
      ),
    [marked, frame.selected, ids],
  );
  const rows = React.useMemo(
    () => visibleLayers(frame.doc.rows, names, query, fold),
    [frame.doc.rows, query, fold, names],
  );
  const visibleIds = React.useMemo(
    () => new Set(rows.map((r) => r.id)),
    [rows],
  );
  const offset = Math.min(page, Math.max(0, Math.ceil(rows.length / 60) - 1));
  const visible = rows.slice(offset * 60, offset * 60 + 60);
  const tabbable =
    visible.find((r) => r.id === focusId)?.id ??
    visible.find((r) => r.id === frame.selected)?.id ??
    visible[0]?.id;
  const hiddenSelection = [...selected].some((id) => !visibleIds.has(id));

  useEffect(() => {
    if (!pending.current) return;
    const item = Array.from(
      tree.current?.querySelectorAll<HTMLElement>("[data-layer-id]") ?? [],
    ).find((button) => button.dataset.layerId === pending.current);
    if (item) {
      pending.current = "";
      item.focus();
    }
  }, [offset, focusId, rows]);

  function focusAt(index: number) {
    const row = rows[index];
    if (!row) return;
    pending.current = row.id;
    setFocusId(row.id);
    go(Math.floor(index / 60));
    // The row may already be rendered, including when a key is repeated.
    const item = Array.from(
      tree.current?.querySelectorAll<HTMLElement>("[data-layer-id]") ?? [],
    ).find((button) => button.dataset.layerId === row.id);
    if (item) {
      pending.current = "";
      item.focus();
    }
  }

  function choose(id: string, extend = false, toggle = false) {
    setNotice("");
    let next = new Set([id]);
    if (extend) {
      const start = rows.findIndex((r) => r.id === anchor.current);
      const stop = rows.findIndex((r) => r.id === id);
      if (start >= 0 && stop >= 0)
        next = new Set(
          rows
            .slice(Math.min(start, stop), Math.max(start, stop) + 1)
            .map((r) => r.id),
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

  function toggleGroup(r: Row) {
    const next = new Set(fold);
    if (next.has(r.id)) next.delete(r.id);
    else next.add(r.id);
    set(next);
  }

  function operate(action: "duplicate" | "delete", keyboard = false) {
    if (!selected.size) return;
    const next = bulk(selected, action);
    if (next === frame) {
      setNotice(
        __(
          "Cannot duplicate these layers. Check document limits and store slots.",
          "dusk-builder",
        ),
      );
      return;
    }
    mark(new Set(next.selected ? [next.selected] : []));
    anchor.current = next.selected;
    setNotice("");
    if (keyboard) {
      // Retain a meaningful focus target even if the operated row disappeared
      // or the result is on another page or hidden by a folded group.
      const survivors = visibleLayers(next.doc.rows, names, query, fold);
      const position = survivors.findIndex((r) => r.id === next.selected);
      const target =
        survivors[
          position < 0 ? Math.min(offset * 60, survivors.length - 1) : position
        ];
      if (target) {
        pending.current = target.id;
        setFocusId(target.id);
        go(Math.floor(survivors.indexOf(target) / 60));
      } else tree.current?.focus();
    }
  }

  function keyboard(e: React.KeyboardEvent<HTMLDivElement>, r: Row) {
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

  return (
    <>
      <h2>{__("Outline", "dusk-builder")}</h2>
      <input
        type="search"
        aria-label={__("Search layers", "dusk-builder")}
        placeholder={__("Search layers", "dusk-builder")}
        value={query}
        onChange={(e) => {
          search(e.target.value);
          go(0);
        }}
      />
      <div className="db-layer-tools">
        <p role="status">
          {__("Selected layers", "dusk-builder")}: {selected.size}
          {hiddenSelection && (
            <> · {__("Selection includes hidden layers.", "dusk-builder")}</>
          )}
        </p>
        <div>
          <button
            aria-pressed={multi}
            onClick={() => {
              setMulti(!multi);
              if (multi) {
                mark(new Set(frame.selected ? [frame.selected] : []));
                anchor.current = frame.selected;
              }
            }}
          >
            {__("Multi-select", "dusk-builder")}
          </button>
          <button
            disabled={!selected.size}
            onClick={() => operate("duplicate")}
          >
            {__("Duplicate", "dusk-builder")}
          </button>
          <button disabled={!selected.size} onClick={() => operate("delete")}>
            {__("Delete", "dusk-builder")}
          </button>
        </div>
        <p className="db-layer-hint">
          {__("Group operations include child layers.", "dusk-builder")}
        </p>
        {notice && <p role="alert">{notice}</p>}
      </div>
      <div
        ref={tree}
        role="tree"
        aria-label={__("Outline", "dusk-builder")}
        aria-multiselectable="true"
        tabIndex={visible.length ? -1 : 0}
      >
        {visible.map((r) => (
          <div
            className="db-layer"
            key={r.id}
            role="presentation"
            style={{ paddingInlineStart: query ? 0 : r.depth * 10 }}
          >
            {container(r) && !query && (
              <button
                aria-label={__("Toggle group", "dusk-builder")}
                aria-hidden="true"
                tabIndex={-1}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  toggleGroup(r);
                  focusAt(rows.findIndex((row) => row.id === r.id));
                }}
              >
                {fold.has(r.id) ? "▸" : "▾"}
              </button>
            )}
            <div
              className="db-layer-choice"
              role="treeitem"
              data-layer-id={r.id}
              tabIndex={r.id === tabbable ? 0 : -1}
              aria-level={query ? 1 : r.depth + 1}
              aria-expanded={
                container(r) && !query ? !fold.has(r.id) : undefined
              }
              aria-selected={selected.has(r.id)}
              onFocus={() => setFocusId(r.id)}
              onClick={(e) => {
                e.currentTarget.focus();
                choose(r.id, e.shiftKey, multi || e.ctrlKey || e.metaKey);
              }}
              onKeyDown={(e) => {
                if (
                  selected.size > 1 &&
                  ((e.altKey && e.key.startsWith("Arrow")) ||
                    ((e.ctrlKey || e.metaKey) &&
                      ["c", "v"].includes(e.key.toLowerCase())))
                ) {
                  e.preventDefault();
                  e.stopPropagation();
                  setNotice(
                    __(
                      "Select one layer to move, copy or paste.",
                      "dusk-builder",
                    ),
                  );
                  return;
                }
                keyboard(e, r);
              }}
            >
              {r.opts?.name || names[r.type]}{" "}
              <small>{r.text.slice(0, 26)}</small>
            </div>
          </div>
        ))}
      </div>
      {rows.length > 60 && (
        <div>
          <button disabled={!offset} onClick={() => go(offset - 1)}>
            {__("Previous", "dusk-builder")}
          </button>{" "}
          {offset + 1} / {Math.ceil(rows.length / 60)}{" "}
          <button
            disabled={offset * 60 + 60 >= rows.length}
            onClick={() => go(offset + 1)}
          >
            {__("Next", "dusk-builder")}
          </button>
        </div>
      )}
    </>
  );
}
export function Dock({
  children,
  side,
  name,
  panel,
}: {
  children: React.ReactNode;
  side: "left" | "right";
  name: string;
  panel: string;
}) {
  const ref = useRef<HTMLElement>(null);
  const storageKey = "dusk-panel-1-" + side;
  const [saved] = useState(() => {
    try {
      if (innerWidth >= 1131) {
        const value = JSON.parse(sessionStorage.getItem(storageKey) || "null");
        if (
          value &&
          [value.x, value.y, value.w, value.h].every(Number.isFinite)
        ) {
          return {
            ...clamp(
              value.x,
              value.y,
              Math.min(innerWidth, Math.max(260, value.w)),
              Math.min(innerHeight - 80, Math.max(160, value.h)),
            ),
            floating: value.floating === true,
            folded: value.folded === true,
          };
        }
      }
    } catch {
      /* Storage can be disabled. */
    }
    return { x: 0, y: 0, w: 280, h: 560, floating: false, folded: false };
  });
  const [floating, float] = useState(saved.floating),
    [folded, fold] = useState(saved.folded);
  const [box, set] = useState({
    x: saved.x,
    y: saved.y,
    w: saved.w,
    h: saved.h,
  });
  useEffect(() => {
    const el = ref.current;
    if (!el || innerWidth < 1131) return;
    function remember() {
      try {
        const rect = el!.getBoundingClientRect();
        const dims =
          floating && !folded ? { w: rect.width, h: rect.height } : {};
        sessionStorage.setItem(
          storageKey,
          JSON.stringify({ ...box, ...dims, floating, folded }),
        );
      } catch {
        /* Panel state remains in memory. */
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
  const start = useRef<{ x: number; y: number; rect: DOMRect } | null>(null);
  function clamp(x: number, y: number, w: number, h: number) {
    return {
      x: Math.max(0, Math.min(x, innerWidth - w)),
      y: Math.max(66, Math.min(y, innerHeight - 90)),
      w,
      h,
    };
  }
  function toggle() {
    const rect = ref.current!.getBoundingClientRect();
    set(
      clamp(
        rect.left,
        90,
        Math.max(265, rect.width),
        Math.min(620, innerHeight - 130),
      ),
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
  return (
    <aside
      ref={ref}
      aria-label={name}
      className={
        side +
        " " +
        panel +
        (floating ? " db-float" : "") +
        (folded ? " db-folded" : "")
      }
      style={
        floating
          ? {
              left: box.x,
              top: box.y,
              width: box.w,
              height: folded ? "auto" : box.h,
            }
          : undefined
      }
    >
      <div className="db-dock">
        <button
          className="db-handle"
          title={__("Move panel", "dusk-builder")}
          aria-label={name + " · " + __("Move panel", "dusk-builder")}
          onPointerDown={(e) => {
            if (e.button !== 0) return;
            e.currentTarget.setPointerCapture(e.pointerId);
            start.current = {
              x: e.clientX,
              y: e.clientY,
              rect: ref.current!.getBoundingClientRect(),
            };
          }}
          onPointerMove={(e) => {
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
                Math.min(rect.height, innerHeight - 100),
              ),
            );
          }}
          onLostPointerCapture={() => {
            start.current = null;
          }}
          onKeyDown={(e) => {
            if (!e.key.startsWith("Arrow")) return;
            e.preventDefault();
            float(true);
            set(
              clamp(
                box.x +
                  (e.key === "ArrowRight"
                    ? 16
                    : e.key === "ArrowLeft"
                      ? -16
                      : 0),
                box.y +
                  (e.key === "ArrowDown" ? 16 : e.key === "ArrowUp" ? -16 : 0),
                box.w,
                box.h,
              ),
            );
          }}
        >
          <span aria-hidden="true">⠿</span> {name}
        </button>
        <button
          onClick={toggle}
          aria-label={
            floating
              ? __("Dock panel", "dusk-builder")
              : __("Float panel", "dusk-builder")
          }
          title={
            floating
              ? __("Dock panel", "dusk-builder")
              : __("Float panel", "dusk-builder")
          }
        >
          {floating ? "↙" : "↗"}
        </button>
        <button
          onClick={() => fold(!folded)}
          aria-expanded={!folded}
          aria-label={__("Collapse panel", "dusk-builder")}
        >
          {folded ? "+" : "−"}
        </button>
      </div>
      {children}
    </aside>
  );
}
export function SpaceGrip({
  value,
  apply,
}: {
  value: number;
  apply: (n: number) => void;
}) {
  const [next, set] = useState<number | null>(null);
  const origin = useRef(0);
  return (
    <button
      className="db-grip"
      title={__("Drag to adjust padding", "dusk-builder")}
      aria-label={__("Drag to adjust padding", "dusk-builder")}
      onPointerDown={(e) => {
        e.preventDefault();
        origin.current = e.clientY;
        e.currentTarget.setPointerCapture(e.pointerId);
        set(value);
      }}
      onPointerMove={(e) => {
        if (e.currentTarget.hasPointerCapture(e.pointerId))
          set(
            Math.min(
              128,
              Math.max(0, Math.round(value + e.clientY - origin.current)),
            ),
          );
      }}
      onPointerUp={() => {
        if (next !== null && next !== value) apply(next);
        set(null);
      }}
      onPointerCancel={() => set(null)}
      onKeyDown={(e) => {
        if (e.key === "ArrowUp" || e.key === "ArrowDown") {
          e.preventDefault();
          e.stopPropagation();
          apply(
            Math.min(128, Math.max(0, value + (e.key === "ArrowUp" ? -1 : 1))),
          );
        }
      }}
    >
      {next === null ? "↕" : next + " px"}
    </button>
  );
}
