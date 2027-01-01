import { chromium, firefox, webkit } from "playwright";
import assert from "node:assert/strict";
const { BASE, PAGE, CHROME } = process.env;
assert.match(BASE, /^http:\/\/127\.0\.0\.1:\d+$/);
const url = BASE + "/?page_id=" + PAGE;
for (const engine of [chromium, firefox, webkit]) {
  const browser = await engine.launch({
    executablePath: engine === chromium ? CHROME : undefined,
  });
  try {
    const page = await browser.newPage({
      viewport: { width: 390, height: 844 },
      reducedMotion: "reduce",
    });
    const errors = [];
    page.on("pageerror", (err) => errors.push(err.message));
    page.setDefaultTimeout(8000);
    await page.goto(url, { waitUntil: "domcontentloaded", timeout: 30000 });
    const main = page.locator(".db-page");
    assert.equal(await main.locator(".db-markup strong").innerText(), "Salt");
    assert.equal(
      await main
        .locator('script,img,[onclick],[onerror],a[href^="javascript:"]')
        .count(),
      0,
    );
    assert.ok(
      await main
        .locator("textPath")
        .evaluate(
          (el) =>
            el.getComputedTextLength() > 0 &&
            document.getElementById(el.getAttribute("href").slice(1)) !== null,
        ),
    );
    await main.locator("summary").press("Enter");
    assert.ok(await main.getByText("Waves, wind and time.").isVisible());
    const destination = await main
      .locator(".db-readmore a")
      .getAttribute("href");
    assert.notEqual(destination, url);
    assert.ok(
      (await (await page.request.get(destination)).text()).includes(
        "Dune trail",
      ),
    );
    const links = await main
      .locator(".db-sharelinks a")
      .evaluateAll((nodes) => nodes.map((el) => decodeURIComponent(el.href)));
    assert.equal(links.length, 4);
    assert.ok(links.every((link) => link.endsWith(url)));
    const tracks = main.locator(".db-playlist button");
    assert.equal(await tracks.count(), 2);
    await tracks.last().click();
    assert.equal(
      await main.locator("[aria-selected=true]").innerText(),
      "Teal",
    );
    assert.equal(await main.locator("figcaption:visible").innerText(), "Teal");
    if (engine === chromium) {
      await tracks.first().click();
      await main.locator("video:visible").evaluate((el) => el.play());
      await page.waitForFunction(
        () => document.querySelector(".db-playlist video").currentTime > 0,
      );
      await page.waitForFunction(
        () =>
          document.querySelector(".db-playlist [aria-selected=true]")
            .textContent === "Teal",
      );
      console.log("PASS Chrome WebM playback and automatic advance");
      await main.screenshot({ path: "collection.png" });
    }
    assert.ok(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    );
    assert.deepEqual(errors, []);
    console.log(
      "PASS",
      engine.name(),
      browser.version(),
      "390px, curve, disclosure keyboard, safe markup, permalink, share destinations, playlist selection and missing attachment exclusion",
    );
  } finally {
    await browser.close();
  }
}
