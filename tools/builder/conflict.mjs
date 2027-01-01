import assert from "node:assert/strict";
import { chromium } from "playwright";
const { BASE, PAGE, LOGIN, PASS, CHROME } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
assert.match(PAGE, /^\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const context = await browser.newContext({
    viewport: { width: 1500, height: 990 },
  });
  const page = await context.newPage();
  context.setDefaultTimeout(15000);
  const errors = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto(BASE + "/wp-login.php");
  await page.fill("#user_login", LOGIN);
  await page.fill("#user_pass", PASS);
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  await page.goto(
    BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE,
  );
  const root = page.locator("#dusk-root");
  await root.locator(".db-app").waitFor();
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  const button = (name) => root.getByRole("button", { name, exact: true });
  async function apply() {
    page.once("dialog", (d) => d.accept());
    const done = page.waitForResponse(
      (r) =>
        r.request().method() === "POST" &&
        r.request().postData()?.includes('"publish"'),
    );
    await button("Apply layout").click();
    assert.ok((await done).ok());
    await guest.goto(BASE + "/?page_id=" + PAGE, {
      waitUntil: "domcontentloaded",
    });
  }
  const other = await page.context().newPage();
  other.on("pageerror", (e) => errors.push(e.message));
  await other.goto(page.url());
  await other.locator(".db-app").waitFor();
  const insert = (tab, name) =>
    tab
      .locator(".db-palette button")
      .filter({ hasText: new RegExp("^" + name + "$") })
      .click();
  const wait = (tab) =>
    tab.waitForResponse(
      (r) =>
        r.request().method() === "POST" &&
        r.request().postData()?.includes('"draft"'),
    );
  const one = wait(page);
  await insert(page, "Heading");
  assert.equal((await one).status(), 200);
  const two = wait(other);
  await insert(other, "Button");
  assert.equal((await two).status(), 409);
  await other
    .getByText("Newer version found. Export your work and reload.")
    .waitFor();
  await other.getByRole("button", { name: "Library", exact: true }).click();
  const [file] = await Promise.all([
    other.waitForEvent("download"),
    other.getByRole("button", { name: "Export JSON", exact: true }).click(),
  ]);
  const local = JSON.parse(
    await (
      await import("node:fs/promises")
    ).readFile(await file.path(), "utf8"),
  );
  assert.equal(local.rows.at(-1).type, "button");
  const state = await page.evaluate(
    (id) => wp.apiFetch({ path: "/dusk-builder/v1/pages/" + id }),
    PAGE,
  );
  assert.equal(state.draft.rows.at(-1).type, "heading");
  assert.equal(state.attached, false);
  await apply();
  await guest.locator(".db-heading").first().waitFor({ timeout: 5000 });
  assert.equal(await guest.locator(".db-button").count(), 0);
  console.log(
    "PASS concurrent editor tabs: first draft 200, stale autosave 409, conflict text, local recovery export, winning heading published and losing button absent at 390px",
  );
  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
