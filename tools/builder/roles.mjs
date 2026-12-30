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
  const id = await page.evaluate(
    async ({ id, pwd }) => {
      const user = await wp.apiFetch({
        path: "/wp/v2/users",
        method: "POST",
        data: {
          username: "authorlab",
          email: "author@example.invalid",
          password: pwd,
          roles: ["editor"],
        },
      });
      const doc = {
        version: 1,
        accent: "#5943cb",
        rows: [
          {
            id: "heading",
            type: "heading",
            text: "Protected live page",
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
      await wp.apiFetch({
        path: "/dusk-builder/v1/pages/" + id,
        method: "POST",
        data: { op: "publish", rev: 0, doc },
      });
      return user.id;
    },
    { id: PAGE, pwd: PASS },
  );
  assert.ok(id);
  await page.reload();
  await button("Library").click();
  await root.getByText("Site design and roles", { exact: true }).click();
  const editor = root.getByRole("group", { name: "Editor", exact: true });
  for (const box of await editor.getByRole("checkbox").all()) await box.check();
  assert.equal(
    await editor.getByRole("checkbox", { checked: true }).count(),
    5,
  );
  page.once("dialog", (d) => d.accept());
  await button("Save site settings").click();
  await root.getByText("Site settings saved", { exact: true }).waitFor();
  const restricted = await browser.newPage({
    viewport: { width: 1500, height: 990 },
  });
  await restricted.goto(BASE + "/wp-login.php");
  await restricted.fill("#user_login", "authorlab");
  await restricted.fill("#user_pass", PASS);
  await restricted.click("#wp-submit");
  await restricted.waitForURL("**/wp-admin/**");
  await restricted.goto(
    BASE + "/wp-admin/admin.php?page=dusk-builder&layout=" + PAGE,
  );
  await restricted.locator("#dusk-root .db-app").waitFor();
  assert.deepEqual(
    await restricted.evaluate(() => Object.values(duskConfig.permissions)),
    [false, false, false, false],
  );
  const checks = await restricted.evaluate(async (id) => {
    const call = async (path, op, data) => {
      const response = await wp
        .apiFetch({
          path: "/dusk-builder/v1/" + path,
          method: op,
          data,
          parse: false,
        })
        .catch((error) => error);
      return response.status;
    };
    const state = await wp.apiFetch({ path: "/dusk-builder/v1/pages/" + id });
    const result = [];
    for (const [path, method, data] of [
      ["library", "GET"],
      ["components/" + id, "GET"],
      ["components/" + id + "/versions", "POST"],
      [
        "pages/" + id,
        "POST",
        { op: "detach", rev: state.rev, doc: state.draft },
      ],
      ["sections/footer", "POST", { scope: "off" }],
      ["policy", "POST", {}],
      [
        "pages/" + id,
        "POST",
        { op: "draft", rev: state.rev, doc: state.draft },
      ],
    ])
      result.push(await call(path, method, data));
    return result;
  }, PAGE);
  assert.deepEqual(checks, [403, 403, 403, 403, 403, 403, 200]);
  await guest.goto(BASE + "/?page_id=" + PAGE);
  assert.equal(
    await guest.locator(".db-heading h2").innerText(),
    "Protected live page",
  );
  await page.reload();
  await button("Library").click();
  await root.getByText("Site design and roles", { exact: true }).click();
  assert.equal(
    await editor.getByRole("checkbox", { checked: true }).count(),
    5,
  );
  console.log(
    "PASS",
    browser.version(),
    "admin role restrictions saved, reloaded, separate editor REST denials",
    checks.join(","),
    "draft allowed, published page intact",
  );

  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
