import assert from "node:assert/strict";
import { chromium } from "playwright";
const { BASE, LOGIN, PASS, CHROME, PAGE, EDITOR, EDITOR_PASS } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
assert.match(PAGE, /^\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
async function open(login, pass) {
  const page = await browser.newPage({
    viewport: { width: 1500, height: 990 },
  });
  page.setDefaultTimeout(15000);
  await page.goto(BASE + "/wp-login.php");
  await page.fill("#user_login", login);
  await page.fill("#user_pass", pass);
  await Promise.all([
    page.waitForURL("**/wp-admin/**"),
    page.click("#wp-submit"),
  ]);
  await page.goto(
    BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE,
  );
  await page.locator("#dusk-root .db-app").waitFor();
  return page;
}
try {
  const admin = await open(LOGIN, PASS);
  const root = admin.locator("#dusk-root");
  const original = await admin.evaluate(() => duskConfig.policy);
  const set = async (value) => {
    await root.getByRole("button", { name: "Library", exact: true }).click();
    await root.getByText("Site design and roles", { exact: true }).click();
    const list = root
      .getByRole("group", { name: "Editor", exact: true })
      .locator("select");
    await list.selectOption(value);
    admin.once("dialog", (d) => d.accept());
    await root.getByRole("button", { name: "Save site settings" }).click();
    await root.getByText("Site settings saved", { exact: true }).waitFor();
  };
  await set("preview");
  try {
    const editor = await open(EDITOR, EDITOR_PASS);
    const app = editor.locator("#dusk-root");
    assert.equal(
      await app
        .getByRole("button", { name: "Save draft", exact: true })
        .isDisabled(),
      true,
    );
    assert.equal(
      await app
        .getByRole("button", { name: "Apply layout", exact: true })
        .count(),
      0,
    );
    const writes = [];
    editor.on("request", (r) => {
      if (r.method() === "POST" && r.postData()?.includes('"op":"draft"'))
        writes.push(r.url());
    });
    await app
      .locator(".db-palette button")
      .filter({ hasText: /^Heading$/ })
      .click();
    await editor.waitForTimeout(3000);
    assert.deepEqual(writes, []);
    const checks = await editor.evaluate(async (id) => {
      const path = "/dusk-builder/v1/pages/" + id;
      const before = await wp.apiFetch({ path });
      const codes = [];
      for (const op of ["preview", "draft", "publish", "detach"]) {
        try {
          await wp.apiFetch({
            path,
            method: "POST",
            data: { doc: before.draft, rev: before.rev, op },
          });
          codes.push(200);
        } catch (e) {
          codes.push(e.data?.status);
        }
      }
      const after = await wp.apiFetch({ path });
      return [
        codes,
        before.rev === after.rev,
        JSON.stringify(before.draft) === JSON.stringify(after.draft),
      ];
    }, PAGE);
    assert.deepEqual(checks, [[200, 403, 403, 403], true, true]);
    console.log(
      "PASS",
      browser.version(),
      "preview mode, draft disabled, no autosave, REST preview 200, draft/publish/detach 403, revision and draft unchanged",
    );
  } finally {
    await admin.reload();
    await set(original.roles.editor ?? "native");
  }
} finally {
  await browser.close();
}
