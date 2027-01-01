import assert from "node:assert/strict";
import { chromium } from "playwright";
const { BASE, LOGIN, PASS, CHROME, SUB_LOGIN, SUB_PASS } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
const url = BASE + "/wp-admin/admin.php?page=dusk-inbox";
const post = BASE + "/wp-admin/admin-post.php";
async function login(user, password) {
  const p = await browser.newPage({ viewport: { width: 390, height: 844 } });
  p.setDefaultTimeout(8000);
  await p.goto(BASE + "/wp-login.php");
  await p.fill("#user_login", user);
  await p.fill("#user_pass", password);
  await Promise.all([p.waitForURL("**/wp-admin/**"), p.click("#wp-submit")]);
  return p;
}
try {
  const p = await login(LOGIN, PASS);
  const cards = p.locator(".wrap .card");
  const count = async (n) => assert.equal(await cards.count(), n);
  async function filter(state, files, n) {
    await p.selectOption("select[name=state]", state);
    await p.selectOption("select[name=files]", files);
    await Promise.all([
      p.waitForNavigation(),
      p.click("form:has([name=state]) button"),
    ]);
    assert.ok(!new URL(p.url()).searchParams.has("paged"));
    await count(n);
  }
  await p.goto(url);
  await count(20);
  await filter("unread", "no", 1);
  assert.match(await cards.first().textContent(), /case22@/);
  await filter("read", "yes", 0);
  await filter("unread", "yes", 20);
  await p.locator("a.next").click();
  await p.waitForURL(/paged=2/);
  await count(1);
  assert.match(await cards.first().textContent(), /case1@/);
  await filter("read", "no", 1);
  await filter("unread", "yes", 20);
  const ids = await p
    .locator('[name="entries[]"]')
    .evaluateAll((es) => es.map((e) => e.value));
  const nonce = await p.inputValue("#dusk_bulk_nonce");
  async function attempt(ctx, list, expected, task = "read", token = nonce) {
    const form = new URLSearchParams({
      action: "dusk_inbox_bulk",
      task,
      dusk_bulk_nonce: token,
    });
    for (const id of list) form.append("entries[]", id);
    const response = await ctx.request.post(post, {
      data: form.toString(),
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      maxRedirects: 0,
    });
    assert.equal(response.status(), expected);
  }
  await attempt(p, [...ids, ids[0]], 400);
  await attempt(p, [ids[0], "0"], 403);
  await attempt(p, [ids[0]], 403, "read", "invalid");
  await attempt(p, [ids[0]], 400, "delete");
  const sub = await login(SUB_LOGIN, SUB_PASS);
  await attempt(sub, [ids[0]], 403);
  assert.equal((await sub.request.get(url)).status(), 403);
  const guest = await browser.newPage();
  assert.ok(!(await (await guest.request.get(url)).text()).includes("case22@"));
  await p.reload();
  await count(20);
  for (const box of await p.locator('[name="entries[]"]').all())
    await box.check();
  await Promise.all([
    p.waitForNavigation(),
    p.click("#dusk-bulk [value=read]"),
  ]);
  await count(1);
  await filter("read", "yes", 20);
  await p.locator('[name="entries[]"]').first().check();
  await Promise.all([
    p.waitForNavigation(),
    p.click("#dusk-bulk [value=unread]"),
  ]);
  await count(19);
  await filter("unread", "yes", 2);
  console.log(
    "PASS",
    browser.version(),
    "390px, 23 entries, combined filters, page reset, absent/zero read state, 20-item update, reverse update, invalid nonce/task/ID, oversized batch and subscriber denial",
  );
} finally {
  await browser.close();
}
