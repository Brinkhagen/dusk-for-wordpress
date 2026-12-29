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
  const media = process.env.TEST_IMAGE;
  assert.match(media, /^[1-9]\d*$/);
  await root.locator(".db-app").waitFor();
  await page.evaluate(
    async ({ id, media }) => {
      const path = "/dusk-builder/v1/pages/" + id;
      const state = await wp.apiFetch({ path });
      if (state.rev) throw Error("Fresh page required");
      const rows = ["image", "curve", "flip", "playlist"].map((type, i) => ({
        id: "row" + i,
        type,
        text: "Coastal survey",
        extra: [media, "", "Back face", "1|Clip one"][i],
        depth: 0,
        size: 18,
        tablet: 17,
        phone: 16,
        space: 8,
        show: "all",
        align: "start",
        tone: "plain",
      }));
      await wp.apiFetch({
        path,
        method: "POST",
        data: {
          op: "draft",
          rev: 0,
          doc: { version: 1, accent: "#5943cb", rows },
        },
      });
    },
    { id: PAGE, media },
  );
  await page.reload();
  await root.locator(".db-block.image").click();
  assert.equal(await root.locator(".db-block.curve textPath").count(), 1);
  assert.ok(
    (await root.locator(".db-block.flip").innerText()).includes("Back face"),
  );
  assert.ok(
    (await root.locator(".db-block.playlist").innerText()).includes("Clip one"),
  );
  const pane = root.locator("aside.right");
  await pane.getByRole("button", { name: "Add hotspot" }).click();

  const note = pane.getByRole("textbox", { name: "Image note" }).first();
  await note.fill("Dunes <b>safe</b>");
  await pane.locator("fieldset input[type=range]").first().press("End");
  await pane.locator(".db-options img").click();
  await pane.getByRole("button", { name: "Remove hotspot" }).last().click();
  await root.getByRole("button", { name: "Save draft", exact: true }).click();
  await root
    .locator(".db-meta [role=status]")
    .filter({ hasText: "Draft saved" })
    .waitFor();
  await page.evaluate(async (id) => {
    const path = "/dusk-builder/v1/pages/" + id;
    const state = await wp.apiFetch({ path });
    const pins = state.draft.rows[0].opts.pins;
    if (
      pins.length !== 1 ||
      pins[0].x !== 100 ||
      pins[0].note !== "Dunes <b>safe</b>"
    )
      throw Error("Invalid persistence");
    await wp.apiFetch({
      path,
      method: "POST",
      data: { op: "publish", rev: state.rev, doc: state.draft },
    });
  }, PAGE);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(BASE + "/?page_id=" + PAGE);
  const point = page.locator(".db-pin");
  await point.press("Enter");
  const pop = page.locator(".db-note:popover-open");
  assert.equal(await pop.innerText(), "Dunes <b>safe</b>");
  assert.equal(await pop.locator("b").count(), 0);
  await page.keyboard.press("Escape");
  assert.equal(await pop.count(), 0);
  const photo = await page.locator(".db-annotated img").boundingBox(),
    pin = await point.boundingBox();
  assert.ok(pin.x + pin.width <= photo.x + photo.width + 1);
  assert.deepEqual(errors, []);
  console.log(
    "PASS",
    browser.version(),
    "curve, flip, playlist previews, image annotation add, position, delete, save, public keyboard, escaping and right edge at 390px",
  );
} finally {
  await browser.close();
}
