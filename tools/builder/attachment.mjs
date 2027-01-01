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
  const mode = root.getByRole("combobox", { name: "Private attachment" });
  await mode.selectOption("required");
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
  assert.equal(await mode.inputValue(), "required");
  const file = form.locator("[type=file]");
  assert.ok(await file.evaluate((el) => el.required));
  const fields = await form.evaluate((el) =>
    Object.fromEntries(new FormData(el)),
  );
  delete fields.dusk_file;
  Object.assign(fields, {
    reply: "writer@example.invalid",
    message: "Studio files",
  });
  const url = await form.getAttribute("action");
  const image = await guest.screenshot({ path: "upload.png" });
  const part = (buffer) => ({
    name: "attachment.png",
    mimeType: "image/png",
    buffer,
  });
  for (const invalid of [
    {},
    { dusk_file: part(Buffer.from("Not a PNG")) },
    { dusk_file: part(Buffer.alloc(1048577)) },
    { dusk_file: { ...part(image), name: "wrong.pdf" } },
  ]) {
    const response = await guest.request.post(url, {
      multipart: { ...fields, ...invalid },
    });
    assert.equal(response.status(), 400);
  }
  await form.locator("[name=reply]").fill(fields.reply);
  await form.locator("[name=message]").fill(fields.message);
  await file.setInputFiles(part(image));
  await form.locator("[type=submit]").click();
  await guest.getByText("Thank you. Your message was accepted.").waitFor();
  await page.goto(BASE + "/wp-admin/admin.php?page=dusk-inbox");
  const card = page.locator(".card");
  assert.equal(await card.count(), 1);
  const entry = await card.locator("[name=entry]").inputValue();
  const args = { action: "dusk_inbox", task: "download", entry };
  assert.equal((await page.request.post(url, { form: args })).status(), 403);
  args._wpnonce = await card.locator("[name=_wpnonce]").inputValue();
  assert.ok(!(await guest.request.post(url, { form: args })).ok());
  const waiting = page.waitForEvent("download");
  await card.getByRole("button", { name: "Download attachment" }).click();
  const download = await waiting;
  const { readFile } = await import("node:fs/promises");
  assert.deepEqual(await readFile(await download.path()), image);
  await card.getByText("Delete", { exact: true }).click();
  await card.getByRole("button", { name: "Delete permanently" }).click();
  await page.getByText("No messages.", { exact: true }).waitFor();
  assert.equal((await page.request.post(url, { form: args })).status(), 403);
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "required private upload, absent, MIME spoof, size and suffix rejection, 390px PNG, admin nonce, guest denial, identical download, deleted record denied",
  );
} finally {
  await browser.close();
}
