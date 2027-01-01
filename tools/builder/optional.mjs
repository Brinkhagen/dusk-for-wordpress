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
  await mode.selectOption("optional");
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
  assert.equal(await mode.inputValue(), "optional");
  const file = form.locator("[type=file]");
  assert.ok(!(await file.evaluate((el) => el.required)));
  const fields = await form.evaluate((el) =>
    Object.fromEntries(new FormData(el)),
  );
  delete fields.dusk_file;
  Object.assign(fields, {
    reply: "tester@example.invalid",
    message: "Studio files",
  });
  const url = await form.getAttribute("action");
  for (const upload of [
    null,
    {
      name: "proof.jpg",
      mimeType: "image/jpeg",
      buffer: await guest.screenshot({ type: "jpeg" }),
    },
    {
      name: "proof.pdf",
      mimeType: "application/pdf",
      buffer: await guest.pdf(),
    },
  ]) {
    const response = await guest.request.post(url, {
      multipart: { ...fields, ...(upload ? { dusk_file: upload } : {}) },
    });
    assert.equal(response.status(), 200);
    await page.goto(BASE + "/wp-admin/admin.php?page=dusk-inbox");
    const card = page.locator(".card").first();
    const link = card.getByRole("button", { name: "Download attachment" });
    if (upload) {
      const pending = page.waitForEvent("download");
      await link.click();
      const { readFile } = await import("node:fs/promises");
      assert.deepEqual(
        await readFile(await (await pending).path()),
        upload.buffer,
      );
    } else assert.equal(await link.count(), 0);
  }
  console.log(
    "PASS",
    browser.version(),
    "optional attachment, no file, JPEG and PDF byte-for-byte authenticated download",
  );
} finally {
  await browser.close();
}
