import assert from "node:assert/strict";
import { chromium } from "playwright";
const { BASE, PAGE, LOGIN, PASS, CHROME } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
assert.match(PAGE, /^\d+$/);
const browser = await chromium.launch({ executablePath: CHROME });
try {
  const ctx = await browser.newContext({
    viewport: { width: 1500, height: 990 },
  });
  const requests = [];
  const intercept = (route) => {
    const u = new URL(route.request().url());
    if (u.origin === BASE) return route.continue();
    if (["www.google.com", "www.facebook.com"].includes(u.hostname))
      requests.push(u.href);
    return route.fulfill({
      contentType: "text/html",
      body: "<p>Local mock</p>",
    });
  };
  await ctx.route("**/*", intercept);
  const p = await ctx.newPage();
  p.setDefaultTimeout(16000);
  await p.goto(BASE + "/wp-login.php");
  await p.fill("#user_login", LOGIN);
  await p.fill("#user_pass", PASS);
  await Promise.all([p.waitForURL("**/wp-admin/**"), p.click("#wp-submit")]);
  await p.goto(BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE);
  const root = p.locator("#dusk-root");
  const fb = "https://www.facebook.com/Example";
  for (const [name, url] of [
    ["Google Maps", "https://www.google.com/maps/embed?pb=!1m2!2d8.5"],
    ["Facebook page", fb],
    ["Facebook post", fb + "/posts/123"],
    ["Facebook video", fb + "/videos/456"],
    ["Share on Facebook", ""],
  ]) {
    await root
      .locator(".db-palette button")
      .filter({ hasText: new RegExp("^" + name + "$") })
      .click();
    if (url)
      await root
        .getByLabel(
          name === "Google Maps"
            ? "Google Maps embed URL (src only)"
            : "Public Facebook URL without tracking parameters",
          { exact: true },
        )
        .fill(url);
  }
  p.once("dialog", (d) => d.accept());
  const done = p.waitForResponse(
    (r) =>
      r.request().method() === "POST" &&
      r.request().postData()?.includes('"publish"'),
  );
  await root.getByRole("button", { name: "Apply layout", exact: true }).click();
  assert.ok((await done).ok());
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  await guest.route("**/*", intercept);
  await guest.goto(BASE + "/?page_id=" + PAGE);
  const buttons = guest.locator("button[data-db-embed]");
  assert.equal(await buttons.count(), 4);
  assert.equal(await guest.locator(".db-page iframe").count(), 0);
  assert.deepEqual(requests, []);
  assert.equal(
    new URL(
      await guest.locator(".db-fbshare a").getAttribute("href"),
    ).searchParams.get("u"),
    BASE + "/?page_id=" + PAGE,
  );
  for (const [i, path] of [
    "/maps/embed",
    "/plugins/page.php",
    "/plugins/post.php",
    "/plugins/video.php",
  ].entries()) {
    const b = buttons.nth(i);
    await b.focus();
    const hit = guest.waitForRequest(
      (r) => new URL(r.url()).pathname === path,
      { timeout: 5000 },
    );
    await b.press("Enter");
    await hit;
    assert.equal(await b.getAttribute("aria-expanded"), "true");
    const iframe = guest.locator(".db-page iframe");
    assert.equal(await iframe.getAttribute("referrerpolicy"), "no-referrer");
    assert.ok(await iframe.getAttribute("title"));
    await b.press("Space");
    assert.equal(await iframe.count(), 0);
  }
  assert.equal(requests.length, 4);
  console.log(
    "PASS",
    browser.version(),
    "five insertions, REST publish, 390px, no initial provider requests, four intercepted keyboard loads and removals, public share destination. No live provider requests.",
  );
} finally {
  await browser.close();
}
