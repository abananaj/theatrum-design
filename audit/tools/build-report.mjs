// Breakpoint audit — assemble BREAKPOINT_AUDIT.md from the manifest, the automated
// scans, and any hand-written notes in notes.json ({ "<id>": ["note", ...] }).
// Usage: node build-report.mjs [--root <dir>|--run _round3]
import fs from 'node:fs';
import path from 'node:path';
import { loadConfig, runRoot, viewports, baseName } from './lib.mjs';

const config = loadConfig();
const ROOT = runRoot(config);

const read = (f, fallback) => {
  const p = path.join(ROOT, f);
  return fs.existsSync(p) ? JSON.parse(fs.readFileSync(p, 'utf8')) : fallback;
};

const manifest = read('manifest.json', []);
const manual = read('notes.json', {});

// Auto-detected notes keyed by entry id, from whichever flagged-*.json scans exist.
const auto = {};
for (const file of fs.readdirSync(ROOT).filter((f) => f.startsWith('flagged-') && f.endsWith('.json'))) {
  for (const f of read(file, [])) auto[f.id] = (auto[f.id] || []).concat(f.notes);
}

// '1_desktop' -> 'Desktop', so adding a viewport to config.json needs no change here.
const VPS = viewports(config).map(([name]) => [name, name.replace(/^\d+_/, '').replace(/^./, (c) => c.toUpperCase())]);

function shots(e) {
  return VPS.map(([vp, label]) => {
    const rel = `${e.dirs[0]}/${baseName(e)}_${vp}.png`;
    return fs.existsSync(path.join(ROOT, rel)) ? `[${label}](${rel})` : `${label} —`;
  }).join(' · ');
}

function notesFor(e) {
  const all = [...(auto[e.id] || []), ...(manual[e.id] || [])];
  return all.length ? all.map((n) => `<br>⚠️ ${n}`).join('') : '';
}

const TITLES = {
  banners: 'Banners', 'button-groups': 'Button groups', buttons: 'Buttons', cards: 'Cards',
  cta: 'Call to Action', faq: 'FAQ', gallery: 'Gallery', grids: 'Grids', metadata: 'Metadata',
  'template-headers': 'Template headers', pages: 'Pages', production: 'Production', query: 'Query',
  sections: 'Sections', tables: 'Tables', archived: 'Archived', uncategorized: 'Uncategorized',
  covers: 'Covers', forms: 'Forms', magazine: 'Magazine', 'mini-grid': 'Mini-grid',
  parent: 'Parent', season: 'Season', series: 'Series', text: 'Text', untagged: 'Untagged',
};
// An auto-foldered term has no entry above; title-case its slug rather than printing it raw.
const label = (dir) => {
  const leaf = dir.split('/').pop();
  return TITLES[leaf] || leaf.replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase());
};

// Column-padded so the raw markdown reads as a lined-up table, not just valid GFM syntax.
function pushTable(out, columns, rows) {
  const widths = columns.map((c, i) => Math.max(c.length, 3, ...rows.map((r) => (r[i] || '').length)));
  const pad = (s, w) => s + ' '.repeat(w - s.length);
  out.push(`| ${columns.map((c, i) => pad(c, widths[i])).join(' | ')} |`);
  out.push(`| ${widths.map((w) => '-'.repeat(w)).join(' | ')} |`);
  for (const r of rows) out.push(`| ${columns.map((_, i) => pad(r[i] || '', widths[i])).join(' | ')} |`);
}

const out = [];
const byKind = (k) => manifest.filter((e) => e.kind === k);
const patterns = byKind('pattern');
const pages = byKind('page');
const templates = byKind('template');
// Any preset beyond the three named ones (a CPT run) still gets a section.
const otherKinds = [...new Set(manifest.map((e) => e.kind))].filter(
  (k) => !['pattern', 'page', 'template', 'archived'].includes(k)
);

