import { chromium } from 'playwright';
const [, , url, width] = process.argv;
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: Number(width), height: 900 }, ignoreHTTPSErrors: true });
await page.addInitScript(() => localStorage.setItem('feedbucket-data', JSON.stringify({ onboarded: true })));
await page.goto(url, { waitUntil: 'load', timeout: 30000 });
await page.waitForTimeout(1200);
const result = await page.evaluate((w) => {
  const bodyScrollWidth = document.body.scrollWidth;
  const docScrollWidth = document.documentElement.scrollWidth;
  // Find top-level block elements whose right edge exceeds viewport, walking up to find
  // the outermost offender not contained by a scrollable ancestor.
  const offenders = [];
  document.querySelectorAll('body *').forEach(el => {
    const r = el.getBoundingClientRect();
    if (r.right <= w + 2 || r.width === 0) return;
    // check if any ancestor (up to body) clips overflow-x
    let node = el.parentElement;
    let containedByScroll = false;
    while (node && node !== document.body) {
      const cs = getComputedStyle(node);
      if ((cs.overflowX === 'auto' || cs.overflowX === 'scroll' || cs.overflowX === 'hidden') && node.scrollWidth > node.clientWidth) {
        containedByScroll = true;
        break;
      }
      node = node.parentElement;
    }
    if (!containedByScroll) {
      offenders.push({ tag: el.tagName, cls: (el.className||'').toString().slice(0,80), right: Math.round(r.right), width: Math.round(r.width), top: Math.round(r.top+window.scrollY) });
    }
  });
  offenders.sort((a,b) => b.right - a.right);
  return { bodyScrollWidth, docScrollWidth, offenders: offenders.slice(0, 8) };
}, Number(width));
console.log(JSON.stringify(result, null, 2));
await browser.close();
