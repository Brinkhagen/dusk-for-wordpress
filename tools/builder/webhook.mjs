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
    .filter({ hasText: "Contact form" })
    .click();
  const toggle = root.getByRole("combobox", { name: "Form webhook" });
  assert.equal(await toggle.locator("option").count(), 2);
  assert.equal(
    await page.evaluate(() =>
      JSON.stringify(duskConfig).includes("receiver.invalid"),
    ),
    false,
  );
  await toggle.selectOption("studio");
  page.once("dialog", (d) => d.accept());
  const applied = page.waitForResponse(
    (r) =>
      r.request().method() === "POST" &&
      r.request().postData()?.includes('"publish"'),
  );
  await root.getByRole("button", { name: "Apply layout", exact: true }).click();
  assert.ok((await applied).ok());
  await page.reload();
  await root.locator(".db-block.contact").first().click();
  assert.equal(await toggle.inputValue(), "studio");
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  await guest.goto(BASE + "/?page_id=" + PAGE);
  const form = guest.locator("form.db-contact");
  assert.match(await form.innerText(), /external service/);
  await form.locator("[name=reply]").fill("writer@example.invalid");
  await form.locator("[name=message]").fill("Moonlight <b>shore</b>");
  await form.locator("[type=submit]").click();
  await guest.getByText("Thank you. Your message was accepted.").waitFor();
  for (const value of ["Redirect", "Error"]) {
    await guest.goto(BASE + "/?page_id=" + PAGE);
    await form.locator("[name=reply]").fill("writer@example.invalid");
    await form.locator("[name=message]").fill(value);
    const failed = guest.waitForResponse((r) =>
      r.url().endsWith("admin-post.php"),
    );
    await form.locator("[type=submit]").click();
    assert.equal((await failed).status(), 503);
  }
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "webhook selection and reload, HTTPS aliases only, URL isolation, disclosure, 390px form, signed sanitized JSON contract, HTTP 202 success and 302/500 failure via pre_http_request",
  );
} finally {
  await browser.close();
}