out.push(`# Breakpoint Audit — ${path.basename(ROOT).replace(/^_/, '')}`, '');
out.push(
  `Captured at ${VPS.map(([vp]) => config.viewports[vp]).join(' / ')} px. ` +
    `${patterns.length} patterns, ${pages.length} pages, ${templates.length} templates.`,
  'Every row links to its three screenshots and to the editor. ⚠️ marks something worth a look.',
  ''
);

/* -------------------------------------------------------------- glaring issues */
const flaggedAll = new Set([...Object.keys(auto), ...Object.keys(manual).filter((k) => k !== '_global')]).size;
out.push('## Glaring issues', '');
for (const g of manual._global || []) out.push(`- ${g}`, '');
if (!flaggedAll) {
  out.push('_No automated flags._', '');
} else {
  out.push('Automated scan flags horizontal overflow, blank renders, broken images and HTTP errors.', '');
  const glaring = [];
  for (const e of manifest) {
    const issues = [...(auto[e.id] || []), ...(manual[e.id] || [])];
    if (issues.length) glaring.push([`${e.title} (\`${e.id}\`)`, issues.join('<br>')]);
  }
  pushTable(out, ['Item', 'Issue'], glaring);
  out.push('');
}

/* --------------------------------------------------------- grouped item tables */
function section(heading, rows, columns) {
  if (!rows.length) return;
  out.push(`## ${heading}`, '');
  for (const dir of [...new Set(rows.flatMap((e) => e.dirs))].sort()) {
    const inDir = rows.filter((e) => e.dirs.includes(dir));
    out.push(`### ${label(dir)} (${inDir.length})`, '');
    const tableRows = inDir.map((e) => {
      const also = e.dirs.length > 1 ? ` <sub>also in ${e.dirs.filter((d) => d !== dir).map(label).join(', ')}</sub>` : '';
      const cells = [`${e.title}${also}${notesFor(e)}`, String(e.id)];
      if (columns.includes('Context')) cells.push(e.host || '—');
      cells.push(shots(e));
      cells.push(e.host ? `[edit](${e.editUrl})` : `[view](${e.url}) · [edit](${e.editUrl})`);
      return cells;
    });
    pushTable(out, columns, tableRows);
    out.push('');
  }
}

section('Patterns', patterns, ['Pattern', 'ID', 'Context', 'Screenshots', 'Edit']);
section('Pages', pages, ['Page', 'ID', 'Screenshots', 'Links']);
for (const kind of otherKinds) {
  section(label(kind), byKind(kind), [label(kind), 'ID', 'Screenshots', 'Links']);
}

/* ------------------------------------------------------------------- hierarchy */
if (pages.length) {
  out.push('## Page hierarchy', '');
  const byId = new Map(pages.map((e) => [e.id, e]));
  const kids = new Map();
  for (const e of pages) {
    const parent = byId.has(e.parent) ? e.parent : 0;
    if (!kids.has(parent)) kids.set(parent, []);
    kids.get(parent).push(e);
  }
  (function walk(parent, depth) {
    for (const e of (kids.get(parent) || []).sort((a, b) => a.title.localeCompare(b.title))) {
      out.push(`${'  '.repeat(depth)}- ${e.title} (\`${e.id}\`) — ${e.dirs.map(label).join(', ')}`);
      walk(e.id, depth + 1);
    }
  })(0, 0);
  out.push('');
}

/* ------------------------------------------------------------------- templates */
if (templates.length) {
  out.push('## Templates', '');
  const rows = templates.map((e) => [`${e.slug}${notesFor(e)}`, shots(e), `[view](${e.url}) · [edit](${e.editUrl})`]);
  pushTable(out, ['Template', 'Screenshots', 'Links'], rows);
  out.push('');
}

fs.writeFileSync(path.join(ROOT, 'BREAKPOINT_AUDIT.md'), out.join('\n'));
console.log(`wrote ${path.basename(ROOT)}/BREAKPOINT_AUDIT.md (${out.length} lines, ${flaggedAll} flagged entries)`);
