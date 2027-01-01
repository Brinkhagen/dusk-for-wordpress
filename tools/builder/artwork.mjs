import { chromium } from "playwright";
import fs from "node:fs";
const browser = await chromium.launch({ executablePath: process.env.CHROME });
try {
  const p = await browser.newPage();
  const dir = "../../directory-assets/dusk-builder/";
  const mark = fs.readFileSync("../../branding/logo.svg", "utf8");
  const banner = `<svg xmlns="http://www.w3.org/2000/svg" width="1544" height="500" viewBox="0 0 1544 500">
<defs><linearGradient id="twilight" x1="0" x2="1" y1="0" y2=".6"><stop stop-color="#0b0d14"/><stop offset="1" stop-color="#241b48"/></linearGradient><pattern id="dots" width="32" height="32" patternUnits="userSpaceOnUse"><circle cx="1" cy="1" r="1.5" fill="#c6b5ff" opacity=".23"/></pattern></defs>
<rect width="1544" height="500" fill="url(#twilight)"/><rect x="796" width="748" height="500" fill="url(#dots)"/>
<g transform="translate(96 94)">${mark}</g>
<g fill="#f8fafc" font-family="Segoe UI, sans-serif"><text x="92" y="338" font-weight="700" font-size="99" letter-spacing="-4">DUSK Builder</text><text x="97" y="405" font-size="37" fill="#d6ccff">Build visually. Own your website.</text></g>
<g transform="translate(930 74) rotate(-5 210 170)">
<rect x="24" y="24" width="475" height="345" rx="26" fill="#8b5cf6"/>
<rect width="475" height="345" rx="26" fill="#171b29" stroke="#9583db" stroke-width="3"/>
<path d="M0 59H475" stroke="#565072" stroke-width="2"/><g fill="#aa91ff"><circle cx="33" cy="30" r="6"/><circle cx="55" cy="30" r="6"/><circle cx="77" cy="30" r="6"/></g>
<rect x="26" y="84" width="194" height="233" rx="13" fill="#8b5cf6"/>
<rect x="247" y="84" width="200" height="26" rx="8" fill="#f8fafc"/><path d="M247 146H434M247 174H404M247 202H418" stroke="#b2b7c8" stroke-width="10"/>
<rect x="247" y="252" width="126" height="49" rx="12" fill="#8b5cf6"/>
<path d="M352 222L444 279L405 287L428 335L405 346L382 298L355 327Z" fill="#f8fafc" stroke="#171b29" stroke-width="6" stroke-linejoin="round"/></g></svg>`;
  fs.writeFileSync(dir + "banner.svg", banner);
  for (const [kind, w, h] of [
    ["icon", 128, 128],
    ["icon", 256, 256],
    ["banner", 772, 250],
    ["banner", 1544, 500],
  ]) {
    await p.setViewportSize({ width: w, height: h });
    await p.setContent(
      "<style>body{margin:0}body>svg{width:100%;height:100%;display:block}</style>" +
        (kind === "icon" ? mark : banner),
    );
    await p.screenshot({
      path: dir + kind + "-" + w + "x" + h + ".png",
      omitBackground: true,
    });
  }
} finally {
  await browser.close();
}
