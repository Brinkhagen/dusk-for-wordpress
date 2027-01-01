import { chromium } from "playwright";
import assert from "node:assert/strict";
const { BASE, SHOP, CHROME, OUT } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
const data = JSON.parse(SHOP);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const page = await browser.newPage({
    viewport: { width: 1366, height: 950 },
  });
  page.on("pageerror", (error) => console.log("browser error", error.message));
  await page.route("**/*", (route) =>
    route
      .request()
      .url()
      .startsWith(BASE + "/")
      ? route.continue()
      : route.abort(),
  );
  await page.goto(BASE + "/?post_type=product&p=" + data.variable);
  const variants = page.locator("#dusk-main form.variations_form");
  console.log((await page.locator("body").innerText()).slice(0, 160));
  await variants
    .locator("select")
    .selectOption({ index: 1 }, { timeout: 10000 });
  await variants.locator("input.variation_id").evaluate((el) => el.value);
  await page.waitForFunction(
    () => Number(document.querySelector("input.variation_id")?.value) > 0,
    null,
    { timeout: 10000 },
  );
  assert.equal(await page.locator("#dusk-main .woocommerce-tabs").count(), 1);
  await page.locator(".additional_information_tab a").click();
  assert.ok(await page.locator("#tab-additional_information").isVisible());
  assert.ok(await page.locator("#tab-description").isHidden());
  await page.locator(".reviews_tab a").click();
  assert.ok(await page.locator("#tab-reviews").isVisible());
  assert.ok(await page.locator("#tab-additional_information").isHidden());
  await page.locator(".description_tab a").click();
  console.log("native variation selection and product tabs passed");
  await page.screenshot({ path: OUT + "/variable.png" });
  await page.goto(BASE + "/?add-to-cart=" + data.product);
  for (const [key, selector] of Object.entries({
    cart: ".woocommerce-cart-form",
    checkout: "form.checkout",
    myaccount: "form.woocommerce-form-login",
  })) {
    await page.goto(BASE + "/?page_id=" + data[key]);
    const slot = page.locator(".db-" + key);
    console.log(key, (await page.locator("body").innerText()).slice(0, 180));
    assert.equal(
      await page.locator(".db-page h2").first().innerText(),
      "Atelier Nord",
    );
    await slot.locator(selector).waitFor({ timeout: 15000 });
    if (key !== "myaccount")
      assert.ok((await slot.innerText()).includes("Orion Notebook"));
    if (key === "checkout") {
      assert.equal(
        await slot.locator("[name=woocommerce-process-checkout-nonce]").count(),
        1,
      );
      await page.screenshot({ path: OUT + "/checkout.png" });
      const billing = await page.locator("#customer_details").boundingBox(),
        summary = await page.locator("#order_review").boundingBox();
      assert.ok(summary.x >= billing.x + billing.width - 1);
      await page.setViewportSize({ width: 390, height: 844 });
      assert.ok(
        (await page.locator("#order_review").boundingBox()).y >
          (await page.locator("#customer_details").boundingBox()).y,
      );
      await page.setViewportSize({ width: 1366, height: 950 });
      if (process.env.FREE_ORDER === "1") {
        assert.equal(await page.locator("[name=payment_method]").count(), 0);
        assert.ok(
          (await page.locator(".order-total").innerText()).includes("0.00"),
        );
        for (const [name, value] of Object.entries({
          first_name: "Local",
          last_name: "Fixture",
          address_1: "1 Test Street",
          city: "San Francisco",
          postcode: "94105",
          phone: "4155550100",
          email: "test@example.invalid",
        })) {
          await page.locator("#billing_" + name).fill(value);
        }
        await page.locator("#billing_state").selectOption("CA");
        await page.locator("#place_order").click();
        await page
          .locator(
            ".woocommerce-order-received,.woocommerce-thankyou-order-received",
          )
          .first()
          .waitFor({ timeout: 30000 });
        assert.ok(page.url().includes("order-received"));
        console.log("free order reached confirmation");
      }
    }
    console.log(key, "passed");
  }
} finally {
  await browser.close();
}
