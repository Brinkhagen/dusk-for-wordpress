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
  const blocked = [];
  await page.route("https://remote.invalid/**", (route) => {
    blocked.push(route.request().url());
    return route.abort();
  });
  const widget = (widgetType, settings) => ({
    elType: "widget",
    widgetType,
    settings,
  });
  const source = {
    content: [
      {
        elType: "container",
        elements: [
          widget("heading", { title: "Migrated &amp; verified" }),
          widget("text-editor", {
            editor:
              '<p>First line</p><img src="https://remote.invalid/no">Second line',
          }),
          widget("button", { text: "Contact", link: { url: "/contact/" } }),
          widget("image", {
            image: {
              alt: "Local studio",
              id: 984,
              url: "https://remote.invalid/sample.jpg",
            },
          }),
          widget("button", {
            text: "Unsafe",
            link: { url: "javascript:alert(1)" },
          }),
          widget("html", { html: "<script>throw 1</script>" }),
        ],
      },
    ],
  };
  await button("Library").click();
  const input = root.locator('input[accept=".json"]');
  await input.setInputFiles({
    name: "source.json",
    mimeType: "application/json",
    buffer: Buffer.from(JSON.stringify(source)),
  });
  const use = button("Use converted layout");
  await use.waitFor();
  assert.ok(await use.isDisabled());
  await root.getByText("Skipped widgets (2)").waitFor();
  await root.getByText(/Assign local image/).click();
  await page.getByRole("tab", { name: "Media Library" }).click();
  await page.locator(".attachments .attachment").first().click();
  await page.locator(".media-button-select").click();
  await page.screenshot({ path: "migration.png" });
  const dismissed = page.waitForEvent("dialog");
  await use.click();
  await (await dismissed).dismiss();

  assert.ok(await use.isVisible());
  page.once("dialog", (d) => d.accept());
  await use.click();
  await use.waitFor({ state: "hidden" });
  const [file] = await Promise.all([
    page.waitForEvent("download"),
    button("Export JSON").click(),
  ]);
  const json = JSON.parse(
    await (
      await import("node:fs/promises")
    ).readFile(await file.path(), "utf8"),
  );
  assert.deepEqual(
    json.rows.map((r) => r.type),
    ["stack", "heading", "text", "button", "image"],
  );
  assert.doesNotMatch(
    JSON.stringify(json),
    /remote.invalid|javascript:|984-no|<script/,
  );
  const confirm = page.waitForEvent("dialog");
  await input.setInputFiles(await file.path());
  await (await confirm).accept();
  await apply();
  await guest
    .getByText("Migrated & verified", { exact: true })
    .first()
    .waitFor();
  assert.ok(
    (
      await guest
        .getByRole("link", { name: "Contact", exact: true })
        .first()
        .getAttribute("href")
    ).endsWith("/contact/"),
  );
  assert.ok(
    await guest
      .locator('img[alt="Local studio"]')
      .first()
      .evaluate(async (img) => {
        await img.decode();
        return img.naturalWidth > 0;
      }),
  );
  assert.match(await guest.locator("body").innerText(), /Second line/);
  assert.deepEqual(blocked, []);
  console.log(
    "PASS migration: 5 rows, 2 omissions, local library assignment, cancel and confirm, no remote fetch, native JSON round trip, published heading, link, text and image at 390px",
  );

  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
