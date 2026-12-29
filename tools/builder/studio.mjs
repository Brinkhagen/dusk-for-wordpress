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
  await root
    .locator(".db-palette button")
    .filter({ hasText: "Post portfolio" })
    .click();
  const check = (name) => root.getByRole("checkbox", { name });
  for (const label of [
    "Filter displayed posts by category",
    "Show one post at a time",
  ])
    await check(label).check();
  await root.getByRole("button", { name: "Save draft", exact: true }).click();
  await root
    .locator(".db-meta [role=status]")
    .filter({ hasText: "Draft saved" })
    .waitFor();
  await page.reload();
  await root.locator(".db-block.portfolio").click();
  for (const label of [
    "Filter displayed posts by category",
    "Show one post at a time",
  ])
    assert.ok(await check(label).isChecked());
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "portfolio palette insertion, category and carousel toggles, save, reload, inspector state",
  );
} finally {
  await browser.close();
}
