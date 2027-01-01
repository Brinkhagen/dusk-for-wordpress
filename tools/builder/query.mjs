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
  const guest = await browser.newPage({
    viewport: { width: 390, height: 844 },
  });
  const button = (name) => root.getByRole("button", { name, exact: true });
  async function apply() {
    page.once("dialog", (d) => d.accept());
    const done = page.waitForResponse(
      (r) =>
        r.request().method() === "POST" &&
        r.request().postData()?.includes('"publish"'),
    );
    await button("Apply layout").click();
    assert.ok((await done).ok());
    await guest.goto(BASE + "/?page_id=" + PAGE, {
      waitUntil: "domcontentloaded",
    });
  }
  const author = await page.evaluate(async () => {
    const post = (path, data) =>
      wp.apiFetch({ path: "/wp/v2/" + path, method: "POST", data });
    const tag = await post("tags", { name: "Ocean" });
    let id = 0;
    for (const title of [
      "Tide Alpha",
      "Tide Bravo",
      "Tide Private",
      "Tide Untagged",
      "Other",
    ]) {
      const item = await post("posts", {
        title,
        status: title.endsWith("Private") ? "private" : "publish",
        tags: title.endsWith("Untagged") ? [] : [tag.id],
        excerpt: "Description " + title,
      });
      id = item.author;
    }
    await post("pages", {
      title: "Tide index",
      status: "publish",
      excerpt: "Page synopsis",
    });
    return id;
  });
  await root
    .locator(".db-palette button")
    .filter({ hasText: "Recent posts" })
    .click();
  const input = (name) => root.getByLabel(name, { exact: true });
  await input("Search phrase").fill("Tide");
  await input("Author ID").fill(String(author));
  await input("Tag slug").fill("ocean");
  await root.getByRole("combobox", { name: "Sort by" }).selectOption("title");
  await button("+ Excerpt").click();
  await button("+ Publication date").click();
  await button("Move up Publication date").click();
  await button("+ Categories").click();
  await button("Remove Categories").click();
  await apply();
  const cards = guest.locator(".db-posts li");
  assert.deepEqual(await cards.locator("h3").allTextContents(), [
    "Tide Alpha",
    "Tide Bravo",
  ]);
  assert.equal(
    await cards.first().locator("time + p").innerText(),
    "Description Tide Alpha",
  );
  await input("Skip results").fill("1");
  await apply();
  assert.deepEqual(await cards.locator("h3").allTextContents(), ["Tide Bravo"]);
  await page.reload();
  await root.locator(".db-block.posts").click();
  assert.equal(await input("Skip results").inputValue(), "1");
  await input("Skip results").fill("0");
  await root
    .getByRole("combobox", { name: "Content source" })
    .selectOption("page");
  await apply();
  assert.deepEqual(await cards.locator("h3").allTextContents(), ["Tide index"]);
  assert.equal(await cards.locator("time + p").innerText(), "Page synopsis");
  await page.screenshot({ path: "query.png" });
  console.log(
    "PASS",
    browser.version(),
    "post query author + search + tag, title order, private and untagged exclusion, template add/reorder/remove, offset persistence and page source at 390px",
  );

  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
