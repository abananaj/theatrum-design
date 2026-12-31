// Breakpoint audit — automated issue scan over the manifest URLs.
// Flags horizontal overflow, blank renders, broken images and console errors at each viewport.
// Usage: node scan.mjs [--root <dir>|--run _round3] [--type pattern] [--concurrency 4]
import fs from 'node:fs';
import path from 'node:path';
import { arg, loadConfig, runRoot, viewports, entries, prepPage, hideChrome, settle } from './lib.mjs';

import { chromium } from 'playwright';

const config = loadConfig();
const ROOT = runRoot(config);
const VIEWPORTS = viewports(config);
const CONCURRENCY = Number(arg('concurrency', config.capture?.concurrency || 4));
const TIMEOUT = config.capture?.timeoutMs || 45000;
const TYPE = arg('type', arg('kind', 'all'));
const SUFFIX = TYPE.replace(/,/g, '-');
// Only a genuinely empty render counts as blank: metadata patterns legitimately output one word.
const BLANK = config.capture?.blankTextThreshold ?? 0;

const rows = entries(ROOT);
console.log(`scanning ${rows.length} ${TYPE} entries in ${path.basename(ROOT)}`);

const results = [];
let done = 0;

async function scan(browser, entry) {
  const record = { id: entry.id, kind: entry.kind, title: entry.title, url: entry.url, dirs: entry.dirs, viewports: {} };

  for (const [vp, viewport] of VIEWPORTS) {
    const width = viewport.width;
    const page = await browser.newPage({ viewport, ignoreHTTPSErrors: true });
    const consoleErrors = [];
    page.on('console', (m) => {
      if (m.type() === 'error') consoleErrors.push(m.text().slice(0, 160));
    });
    try {
      await prepPage(page, config);
      const resp = await page.goto(entry.url, { waitUntil: 'load', timeout: TIMEOUT });
      await hideChrome(page, config);
      // Scroll-revealed sections and lazy-loaded images never fire on a bare load - same
      // settle pass capture-batch.mjs uses before its screenshot, or this false-flags them.
      await settle(page, config);

      const data = await page.evaluate((w) => {
        const doc = document.documentElement;
        // Elements sticking out past the viewport that aren't inside a scroll container.
        const offenders = [];
        document.querySelectorAll('body *').forEach((el) => {
          const r = el.getBoundingClientRect();
          if (r.right <= w + 2 || r.width === 0) return;
          let node = el.parentElement;
          let contained = false;
          while (node && node !== document.body) {
            const cs = getComputedStyle(node);
            if (['auto', 'scroll', 'hidden'].includes(cs.overflowX) && node.scrollWidth > node.clientWidth) {
              contained = true;
              break;
            }
            node = node.parentElement;
          }
          if (!contained) {
            offenders.push({ tag: el.tagName, cls: (el.className || '').toString().slice(0, 70), right: Math.round(r.right) });
          }
        });
        offenders.sort((a, b) => b.right - a.right);

        const brokenImgs = [...document.images]
          .filter((i) => i.complete && i.naturalWidth === 0)
          .map((i) => (i.currentSrc || i.src || '').slice(-70));

        // A cover block paints its image via CSS background-image on a div, not <img> - the
        // blank check needs to know about it or every cover-only render false-flags as empty.
        const hasBgImage = [...document.querySelectorAll('*')].some((el) => {
          const r = el.getBoundingClientRect();
          if (r.width === 0 || r.height === 0) return false;
          const bg = getComputedStyle(el).backgroundImage;
          return bg && bg !== 'none';
        });

        return {
          scrollWidth: doc.scrollWidth,
          contentHeight: document.body.scrollHeight,
          textLength: (document.body.innerText || '').trim().length,
          imgCount: document.images.length,
          hasBgImage,
          brokenImgs: brokenImgs.slice(0, 5),
          offenders: offenders.slice(0, 5),
        };
      }, width);

      record.viewports[vp] = {
        status: resp ? resp.status() : 0,
        overflowPx: Math.max(0, data.scrollWidth - width),
        offenders: data.offenders,
        contentHeight: data.contentHeight,
        textLength: data.textLength,
        imgCount: data.imgCount,
        hasBgImage: data.hasBgImage,
        brokenImgs: data.brokenImgs,
        consoleErrors: [...new Set(consoleErrors)].slice(0, 3),
      };
    } catch (err) {
      record.viewports[vp] = { error: String(err).slice(0, 160) };
    } finally {
      await page.close();
    }
  }
  return record;
}

const browser = await chromium.launch();
try {
  const queue = [...rows];
  await Promise.all(
    Array.from({ length: CONCURRENCY }, async () => {
      while (queue.length) {
        const entry = queue.shift();
        results.push(await scan(browser, entry));
        done += 1;
        if (done % 20 === 0 || done === rows.length) console.log(`  ${done}/${rows.length}`);
      }
    })
  );
} finally {
  await browser.close();
}

results.sort((a, b) => String(a.title).localeCompare(String(b.title)));
fs.writeFileSync(path.join(ROOT, `scan-${SUFFIX}.json`), JSON.stringify(results, null, 2));

const flagged = [];
for (const r of results) {
  const notes = [];
  for (const [vp, v] of Object.entries(r.viewports)) {
    if (v.error) {
      notes.push(`${vp}: load error ${v.error}`);
      continue;
    }
    if (v.status >= 400) notes.push(`${vp}: HTTP ${v.status}`);
    if (v.overflowPx > 2) {
      const who = v.offenders[0] ? ` (${v.offenders[0].tag}.${v.offenders[0].cls})` : '';
      notes.push(`${vp}: horizontal overflow +${v.overflowPx}px${who}`);
    }
    if (v.textLength <= BLANK && v.imgCount === 0 && !v.hasBgImage) notes.push(`${vp}: renders blank`);
    if (v.brokenImgs.length) notes.push(`${vp}: ${v.brokenImgs.length} broken image(s)`);
  }
  if (notes.length) flagged.push({ id: r.id, title: r.title, dirs: r.dirs, notes });
}
fs.writeFileSync(path.join(ROOT, `flagged-${SUFFIX}.json`), JSON.stringify(flagged, null, 2));
console.log(`\n${flagged.length} of ${results.length} entries flagged -> flagged-${SUFFIX}.json`);
