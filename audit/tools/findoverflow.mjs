// Diagnostic: find DOM elements that overflow a given viewport width.
// Usage: node findoverflow.mjs <url> <width>
import { chromium } from 'playwright';
const [, , url, width] = process.argv;
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: Number(width), height: 900 }, ignoreHTTPSErrors: true });
await page.addInitScript(() => localStorage.setItem('feedbucket-data', JSON.stringify({ onboarded: true })));
await page.goto(url, { waitUntil: 'load', timeout: 30000 });
await page.waitForTimeout(1200);
const offenders = await page.evaluate((w) => {
  const results = [];
  document.querySelectorAll('*').forEach(el => {
    const r = el.getBoundingClientRect();
    if (r.right > w + 2 && r.width > 0) {
      results.push({
        tag: el.tagName,
        cls: el.className && el.className.toString().slice(0, 80),
        id: el.id,
        right: Math.round(r.right),
        width: Math.round(r.width),
        top: Math.round(r.top + window.scrollY),
      });
    }
  });
  results.sort((a, b) => b.right - a.right);
  return results.slice(0, 15);
}, Number(width));
console.log(JSON.stringify(offenders, null, 2));
await browser.close();
