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
  const toggle = root.getByRole("checkbox", {
    name: "Deliver to the local inbox only",
  });
  assert.ok(!(await toggle.isChecked()));
  await toggle.check();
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
  assert.ok(await toggle.isChecked());
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  await guest.goto(BASE + "/?page_id=" + PAGE);
  const form = guest.locator("form.db-contact");
  assert.match(await form.innerText(), /30 days/);
  await form.locator("[name=reply]").fill("writer@example.invalid");
  await form.locator("[name=message]").fill("Moonlight <b>shore</b>");
  await form.locator("[type=submit]").click();
  await guest.getByText("Thank you. Your message was accepted.").waitFor();
  const inbox = BASE + "/wp-admin/admin.php?page=dusk-inbox";
  assert.ok(
    !(await (await guest.request.get(inbox)).text()).includes("Moonlight"),
  );
  await page.goto(inbox);
  await page.locator(".card summary").first().click();
  assert.match(
    await page.locator(".card").first().innerText(),
    /Moonlight shore/,
  );
  assert.equal(await page.locator(".card b").count(), 0);
  await page.getByRole("button", { name: "Mark read" }).click();
  await page.getByRole("button", { name: "Mark unread" }).click();
  await page.getByRole("button", { name: "Mark read" }).waitFor();
  await page.getByText("Delete", { exact: true }).click();
  await page.getByRole("button", { name: "Delete permanently" }).click();
  await page.getByText("No messages.", { exact: true }).waitFor();
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "inbox default off, editor apply and reload, 390px guest submission, disclosure, anonymous denial, sanitized body, read, unread and permanent deletion",
  );
} finally {
  await browser.close();
}
