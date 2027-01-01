import { chromium } from "playwright";
import assert from "node:assert/strict";
const { BASE, CHROME, DUSK_BLOCK_LAB } = process.env;
assert.equal(BASE, "http://127.0.0.1:8920");
const { id, product } = JSON.parse(DUSK_BLOCK_LAB);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const page = await browser.newPage({
    viewport: { width: 1366, height: 900 },
  });
  const errors = [];
  page.on("pageerror", (err) => errors.push(err.message));
  await page.route("**/*", (route) =>
    route
      .request()
      .url()
      .startsWith(BASE + "/")
      ? route.continue()
      : route.abort(),
  );
  await page.goto(BASE + "/?add-to-cart=" + product);
  await page.goto(BASE + "/?page_id=" + id);
  const block = page.locator(".db-checkout .wp-block-woocommerce-checkout");
  await block.locator("input[type=email]").waitFor({ timeout: 15000 });
  assert.equal(await block.count(), 1);
  await page.screenshot({ path: "block-wide.png" });

  await block
    .getByText("Studio Block Notebook", { exact: false })
    .first()
    .waitFor({ timeout: 15000 });
  await block.locator("input[type=email]").fill("customer@example.invalid");
  await page.setViewportSize({ width: 390, height: 844 });
  await block.locator("input[type=email]").press("Tab");
  assert.equal(
    await block.locator("input[type=email]").inputValue(),
    "customer@example.invalid",
  );
  assert.ok(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
  );
  assert.deepEqual(errors, []);
  await page.screenshot({ path: "block.png" });
  for (const [key, val] of Object.entries({
    first_name: "Studio",
    last_name: "Tester",
    address_1: "100 Market St",
    city: "San Francisco",
    postcode: "94105",
  })) {
    await block.locator("#billing-" + key).fill(val, { timeout: 4000 });
  }
  await block.locator("#billing-state").selectOption("CA", { timeout: 4000 });
  const purchase = page.waitForResponse(
    (r) =>
      r.request().method() === "POST" &&
      decodeURIComponent(r.url()).includes("/wc/store/v1/checkout"),
    { timeout: 20000 },
  );
  await block
    .locator(".wc-block-components-checkout-place-order-button")
    .click();
  const response = await purchase;
  assert.ok(response.ok(), String(response.status()));
  const result = await response.json();
  assert.ok(result.order_id > 0);
  assert.equal(result.payment_result.payment_status, "success");
  await page.waitForURL(/order-received/, { timeout: 20000 });
  await page
    .locator(
      ".woocommerce-order-received,.woocommerce-thankyou-order-received,.wp-block-woocommerce-order-confirmation-status",
    )
    .first()
    .waitFor({ timeout: 8000 });
  assert.deepEqual(errors, []);
  console.log("PASS free order accepted by Store API and order received page");
  console.log(
    "PASS",
    browser.version(),
    "native Checkout Block, single DUSK slot, product, email retained at 390px, no document overflow",
  );
} finally {
  await browser.close();
}
