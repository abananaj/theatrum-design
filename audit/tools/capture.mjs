// Breakpoint audit screenshot capture.
// Usage: node capture.mjs <url> <output-prefix>
// Produces <output-prefix>_desktop.png, _tablet.png, _mobile.png (full-page).
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const VIEWPORTS = {
  desktop: { width: 1440, height: 900 },
  tablet: { width: 782, height: 900 },
  mobile: { width: 480, height: 900 },
};

const [, , url, outPrefix] = process.argv;
if (!url || !outPrefix) {
  console.error('Usage: node capture.mjs <url> <output-prefix>');
  process.exit(1);
}

fs.mkdirSync(path.dirname(outPrefix), { recursive: true });

const browser = await chromium.launch();
try {
  for (const [name, viewport] of Object.entries(VIEWPORTS)) {
    const page = await browser.newPage({ viewport, ignoreHTTPSErrors: true });
    // Suppress the Feedbucket plugin's first-visit onboarding tour modal.
    await page.addInitScript(() => {
      localStorage.setItem('feedbucket-data', JSON.stringify({ onboarded: true }));
    });
    await page.goto(url, { waitUntil: 'load', timeout: 30000 });
    // Hide dev-only chrome that isn't part of the real page design.
    await page.addStyleTag({
      content: `
        footer.site-footer .is-position-absolute { display: none !important; }
        feedbucket-app { display: none !important; }
      `,
    });
    await page.waitForTimeout(500);
    // The theme reveals many sections (scale-in-center, etc.) via IntersectionObserver
    // on real scroll — a bare full-page screenshot never fires those, so scroll the
    // whole page incrementally first to trigger every reveal-on-scroll animation.
    const scrollHeight = await page.evaluate(() => document.documentElement.scrollHeight);
    for (let y = 0; y < scrollHeight; y += 400) {
      await page.evaluate((yy) => window.scrollTo(0, yy), y);
      await page.waitForTimeout(120);
    }
    await page.evaluate(() => window.scrollTo(0, 0));
    // Reset any inner horizontally-scrollable containers (e.g. table scroll wrappers)
    // back to their start — the vertical scroll pass above can leave these mid-scroll.
    await page.evaluate(() => {
      document.querySelectorAll('*').forEach((el) => {
        if (el.scrollWidth > el.clientWidth + 1) el.scrollLeft = 0;
      });
    });
    await page.waitForTimeout(1200); // let lazy-loaded images/animations settle
    const outPath = `${outPrefix}_${name}.png`;
    await page.screenshot({ path: outPath, fullPage: true });
    console.log(outPath);
    await page.close();
  }
} finally {
  await browser.close();
}
