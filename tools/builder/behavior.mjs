import { fileURLToPath } from "node:url";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "playwright";
import { kinds, create, insert, command } from "./engine.ts";

if (process.argv[2] === "--rows") {
  console.log(
    JSON.stringify(kinds.map((kind) => create(kind, "RTL · اختبار"))),
  );
  process.exit(0);
}
const fixture = JSON.parse(readFileSync(process.argv[2], "utf8"));
assert.equal(fixture.checks.length, 20 + 2 * kinds.length);
console.log(
  "WordPress",
  fixture.wp,
  "PHP",
  fixture.php,
  fixture.checks.length,
  "checks",
);
assert.equal(new Set(kinds).size, kinds.length);
for (const kind of kinds) {
  const start = {
    doc: { version: 1, accent: "#123456", rows: [] },
    selected: "",
  };
  const frame = insert(start, create(kind, "RTL · اختبار"));
  const copy = command(JSON.parse(JSON.stringify(frame)), "duplicate");
  assert.equal(copy.doc.rows.length, 2);
  assert.notEqual(copy.doc.rows[0].id, copy.doc.rows[1].id);
  assert.deepEqual(command(copy, "delete").doc, frame.doc);
}
console.log(kinds.length, "engine insert, JSON, duplicate, delete cases");

const browser = await chromium.launch({
  executablePath: process.env.CHROME || undefined,
});
try {
  console.log("Chromium", browser.version());
  for (const [dir, width] of [
    ["ltr", 1280],
    ["rtl", 390],
  ]) {
    const page = await browser.newPage({
      viewport: { width, height: 700 },
      reducedMotion: "reduce",
    });
    page.setDefaultTimeout(2500);
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.route("**/*", (route) => route.abort());
    await page.clock.install({ time: new Date("2030-01-01T00:00:30Z") });
    await page.setContent(
      '<!doctype html><html dir="' +
        dir +
        '"><body>' +
        fixture.html +
        '<div style="height:3000px"></div></body></html>',
    );
    const el = (s) => page.locator(s);
    assert.equal(await el(".db-portfolio article:visible").count(), 2);
    assert.equal(await el(".db-playlist video:visible").count(), 2);
    await page.addScriptTag({
      path: fileURLToPath(
        new URL("../../plugins/dusk-builder/interactions.js", import.meta.url),
      ),
    });
    assert.equal(await el(".db-playlist video:visible").count(), 1);
    await el(".db-playlist button")
      .first()
      .press(dir === "rtl" ? "ArrowLeft" : "ArrowRight");
    assert.equal(
      await el(".db-playlist figcaption:visible").innerText(),
      "Second",
    );
    await el(".db-playlist button").last().press("Home");
    assert.equal(
      await el(".db-playlist figcaption:visible").innerText(),
      "First",
    );
    await el(".db-megamenu summary").press("Enter");
    assert.deepEqual(await el(".db-megamenu a:visible").allTextContents(), [
      "One",
      "Three",
      "Two",
    ]);
    await el(".db-readmore summary").press("Space");
    assert.equal(
      await el(".db-readmore p:visible").innerText(),
      "<script>bad()</script>",
    );
    assert.equal(await el(".db-readmore script").count(), 0);
    const chooser = el(".db-portfolio select");
    const forward = el(".db-portfolio button").last();
    const card = el(".db-portfolio article:visible h3");
    assert.equal(await card.innerText(), "Alpha");
    await forward.press("Enter");
    assert.equal(await card.innerText(), "Bravo");
    await forward.press("Space");
    assert.equal(await card.innerText(), "Alpha");
    assert.equal(await chooser.locator("option").count(), 3);
    await chooser.selectOption({ label: "Coast" });
    assert.equal(await card.innerText(), "Bravo");
    assert.ok(await forward.isDisabled());
    await chooser.selectOption("");
    await el(".db-portfolio button").first().click();
    assert.equal(await card.innerText(), "Bravo");
    console.log(
      "PASS portfolio category isolation, filtering, single result, keyboard and wrap",
      dir,
    );
    assert.deepEqual(await el(".db-portfolio h3").allTextContents(), [
      "Alpha",
      "Bravo",
    ]);
    assert.match(
      await el(".db-categoryimage img").getAttribute("src"),
      /cover\.jpg$/,
    );
    assert.equal(await el(".db-sharelinks a[rel=noreferrer]").count(), 2);
    assert.equal(
      await el(".db-maplink a").getAttribute("href"),
      "https://www.openstreetmap.org/search?query=A%20%26%20B",
    );
    assert.deepEqual(
      await el(".db-paylink a").evaluateAll((links) =>
        links.map((a) => a.hostname),
      ),
      ["buy.stripe.com", "www.paypal.com"],
    );
    assert.equal(await el(".db-prices > div").count(), 2);
    assert.deepEqual(await el(".db-table td").allTextContents(), ["11", "22"]);
    await el(".db-accordion summary").press("Enter");
    assert.equal(await el(".db-accordion details[open]").count(), 1);
    assert.equal(
      await el(".db-progress progress").getAttribute("value"),
      "100",
    );
    assert.equal(await el(".db-stars [aria-hidden]").innerText(), "★★★★★");
    assert.equal(
      await el(".db-spacer > div").evaluate((e) => e.style.height),
      "500px",
    );
    assert.equal(await el(".db-rich strong").innerText(), "Allowed");
    assert.equal(await el(".db-rich script").count(), 0);
    assert.equal(await el("#db-anchor-lab-one").count(), 1);
    assert.deepEqual(await el(".db-posts a").allTextContents(), ["Alpha"]);
    assert.equal(await el(".db-gallery.db-item img").count(), 1);
    await el(".db-tabs button").first().press("End");
    assert.equal(
      await el(".db-tabs [role=tabpanel]:visible p").innerText(),
      "two",
    );
    await el(".db-slides button").first().click();
    assert.equal(await el(".db-slides output").innerText(), "2 / 2");
    assert.equal(await el(".db-counter strong").innerText(), "125");
    assert.ok(
      await el(".db-contents a").evaluate(
        (a) =>
          document.getElementById(a.hash.slice(1))?.textContent === "heading",
      ),
    );
    assert.match(
      await el(".db-countdown time").innerText(),
      /^00:00:[123][0-9]$/,
    );
    await page.clock.fastForward(31000);
    assert.equal(await el(".db-countdown time").innerText(), "00:00:00");
    assert.ok(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    );
    await el("html").dispatchEvent("pointerleave", {
      pointerType: "touch",
      clientY: 0,
    });
    assert.equal(await el("dialog[open]").count(), 0);
    await el("html").dispatchEvent("pointerleave", {
      pointerType: "mouse",
      clientY: 0,
    });
    await el("dialog[data-trigger=exit][open]").waitFor();
    await page.keyboard.press("Escape");
    await page.evaluate(() => scrollTo(0, document.body.scrollHeight));
    await el("dialog[data-trigger=scroll][open]").waitFor();
    await page.waitForFunction(
      () => document.querySelector("[data-db-reading]").value === 100,
    );
    assert.deepEqual(errors, []);
    console.log("PASS", dir, width);
    await page.close();
  }
} finally {
  await browser.close();
}
