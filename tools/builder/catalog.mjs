import assert from "node:assert/strict";
import { chromium } from "playwright";
const { BASE, PAGE, LOGIN, PASS, CHROME } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
assert.match(PAGE, /^\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const page = await browser.newPage({
    viewport: { width: 1500, height: 990 },
  });
  page.setDefaultTimeout(15000);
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
  assert.equal(BASE, "http://127.0.0.1:8920");
  await root
    .locator(".db-palette button")
    .filter({ hasText: /^Products$/ })
    .click();
  await root.getByRole("textbox",{name:"Category slug"}).fill(process.env.GROUP);
  await root.getByRole("checkbox", { name: "Featured products only" }).check();
  await root.getByRole("checkbox", { name: "In-stock products only" }).check();
  await button("+ Price").click();
  await button("+ Stock").click();
  await button("+ Excerpt").click();
  await apply();
  const items = guest.locator(".db-products li");
  assert.deepEqual(await items.locator("h3").allTextContents(), ["Linen"]);
  assert.match(await items.innerText(), /42[.,]00/);
  assert.match(await items.innerText(), /In stock/);
  assert.match(await items.innerText(), /Studio sample/);
  await root
    .getByRole("checkbox", { name: "Featured products only" })
    .uncheck();
  await apply();
  assert.deepEqual((await items.locator("h3").allTextContents()).sort(), [
    "Chalk",
    "Linen",
  ]);
  await guest.screenshot({ path: "catalog.png" });
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "WooCommerce catalog category, featured + in-stock controls, hidden exclusion, native price, stock and excerpt at 390px",
  );
} finally {
  await browser.close();
}
