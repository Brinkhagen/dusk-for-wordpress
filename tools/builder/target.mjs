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
  const fixture = await page.evaluate(async (id) => {
    const post = (path, data) => wp.apiFetch({ path, method: "POST", data });
    const tag = await post("/wp/v2/tags", { name: "Studio Coast" });
    const story = await post("/wp/v2/posts", {
      title: "Coastal survey",
      tags: [tag.id],
      status: "publish",
    });
    const path = "/dusk-builder/v1/pages/" + id;
    const doc = {
      version: 1,
      accent: "#5943cb",
      rows: [
        {
          id: "rule",
          type: "heading",
          text: "Targeted coastal layout",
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
    await post(path, { op: "publish", rev: 0, doc });
    const state = await wp.apiFetch({ path });
    return {
      rev: state.rev,
      post: story.id,
      authors: String(story.author),
      tags: String(tag.id),
      tagSlug: tag.slug,
      categories: String(story.categories[0]),
    };
  }, PAGE);
  const { authors, tags, categories, post, rev } = fixture;
  const guest = await browser.newPage();
  async function assign(slot, filters, scope = slot) {
    await page.evaluate(
      ({ slot, filters, scope, rev, id }) =>
        wp.apiFetch({
          path: "/dusk-builder/v1/sections/" + slot,
          method: "POST",
          data: { scope, filters, page: id, rev },
        }),
      { slot, filters, scope, rev, id: Number(PAGE) },
    );
  }
  async function see(query, expected) {
    await guest.goto(BASE + "/?" + query, { waitUntil: "domcontentloaded" });
    assert.equal(
      await guest.locator("#dusk-main").count(),
      expected ? 1 : 0,
      query,
    );
    if (expected)
      assert.equal(
        await guest.locator("#dusk-main h2").innerText(),
        "Targeted coastal layout",
      );
  }
  try {
    if (!process.env.ARCHIVES_ONLY) {
      await assign("single", { authors, categories, tags });
      await see("p=" + post, true);
      await page.reload();
      await root.getByRole("button", { name: "Library", exact: true }).click();
      await root
        .getByText("Display conditions", { exact: true })
        .first()
        .click();
      assert.equal(
        await root
          .getByLabel("Author IDs", { exact: true })
          .first()
          .inputValue(),
        authors,
      );
      for (const [key, value] of Object.entries({
        excludeAuthors: authors,
        excludeCategories: categories,
        excludeTags: tags,
      })) {
        await assign("single", { authors, categories, tags, [key]: value });
        await see("p=" + post, false);
      }
    }
    for (const [key, value, query] of [
      ["authors", authors, "author=" + authors],
      ["tags", tags, "tag=" + fixture.tagSlug],
      ["categories", categories, "cat=" + categories],
    ]) {
      if (process.env.ARCHIVES_ONLY && key === "authors") continue;
      await assign("archive", { [key]: value });
      await see(query, true);
      await assign("archive", {
        [key]: value,
        ["exclude" + key[0].toUpperCase() + key.slice(1)]: value,
      });
      await see(query, false);
    }
    await assert.rejects(assign("single", { authors: "1,0" }));
    assert.deepEqual(errors, []);
    console.log(
      "PASS",
      browser.version(),
      process.env.ARCHIVES_ONLY
        ? "tag and category archive matches, exclusions and invalid author list rejection"
        : "editor readback, author/category/tag intersections, three singular exclusions, three archive matches and vetoes, malformed author list rejected",
    );
  } finally {
    for (const key of ["single", "archive"]) await assign(key, {}, "off");
  }
} finally {
  await browser.close();
}
