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
          {
            id: "heading1",
            ...widget("heading", {
              title: "Migrated &amp; verified",
              align: "center",
              typography_font_size_mobile: { unit: "px", size: 26 },
              shadow: "secret",
            }),
          },
          widget("heading", {
            title: "Hidden",
            __dynamic__: { title: "secret" },
          }),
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
          widget("divider", {}),
          widget("blockquote", {
            blockquote_content: "<strong>North &amp; South</strong>",
          }),
          widget("progress", {
            title: "Progress",
            percent: { size: 82, unit: "%" },
          }),
          widget("star-rating", { rating: { size: 4 } }),
          widget("spacer", { space: { size: 38, unit: "px" } }),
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
  await root.getByText("Skipped widgets (3)").waitFor();
  const [report] = await Promise.all([
    page.waitForEvent("download"),
    button("Download migration report").click(),
  ]);
  const raw = await (
    await import("node:fs/promises")
  ).readFile(await report.path(), "utf8");
  assert.doesNotMatch(raw, /secret|remote.invalid|javascript:|<script/);
  const review = JSON.parse(raw);
  assert.deepEqual(
    review.skipped.map((s) => s.reason),
    ["dynamic", "link", "unsupported"],
  );
  assert.deepEqual(review.mapped.find((s) => s.source === "heading1").ignored, [
    "shadow",
  ]);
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
    [
      "stack",
      "heading",
      "text",
      "button",
      "image",
      "rule",
      "quote",
      "progress",
      "stars",
      "spacer",
    ],
  );
  assert.doesNotMatch(
    JSON.stringify(json),
    /remote.invalid|javascript:|984-no|<script/,
  );
  const confirm = page.waitForEvent("dialog");
  await input.setInputFiles(await file.path());
  await (await confirm).accept();
  assert.equal(json.rows[1].phone, 26);
  assert.equal(json.rows[1].align, "center");
  await apply();
  assert.equal(
    await guest
      .getByText("Migrated & verified", { exact: true })
      .first()
      .evaluate((el) => getComputedStyle(el).fontSize),
    "26px",
  );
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
  assert.equal(
    await guest.locator(".db-quote blockquote").innerText(),
    "North & South",
  );
  assert.equal(await guest.locator(".db-rule hr").count(), 1);
  assert.equal(
    await guest.locator(".db-progress progress").getAttribute("value"),
    "82",
  );
  assert.equal(
    await guest.locator(".db-stars .screen-reader-text").textContent(),
    "4/5",
  );
  assert.equal(
    await guest.locator(".db-spacer > div").evaluate((el) => el.offsetHeight),
    38,
  );
  assert.deepEqual(blocked, []);
  console.log(
    "PASS migration: 10 rows, 3 omissions with reason codes, value-free loss report, 26px mobile size, local library assignment, cancel and confirm, no remote fetch, native JSON round trip, published heading, link, text and image at 390px",
  );

  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
