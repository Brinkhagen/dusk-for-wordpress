import { chromium, firefox, webkit } from "playwright";
import assert from "node:assert/strict";
import fs from "node:fs";
import { createRequire } from "node:module";
const {
  BASE,
  LOGIN,
  PASS,
  PAGE,
  OUT,
  CHROME,
  ENGINE = "chromium",
} = process.env;
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE) || !PAGE || !OUT)
  throw Error("Use an isolated local fixture.");
const browser = await { chromium, firefox, webkit }[ENGINE].launch({
  executablePath: ENGINE === "chromium" ? CHROME : undefined,
});
const context = await browser.newContext({
  viewport: { width: 1500, height: 990 },
});
const page = await context.newPage();
const editor = BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE;
const publicUrl = BASE + "/?page_id=" + PAGE;
const api = BASE + "/?rest_route=/dusk-builder/v1/pages/" + PAGE;
const root = page.locator("#dusk-root");
const button = (name) => root.getByRole("button", { name, exact: true });
const shot = (name) => page.screenshot({ path: OUT + "/" + name + ".png" });
const problems = [];
page.on("pageerror", (e) => problems.push(e.message));
page.on("dialog", (d) => d.accept());
page.setDefaultTimeout(30000);
try {
  assert.equal((await page.request.get(api)).status(), 401);
  await page.goto(BASE + "/wp-login.php");
  if (ENGINE === "webkit") {
    await context.request.post(BASE + "/wp-login.php", {
      form: { log: LOGIN, pwd: PASS, "wp-submit": "Log In", testcookie: "1" },
      maxRedirects: 0,
    });
  } else {
    await page.fill("#user_login", LOGIN);
    await page.fill("#user_pass", PASS);
    await page.click("#wp-submit");
    await page.waitForURL("**/wp-admin/**");
  }
  await page.goto(editor.split("&")[0]);
  console.log((await root.innerText()).slice(0, 120));
  await page.goto(editor);
  await root.locator(".db-app").waitFor();
  const de = (await root.innerText()).includes("Studiovorlage");
  console.log("DE", de);
  const label = (en, ger) => (de ? ger : en);
  if (process.env.BENCH) {
    const results = {};
    for (const n of [30, 250, 1000, 3000]) {
      const path = "/dusk-builder/v1/pages/" + PAGE;
      const load = await page.evaluate(
        async ({ n, path }) => {
          const state = await wp.apiFetch({ path });
          const doc = {
            version: 1,
            accent: "#654321",
            rows: Array.from({ length: n }, (_, i) => ({
              id: "row" + i,
              type: i % 10 ? "text" : "stack",
              text: "Row " + i,
              extra: "",
              depth: i % 10 ? 1 : 0,
              size: 18,
              tablet: 16,
              phone: 15,
              space: 8,
              show: "all",
              tone: "plain",
              align: "start",
            })),
          };
          const t = performance.now();
          await wp.apiFetch({
            path,
            method: "POST",
            data: { op: "draft", doc, rev: state.rev },
          });
          return performance.now() - t;
        },
        { n, path },
      );
      const t = Date.now();
      await page.reload();
      await root
        .locator(".db-block")
        .nth(n - 1)
        .waitFor({ state: "attached", timeout: 45000 });
      const reopen = Date.now() - t;
      const selection = await page.evaluate(async () => {
        const rows = document.querySelectorAll(".db-block"),
          times = [];
        for (let i = 0; i < 20; i++) {
          const start = performance.now();
          rows[1 + (i % 8)].click();
          await new Promise((resolve) =>
            requestAnimationFrame(() => requestAnimationFrame(resolve)),
          );
          if (!rows[1 + (i % 8)].matches("[aria-pressed=true]"))
            throw Error("selection");
          times.push(performance.now() - start);
        }
        return times;
      });
      const result = { load, reopen, selection };
      if (ENGINE === "chromium") {
        const session = await context.newCDPSession(page);
        await session.send("HeapProfiler.collectGarbage");
        result.heap = (await session.send("Runtime.getHeapUsage")).usedSize;
        result.nodes = await page.locator("*").count();
        await session.detach();
      }
      results[n] = result;
      console.log(n, load, reopen, [...selection].sort((a, b) => a - b)[18]);
    }
    fs.writeFileSync(
      OUT + "/browser-results.json",
      JSON.stringify(results, null, 2),
    );
  } else if (process.env.CAPTURE) {
    await root.locator("header select").selectOption("dark");
    if (await page.evaluate(() => document.documentElement.dir === "rtl")) {
      assert.ok((await root.innerText()).includes("العناصر"));
      console.log("Arabic RTL catalog active");
    }
    await shot("dark");
    await page.setViewportSize({ width: 390, height: 844 });
    await shot("mobile");
    assert.ok(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    );
    console.log(
      "overflow",
      await page.evaluate(
        () => document.documentElement.scrollWidth - innerWidth,
      ),
    );
  } else {
    await button(
      label("Use studio template", "Studiovorlage verwenden"),
    ).click();
    await root
      .locator(".db-meta [role=status]")
      .filter({ hasText: label("Draft saved", "Entwurf gespeichert") })
      .waitFor();
    assert.ok(
      !(await (await page.request.get(publicUrl)).text()).includes("db-page"),
    );
    await root.locator(".db-block.heading").first().click();
    await root.locator("aside.right textarea").first().fill("Studio Aurora");
    await button(label("Undo", "Rückgängig")).click();
    assert.ok(!(await root.innerText()).includes("Studio Aurora"));
    await button(label("Redo", "Wiederholen")).click();
    await button(label("Save draft", "Entwurf speichern")).click();
    await root
      .locator(".db-meta [role=status]")
      .filter({ hasText: label("Draft saved", "Entwurf gespeichert") })
      .waitFor();
    await page.reload();
    await root.locator(".db-block.heading").first().waitFor();
    assert.ok((await root.innerText()).includes("Studio Aurora"));
    await shot("editor");
    if (ENGINE === "chromium") {
      const first = root.locator(".db-block.heading").first();
      const before = root.locator(".db-block.site").first();
      await root.locator(".db-palette button").nth(3).dragTo(before);
      assert.equal(await root.locator(".db-block").count(), 9);
      await button(label("Undo", "Rückgängig")).click();
      await first.click({ button: "right" });
      await root
        .locator(".db-context")
        .getByText(label("Duplicate", "Duplizieren"))
        .click();
      assert.equal(await root.locator(".db-block").count(), 9);
      await button(label("Undo", "Rückgängig")).click();
      await first.click();
      await first.press("Control+d");
      assert.equal(await root.locator(".db-block").count(), 9);
      await button(label("Undo", "Rückgängig")).click();
      await first.click();
      const grip = root.locator(".db-grip");
      const box = await first.boundingBox();
      const knob = await grip.boundingBox();
      assert.ok(Math.abs(knob.x + knob.width / 2 - box.x - box.width / 2) < 2);
      assert.ok(Math.abs(knob.y + knob.height - box.y - box.height) < 12);
      await grip.press("ArrowDown");
      assert.equal(
        await root.locator(".right input[type=range]").last().inputValue(),
        "13",
      );
      await button(label("Undo", "Rückgängig")).click();
      const left = root.locator("aside.left");
      await left.locator(".db-dock button").nth(1).click();
      await root.locator(".left.db-float").waitFor();
      await left.locator(".db-dock button").nth(2).click();
      await root.locator(".left.db-folded").waitFor();
      await left.locator(".db-dock button").nth(1).click();
      await button(label("Outline", "Struktur")).click();
      await root.locator(".db-layer").first().locator("button").first().click();
      assert.equal(await root.locator(".db-layer").count(), 4);
      await shot("layers");
      await button(label("Elements", "Elemente")).click();
      console.log("context, shortcut, padding, panels and outline passed");
      await first.dblclick();
      const inline = root.locator(".db-inline");
      await inline.fill("Inline edit");
      await inline.press("Escape");
      assert.equal(await first.textContent(), "Inline edit");
      await button(label("Undo", "Rückgängig")).click();
      assert.equal(await first.textContent(), "Studio Aurora");
      await button(label("Focus mode", "Fokusmodus")).click();
      assert.equal(await root.locator("aside.right").isVisible(), false);
      await page.keyboard.press("Escape");
      await root.locator("aside.right").waitFor();
      console.log("inline and focus passed");
      await first.dragTo(before);
      assert.ok(
        (await root.locator(".db-block").nth(1).innerText()).includes(
          "Studio Aurora",
        ),
      );
      await button(label("Undo", "Rückgängig")).click();
      await first.focus();
      await page.keyboard.press("Enter");
      await button(label("Move up", "Nach oben")).click();
      assert.ok(
        (await root.locator(".db-block").nth(1).innerText()).includes(
          "Studio Aurora",
        ),
      );
      await button(label("Undo", "Rückgängig")).click();
      await button(label("Library", "Bibliothek")).click();
      const title = label("Template name", "Vorlagenname");
      await root.getByLabel(title).fill("Studio fragment");
      await button(label("Save selection", "Auswahl speichern")).click();
      await root.locator(".db-snapshot").last().waitFor();
      await root
        .locator(".db-snapshot")
        .last()
        .locator("button")
        .first()
        .click();
      await page.waitForFunction(
        () => document.querySelectorAll(".db-block").length > 8,
      );
      await button(label("Undo", "Rückgängig")).click();
      await root
        .locator(".db-snapshot")
        .last()
        .locator("button")
        .last()
        .click();
      await root.locator(".db-snapshot").waitFor({ state: "detached" });
      console.log("save fragment, reuse and remove passed");
      const [download] = await Promise.all([
        page.waitForEvent("download"),
        button(label("Export JSON", "JSON exportieren")).click(),
      ]);
      const file = await download.path();
      const layout = JSON.parse(fs.readFileSync(file, "utf8"));
      assert.equal(layout.rows.length, 8);
      layout.rows[2].text = "Imported fixture";
      await root.locator("input[type=file]").setInputFiles({
        name: "fixture.json",
        mimeType: "application/json",
        buffer: Buffer.from(JSON.stringify(layout)),
      });
      await root
        .locator(".db-block.heading")
        .getByText("Imported fixture")
        .or(root.getByText("Imported fixture", { exact: true }))
        .first()
        .waitFor();
      await button(label("Undo", "Rückgängig")).click();
      await button(label("Elements", "Elemente")).click();
      assert.equal(
        (
          await page.request.post(api, {
            headers: { "X-WP-Nonce": "invalid" },
            data: { op: "draft" },
          })
        ).status(),
        403,
      );
      console.log("drag, keyboard, JSON and nonce passed");
    }
    await page.addScriptTag({
      path: createRequire(import.meta.url).resolve("axe-core/axe.min.js"),
    });
    console.log(
      "axe",
      JSON.stringify(
        await page.evaluate(async () =>
          (await axe.run("#dusk-root")).violations.map((v) => [
            v.id,
            v.nodes.length,
            v.nodes[0].target,
          ]),
        ),
      ),
    );
    await button(label("Preview", "Vorschau")).click();
    await page
      .frameLocator("#dusk-root iframe")
      .getByText("Studio Aurora")
      .waitFor();
    await shot("preview");
    await page.keyboard.press("Escape");
    const second = await context.newPage();
    await second.goto(editor);
    await second.locator(".db-app").waitFor();
    await button(label("Apply layout", "Layout anwenden")).click();
    await root.locator(".db-meta a").waitFor();
    const visitor = await browser.newPage();
    await visitor.goto(publicUrl);
    console.log(
      "public",
      (await visitor.locator("body").innerText()).slice(0, 190),
    );
    await visitor.locator(".db-page").getByText("Studio Aurora").waitFor();
    await visitor.screenshot({ path: OUT + "/public.png" });
    await second.locator(".db-app header button").nth(3).click();
    await second
      .locator(".db-meta [role=status]")
      .filter({ hasText: /Newer|Neuere/ })
      .waitFor();
    const status = await page.evaluate(async (api) => {
      const result = await wp.apiFetch({
        path:
          "/dusk-builder/v1/pages/" +
          new URL(api).searchParams.get("rest_route").split("/").pop(),
      });
      const statuses = [];
      for (const patch of [
        { version: 9 },
        { accent: "red" },
        { rows: [{ type: "unknown" }] },
      ]) {
        try {
          await wp.apiFetch({
            path:
              "/dusk-builder/v1/pages/" +
              new URL(api).searchParams.get("rest_route").split("/").pop(),
            method: "POST",
            data: {
              op: "draft",
              doc: { ...result.draft, ...patch },
              rev: result.rev,
            },
          });
        } catch (e) {
          statuses.push(e.data.status);
        }
      }
      return statuses;
    }, api);
    assert.deepEqual(status, [400, 400, 400]);

    const section = async (scope) =>
      page.evaluate(
        async ({ scope, page }) => {
          const state = await wp.apiFetch({
            path: "/dusk-builder/v1/pages/" + page,
          });
          return wp.apiFetch({
            path: "/dusk-builder/v1/sections/footer",
            method: "POST",
            data: { scope, page, rev: state.rev },
          });
        },
        { scope, page: Number(PAGE) },
      );
    try {
      await section("page");
      await visitor.reload();
      assert.equal(await visitor.locator(".db-page").count(), 2);
    } finally {
      await section("off");
    }
    if (ENGINE === "chromium") {
      for (const [slot, url] of [
        ["single", "/?p=1"],
        ["search", "/?s=studio"],
        ["error", "/?p=999991"],
        ["archive", "/"],
      ]) {
        const assign = async (scope, filters = {}) =>
          page.evaluate(
            async ({ slot, scope, id, filters }) => {
              const state = await wp.apiFetch({
                path: "/dusk-builder/v1/pages/" + id,
              });
              await wp.apiFetch({
                path: "/dusk-builder/v1/sections/" + slot,
                method: "POST",
                data: { scope, page: id, rev: state.rev, filters },
              });
            },
            { slot, scope, id: Number(PAGE), filters },
          );
        try {
          if (slot === "single") {
            await assign(slot, { include: "1", exclude: "1" });
            await visitor.goto(BASE + url);
            assert.equal(await visitor.locator("#dusk-main").count(), 0);
          }
          await assign(slot, slot === "single" ? { include: "1" } : {});
          await visitor.goto(BASE + url);
          await visitor
            .locator("#dusk-main")
            .getByText("Studio Aurora")
            .waitFor();
          if (slot === "single")
            await visitor.screenshot({ path: OUT + "/route.png" });
        } finally {
          await assign("off");
        }
        await visitor.reload();
        assert.equal(await visitor.locator("#dusk-main").count(), 0);
        console.log(slot, "route and fallback passed");
      }
      await visitor.goto(publicUrl);
    }
    await button(label("Library", "Bibliothek")).click();
    await button(
      label("Restore original content", "Original wiederherstellen"),
    ).click();
    await root
      .locator(".db-meta [role=status]")
      .filter({ hasText: /Original/ })
      .waitFor();
    await visitor.reload();
    assert.equal(await visitor.locator(".db-page").count(), 0);
    assert.ok(
      (await visitor.locator("body").innerText()).includes("Original studio"),
    );
  }
  if (!process.env.BENCH && !process.env.CAPTURE && ENGINE === "chromium") {
    const extra = await page.evaluate(
      async ({ id, media }) => {
        const path = "/dusk-builder/v1/pages/" + id;
        const state = await wp.apiFetch({ path });
        const proto = state.draft.rows[2];
        const rows = [
          "heading",
          "contact",
          "modal",
          "table",
          "accordion",
          "modal",
          "tabs",
          "slides",
          "counter",
          "pricing",
          "drawer",
          "contents",
          "contactlinks",
          "profilelinks",
          "reading",
          "social",
          "announcement",
          ...(media ? ["carousel"] : []),
        ].map((type, i) => ({
          ...proto,
          type,
          id: "fixture" + i,
          text: [
            "Atelier Nord",
            "Projekt anfragen",
            "Mehr erfahren",
            "Leistungen",
            "Fragen und Antworten",
            "Öffnungszeiten",
            "Entwurf",
            "Ablauf",
            "Aufträge",
            "Preise",
            "Menü",
            "Inhalt",
            "Kontakt",
            "Profil",
            "Fortschritt",
            "Netzwerke",
            "Aktuell",
            "Bildfolge",
          ][i],
          depth: 0,
          size: 18,
          extra:
            type === "contactlinks"
              ? "E-Mail|mailto:fixture@example.invalid\nAnrufen|tel:+493012345"
              : ["profilelinks", "drawer", "social", "announcement"].includes(
                    type,
                  )
                ? "Anfang|/\nKontakt|/kontakt"
                : type === "carousel"
                  ? media
                  : i === 6 || i === 7 || i === 9
                    ? "Start|Briefing\nZiel|Übergabe"
                    : i === 8
                      ? "180"
                      : i === 2
                        ? "Dialog body"
                        : i === 3
                          ? "Webdesign|Auf Anfrage"
                          : i === 4
                            ? "Wie geht es weiter?|Wir melden uns."
                            : "",
          opts:
            i === 1
              ? {
                  steps: true,
                  fields: [
                    {
                      label: "Projektart",
                      kind: "select",
                      choices: "Website,Shop",
                      required: true,
                    },
                    {
                      label: "Artikel",
                      kind: "number",
                      choices: "",
                      required: true,
                      when: { source: 0, op: "equals", value: "Shop" },
                    },
                    {
                      label: "Marke",
                      kind: "text",
                      choices: "",
                      required: true,
                      when: { source: 1, op: "filled", value: "" },
                    },
                  ],
                }
              : i === 5
                ? { trigger: "delay", once: true }
                : { motion: "fade", phoneSpace: 4, global: true },
        }));
        return wp.apiFetch({
          path,
          method: "POST",
          data: {
            rev: state.rev,
            op: "publish",
            doc: { ...state.draft, rows },
          },
        });
      },
      { id: PAGE, media: process.env.TEST_MEDIA },
    );
    const check = await browser.newPage();
    check.on("pageerror", (e) => problems.push(e.message));
    await check.goto(publicUrl);
    assert.equal(
      await check.locator(".db-contact select[required] option").count(),
      3,
    );
    await check.locator("[data-dusk-open]").first().click();
    await check.locator("dialog[open]").waitFor();
    await check.keyboard.press("Escape");
    await check.locator("dialog[open]").waitFor({ state: "detached" });
    await check
      .locator("summary")
      .filter({ hasText: "Wie geht es weiter?" })
      .first()
      .click();
    assert.equal(
      await check.locator(".db-table td").innerText(),
      "Auf Anfrage",
    );
    await check
      .locator("dialog[data-trigger=delay][open]")
      .waitFor({ timeout: 6000 });
    await check.keyboard.press("Escape");
    await check.reload();
    await check.waitForTimeout(3300);
    assert.equal(await check.locator("dialog[open]").count(), 0);
    const form = check.locator("form.db-contact");
    const number = form.locator("[name=answer_1]"),
      brand = form.locator("[name=answer_2]");
    const [back, next] = await form.locator("[data-db-steps] button").all();
    await next.click();
    assert.equal(
      await form.locator("[name=reply]").getAttribute("aria-invalid"),
      "true",
    );
    await form.locator("[name=reply]").fill("a@example.invalid");
    await form.locator("[name=reply]").press("Enter");
    assert.ok(await number.isDisabled());
    await form.locator("select").selectOption("Shop");
    assert.ok(await number.isEnabled());
    assert.ok(await brand.isDisabled());
    await next.click();
    await number.fill("14");
    assert.ok(await brand.isEnabled());
    await next.click();
    await brand.fill("Dusk");
    await next.click();
    assert.ok(await form.locator("[name=message]").isVisible());
    await back.click();
    await back.click();
    await back.click();
    await form.locator("select").selectOption("Website");
    await next.click();
    assert.ok(await form.locator("[name=message]").isVisible());
    await form.locator("[type=submit]").click();
    assert.ok(await form.locator("[role=alert]").innerText());
    await form.screenshot({ path: OUT + "/steps.png" });
    const plain = await browser.newPage({ javaScriptEnabled: false });
    await plain.goto(publicUrl);
    assert.equal(await plain.locator(".db-contact label:visible").count(), 5);
    await plain.close();
    console.log(
      "steps, enter, inline validation, branching, back, disabled controls and no-script markup passed",
    );
    assert.ok((await number.isDisabled()) && (await brand.isDisabled()));
    await check.locator(".db-tabs [role=tab]").first().press("ArrowRight");
    assert.ok(
      (
        await check.locator(".db-tabs [role=tabpanel]:visible").innerText()
      ).includes("Übergabe"),
    );
    await check.locator(".db-slides [data-db-slides] button").last().click();
    assert.equal(
      await check.locator(".db-slides [data-db-slides] output").innerText(),
      "2 / 2",
    );
    if (process.env.TEST_MEDIA) {
      await check
        .locator(".db-carousel [data-db-slides] button")
        .last()
        .click();
      const figure = check.locator(".db-carousel figure:visible");
      assert.equal(await figure.locator("figcaption").innerText(), "Second");
      assert.ok(
        await figure
          .locator("img")
          .evaluate((el) => el.complete && el.naturalWidth > 0),
      );
      console.log("WordPress attachment carousel passed");
    }
    const drawer = check.locator(".db-drawer button[aria-haspopup=dialog]");
    await drawer.click();
    assert.equal(
      await check.locator(".db-drawer-panel[open] nav a").count(),
      2,
    );
    await check.keyboard.press("Escape");
    await check
      .locator(".db-drawer-panel[open]")
      .waitFor({ state: "detached" });
    assert.ok(await drawer.evaluate((el) => document.activeElement === el));
    assert.equal(
      await check.locator(".db-contactlinks a").last().getAttribute("href"),
      "tel:+493012345",
    );
    assert.equal(await check.locator(".db-profilelinks a").count(), 2);
    assert.equal(await check.locator(".db-social a").count(), 2);
    const target = await check
      .locator(".db-contents a")
      .first()
      .getAttribute("href");
    assert.equal(await check.locator(target).innerText(), "Atelier Nord");
    await check.evaluate(() =>
      scrollTo(0, document.documentElement.scrollHeight),
    );
    await check.waitForFunction(
      () => document.querySelector("[data-db-reading]").value > 95,
    );
    console.log(
      "drawer focus, contact protocols, link lists, heading targets and reading progress passed",
    );
    await check.emulateMedia({ reducedMotion: "reduce" });
    assert.equal(
      await check
        .locator(".db-fade")
        .first()
        .evaluate((el) => getComputedStyle(el).animationName),
      "none",
    );
    console.log("chained conditions, keyboard tabs and slides passed");
    await check.setViewportSize({ width: 390, height: 844 });
    assert.equal(
      await check
        .locator(".db-item")
        .first()
        .evaluate((el) => getComputedStyle(el).paddingTop),
      "4px",
    );
    await page.reload();
    await root.locator(".db-block.contact").click();
    assert.ok(
      await root
        .locator(".db-block.contact")
        .evaluate((el) => el.scrollHeight <= el.clientHeight + 1),
    );
    await shot("form");
    await page.evaluate(
      async ({ id, rev }) => {
        const path = "/dusk-builder/v1/pages/" + id;
        const state = await wp.apiFetch({ path });
        await wp.apiFetch({
          path,
          method: "POST",
          data: { rev, op: "detach", doc: state.history[0].doc },
        });
      },
      { id: PAGE, rev: extra.rev },
    );
    console.log("typed form, modal, accordion and table passed");
  }
  assert.deepEqual(problems, []);
  console.log("passed", browser.version());
} catch (e) {
  console.log(problems, (await root.innerText().catch(() => "")).slice(0, 650));
  await shot("failure");
  throw e;
} finally {
  await browser.close();
}
