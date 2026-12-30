import assert from "node:assert/strict";
import { promisify } from "node:util";
import { execFile } from "node:child_process";
import { fileURLToPath } from "node:url";
const { PHP, WP, WP_ROOT, LAB } = process.env;
async function run(env = {}) {
  const { stdout } = await promisify(execFile)(
    PHP,
    [
      WP,
      "--path=" + WP_ROOT,
      "--require=" + LAB,
      "eval-file",
      fileURLToPath(new URL("policy-writer.php", import.meta.url)),
    ],
    { env: { ...process.env, ...env }, timeout: 60000 },
  );
  assert.match(stdout.trim(), /^\d+$/);
  return Number(stdout.trim());
}
const before = await run();
const codes = await Promise.all(
  [10, 11, 12, 13].map((i) =>
    run({ DUSK_WRITER: String(i), DUSK_EXPECTED: String(before) }),
  ),
);
assert.deepEqual(codes.sort(), [200, 409, 409, 409]);
assert.equal(await run(), before + 1);
console.log(
  "PASS four separate WP-CLI workers, same revision, one successful write, three conflicts, revision incremented once",
);
