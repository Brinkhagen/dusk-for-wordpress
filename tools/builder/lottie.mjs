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
  const doc = {
    v: "5.9.0",
    w: 200,
    h: 100,
    fr: 30,
    ip: 0,
    op: 120,
    layers: [
      {
        ty: 1,
        sc: "#cc3300",
        sw: 20,
        sh: 20,
        ip: 0,
        op: 120,
        ks: {
          p: {
            a: 1,
            k: [
              { t: 0, s: [0, 0] },
              { t: 120, s: [180, 0] },
            ],
          },
        },
      },
    ],
  };
  await root
    .locator(".db-palette button")
    .filter({ hasText: /^Lottie solids$/ })
    .click();
  await root.getByLabel(/Local Lottie JSON/).fill(JSON.stringify(doc));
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
  const draw = () =>
    guest.locator(".db-lottie canvas").evaluate((canvas) => {
      const ctx = canvas.getContext("2d");
      const line = ctx.getImageData(0, 5, 200, 1).data;
      return line.findIndex((v, i) => i % 4 === 0 && v === 204) / 4;
    });
  assert.equal(await draw(), 0);
  await guest.waitForTimeout(300);
  assert.equal(await draw(), 0);
  await guest.getByRole("button", { name: "Play animation" }).click();
  await guest.waitForTimeout(600);
  await guest.getByRole("button", { name: "Pause animation" }).click();
  const stopped = await draw();
  assert.ok(stopped > 0);
  await guest.waitForTimeout(300);
  assert.equal(await draw(), stopped);
  await guest.getByRole("button", { name: "Play animation" }).click();
  await guest.waitForTimeout(350);
  assert.ok((await draw()) > stopped);
  assert.deepEqual(requests, []);
  console.log(
    "PASS",
    browser.version(),
    "local solid layer, static first frame, pixel movement, pause and resume at 390px",
  );
} finally {
  await browser.close();
}
