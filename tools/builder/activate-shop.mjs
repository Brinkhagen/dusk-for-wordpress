import { chromium } from "playwright";
import assert from "node:assert/strict";
const { BASE, LOGIN, PASS, CHROME } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const page = await browser.newPage();
  await page.route("**/*", (route) =>
    route
      .request()
      .url()
      .startsWith(BASE + "/")
      ? route.continue()
      : route.abort(),
  );
  await page.goto(BASE + "/wp-login.php");
  await page.fill("#user_login", LOGIN);
  await page.fill("#user_pass", PASS);
  await page.click("#wp-submit");
  await page.waitForURL(BASE + "/wp-admin/**");
  await page.goto(BASE + "/wp-admin/plugins.php");
  await page.locator("#activate-woocommerce").click();
  await page.waitForLoadState("domcontentloaded");
  await page.goto(BASE + "/wp-admin/plugins.php");
  await page.locator("#deactivate-woocommerce").waitFor({ state: "attached" });
  console.log("WooCommerce activated in WordPress");
} finally {
  await browser.close();
}
