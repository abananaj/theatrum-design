// Breakpoint audit — batch screenshot capture driven by manifest.json.
// Usage: node capture-batch.mjs [--root <dir>|--run _round3] [--type pattern] [--only 1,2]
//                               [--concurrency 4] [--viewports 3_mobile] [--force] [--dry-run]
// Capture behaviour matches capture.mjs; this reuses one browser and runs entries in parallel.
import fs from 'node:fs';
import path from 'node:path';
import { arg, flag, loadConfig, runRoot, viewports, entries, targets, prepPage, hideChrome, settle } from './lib.mjs';

import { chromium } from 'playwright';

const config = loadConfig();
const ROOT = runRoot(config);
const VIEWPORTS = viewports(config);
const CONCURRENCY = Number(arg('concurrency', config.capture?.concurrency || 4));
const TIMEOUT = config.capture?.timeoutMs || 45000;
const FORCE = flag('force');
const DRY = flag('dry-run');
const TYPE = arg('type', arg('kind', 'all'));

const rows = entries(ROOT);

// Without --force an entry is pending only while one of its PNGs is still missing, so a run resumes.
const pending = rows.filter(
  (e) => FORCE || VIEWPORTS.some(([vp]) => targets(ROOT, e, vp).some((f) => !fs.existsSync(f)))
);

console.log(
  `${rows.length} ${TYPE} entries in ${path.basename(ROOT)}, ${pending.length} to capture` +
    `, ${VIEWPORTS.length} viewport(s), concurrency ${CONCURRENCY}${FORCE ? ', overwriting' : ', skipping existing'}`
);

// process.exit() truncates stdout when this runs under WP-CLI's proc_open, so the
// early-out paths fall through to the end of the file instead of exiting.
const nothingToDo = DRY || !pending.length;

if (DRY) {
  for (const e of pending) console.log(`  ${e.id}  ${e.title}  -> ${e.dirs.join(', ')}`);
  console.log('(dry run — nothing written)');
} else if (!pending.length) {
  console.log('nothing to do');
} else {
  for (const e of rows) for (const d of e.dirs) fs.mkdirSync(path.join(ROOT, d), { recursive: true });
}

const failures = [];
let done = 0;

async function capture(browser, entry) {
  for (const [vp, viewport] of VIEWPORTS) {
    const outs = targets(ROOT, entry, vp);
    if (!FORCE && outs.every((f) => fs.existsSync(f))) continue;

    const page = await browser.newPage({ viewport, ignoreHTTPSErrors: true });
    try {
      await prepPage(page, config);
      await page.goto(entry.url, { waitUntil: 'load', timeout: TIMEOUT });
      await hideChrome(page, config);
      await page.waitForTimeout(500);
      await settle(page, config);
      await page.screenshot({ path: outs[0], fullPage: true });
      // An item in two categories is captured once and copied, not shot twice.
      for (const extra of outs.slice(1)) fs.copyFileSync(outs[0], extra);
    } finally {
      await page.close();
    }
  }
}

if (!nothingToDo) {
  const browser = await chromium.launch();
  try {
    const queue = [...pending];
    await Promise.all(
      Array.from({ length: CONCURRENCY }, async () => {
        while (queue.length) {
          const entry = queue.shift();
          try {
            await capture(browser, entry);
          } catch (err) {
            failures.push({ id: entry.id, title: entry.title, url: entry.url, error: String(err).slice(0, 200) });
            console.log(`FAIL ${entry.id} ${entry.title}: ${String(err).slice(0, 120)}`);
          }
          done += 1;
          if (done % 10 === 0 || done === pending.length) console.log(`  ${done}/${pending.length}`);
        }
      })
    );
  } finally {
    await browser.close();
  }

  const failPath = path.join(ROOT, `failures-${TYPE.replace(/,/g, '-')}.json`);
  if (failures.length) {
    fs.writeFileSync(failPath, JSON.stringify(failures, null, 2));
    console.log(`${failures.length} failures written to ${path.basename(failPath)}`);
  } else {
    if (fs.existsSync(failPath)) fs.rmSync(failPath);
    console.log('no failures');
  }
}
