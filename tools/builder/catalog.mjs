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
  await root
    .getByRole("textbox", { name: "Category slug" })
    .fill(process.env.GROUP);
  await root.getByRole("checkbox", { name: "Featured products only" }).check();
  await root.getByRole("checkbox", { name: "In-stock products only" }).check();
  await root.getByRole("textbox", { name: "Tag slug" }).fill(process.env.GROUP);
  await button("+ SKU").click();
  await button("+ Categories").click();
  await button("+ Tags").click();
  await button("+ Product rating").click();
  await button("+ Price").click();
  await button("+ Stock").click();
  await button("+ Excerpt").click();
  await button("+ Purchase action").click();
  await apply();
  const items = guest.locator(".db-products li");
  assert.deepEqual(await items.locator("h3").allTextContents(), ["Linen"]);
  assert.match(await items.innerText(), /42[.,]00/);
  assert.match(await items.innerText(), /In stock/);
  assert.match(await items.innerText(), /Studio sample/);
  assert.match(await items.locator(".sku").innerText(), /^sku-Linen-/);
  assert.match(await items.innerText(), /Collection /);
  assert.match(await items.innerText(), /Series /);
  assert.equal(await items.locator(".star-rating").count(), 1);
  await root
    .getByRole("checkbox", { name: "Featured products only" })
    .uncheck();
  await apply();
  assert.deepEqual((await items.locator("h3").allTextContents()).sort(), [
    "Chalk",
    "Linen",
  ]);
  await guest.screenshot({ path: "catalog.png" });
  const action = items
    .filter({ hasText: "Linen" })
    .locator('a[rel="nofollow"]');
  assert.match(await action.getAttribute("aria-label"), /Linen/);
  const target = new URL(await action.getAttribute("href"), BASE);
  assert.equal(target.origin, BASE);
  const product = Number(target.searchParams.get("add-to-cart"));
  assert.ok(product > 0);
  await action.click();
  await guest.waitForLoadState("domcontentloaded");
  const cart = await guest.request.get(BASE + "/?rest_route=/wc/store/v1/cart");
  assert.ok(cart.ok());
  assert.deepEqual(
    (await cart.json()).items.map((i) => [i.id, i.quantity]),
    [[product, 1]],
  );
  console.log(
    "PASS ordered purchase action, accessible product label and native Store API guest cart with exactly one matching line",
  );
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "WooCommerce catalog category + tag, SKU, categories, tags, rating, featured + in-stock controls, hidden exclusion, native price, stock and excerpt at 390px",
  );
} finally {
  await browser.close();
}
