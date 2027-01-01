import { convert } from "./migration.ts";
import {
  Dock,
  SpaceGrip,
  Design,
  Inspector,
  Library,
  Layers,
  type Policy,
  type Slot,
} from "./workspace.tsx";
import { end, padding, fragment, paste, type Options } from "./engine.ts";
import {
  create,
  container,
  command,
  bulkCommand,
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
  state: () => {
    get: (key: string) => {
      first: () => { id: number };
      toJSON: () => { id: number; caption?: string; alt?: string }[];
    };
  };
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
  canSave: boolean;
  permissions: Record<"library" | "copy" | "detach" | "versions", boolean>;
  publicPage: boolean;
  fieldKeys: string[];
  sources: Record<"sidebar" | "shortcode", string[]>;
  tokens: Omit<Policy, "roles">;
  policy: Policy | null;
  roles: Record<string, string>;
  sections: Record<
    Slot,
    { scope: string; page: number; filters?: Record<string, string> }
  > | null;
};
const React = wp.element,
  { useState, useRef, useEffect } = React,
  { __ } = wp.i18n,
  c = duskConfig;
const path = "/dusk-builder/v1/pages/" + c.id;
const names: Record<Kind, string> = {
  drawer: __("Side navigation", "dusk-builder"),
  profilelinks: __("Profile links", "dusk-builder"),
  contactlinks: __("Contact buttons", "dusk-builder"),
  contents: __("Table of contents", "dusk-builder"),
  reading: __("Reading progress", "dusk-builder"),
  social: __("Social links", "dusk-builder"),
  announcement: __("Sticky announcement", "dusk-builder"),
  tabs: __("Tabs", "dusk-builder"),
  slides: __("Text slides", "dusk-builder"),
  pricing: __("Price list", "dusk-builder"),
  playlist: __("Video playlist", "dusk-builder"),
  megamenu: __("Mega menu", "dusk-builder"),
  sidebar: __("Widget area", "dusk-builder"),
  shortcode: __("Approved shortcode", "dusk-builder"),
  portfolio: __("Post portfolio", "dusk-builder"),
  readmore: __("Read more", "dusk-builder"),
  sharelinks: __("Share this post", "dusk-builder"),
  maplink: __("Open map", "dusk-builder"),
  lottie: __("Lottie solids", "dusk-builder"),
  googlemap: __("Google Maps", "dusk-builder"),
  fbpage: __("Facebook page", "dusk-builder"),
  fbpost: __("Facebook post", "dusk-builder"),
  fbvideo: __("Facebook video", "dusk-builder"),
  fbshare: __("Share on Facebook", "dusk-builder"),
  categoryimage: __("Product category image", "dusk-builder"),
  paylink: __("Hosted payment link", "dusk-builder"),
  carousel: __("Image carousel", "dusk-builder"),
  spacer: __("Spacer", "dusk-builder"),
  stars: __("Star rating", "dusk-builder"),
  counter: __("Counter", "dusk-builder"),
  countdown: __("Countdown", "dusk-builder"),
  logo: __("Site logo", "dusk-builder"),
  archiveheading: __("Archive title", "dusk-builder"),
  archivetext: __("Archive description", "dusk-builder"),
  postnav: __("Post navigation", "dusk-builder"),
  sitemap: __("Sitemap", "dusk-builder"),
  anchor: __("Menu anchor", "dusk-builder"),
  flip: __("Flip card", "dusk-builder"),
  curve: __("Curved text", "dusk-builder"),
  markup: __("Safe HTML", "dusk-builder"),
  iconbox: __("Icon box", "dusk-builder"),
  cart: __("Shopping cart", "dusk-builder"),
  checkout: __("Checkout", "dusk-builder"),
  myaccount: __("Customer account", "dusk-builder"),
  related: __("Related products", "dusk-builder"),
  upsells: __("Upsells", "dusk-builder"),
  productexcerpt: __("Short description", "dusk-builder"),
  attributes: __("Product attributes", "dusk-builder"),
  author: __("Author", "dusk-builder"),
  excerpt: __("Excerpt", "dusk-builder"),
  featured: __("Featured image", "dusk-builder"),
  body: __("Post text", "dusk-builder"),
  results: __("Query results", "dusk-builder"),
  modal: __("Modal dialog", "dusk-builder"),
  price: __("Product price", "dusk-builder"),
  stock: __("Availability", "dusk-builder"),
  productimage: __("Product image", "dusk-builder"),
  rating: __("Product rating", "dusk-builder"),
  sku: __("SKU", "dusk-builder"),
  buy: __("Purchase button", "dusk-builder"),
  producttabs: __("Product details and reviews", "dusk-builder"),
  cartlink: __("Cart link", "dusk-builder"),
  accordion: __("Accordion", "dusk-builder"),
  testimonial: __("Testimonial", "dusk-builder"),
  notice: __("Notice", "dusk-builder"),
  table: __("Table", "dusk-builder"),
  breadcrumb: __("Breadcrumbs", "dusk-builder"),
  tags: __("Tags", "dusk-builder"),
  categories: __("Categories", "dusk-builder"),
  gallery: __("Gallery", "dusk-builder"),
  component: __("Linked layout", "dusk-builder"),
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
      { ...create("stack", ""), tone: "aurora", space: 44 },
      { ...create("site", "", 1), size: 15 },
      {
        ...create("heading", __("A space for new ideas", "dusk-builder"), 1),
        size: 62,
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
function saveFile(doc: unknown, prefix = "dusk-") {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(
    new Blob([JSON.stringify(doc)], { type: "application/json" }),
  );
  a.download = prefix + c.id + ".json";
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
const glyphs = {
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
  image:
    "M3 3h18v18H3zM3 18l6-6 4 4 3-3 5 5M10 8a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0",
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
  audio:
    "M9 17V6l10-3v12M9 17a3 3 0 1 1-6 0 3 3 0 1 1 6 0M19 15a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
  progress: "M2 8h20v8H2zM6 12h8",
  code: "M8 6l-6 6 6 6m8-12 6 6-6 6M14 4l-4 16",
  date: "M4 5h16v16H4zM4 10h16M8 3v4m8-4v4",
  nav: "M4 6h16M4 12h16M4 18h16",
  contact: "M3 5h18v14H3zM3 6l9 7 9-7",
  field: "M3 6h18v12H3zM8 10v4",
  rich: "M6 4h8a4 4 0 0 1 0 8H6h9a4 4 0 0 1 0 8H6z",
};
function Icon({ name }: { name: keyof typeof glyphs | Kind }) {
  return (
    <svg
      aria-hidden="true"
      width="19"
      height="19"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinejoin="round"
      strokeLinecap="round"
    >
      <path
        d={
          glyphs[name as keyof typeof glyphs] ??
          glyphs[
            (
              {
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
                attributes: "list",
              } as Record<string, keyof typeof glyphs>
            )[name] ?? "products"
          ]
        }
      />
    </svg>
  );
}
function Inline({
  row,
  update,
  close,
  mode,
}: {
  row: Row;
  update: (text: string) => void;
  close: () => void;
  mode: Mode;
}) {
  const ref = useRef<HTMLTextAreaElement>(null);
  React.useLayoutEffect(() => {
    const el = ref.current!;
    el.style.height = "auto";
    el.style.height = el.scrollHeight + 3 + "px";
  }, [row.text, mode]);
  return (
    <textarea
      autoFocus
      ref={ref}
      aria-label={__("Edit on canvas", "dusk-builder")}
      className={"db-inline " + row.type}
      style={{
        padding: padding(row, mode),
        fontSize: row[mode],
        textAlign: row.align,
      }}
      value={row.text}
      onChange={(e) => update(e.target.value)}
      onBlur={close}
      onKeyDown={(e) => {
        if (
          e.key === "Escape" ||
          (e.key === "Enter" && (e.ctrlKey || e.metaKey))
        )
          close();
      }}
    />
  );
}

// Keep focus on the same DOM node as selection changes.
const LeafFrame = CSS.supports("top", "anchor(bottom)")
  ? React.Fragment
  : ({ children }: React.PropsWithChildren) => (
      <div className="db-selected">{children}</div>
    );

function Sample({ r, label }: { r: Row; label: string }) {
  if (r.type === "curve")
    return (
      <svg viewBox="0 0 400 130" role="img" aria-label={label}>
        <path id={"curve-" + r.id} d="M10 110 Q200 -45 390 110" fill="none" />
        <text fill="currentColor">
          <textPath
            href={"#curve-" + r.id}
            startOffset="50%"
            textAnchor="middle"
          >
            {label}
          </textPath>
        </text>
      </svg>
    );
  if (r.type === "flip")
    return (
      <span className="db-field-preview">
        <strong>{label}</strong>
        <span>{r.extra}</span>
      </span>
    );
  if (r.type === "playlist")
    return (
      <span className="db-field-preview">
        <strong>{label}</strong>
        {r.extra
          .split("\n")
          .filter(Boolean)
          .map((line, i) => (
            <span key={i}>▷ {line.split("|")[1] || line.split("|")[0]}</span>
          ))}
      </span>
    );
  if (r.type === "contact") {
    const fields =
      r.opts?.fields ??
      r.extra
        .split("\n")
        .filter(Boolean)
        .map((label) => ({ label, kind: "text", required: false }));
    return (
      <span className="db-field-preview">
        {r.opts?.steps && (
          <small>{__("One question per step", "dusk-builder")}</small>
        )}
        <strong>{label}</strong>
        <span>{__("Email address", "dusk-builder")} *</span>
        <span className="db-input" />
        {fields.map((field, i) => (
          <span key={i}>
            {field.label}
            {field.required && " *"}
            <span className={"db-input db-input-" + field.kind}>
              {field.kind === "select" && "⌄"}
            </span>
          </span>
        ))}
        <span>{__("Message", "dusk-builder")} *</span>
        <span className="db-input db-input-textarea" />
        <span className="db-send">{__("Send message", "dusk-builder")}</span>
      </span>
    );
  }
  if (r.type === "table" || r.type === "accordion")
    return (
      <span className="db-field-preview">
        <strong>{label}</strong>
        {r.extra
          .split("\n")
          .slice(0, 30)
          .map((line, i) => {
            const [a, ...b] = line.split("|");
            return (
              <span className="db-pair" key={i}>
                <b>{a}</b>
                {r.type === "table" ? b.join("|") : "+"}
              </span>
            );
          })}
      </span>
    );
  if (r.type === "progress")
    return (
      <span className="db-field-preview">
        {label}
        <progress
          max="100"
          value={Math.min(100, Math.abs(parseInt(r.extra) || 0))}
        />
      </span>
    );
  return <span>{label}</span>;
}

const Block = React.memo(function Block({
  row: r,
  active,
  mode,
  select,
  drop,
  edit,
}: {
  row: Row;
  active: boolean;
  mode: Mode;
  select: (id: string) => void;
  edit: (id: string) => void;
  drop: (id: string, target: string, kind: string) => void;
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
        "db-block " +
        (container(r) ? "handle" : r.tone) +
        " " +
        (r.type === "button"
          ? "db-cta"
          : r.type === "notice"
            ? "db-notice"
            : r.type)
      }
      data-site={(!container(r) && r.opts?.global) || undefined}
      data-row={r.id}
      aria-pressed={active}
      draggable
      onDragStart={(e) => e.dataTransfer.setData("application/dusk", r.id)}
      onDragOver={(e) => {
        e.preventDefault();
        e.currentTarget.classList.add("db-target");
      }}
      onDragLeave={(e) => e.currentTarget.classList.remove("db-target")}
      onDrop={(e) => {
        e.preventDefault();
        e.currentTarget.classList.remove("db-target");
        e.stopPropagation();
        drop(
          e.dataTransfer.getData("application/dusk"),
          r.id,
          e.dataTransfer.getData("application/dusk-kind"),
        );
      }}
      onClick={() => select(r.id)}
      onDoubleClick={() => edit(r.id)}
      onKeyDown={(e) => {
        if (e.key === "F2") {
          e.preventDefault();
          edit(r.id);
        }
      }}
      style={{
        textAlign: r.align,
        fontSize: "min(" + r[mode] + "px,12vw)",
        padding: container(r) ? 4 : padding(r, mode),
        width: "100%",
      }}
    >
      {container(r) ? (
        <small>{names[r.type]}</small>
      ) : r.type === "rule" ? (
        <span aria-label={names.rule}>────────</span>
      ) : [
          "contact",
          "table",
          "accordion",
          "progress",
          "curve",
          "flip",
          "playlist",
        ].includes(r.type) ? (
        <Sample r={r} label={label} />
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
    product: __("Product", "dusk-builder"),
  };
  const [slots, setSlots] = useState(c.sections!),
    [message, setMessage] = useState("");
  async function assign(slot: Slot) {
    const scope = slots[slot].scope;
    if (
      !confirm(__("Change the site template for this route?", "dusk-builder"))
    )
      return;
    try {
      await wp.apiFetch({
        path: "/dusk-builder/v1/sections/" + slot,
        method: "POST",
        data: { scope, page: c.id, rev, filters: slots[slot].filters },
      });
      c.sections![slot] = {
        scope,
        filters: slots[slot].filters,
        page: scope === "off" ? 0 : c.id,
      };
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
          "Header and footer add sections. Other routes replace the theme layout. Apply again to refresh a copy.",
          "dusk-builder",
        )}
      </p>
      {(
        [
          "header",
          "footer",
          "single",
          "archive",
          "search",
          "error",
          "product",
        ] as const
      ).map((slot) => (
        <div key={slot}>
          <label>
            {slot === "header"
              ? __("Header", "dusk-builder")
              : slot === "footer"
                ? __("Footer", "dusk-builder")
                : options[slot]}{" "}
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
              {Object.entries(options)
                .filter(
                  ([v]) =>
                    ["header", "footer"].includes(slot) ||
                    v === "off" ||
                    v === slot,
                )
                .map(([v, n]) => (
                  <option key={v} value={v}>
                    {n}
                  </option>
                ))}
            </select>
          </label>
          {slots[slot].scope !== "off" && (
            <details>
              <summary>{__("Display conditions", "dusk-builder")}</summary>
              {Object.entries({
                include: __("Include post or page IDs", "dusk-builder"),
                exclude: __("Exclude post or page IDs", "dusk-builder"),
                categories: __("Category IDs", "dusk-builder"),
                tags: __("Tag IDs", "dusk-builder"),
                authors: __("Author IDs", "dusk-builder"),
                excludeAuthors: __("Exclude author IDs", "dusk-builder"),
                excludeCategories: __("Exclude category IDs", "dusk-builder"),
                excludeTags: __("Exclude tag IDs", "dusk-builder"),
              }).map(([key, title]) => (
                <label key={key}>
                  {title}
                  <input
                    dir="ltr"
                    maxLength={512}
                    placeholder="1, 23, 45"
                    value={slots[slot].filters?.[key] ?? ""}
                    onChange={(e) =>
                      setSlots({
                        ...slots,
                        [slot]: {
                          ...slots[slot],
                          filters: {
                            ...slots[slot].filters,
                            [key]: e.target.value,
                          },
                        },
                      })
                    }
                  />
                </label>
              ))}
            </details>
          )}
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
  const [demo, setDemo] = useState<Kind | null>(null);
  const [tokens, setTokens] = useState(c.tokens);
  const [menu, openMenu] = useState<{ x: number; y: number } | null>(null);
  const copied = useRef<Layout | null>(null);
  const [timeline] = useState(() => new Timeline(data.draft ?? empty));
  const [f, setFrame] = useState(timeline.current),
    { doc, selected } = f;
  const [mode, setMode] = useState<Mode>("size"),
    [appearance, setAppearance] = useState("system"),
    [query, setQuery] = useState(""),
    [status, setStatus] = useState(
      c.canSave
        ? __("Ready", "dusk-builder")
        : __("Preview without saving", "dusk-builder"),
    ),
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
  const [typing, setTyping] = useState(""),
    [focus, setFocus] = useState(false);
  const edit = React.useCallback(
    (id: string) => {
      const r = timeline.current.doc.rows.find((row) => row.id === id);
      if (
        r &&
        ["text", "heading", "quote", "button", "list"].includes(r.type)
      ) {
        select(id);
        setTyping(id);
      }
    },
    [timeline],
  );
  const index = React.useMemo(
    () => new Map(doc.rows.map((r, i) => [r.id, i])),
    [doc.rows],
  );
  const row = doc.rows[index.get(selected) ?? -1];
  async function freezeComponent() {
    if (
      !row ||
      row.type !== "component" ||
      !/^[1-9]\d*$/.test(row.extra) ||
      Number(row.extra) === c.id
    )
      return;
    try {
      const data = await wp.apiFetch<{ version: string }>({
        path: "/dusk-builder/v1/components/" + row.extra + "/versions",
        method: "POST",
      });
      if (timeline.current === f) option({ revisionKey: data.version });
    } catch {
      setStatus(
        __(
          "Could not pin this layout. Check publishing rights and the public source.",
          "dusk-builder",
        ),
      );
    }
  }
  async function localizeComponent() {
    if (
      !row ||
      row.type !== "component" ||
      !/^\d+$/.test(row.extra) ||
      Number(row.extra) === c.id
    )
      return;
    try {
      const source = await wp.apiFetch<Layout>({
        path:
          "/dusk-builder/v1/components/" +
          row.extra +
          (row.opts?.revisionKey ? "?version=" + row.opts.revisionKey : ""),
      });
      if (timeline.current !== f) return;
      const next = paste(f, source);
      if (next === f) throw Error();
      commit({
        ...next,
        doc: {
          ...next.doc,
          rows: next.doc.rows.filter((r) => r.id !== row.id),
        },
      });
    } catch {
      setStatus(
        __(
          "Cannot copy this component. Check source permissions and layout limits.",
          "dusk-builder",
        ),
      );
    }
  }
  function option(o: Options) {
    patch({ opts: { ...row?.opts, ...o } });
  }
  function space(n: number) {
    if (mode === "size") patch({ space: n });
    else option(mode === "tablet" ? { tabletSpace: n } : { phoneSpace: n });
  }
  function act(key: string) {
    const frame = timeline.current;
    if (key === "copy") copied.current = fragment(frame);
    else if (key === "paste") {
      if (copied.current) commit(paste(frame, copied.current));
    } else commit(command(frame, key as Action));
    openMenu(null);
  }
  function context(e: React.MouseEvent) {
    const button = (e.target as HTMLElement).closest<HTMLElement>("[data-row]");
    if (!button?.dataset.row) return;
    e.preventDefault();
    select(button.dataset.row);
    openMenu({
      x: Math.min(innerWidth - 190, e.clientX),
      y: Math.max(0, Math.min(innerHeight - 354, e.clientY)),
    });
  }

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
    (id: string, target: string, kind: string) => {
      if (kinds.includes(kind as Kind)) {
        const frame = timeline.current;
        const index = frame.doc.rows.findIndex((r) => r.id === target);
        const k = kind as Kind;
        if (index === -1 || container(frame.doc.rows[index]))
          commit(insert({ ...frame, selected: target }, create(k, names[k])));
        else if (frame.doc.rows.length < 3000) {
          const rows = frame.doc.rows.slice(),
            item = create(k, names[k], rows[index].depth);
          rows.splice(index, 0, item);
          commit({ doc: { ...frame.doc, rows }, selected: item.id });
        }
        setPanel("edit");
        return;
      }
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
    if (!c.canSave || working.current || blocked.current) return;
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
          : (error as { data?: { status: number } })?.data?.status === 422
            ? __(
                "Use one top-level slot on its assigned WooCommerce page. Keep the original store content.",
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
    if (
      !c.canSave ||
      saved.current === doc ||
      blocked.current ||
      working.current
    )
      return;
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
      if (e.key === "Escape") {
        openMenu(null);
        if (!modal.current?.open) setFocus(false);
      }
      if (
        modal.current?.open ||
        e.target instanceof HTMLSelectElement ||
        e.target instanceof HTMLTextAreaElement ||
        e.target instanceof HTMLInputElement
      )
        return;
      if (
        e.target instanceof HTMLElement &&
        e.target.closest(".db-work,.db-layer")
      ) {
        const key = e.key.toLowerCase(),
          shortcut =
            e.ctrlKey || e.metaKey
              ? (
                  { d: "duplicate", c: "copy", v: "paste" } as Record<
                    string,
                    string
                  >
                )[key]
              : e.altKey
                ? (
                    {
                      arrowup: "up",
                      arrowdown: "down",
                      arrowleft: "out",
                      arrowright: "in",
                    } as Record<string, string>
                  )[key]
                : key === "delete"
                  ? "delete"
                  : "";
        if (shortcut) {
          e.preventDefault();
          act(shortcut);
          return;
        }
      }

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
  const [review, setReview] = useState<ReturnType<typeof convert> | null>(null);
  useEffect(() => setReview(null), [f]);
  function assign(id: string) {
    if (!wp.media || !review) return;
    const frame = wp.media({ library: { type: "image" }, multiple: false });
    frame.on("select", () => {
      const extra = String(frame.state().get("selection").first().id);
      setReview((current) =>
        current === review
          ? {
              ...review,
              doc: {
                ...review.doc,
                rows: review.doc.rows.map((r) =>
                  r.id === id ? { ...r, extra } : r,
                ),
              },
            }
          : current,
      );
    });
    frame.open();
  }
  async function load(file: File, converted = false) {
    if (!converted) setReview(null);
    const original = timeline.current;
    try {
      if (file.size > 1000000) throw Error();
      const parsed: Layout = JSON.parse(await file.text());
      if (!("rows" in parsed)) {
        const result = convert(parsed, original.doc.accent);
        if (original === timeline.current) setReview(result);
        return;
      }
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
    const multiple = ["gallery", "carousel", "playlist"].includes(row.type);
    const frame = wp.media({
      library: {
        type: row.type === "playlist" ? "video" : multiple ? "image" : row.type,
      },
      multiple,
    });
    frame.on("select", () => {
      if (timeline.current !== f) return;
      const selection = frame.state().get("selection");
      if (!multiple) return patch({ extra: String(selection.first().id) });
      const photos = selection.toJSON();
      if (row.type === "playlist" && photos.length > 20)
        return setStatus(__("Select up to 20 videos.", "dusk-builder"));
      if (photos.length > (row.type === "gallery" ? 10 : 20))
        return setStatus(
          __(
            "Too many images. Select up to 10 for galleries or 20 for carousels.",
            "dusk-builder",
          ),
        );
      const extra =
        row.type === "gallery"
          ? photos.map((p) => p.id).join(",")
          : photos
              .map(
                (p) =>
                  p.id +
                  "|" +
                  (p.caption || p.alt || "").replace(/[\n\r]/g, " "),
              )
              .join("\n");
      if (new TextEncoder().encode(extra).length > 8192)
        return setStatus(
          row.type === "playlist"
            ? __("Shorten the video captions.", "dusk-builder")
            : __("Shorten the image captions.", "dusk-builder"),
        );
      patch({ extra });
    });
    frame.open();
  }
  const views = {
    add: __("Elements", "dusk-builder"),
    layers: __("Outline", "dusk-builder"),
    edit: __("Settings", "dusk-builder"),
    files: __("Library", "dusk-builder"),
  };

  const ranges = React.useMemo(() => {
    const list: { start: number; stop: number }[] = [];
    for (let i = 0; i < doc.rows.length;) {
      const stop = end(doc.rows, i);
      list.push({ start: i, stop });
      i = stop;
    }
    return list;
  }, [doc.rows]);
  const cache = useRef(
    new Map<
      number,
      {
        selected: string;
        mode: Mode;
        typing: string;
        doc: Layout;
        tree: React.ReactNode;
      }
    >(),
  );
  const selectedIndex = index.get(selected) ?? -1;
  let cursor = 0;
  function roots() {
    const next = new Map<
      number,
      {
        selected: string;
        mode: Mode;
        typing: string;
        doc: Layout;
        tree: React.ReactNode;
      }
    >();
    const result = ranges.map(({ start, stop }) => {
      const active =
        selectedIndex >= start && selectedIndex < stop ? selected : "";
      const prev = cache.current.get(start);
      if (
        prev &&
        prev.doc === doc &&
        prev.mode === mode &&
        prev.selected === active &&
        prev.typing === typing &&
        active === ""
      ) {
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
  function canvas(depth: number, limit = doc.rows.length): React.ReactNode[] {
    const output: React.ReactNode[] = [];
    while (cursor < limit && doc.rows[cursor].depth === depth) {
      const r = doc.rows[cursor++];
      const item =
        typing === r.id && selected === r.id ? (
          <Inline
            key={r.id}
            row={r}
            mode={mode}
            update={(text) => patch({ text })}
            close={() => setTyping("")}
          />
        ) : (
          <Block
            key={r.id}
            row={r}
            active={selected === r.id}
            mode={mode}
            select={select}
            drop={drop}
            edit={edit}
          />
        );
      output.push(
        container(r) ? (
          <div
            key={r.id}
            className={
              "db-group " + r.tone + (selected === r.id ? " chosen" : "")
            }
            style={{ padding: padding(r, mode) }}
            data-site={r.opts?.global || undefined}
          >
            {item}
            {selected === r.id && (
              <SpaceGrip value={padding(r, mode)} apply={space} />
            )}
            <div
              className={"db-children " + r.type}
              style={
                r.type === "grid" && r.opts?.columns
                  ? {
                      display: "grid",
                      gridTemplateColumns:
                        "repeat(" +
                        (mode === "phone"
                          ? (r.opts.phoneColumns ?? 1)
                          : mode === "tablet"
                            ? (r.opts.tabletColumns ?? 2)
                            : r.opts.columns) +
                        ",minmax(0,1fr))",
                    }
                  : undefined
              }
              onDragOver={(e) => {
                if (e.currentTarget === e.target) e.preventDefault();
              }}
              onDrop={(e) => {
                e.preventDefault();
                e.stopPropagation();
                drop(
                  e.dataTransfer.getData("application/dusk"),
                  r.id,
                  e.dataTransfer.getData("application/dusk-kind"),
                );
              }}
            >
              {canvas(depth + 1)}
            </div>
          </div>
        ) : (
          <LeafFrame key={r.id}>
            {item}
            {selected === r.id && !typing && (
              <SpaceGrip value={padding(r, mode)} apply={space} />
            )}
          </LeafFrame>
        ),
      );
    }
    return output;
  }
  return (
    <div
      className={"db-app " + appearance + (focus ? " db-focus" : "")}
      onPointerDown={(e) => {
        if (menu && !(e.target as HTMLElement).closest(".db-context"))
          openMenu(null);
      }}
      style={
        {
          "--site": tokens.color,
          "--db-font": tokens.font ?? "inherit",
          "--radius": tokens.radius + "px",
          "--gap": tokens.gap + "px",
        } as React.CSSProperties
      }
    >
      {menu && (
        <div
          className="db-context"
          role="group"
          aria-label={__("Element actions", "dusk-builder")}
          style={{ top: menu.y, left: menu.x }}
        >
          {Object.entries({
            ...labels,
            copy: __("Copy", "dusk-builder"),
            paste: __("Paste", "dusk-builder"),
          }).map(([k, label], i) => (
            <button
              autoFocus={!i}
              key={k}
              disabled={k === "paste" && !copied.current}
              onClick={() => act(k)}
            >
              {label}
            </button>
          ))}
        </div>
      )}
      <header role="group" aria-label="DUSK Builder">
        <a href={c.home} aria-label={__("Pages", "dusk-builder")}>
          <img width="34" height="34" alt="" src={c.logo} />
        </a>
        <strong>DUSK Builder</strong>
        <span className="db-docname">{c.title}</span>
        <button
          className="db-tool undo"
          title={__("Undo", "dusk-builder")}
          aria-label={__("Undo", "dusk-builder")}
          disabled={!timeline.past.length}
          onClick={() => travel()}
        >
          <Icon name="undo" />
          <span>{__("Undo", "dusk-builder")}</span>
        </button>
        <button
          className="db-tool redo"
          title={__("Redo", "dusk-builder")}
          aria-label={__("Redo", "dusk-builder")}
          disabled={!timeline.future.length}
          onClick={() => travel(true)}
        >
          <Icon name="redo" />
          <span>{__("Redo", "dusk-builder")}</span>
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
        <button
          className="db-tool eye"
          title={__("Preview", "dusk-builder")}
          aria-label={__("Preview", "dusk-builder")}
          onClick={show}
        >
          <Icon name="eye" />
          <span>{__("Preview", "dusk-builder")}</span>
        </button>
        <button
          className="db-tool save"
          title={__("Save draft", "dusk-builder")}
          aria-label={__("Save draft", "dusk-builder")}
          disabled={!c.canSave || busy || blocked.current}
          onClick={() => send("draft")}
        >
          <Icon name="save" />
          <span>{__("Save draft", "dusk-builder")}</span>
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
        <span className="db-breadcrumb">
          {c.title}{" "}
          {row && (
            <>
              {" "}
              / <strong>{names[row.type]}</strong>
            </>
          )}
        </span>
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
        <Dock side="left" name={__("Elements", "dusk-builder")} panel={panel}>
          <div className="db-switch">
            {(["add", "layers", "files"] as const).map((v) => (
              <button
                key={v}
                aria-pressed={v === (panel === "edit" ? "add" : panel)}
                onClick={() => setPanel(v)}
              >
                <Icon name={v} />
                {views[v]}
              </button>
            ))}
          </div>
          {panel === "files" ? (
            <>
              {c.permissions.library && <Library frame={f} commit={commit} />}
              {c.policy && (
                <Design
                  initial={c.policy}
                  roles={c.roles}
                  updated={(p) => {
                    c.policy = p;
                    setTokens(p);
                  }}
                />
              )}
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
              {(
                [
                  "journal",
                  "store",
                  "support",
                  "atelier",
                  "retail",
                  "payment",
                ] as const
              ).map((type) => (
                <button
                  key={type}
                  onClick={() => {
                    if (
                      doc.rows.length &&
                      !confirm(
                        __(
                          "Replace the draft with this layout?",
                          "dusk-builder",
                        ),
                      )
                    )
                      return;
                    const top = create("stack", "");
                    const make = (k: Kind, d = 1) => create(k, names[k], d);
                    const groups = {
                      journal: [
                        make("site"),
                        make("title"),
                        make("date"),
                        make("featured"),
                        make("body"),
                        make("tags"),
                      ],
                      store: [
                        make("productimage"),
                        make("title"),
                        make("price"),
                        make("stock"),
                        make("buy"),
                        make("producttabs"),
                      ],
                      support: [make("heading"), make("contact")],
                      atelier: [
                        {
                          ...make("heading"),
                          text: __("Objects in light", "dusk-builder"),
                          size: 64,
                          opts: { motion: "rise" as const },
                        },
                        {
                          ...make("text"),
                          text: __("Independent design studio", "dusk-builder"),
                        },
                        { ...make("grid"), tone: "tint" as const },
                        {
                          ...create(
                            "counter",
                            __("Projects", "dusk-builder"),
                            2,
                          ),
                          extra: "128",
                        },
                        {
                          ...create("counter", __("Cities", "dusk-builder"), 2),
                          extra: "14",
                        },
                        {
                          ...make("pricing"),
                          extra: __("Consultation | 60 min", "dusk-builder"),
                        },
                      ],
                      retail: [
                        {
                          ...make("heading"),
                          text: __("The seasonal edit", "dusk-builder"),
                          size: 58,
                        },
                        make("products"),
                        make("cartlink"),
                      ],
                      payment: [
                        {
                          ...make("heading"),
                          text: __("Review your order", "dusk-builder"),
                        },
                        {
                          ...make("checkout", 0),
                          opts: { checkout: "split" as const },
                        },
                      ],
                    };
                    replace({
                      ...empty,
                      rows: [
                        {
                          ...top,
                          tone:
                            type === "atelier"
                              ? "aurora"
                              : type === "retail"
                                ? "ink"
                                : type === "support" || type === "payment"
                                  ? "tint"
                                  : "plain",
                          space: 36,
                        },
                        ...groups[type],
                      ],
                    });
                  }}
                >
                  {type === "journal"
                    ? __("Article layout", "dusk-builder")
                    : type === "store"
                      ? __("Product layout", "dusk-builder")
                      : type === "atelier"
                        ? __("Studio portfolio", "dusk-builder")
                        : type === "retail"
                          ? __("Seasonal collection", "dusk-builder")
                          : type === "payment"
                            ? __("Checkout layout", "dusk-builder")
                            : __("Contact layout", "dusk-builder")}
                </button>
              ))}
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
              {review && (
                <section aria-live="polite">
                  <h3>{__("Migration review", "dusk-builder")}</h3>
                  <p>
                    {__(
                      "Structure, plain text, buttons, reassigned images, logical alignment and supported pixel sizes transfer. Other styles, actions and dynamic content are omitted.",
                      "dusk-builder",
                    )}
                  </p>
                  <details>
                    <summary>
                      {__("Imported rows", "dusk-builder")} (
                      {review.doc.rows.length})
                    </summary>
                    <ol>
                      {review.doc.rows.map((r) => (
                        <li key={r.id}>
                          {r.type} {r.text.slice(0, 100)}{" "}
                          {r.type === "button" && r.extra}
                        </li>
                      ))}
                    </ol>
                  </details>
                  <p>
                    {__("Skipped widgets", "dusk-builder")} (
                    {review.skipped.length})
                  </p>
                  {review.skipped.map((item) => (
                    <div key={item.path}>
                      {item.source} · {item.kind} ·{" "}
                      {
                        {
                          unsupported: __("Unsupported widget", "dusk-builder"),
                          link: __("Invalid destination", "dusk-builder"),
                          empty: __("Missing text", "dusk-builder"),
                          dynamic: __("Dynamic binding", "dusk-builder"),
                        }[item.reason]
                      }
                    </div>
                  ))}
                  <button
                    onClick={() =>
                      saveFile(
                        {
                          version: 1,
                          mapped: review.mapped,
                          skipped: review.skipped,
                        },
                        "dusk-review-",
                      )
                    }
                  >
                    {__("Download migration report", "dusk-builder")}
                  </button>
                  {review.images.map(({ id, label }) => (
                    <button key={id} onClick={() => assign(id)}>
                      {__("Assign local image", "dusk-builder")} {label}{" "}
                      {review.doc.rows.find((r) => r.id === id)?.extra}
                    </button>
                  ))}
                  <button
                    disabled={
                      !review.doc.rows.length ||
                      review.doc.rows.some(
                        (r) => r.type === "image" && !r.extra,
                      )
                    }
                    onClick={() =>
                      load(
                        new File([JSON.stringify(review.doc)], "layout.json"),
                        true,
                      )
                    }
                  >
                    {__("Use converted layout", "dusk-builder")}
                  </button>
                  <button onClick={() => setReview(null)}>
                    {__("Cancel", "dusk-builder")}
                  </button>
                </section>
              )}
              <h2>{__("Previous layouts", "dusk-builder")}</h2>
              {history.map((item, i) => (
                <button key={i} onClick={() => replace(item.doc)}>
                  {new Date(item.time * 1000).toLocaleString(
                    document.documentElement.lang,
                  )}
                </button>
              ))}
              {attached && c.publish && c.permissions.detach && (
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
            <Layers
              frame={f}
              names={names}
              bulk={(ids, action) => {
                const next = bulkCommand(timeline.current, ids, action);
                commit(next);
                return next;
              }}
              pick={(id) => {
                timeline.current = { ...timeline.current, selected: id };
                setFrame(timeline.current);
                requestAnimationFrame(() =>
                  document
                    .querySelector('[data-row="' + id + '"]')
                    ?.scrollIntoView({ block: "center" }),
                );
              }}
            />
          ) : (
            <>
              <input
                type="search"
                aria-label={__("Find an element", "dusk-builder")}
                placeholder={__("Find an element", "dusk-builder")}
                value={query}
                onChange={(e) => setQuery(e.target.value)}
              />
              {(
                [
                  [__("Layout", "dusk-builder"), ["stack", "grid"]],
                  [
                    __("Content", "dusk-builder"),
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
                      "gallery",
                    ],
                  ],
                  [
                    __("Interactive", "dusk-builder"),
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
                      "iconbox",
                    ],
                  ],
                  [
                    __("Dynamic", "dusk-builder"),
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
                      "component",
                    ],
                  ],
                  [
                    __("Commerce", "dusk-builder"),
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
                      "attributes",
                    ],
                  ],
                ] as [string, Kind[]][]
              ).map(([name, group]) => {
                const items = group.filter((k) =>
                  names[k].toLowerCase().includes(query.toLowerCase()),
                );
                return items.length ? (
                  <section className="db-category" key={name}>
                    <h3>{name}</h3>
                    <div className="db-palette">
                      {items.map((k) => (
                        <button
                          key={k}
                          onMouseEnter={() => setDemo(k)}
                          onMouseLeave={() => setDemo(null)}
                          onFocus={() => setDemo(k)}
                          onBlur={() => setDemo(null)}
                          draggable
                          onDragStart={(e) =>
                            e.dataTransfer.setData("application/dusk-kind", k)
                          }
                          disabled={doc.rows.length >= 3000}
                          onClick={() => {
                            setDemo(null);
                            commit(insert(f, create(k, names[k])));
                            setPanel("edit");
                          }}
                        >
                          <Icon name={k} />
                          {names[k]}
                        </button>
                      ))}
                    </div>
                  </section>
                ) : null;
              })}
            </>
          )}
        </Dock>
        <section className="db-work" onContextMenu={context}>
          {demo && (
            <div className="db-demo" aria-hidden="true">
              <div className={"db-sample sample-" + demo}>
                {demo === "grid" ? (
                  <>
                    <i />
                    <i />
                  </>
                ) : demo === "stack" ? (
                  <>
                    <i />
                    <i />
                    <i />
                  </>
                ) : demo === "heading" ? (
                  <strong>Aa</strong>
                ) : demo === "text" || demo === "list" || demo === "body" ? (
                  <>
                    <i />
                    <i />
                    <i />
                  </>
                ) : demo === "button" ? (
                  <b>{names.button}</b>
                ) : demo === "contact" ? (
                  <>
                    <i />
                    <i />
                    <b>{names.contact}</b>
                  </>
                ) : demo === "progress" ? (
                  <progress value={65} max={100} />
                ) : (
                  <Icon name={demo} />
                )}
              </div>
              {names[demo]}
            </div>
          )}
          <div className="db-canvas-tools">
            <div className="db-devices">
              {(Object.keys(modes) as Mode[]).map((k) => (
                <button
                  key={k}
                  title={modes[k]}
                  aria-label={modes[k]}
                  aria-pressed={mode === k}
                  onClick={() => setMode(k)}
                >
                  <Icon name={k} />
                  <span>{modes[k]}</span>
                </button>
              ))}
            </div>
            <button
              title={__("Focus mode", "dusk-builder")}
              aria-label={__("Focus mode", "dusk-builder")}
              aria-pressed={focus}
              onClick={() => setFocus(!focus)}
            >
              <Icon name="focus" />
            </button>
          </div>
          <div
            className={"db-paper " + mode}
            onDragOver={(e) => {
              if (e.dataTransfer.types.includes("application/dusk-kind"))
                e.preventDefault();
            }}
            onDrop={(e) => {
              e.preventDefault();
              drop("", "", e.dataTransfer.getData("application/dusk-kind"));
            }}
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
            {roots()}
          </div>
        </section>
        <Dock side="right" name={__("Settings", "dusk-builder")} panel={panel}>
          <h2>
            <Icon name={row?.type ?? "edit"} />
            {row ? names[row.type] : __("Design", "dusk-builder")}
          </h2>
          {row && (
            <>
              <div className="db-actions">
                {(Object.keys(labels) as (keyof typeof labels)[]).map((k) => (
                  <button
                    key={k}
                    aria-label={labels[k]}
                    title={labels[k]}
                    onClick={() => commit(command(f, k))}
                  >
                    <Icon name={k} />
                  </button>
                ))}
              </div>
              {["text", "heading", "quote", "button", "list"].includes(
                row.type,
              ) && (
                <button
                  className="db-edit-now"
                  onClick={() => {
                    edit(row.id);
                    requestAnimationFrame(() =>
                      document
                        .querySelector(".db-inline")
                        ?.scrollIntoView({ block: "nearest" }),
                    );
                  }}
                >
                  {__("Edit on canvas", "dusk-builder")}
                </button>
              )}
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
                "gallery",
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
              {[
                "image",
                "video",
                "audio",
                "gallery",
                "carousel",
                "playlist",
              ].includes(row.type) &&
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
                "buy",
              ].includes(row.type) && (
                <label>
                  {row.type === "component" ? (
                    __(
                      "Public source page ID (up to 150 elements, no nested layouts, results or forms)",
                      "dusk-builder",
                    )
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
                      "buy",
                    ].includes(row.type) ? (
                    __("Product ID (empty for current product)", "dusk-builder")
                  ) : [
                      "drawer",
                      "profilelinks",
                      "contactlinks",
                      "social",
                      "announcement",
                    ].includes(row.type) ? (
                    <>
                      {__(
                        "Label | destination, one per line (up to 12)",
                        "dusk-builder",
                      )}
                      {row.type === "contactlinks" && (
                        <small>
                          {__(
                            "Contact links also accept tel: and mailto:",
                            "dusk-builder",
                          )}
                        </small>
                      )}
                    </>
                  ) : row.type === "playlist" ? (
                    __(
                      "Video ID | caption, one per line (up to 20)",
                      "dusk-builder",
                    )
                  ) : row.type === "flip" ? (
                    __("Back of card", "dusk-builder")
                  ) : row.type === "megamenu" ? (
                    __(
                      "Group | label | destination, one per line (up to 12)",
                      "dusk-builder",
                    )
                  ) : row.type === "readmore" ? (
                    __(
                      "Additional text or post:ID for a public entry",
                      "dusk-builder",
                    )
                  ) : row.type === "lottie" ? (
                    __(
                      "Local Lottie JSON (solid layers, linear or hold keys)",
                      "dusk-builder",
                    )
                  ) : row.type === "googlemap" ? (
                    __("Google Maps embed URL (src only)", "dusk-builder")
                  ) : ["fbpage", "fbpost", "fbvideo"].includes(row.type) ? (
                    __(
                      "Public Facebook URL without tracking parameters",
                      "dusk-builder",
                    )
                  ) : row.type === "maplink" ? (
                    __("Address for OpenStreetMap", "dusk-builder")
                  ) : row.type === "categoryimage" ? (
                    __("Product category ID", "dusk-builder")
                  ) : row.type === "paylink" ? (
                    __(
                      "HTTPS payment link from Stripe or PayPal",
                      "dusk-builder",
                    )
                  ) : row.type === "carousel" ? (
                    __("Image ID | caption, one per line", "dusk-builder")
                  ) : row.type === "countdown" ? (
                    __("Site time (YYYY-MM-DD HH:mm)", "dusk-builder")
                  ) : row.type === "anchor" ? (
                    __("Anchor suffix for #db-anchor-", "dusk-builder")
                  ) : row.type === "stars" ? (
                    __("Stars (0–5)", "dusk-builder")
                  ) : row.type === "spacer" ? (
                    __("Height in pixels (0–500)", "dusk-builder")
                  ) : row.type === "counter" ? (
                    __("Target number", "dusk-builder")
                  ) : row.type === "iconbox" ? (
                    __("Symbol", "dusk-builder")
                  ) : row.type === "gallery" ? (
                    __("Image IDs separated by commas", "dusk-builder")
                  ) : [
                      "accordion",
                      "table",
                      "slides",
                      "pricing",
                      "tabs",
                    ].includes(row.type) ? (
                    __("One pair per line, separated by |", "dusk-builder")
                  ) : row.type === "contact" ? (
                    __(
                      "Optional questions, one per line (up to six)",
                      "dusk-builder",
                    )
                  ) : row.type === "field" ? (
                    __("Public key allowed by the site", "dusk-builder")
                  ) : row.type === "button" ? (
                    __("Link (HTTPS or /path)", "dusk-builder")
                  ) : row.type === "posts" ||
                    row.type === "portfolio" ||
                    row.type === "products" ? (
                    __("Category slug", "dusk-builder")
                  ) : row.type === "progress" ? (
                    __("Percentage", "dusk-builder")
                  ) : (
                    __("Details", "dusk-builder")
                  )}
                  {row.type === "field" ? (
                    <>
                      <input
                        type="text"
                        list="db-public-keys"
                        value={row.extra}
                        onChange={(e) => patch({ extra: e.target.value })}
                      />
                      <datalist id="db-public-keys">
                        {c.fieldKeys.map((key) => (
                          <option key={key} value={key} />
                        ))}
                      </datalist>
                    </>
                  ) : (
                    <textarea
                      value={row.extra}
                      onChange={(e) =>
                        patch(
                          row.type === "component"
                            ? {
                                extra: e.target.value,
                                opts: { ...row.opts, revisionKey: "" },
                              }
                            : { extra: e.target.value },
                        )
                      }
                    />
                  )}
                </label>
              )}
              {row.type === "component" && (
                <section className="db-options">
                  {row.opts?.revisionKey && (
                    <p>
                      {__("Pinned version", "dusk-builder")} ·{" "}
                      <code>{row.opts.revisionKey.slice(0, 12)}</code>
                    </p>
                  )}
                  {c.publish && c.permissions.versions && (
                    <button
                      disabled={
                        !/^[1-9]\d*$/.test(row.extra) ||
                        Number(row.extra) === c.id
                      }
                      onClick={freezeComponent}
                    >
                      {row.opts?.revisionKey
                        ? __("Update pinned version", "dusk-builder")
                        : __("Pin published version", "dusk-builder")}
                    </button>
                  )}
                  {row.opts?.revisionKey && (
                    <button onClick={() => option({ revisionKey: "" })}>
                      {__("Follow live changes", "dusk-builder")}
                    </button>
                  )}
                  {c.permissions.copy && (
                    <button onClick={localizeComponent}>
                      {__("Detach as editable copy", "dusk-builder")}
                    </button>
                  )}
                </section>
              )}
              {(row.type === "sidebar" || row.type === "shortcode") && (
                <label>
                  {names[row.type]}
                  <select
                    value={row.extra}
                    onChange={(e) => patch({ extra: e.target.value })}
                  >
                    <option value="">
                      {__("Select a public source", "dusk-builder")}
                    </option>
                    {c.sources[row.type].map((key) => (
                      <option key={key} value={key}>
                        {key}
                      </option>
                    ))}
                  </select>
                  {!c.sources[row.type].includes(row.extra) && (
                    <small>
                      {__(
                        "Only sources approved by this site can be displayed.",
                        "dusk-builder",
                      )}
                    </small>
                  )}
                </label>
              )}
              <Inspector row={row} change={option} />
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
                {__("Padding", "dusk-builder")} · {modes[mode]} ·{" "}
                {padding(row, mode)}
                <input
                  type="range"
                  min="0"
                  max="128"
                  value={padding(row, mode)}
                  onChange={(e) => space(Number(e.target.value))}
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
                  <option value="aurora">{__("Aurora", "dusk-builder")}</option>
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
        </Dock>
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
