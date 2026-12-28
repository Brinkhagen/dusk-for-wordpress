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
  gap: number;
  roles: Record<string, string>;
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
          <label key={role}>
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
              <option value="draft">{__("Draft only", "dusk-builder")}</option>
              <option value="off">
                {__("No builder access", "dusk-builder")}
              </option>
            </select>
          </label>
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
export function Inspector({
  row,
  change,
}: {
  row: Row;
  change: (p: Options) => void;
}) {
  const opt = row.opts ?? {};
  const fields =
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
      {row.type === "contact" && (
        <section className="db-options">
          <h3>{__("Form fields", "dusk-builder")}</h3>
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
              <button
                onClick={() =>
                  change({ fields: fields.filter((_, j) => i !== j) })
                }
              >
                {__("Remove field", "dusk-builder")}
              </button>
              {i > 0 && (
                <button
                  onClick={() => {
                    const copy = fields.slice();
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
            <option value="lift">{__("Lift on hover", "dusk-builder")}</option>
          </select>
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
export function Layers({
  frame,
  names,
  pick,
}: {
  frame: Frame;
  names: Record<Kind, string>;
  pick: (id: string) => void;
}) {
  const [query, search] = useState(""),
    [fold, set] = useState<Set<string>>(new Set()),
    [page, go] = useState(0);
  const rows = React.useMemo(() => {
    let hidden = Infinity;
    return frame.doc.rows.filter((r) => {
      if (query)
        return [names[r.type], r.text, r.opts?.name]
          .join(" ")
          .toLowerCase()
          .includes(query.toLowerCase());
      if (r.depth > hidden) return false;
      hidden = fold.has(r.id) ? r.depth : Infinity;
      return true;
    });
  }, [frame.doc, query, fold]);
  const offset = Math.min(page, Math.max(0, Math.ceil(rows.length / 60) - 1));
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
      {rows.slice(offset * 60, offset * 60 + 60).map((r) => (
        <div
          className="db-layer"
          key={r.id}
          style={{ paddingInlineStart: r.depth * 10 }}
        >
          {container(r) && !query && (
            <button
              aria-label={__("Toggle group", "dusk-builder")}
              aria-expanded={!fold.has(r.id)}
              onClick={() => {
                const copy = new Set(fold);
                if (copy.has(r.id)) copy.delete(r.id);
                else copy.add(r.id);
                set(copy);
              }}
            >
              {fold.has(r.id) ? "▸" : "▾"}
            </button>
          )}
          <button
            aria-pressed={r.id === frame.selected}
            onClick={() => pick(r.id)}
          >
            {r.opts?.name || names[r.type]} <small>{r.text.slice(0, 26)}</small>
          </button>
        </div>
      ))}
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
  const [floating, float] = useState(false),
    [folded, fold] = useState(false);
  const [box, set] = useState({ x: 0, y: 0, w: 280, h: 560 });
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
