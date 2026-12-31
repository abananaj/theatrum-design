// Breakpoint audit — shared argument, config and manifest plumbing for the node tools.
// Every script takes --root <run dir> and --config <config.json>, both absolute when the
// wp CLI invokes them; --run <name> resolves the same way standalone.
import fs from 'node:fs';
import path from 'node:path';

const TOOLS = import.meta.dirname;

/** Walk up to wp_root, identified by wp-config.php, so nothing depends on nesting depth. */
function wpRoot() {
  let dir = TOOLS;
  for (let i = 0; i < 8; i += 1) {
    if (fs.existsSync(path.join(dir, 'wp-config.php'))) return dir;
    const up = path.dirname(dir);
    if (up === dir) break;
    dir = up;
  }
  throw new Error(`could not locate wp-config.php above ${TOOLS}`);
}

// Screenshots live in .audit/breakpoints; node_modules is local to this plugin.
const BASE = arg('base', path.join(wpRoot(), '.audit', 'breakpoints'));

export function arg(name, fallback) {
  const i = process.argv.indexOf(`--${name}`);
  return i === -1 ? fallback : process.argv[i + 1];
}

export function flag(name) {
  return process.argv.includes(`--${name}`);
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sept', 'oct', 'nov', 'dec'];

/** Today as a short folder name — 'sept5'. Matches the PHP side; config.json overrides. */
export function today(config = {}) {
  const now = new Date();
  return (config.runMonths || MONTHS)[now.getMonth()] + now.getDate();
}

export function loadConfig() {
  // config.json ships with the plugin, one level up from tools/ — not with the output.
  const p = arg('config', path.resolve(TOOLS, '..', 'config.json'));
  return JSON.parse(fs.readFileSync(p, 'utf8'));
}

export function runRoot(config) {
  const root = arg('root');
  if (root) return root;
  return path.join(BASE, arg('run', today(config)));
}

/** wp_root, for tools that need to read .env or other files outside the audit tree. */
export { wpRoot };

/** [['1_desktop', {width,height}], ...], narrowed by --viewports if given. */
export function viewports(config) {
  const height = config.viewportHeight || 900;
  const wanted = arg('viewports', '');
  let only = wanted ? wanted.split(',').map((s) => s.trim()) : null;
  // --desktop/--tablet/--mobile, same as the wp CLI, for standalone invocation.
  if (!only) {
    const named = Object.keys(config.viewports).filter((k) => flag(k.replace(/^\d+_/, '')));
    if (named.length) only = named;
  }
  return Object.entries(config.viewports)
    .filter(([name]) => !only || only.includes(name))
    .map(([name, width]) => [name, { width, height }]);
}

/** Manifest rows for the requested --type, narrowed by --only. Archived patterns ride along with their type. */
export function entries(root) {
  const manifest = JSON.parse(fs.readFileSync(path.join(root, 'manifest.json'), 'utf8'));
  const type = arg('type', arg('kind', 'all'));
  const only = arg('only', '');

  let rows = manifest;
  if (type !== 'all') {
    const kinds = new Set(type.split(',').map((s) => s.trim()));
    if (kinds.has('pattern')) kinds.add('archived');
    rows = rows.filter((e) => kinds.has(e.kind));
  }
  if (only) {
    const ids = new Set(only.split(',').map((s) => s.trim()));
    rows = rows.filter((e) => ids.has(String(e.id)));
  }
  return rows;
}

// Templates are named by slug alone; everything else carries its post ID.
export const baseName = (e) => (e.kind === 'template' ? e.slug : `${e.slug}_${e.id}`);

export const targets = (root, e, vp) =>
  e.dirs.map((d) => path.join(root, d, `${baseName(e)}_${vp}.png`));

/** Suppress the Feedbucket onboarding modal and hide dev-only chrome, as capture.mjs does. */
export async function prepPage(page, config) {
  await page.addInitScript(() => {
    localStorage.setItem('feedbucket-data', JSON.stringify({ onboarded: true }));
  });
}

export async function hideChrome(page, config) {
  await page.addStyleTag({ content: config.capture?.hideCss || '' });
}

/**
 * The theme reveals many sections via IntersectionObserver on real scroll — a bare
 * full-page screenshot never fires those, so walk the whole page before shooting.
 */
export async function settle(page, config) {
  const c = config.capture || {};
  const step = c.scrollStepPx || 400;
  const pause = c.scrollPauseMs || 120;
  const scrollHeight = await page.evaluate(() => document.documentElement.scrollHeight);
  for (let y = 0; y < scrollHeight; y += step) {
    await page.evaluate((yy) => window.scrollTo(0, yy), y);
    await page.waitForTimeout(pause);
  }
  await page.evaluate(() => window.scrollTo(0, 0));
  // Reset inner horizontally-scrollable containers left mid-scroll by the pass above.
  await page.evaluate(() => {
    document.querySelectorAll('*').forEach((el) => {
      if (el.scrollWidth > el.clientWidth + 1) el.scrollLeft = 0;
    });
  });
  await page.waitForTimeout(c.settleMs || 1200);
}
