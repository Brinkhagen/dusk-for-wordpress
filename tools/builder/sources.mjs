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
  assert.equal(
    await page.evaluate(() =>
      JSON.stringify(duskConfig.sources).includes("Night studio"),
    ),
    false,
  );
  for (const [name, value] of [
    ["Widget area", "hours"],
    ["Approved shortcode", "card"],
  ]) {
    await root.locator(".db-palette button").filter({ hasText: name }).click();
    const selector = root
      .locator("aside.right")
      .getByRole("combobox", { name });
    assert.equal(await selector.locator("option").count(), 2);
    await selector.selectOption(value);
  }
  await root.getByRole("button", { name: "Save draft", exact: true }).click();
  await root
    .locator(".db-meta [role=status]")
    .filter({ hasText: "Draft saved" })
    .waitFor();
  await page.evaluate(async (id) => {
    const path = "/dusk-builder/v1/pages/" + id;
    const state = await wp.apiFetch({ path });
    if (
      !state.draft.rows.some((row) => row.extra === "hours") ||
      !state.draft.rows.some((row) => row.extra === "card")
    )
      throw Error("Missing selection");
    const bad = structuredClone(state.draft);
    bad.rows.find((row) => row.type === "shortcode").extra = "[lab_card]";
    let rejected = false;
    try {
      await wp.apiFetch({
        path,
        method: "POST",
        data: { op: "draft", rev: state.rev, doc: bad },
      });
    } catch {
      rejected = true;
    }
    if (!rejected) throw Error("Raw shortcode accepted");
    await wp.apiFetch({
      path,
      method: "POST",
      data: { op: "publish", rev: state.rev, doc: state.draft },
    });
  }, PAGE);
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  await guest.goto(BASE + "/?page_id=" + PAGE);
  assert.equal(
    await guest.locator(".db-sidebar").innerText(),
    "Studio opening hours",
  );
  assert.equal(
    await guest.locator(".db-shortcode").innerText(),
    "Night studio",
  );
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "native sidebar and shortcode palette, alias selection, parameter isolation, unavailable source exclusion, raw shortcode rejection, guest output at 390px",
  );
} finally {
  await browser.close();
}
