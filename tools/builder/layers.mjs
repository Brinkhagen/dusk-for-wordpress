import { chromium } from "playwright";
import assert from "node:assert/strict";
import { create } from "./engine.ts";

const { BASE, PAGE, LOGIN, PASS, CHROME, OUT } = process.env;
if (
  !/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE) ||
  !PAGE ||
  !LOGIN ||
  !PASS ||
  !OUT
)
  throw Error("Use a disposable local WordPress fixture.");
const browser = await chromium.launch({ executablePath: CHROME });
const ctx = await browser.newContext({
  viewport: { width: 1440, height: 900 },
});
await ctx.route("**/*", (route) =>
  route
    .request()
    .url()
    .startsWith(BASE + "/")
    ? route.continue()
    : route.abort(),
);
const page = await ctx.newPage();
page.on("dialog", (d) => d.accept());
const errors = [];
page.on("pageerror", (e) => errors.push(e.message));
const path = "/dusk-builder/v1/pages/" + PAGE;
const editor = BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE;
const root = page.locator("#dusk-root");
const row = (id) => root.locator('[data-layer-id="' + id + '"]');
const layers = root.getByRole("tree", { name: "Outline" });
const btn = (label) =>
  root
    .getByRole("button", { name: label, exact: true })
    .filter({ visible: true })
    .first();
const tool = (label) =>
  root
    .locator(".db-layer-tools")
    .getByRole("button", { name: label, exact: true });
