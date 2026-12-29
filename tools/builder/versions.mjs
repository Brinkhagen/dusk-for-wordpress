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
  const id = await page.evaluate(
    async () =>
      (
        await wp.apiFetch({
          path: "/wp/v2/pages",
          method: "POST",
          data: { title: "Reusable", status: "publish" },
        })
      ).id,
  );
  async function source(text) {
    await page.evaluate(
      async ({ id, text }) => {
        const path = "/dusk-builder/v1/pages/" + id;
        const current = await wp.apiFetch({ path });
        const doc = {
          version: 1,
          accent: "#5943cb",
          rows: [
            {
              id: "heading",
              type: "heading",
              text,
              extra: "",
              depth: 0,
              size: 18,
              tablet: 17,
              phone: 16,
              space: 8,
              show: "all",
              align: "start",
              tone: "plain",
            },
          ],
        };
        await wp.apiFetch({
          path,
          method: "POST",
          data: { op: "publish", rev: current.rev, doc },
        });
      },
      { id, text },
    );
  }
  const button = (name) => root.getByRole("button", { name, exact: true });
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  async function apply() {
    page.once("dialog", (d) => d.accept());
    const done = page.waitForResponse(
      (r) =>
        r.request().method() === "POST" &&
        r.request().postData()?.includes('"publish"'),
    );
    await button("Apply layout").click();
    assert.ok((await done).ok());
  }
  async function see(title) {
    await guest.goto(BASE + "/?page_id=" + PAGE, {
      waitUntil: "domcontentloaded",
    });
    assert.deepEqual(
      await guest.locator(".db-page h2").allTextContents(),
      title ? [title] : [],
    );
  }
  await source("Original tide");
  await root
    .locator(".db-palette button")
    .filter({ hasText: "Linked layout" })
    .click();
  await root.locator("aside.right textarea").first().fill(String(id));
  await button("Pin published version").click();
  await button("Follow live changes").waitFor();
  await apply();
  await source("New tide");
  await see("Original tide");
  await page.reload();
  await root.locator(".db-block.component").click();
  const key = root.locator(".db-options code").first();
  const before = await key.innerText();
  await button("Update pinned version").click();
  await page.waitForFunction(
    (old) => document.querySelector(".db-options code")?.textContent !== old,
    before,
  );
  await apply();
  await see("New tide");
  await source("Third tide");
  await page.evaluate(
    (id) =>
      wp.apiFetch({
        path: "/wp/v2/pages/" + id,
        method: "POST",
        data: { status: "private" },
      }),
    id,
  );
  await see("");
  await page.evaluate(
    (id) =>
      wp.apiFetch({
        path: "/wp/v2/pages/" + id,
        method: "POST",
        data: { status: "publish" },
      }),
    id,
  );
  await button("Detach as editable copy").click();
  await root.locator(".db-block.heading").waitFor();
  await apply();
  await see("New tide");
  await root
    .locator(".db-palette button")
    .filter({ hasText: "Linked layout" })
    .click();
  await root.locator("aside.right textarea").first().fill(String(id));
  await button("Pin published version").click();
  await button("Follow live changes").click();
  await apply();
  await source("Fourth tide");
  await guest.reload();
  assert.deepEqual(await guest.locator(".db-page h2").allTextContents(), [
    "New tide",
    "Fourth tide",
  ]);
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "pin and reload, frozen output, manual update, private source suppression, detach pinned content, return to live updates",
  );
} finally {
  await browser.close();
}
