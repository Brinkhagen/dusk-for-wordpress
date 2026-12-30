import assert from "node:assert/strict";
import { promisify } from "node:util";
import { execFile } from "node:child_process";
import { fileURLToPath } from "node:url";
const { PHP, WP, WP_ROOT, LAB } = process.env;
async function run(env = {}) {
  const { stdout, stderr } = await promisify(execFile)(
    PHP,
    [
      WP,
      "--path=" + WP_ROOT,
      "--require=" + LAB,
      "eval-file",
      fileURLToPath(new URL("draft-writer.php", import.meta.url)),
    ],
    { env: { ...process.env, ...env }, timeout: 60000 },
  );
  assert.equal(stderr.trim(), "");
  return JSON.parse(stdout.trim());
}
import { mkdtemp, rm } from "node:fs/promises";
import { join } from "node:path";
import { tmpdir } from "node:os";
assert.equal(await run(), null);
for (let rev = 0; rev < 3; rev++) {
  const dir = await mkdtemp(join(tmpdir(), "dusk-draft-"));
  try {
    const codes = await Promise.all(
      [10, 11, 12, 13].map((i) =>
        run({
          DUSK_WRITER: String(i),
          DUSK_EXPECTED: String(rev),
          DUSK_BARRIER: dir,
        }),
      ),
    );
    console.log("revision", rev, codes);
    const saved = await run();
    assert.equal(saved.rev, rev + 1);
    assert.equal(saved.live, null);
    assert.equal(saved.draft.accent, "#1122" + (10 + codes.indexOf(200)));
    assert.deepEqual(codes.sort(), [200, 409, 409, 409]);
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
}
console.log(
  "PASS initial insert and two updates, four WP-CLI writers after synchronized reads, winning draft persisted, no live changes",
);