const model = (kind, id, text, depth = 0) => ({
  ...create(kind, text, depth),
  id,
});
const fixture = [
  model("stack", "group", "Group"),
  model("heading", "first", "Layer alpha", 1),
  model("text", "second", "Layer beta", 1),
  model("heading", "third", "Layer gamma"),
  model("text", "fourth", "Layer delta"),
];
async function seed(rows) {
  await page.evaluate(
    async ({ path, rows }) => {
      const current = await wp.apiFetch({ path });
      return wp.apiFetch({
        path,
        method: "POST",
        data: {
          op: "draft",
          rev: current.rev,
          doc: { version: 1, accent: "#654321", rows },
        },
      });
    },
    { path, rows },
  );
  await page.reload();
  await root.locator(".db-app").waitFor();
  await btn("Outline").click();
  await layers.waitFor();
}
async function checkSelection(ids) {
  const actual = await layers
    .locator('[aria-selected="true"]')
    .evaluateAll((nodes) => nodes.map((n) => n.dataset.layerId));
  assert.deepEqual(actual, ids);
}
async function focusIs(id) {
  await page.waitForFunction(
    (id) => document.activeElement?.dataset.layerId === id,
    id,
  );
}
async function save() {
  await btn("Save draft").click();
  await root.getByText("Draft saved", { exact: true }).waitFor();
  return page.evaluate(
    async (path) => (await wp.apiFetch({ path })).draft.rows,
    path,
  );
}
try {
  await page.goto(BASE + "/wp-login.php");
  await page.fill("#user_login", LOGIN);
  await page.fill("#user_pass", PASS);
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  await page.goto(editor);
  await root.locator(".db-app").waitFor();
  await seed(fixture);
  await row("group").click();
  await row("group").press("ArrowLeft");
  assert.equal(await layers.getByRole("treeitem").count(), 3);
  assert.equal(await row("group").getAttribute("aria-expanded"), "false");
  await row("group").press("ArrowRight");
  assert.equal(await layers.getByRole("treeitem").count(), 5);
  await row("group").press("ArrowRight");
  await focusIs("first");
  await row("first").press("ArrowLeft");
  await focusIs("group");
  await row("first").click();
  await row("third").click({ modifiers: ["Control"] });
  await checkSelection(["first", "third"]);
  await row("third").press("Control+Space");
  await checkSelection(["first"]);
  await row("first").click();
  await row("first").press("Shift+ArrowDown");
  await focusIs("second");
  await checkSelection(["first", "second"]);
  assert.equal(await layers.locator('[tabindex="0"]').count(), 1);
  await tool("Duplicate").click();
  let stored = await save();
  assert.equal(stored.length, 7);
  assert.deepEqual(
    stored.map((r) => r.depth),
    [0, 1, 1, 1, 1, 0, 0],
  );
  assert.equal(new Set(stored.map((r) => r.id)).size, 7);
  await btn("Undo").click();
  stored = await save();
  assert.deepEqual(stored, fixture);
  // A selected container and its child count as a single subtree.
  await row("group").click();
  await row("first").click({ modifiers: ["Control"] });
  await row("third").click({ modifiers: ["Control"] });
  await row("third").press("Control+d");
  await page.waitForFunction(
    () =>
      document.activeElement?.dataset.layerId &&
      document.activeElement.dataset.layerId !== "third",
  );
  stored = await save();
  assert.equal(stored.length, 9);
  assert.equal(stored.filter((r) => r.text === "Layer alpha").length, 2);
  assert.equal(stored.filter((r) => r.text === "Layer gamma").length, 2);
  await btn("Apply layout").click();
  await root.getByText("Layout applied", { exact: true }).waitFor();
  const guest = await browser.newContext();
  await guest.route("**/*", (route) =>
    route
      .request()
      .url()
      .startsWith(BASE + "/")
      ? route.continue()
      : route.abort(),
  );
  assert.equal(
    (await guest.request.get(BASE + "/?rest_route=" + path)).status(),
    401,
  );
  const publicPage = await guest.newPage();
  await publicPage.goto(BASE + "/?page_id=" + PAGE);
  assert.equal(
    await publicPage.getByText("Layer alpha", { exact: true }).count(),
    2,
  );
  assert.equal(
    await publicPage.getByText("Layer gamma", { exact: true }).count(),
    2,
  );
  await guest.close();
  const rejection = await page.evaluate(async (path) => {
    const before = await wp.apiFetch({ path });
    const invalid = {
      ...before.draft,
      rows: [before.draft.rows[0], before.draft.rows[0]],
    };
    let status;
    try {
      await wp.apiFetch({
        path,
        method: "POST",
        data: { op: "draft", rev: before.rev, doc: invalid },
      });
    } catch (error) {
      status = error.data.status;
    }
    const after = await wp.apiFetch({ path });
    return {
      status,
      unchanged:
        before.rev === after.rev &&
        JSON.stringify(before.draft) === JSON.stringify(after.draft),
    };
  }, path);
  assert.deepEqual(rejection, { status: 400, unchanged: true });
  await row("group").click();
  await row("third").click({ modifiers: ["Control"] });
  await row("third").press("Delete");
  stored = await save();
  assert.equal(stored.length, 5);
  assert.ok(
    !stored.some(
      (r) => r.id === "group" || r.id === "first" || r.id === "third",
    ),
  );
  await btn("Undo").click();
  assert.equal((await save()).length, 9);
  console.log(
    "PASS installed WordPress: nested keyboard navigation, roving focus, Ctrl/Shift selection, bulk duplicate/delete, one-step undo, REST save, guest public render",
  );

  // Test cross-page navigation and explicit touch-style multi-select with search.
  const large = Array.from({ length: 125 }, (_, i) =>
    model("text", "layer" + i, "Item " + i),
  );
  await seed(large);
  await row("layer0").click();
  await row("layer0").press("End");
  await focusIs("layer124");
  assert.equal(await layers.getByRole("treeitem").count(), 5);
  await row("layer124").press("Home");
  await focusIs("layer0");
  assert.equal(await layers.getByRole("treeitem").count(), 60);
  await row("layer0").press("Control+a");
  assert.equal(
    await root.locator(".db-layer-tools [role=status]").innerText(),
    "Selected layers: 125",
  );
  await row("layer0").press("Escape");
  await checkSelection(["layer0"]);
  await tool("Multi-select").click();
  await row("layer1").click();
  await checkSelection(["layer0", "layer1"]);
  await root.getByRole("searchbox", { name: "Search layers" }).fill("Item 12");
  assert.match(
    await root.locator(".db-layer-tools [role=status]").innerText(),
    /hidden layers/,
  );
  await root.getByRole("searchbox", { name: "Search layers" }).fill("");
  await tool("Multi-select").click();
  await checkSelection(["layer1"]);
  await page.addScriptTag({
    path: new URL("./node_modules/axe-core/axe.min.js", import.meta.url)
      .pathname,
  });
  const violations = await page.evaluate(async () =>
    (await axe.run(document.querySelector("[role=tree]"))).violations.map(
      (v) => ({ id: v.id, nodes: v.nodes.map((n) => n.target) }),
    ),
  );
  assert.deepEqual(violations, []);
  await root.getByRole("combobox", { name: "Appearance" }).selectOption("dark");
  const darkViolations = await page.evaluate(async () =>
    (await axe.run(document.querySelector("[role=tree]"))).violations.map(
      (v) => v.id,
    ),
  );
  assert.deepEqual(darkViolations, []);
  await root
    .getByRole("combobox", { name: "Appearance" })
    .selectOption("light");
  await page.screenshot({ path: OUT + "/layers-desktop.png" });
  await page.setViewportSize({ width: 390, height: 844 });
  await root
    .locator(".db-tabs")
    .getByRole("button", { name: "Outline", exact: true })
    .click();
  assert.ok(await layers.isVisible());
  assert.equal(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
    true,
  );
  await tool("Multi-select").click();
  await row("layer0").click();
  await checkSelection(["layer0", "layer1"]);
  await page.screenshot({ path: OUT + "/layers-mobile.png" });
  await page.setViewportSize({ width: 1440, height: 900 });
  await seed([model("checkout", "slot", "Checkout")]);
  await row("slot").click();
  await tool("Duplicate").click();
  await root
    .getByRole("alert")
    .getByText(
      "Cannot duplicate these layers. Check document limits and store slots.",
    )
    .waitFor();
  assert.equal((await save()).length, 1);
  console.log(
    "PASS guest REST denial, malformed duplicate IDs rejected without revision change, native slot duplication rejected in editor (no WooCommerce installed)",
  );
  console.log(
    "PASS installed WordPress: 125-layer paging, Home/End, select-all, hidden-selection notice, touch-friendly toggle, scoped axe in light/dark and 390px layout",
  );
  assert.deepEqual(errors, []);
  console.log("PASS no uncaught browser errors", await browser.version());
} finally {
  await browser.close();
}
