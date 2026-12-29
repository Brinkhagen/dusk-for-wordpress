import { chromium } from "playwright";
import assert from "node:assert/strict";
const { BASE, CHROME, ORDER, DUSK_TEST_PASS, OUT } = process.env;
assert.equal(BASE, "http://127.0.0.1:8920");
const fixture = JSON.parse(ORDER);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const page = await browser.newPage();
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
  await page.goto(fixture.view);
  assert.equal(await page.locator(".woocommerce-order-details").count(), 0);
  await page.goto(fixture.account);
  const account = page.locator(".db-myaccount");
  await account.locator("#username").fill(fixture.login);
  await account.locator("#password").fill(DUSK_TEST_PASS);
  await account.locator("[name=login]").click();
  await account.locator(".woocommerce-MyAccount-navigation").waitFor();
  await page.goto(fixture.orders);
  await account.locator(".woocommerce-orders-table a.view").first().click();
  assert.ok((await account.innerText()).includes("Studio Paper"));
  assert.ok((await account.innerText()).includes("Studio delivery"));
  console.log(
    "PASS guest order isolation, customer login, order history and detail, shipping line",
  );
  await page.goto(BASE + "/?add-to-cart=" + fixture.product);
  await page.goto(fixture.cart);
  const cart = page.locator(".db-cart");
  await cart.locator("#coupon_code").fill(fixture.login);
  await cart.locator("[name=apply_coupon]").click();
  await cart.locator(".woocommerce-remove-coupon").waitFor();
  assert.match(await cart.locator(".cart-discount").innerText(), /5[.,]00/);
  await page.goto(fixture.checkout);
  await page.locator(".db-checkout .cart-discount").waitFor();
  await page.locator(".db-checkout .woocommerce-remove-coupon").click();
  await page
    .locator(".db-checkout .cart-discount")
    .waitFor({ state: "detached" });
  await page.reload();
  assert.equal(await page.locator(".db-checkout .cart-discount").count(), 0);
  assert.equal(
    await page.locator(".db-checkout #billing_email").inputValue(),
    fixture.login + "@example.invalid",
  );
  assert.deepEqual(errors, []);
  console.log(
    "PASS product coupon applied in cart, persisted at checkout, removed after reload, signed-in prefilling",
  );
} finally {
  await browser.close();
}
