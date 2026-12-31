# Breakpoint & Pattern Audits

Two audits, one plugin. `wp audit` screenshots the site at three viewports and flags what looks broken; `wp patterns nesting` maps which pages, templates and posts pull in which synced patterns. Both read the database on every run and are local-only.

## Breakpoint audit — `wp audit`

Screenshots every pattern, page and template at three viewports, flags visible problems, and builds a linked report. Driven by `wp audit` — a WP-CLI command you run yourself, not something that requires Claude in the loop.

- **Local only.** Nothing here reaches dev or prod — see [Deployment](#deployment).
- **Source of truth is the database**, re-read on every run — folders included, so a new pattern category or page tag needs no config change.
- **Output is the deliverable** — a folder of images to page through, with the report as an index. Written notes are secondary.
- Code, config and dependencies live in the `audit/` folder of the `theatrum-design` plugin; `.audit/breakpoints/` holds screenshots and nothing else.

### Quick start

```bash
wp audit doctor                              # preflight — always run this first
wp audit run --post-type=all                 # everything, into today's folder
```

Run `doctor` first. It catches the two failures that otherwise waste an hour: a `CT_MAINTENANCE_MODE` leak in `.env` (every screenshot silently becomes a 503 page) and a host post that has been trashed since the last run.

### Setup

The audit ships inside `theatrum-design`, a git submodule, and loads whenever that plugin is active. A fresh clone needs the submodule, the activation, and the audit's own npm install:

```bash
git submodule update --init wp-content/plugins/theatrum-design
wp plugin activate theatrum-design
cd wp-content/plugins/theatrum-design/audit && npm install
npx playwright install chromium   # first machine only; the browser cache is user-level
```

Playwright is the only dependency. `audit/` has its own `package.json`, separate from the plugin's Vite build, so installing the plugin does not pull in Playwright. `node_modules/` is gitignored; `package-lock.json` is committed, so the Playwright version is pinned and the matching browser build is the one `npx playwright install` fetches. `doctor` reports if either is missing.

### Commands

| Command             | Does                                                                                                                                                    |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `wp audit doctor`   | Site up, maintenance mode off, node + Playwright present, every host post/term still published, every preset's post type and taxonomy still registered. |
| `wp audit manifest` | Rebuilds `<run>/manifest.json` from the database. Prints the drift report.                                                                              |
| `wp audit capture`  | Screenshots everything the manifest lists. Rebuilds the manifest first unless `--skip-manifest`.                                                        |
| `wp audit scan`     | Flags horizontal overflow, blank renders, broken images, HTTP errors → `flagged-<type>.json`.                                                           |
| `wp audit report`   | Assembles `<run>/BREAKPOINT_AUDIT.md`.                                                                                                                  |
| `wp audit run`      | manifest → capture → scan → report.                                                                                                                     |

### Flags

| Flag                              | Meaning                                                                                      |
| --------------------------------- | -------------------------------------------------------------------------------------------- |
| `--post-type=<t>`                 | `pattern`, `page`, `template`, any registered post type, comma-separated, or `all` (default) |
| `--run=<name>`                    | Output dir under `.audit/breakpoints/`. Default: today, e.g. `sept5`                         |
| `--overwrite`                     | Replace screenshots already in the run folder                                                |
| `--resume`                        | Capture only what is missing, leaving existing screenshots alone                             |
| `--only=<ids>`                    | Re-shoot specific items. Narrows the capture, not the manifest                               |
| `--desktop` `--tablet` `--mobile` | Limit to these breakpoints; they combine. All three by default                               |
| `--viewports=<list>`              | The same, by raw config key: `--viewports=1_desktop,3_mobile`. Overrides the named flags     |
| `--concurrency=<n>`               | Parallel browser contexts, default 4                                                         |
| `--taxonomy=<name>`               | Organizing taxonomy, required for a post type with no preset                                 |
| `--host-page=<id>`                | Override the `@front` neutral host                                                           |
| `--limit=<n>`                     | Cap items per type                                                                           |
| `--skip-manifest`                 | Capture against the manifest as it stands                                                    |
| `--dry-run`                       | Print what would happen, write nothing                                                       |

`--force` is accepted as an alias for `--overwrite`.

### Run folders

A run defaults to today in the site's timezone — `sept5`, `oct12`. Nothing to name and nothing to remember; a day's captures land together.

Capture **stops** rather than writing into a folder that already holds screenshots:

```
Error: sept5/ already holds 9 screenshot(s).
         --overwrite    replace them
         --resume       capture only what is missing
         --run=<name>   write somewhere else
```

`--only` implies you mean it and skips the check. So does `--dry-run`.

### Typical use

```bash
# Everything, into today's folder.
wp audit run --post-type=all

# Just pages, all four steps.
wp audit run --post-type=page

# Add to today's run after fixing things — only missing shots are taken.
wp audit capture --post-type=pattern --resume

# Re-shoot two patterns you just edited.
wp audit capture --post-type=pattern --only=104207,105014

# Mobile only, replacing what is there.
wp audit capture --post-type=page --mobile --overwrite

# See what would happen, touch nothing.
wp audit capture --post-type=page --dry-run

# A CPT with no preset — organize by any taxonomy.
wp audit manifest --post-type=production --taxonomy=season --limit=12
```

### Output layout

```
.audit/breakpoints/sept5/
├── manifest.json              every capture: id, title, url, editUrl, host, dirs[]
├── scan-<type>.json           raw scan measurements
├── flagged-<type>.json        just the entries worth a look
├── failures-<type>.json       written only when captures error out
├── notes.json                 hand-written notes, merged into the report
├── BREAKPOINT_AUDIT.md        the report
├── patterns/<category>/
├── pages/<tag>/
└── templates/
```

Filenames are `<slugified-title>_<post-id>_<n>_<breakpoint>.png`, templates `<template-name>_<n>_<breakpoint>.png`. The numeric prefix makes them sort desktop → tablet → mobile:

| Key         | Flag        | Width | Height |
| ----------- | ----------- | ----- | ------ |
| `1_desktop` | `--desktop` | 1440  | 900    |
| `2_tablet`  | `--tablet`  | 782   | 900    |
| `3_mobile`  | `--mobile`  | 480   | 900    |

The named flags are derived from the keys by stripping the numeric prefix, so a fourth viewport added to `config.json` answers to `--<name>` with no code change.

### Pushing captures to Notion

Not this plugin's job. `wp notion screenshots status|sync|verify`, in the `theatrum-notion` mu-plugin, reads this plugin's `manifest.json` and PNGs and fills the desktop/tablet/mobile file properties on the matching Notion rows. This plugin has no Notion code at all.

### Folders — nothing to maintain

Subfolders are created from the terms themselves, every run:

- **Patterns** file under their `wp_pattern_category` slug — `patterns/banner/`, `patterns/template-headers/`. Anything carrying `x_Archived` goes to `patterns/archived/`.
- **Pages** file under their `post_tag` slug, but only the organizational tags listed in `organizeTermSlugs` (`form`, `table`, `query`, `season`, `series`, `text`, `parent`, `cover`, `magazine`, `mini-grid`, `2-column`, `members`) — a content tag like `Video` or `Musical Theater` is ignored. Tags used to be bracketed (`[form pg]`) to mark them as organizational, but that convention was dropped from the live tags themselves; `organizeTermSlugs` is now the explicit list, since there's no naming convention left to key on. `MAIN`, `ICONS`, `TEST`, `DEV` are deliberately left off the list — organizational-looking but not real page categorization.
- A page with no organizing tag lands in `pages/untagged/`.

Add a pattern category and its folder simply appears on the next run — nothing to add to `config.json`. A new organizational page tag needs adding to `organizeTermSlugs` by hand, since pages have no naming convention to detect one automatically.

`folders` is still there as an optional rename map — `{"card": "cards"}` to file the `card` category under `cards/` — and it is empty by default. Anything you do put in it is checked: a mapping for a term no published item carries any more raises a warning, which is how a renamed term surfaces. Folders on disk holding PNGs nothing files into any more warn too.

**Warnings never stop a run.**

An item in two categories is captured once and copied into both folders.

### How patterns get screenshotted

Patterns are `wp_block` posts with no public URL, and roughly half resolve their data from post context — on a bare page they render empty.

`inc/preview.php` renders one pattern inside a minimal HTML shell on top of a host post's query context, at `<host-url>/?ctpattern=<id>`. Because the main query still holds the host post, `wp:post-*` and `wp:theatrum/meta-*` blocks resolve against real data. It no-ops on any host that is not `*.local`.

`hosts` in `config.json` maps a context to the post or term that supplies it:

| Host key                             | Supplies                                       | Post/term                                |
| ------------------------------------ | ---------------------------------------------- | ---------------------------------------- |
| `page`                               | no context needed                              | `@front` — the static front page         |
| `artist` / `class` / `event`         | singular CPT context                           | the `[TEST]` post of each type           |
| `production` / `supporter` / `venue` | singular CPT context                           | the `[TEST]` post of each type           |
| `post`                               | blog/press context                             | 60927                                    |
| `parentpage`                         | needs child pages for `page-nav` / `page-list` | 22344 (About)                            |
| `seasonpage`                         | season page under Onstage                      | 63107                                    |
| `season` / `term`                    | taxonomy archive context                       | term 90 (`season`), term 34 (`category`) |

`"@front"` means the static front page, so the neutral host needs no provisioning and nothing to tear down. Earlier rounds used a throwaway page that got trashed between runs and broke every context-free pattern.

The host is guessed from the pattern's title and content — blocks inside a `wp:query` supply their own loop context, so only blocks outside one count. `hostOverrides` pins the handful the guess gets wrong.

Known degraded case: a pattern wanting a taxonomy-archive context that `the_content` never runs in falls back to the page host and renders thin.

### Scan rules

| Flag                | Trigger                                                                   |
| ------------------- | ------------------------------------------------------------------------- |
| horizontal overflow | An element extends past the viewport and is not inside a scroll container |
| renders blank       | Zero text and zero images (`capture.blankTextThreshold` to loosen)        |
| broken image(s)     | `img.complete && naturalWidth === 0`                                      |
| HTTP nnn            | Response status ≥ 400                                                     |
| load error          | Navigation threw                                                          |

The blank rule is deliberately strict: metadata patterns legitimately render a single word, so anything looser false-alarms on all of them.

### One-off diagnostic scripts

Standalone Playwright scripts for checking one URL by hand — not part of `capture`/`scan`, and not run through `wp`. Each walks up to `wp-config.php` on its own to find the output dir, so `node tools/<script>.mjs ...` from `audit/` works without the WP-CLI wrapper:

```bash
node tools/capture.mjs <url> <output-prefix>
# writes <prefix>_desktop.png, _tablet.png, _mobile.png (1440/782/480px, full-page)

node tools/zoom.mjs <url> <width> <x> <y> <w> <h> <outPath>
# a cropped screenshot of one region at a given viewport width

node tools/findoverflow.mjs <url> <width>
# lists elements whose right edge exceeds the viewport

node tools/checkbodyoverflow.mjs <url> <width>
# reports document.body.scrollWidth directly - the true page-level overflow check
```

**`findoverflow.mjs` flags every element with `right > width`**, including ones legitimately inside a horizontally-scrollable container (a card carousel track, a table scroll-wrapper) - those aren't bugs. For a real page-level check, or a page too long to eyeball, `checkbodyoverflow.mjs` is the one to trust: it walks up each offending element's ancestors and excludes any already contained by a scrollable parent.

**Both `capture.mjs` and the batch pipeline (`lib.mjs`'s `settle()`) scroll the page incrementally before screenshotting**, not just navigate and shoot. The theme reveals many sections via `IntersectionObserver` (`scale-in-center` and friends) on real scroll, which a bare `page.screenshot({fullPage:true})` never fires - Chromium composites the full page without actually scrolling it, so a scroll-revealed section renders as an empty gap. The fix scrolls top-to-bottom in `scrollStepPx`-sized steps (config.json, default 400px, `pause`d `scrollPauseMs` each), returns to the top, resets any inner horizontally-scrollable containers back to their start (the vertical pass can leave those mid-scroll), then waits `settleMs` (default 1200ms) before the shot. Skipping this step is the single most common cause of a false "missing section" finding - confirmed the hard way once, when Artist Fund's entire donation table appeared to be missing on mobile and it turned out to just not have been revealed yet.

**Navigation uses `waitUntil: 'load'`, not `'networkidle'`.** A page with a persistent connection (a video embed, e.g.) never reaches network-idle and would hang the capture indefinitely; `'load'` plus the fixed settle delay above is what actually finishes.

**The Feedbucket QA-widget onboarding modal and the "DEV ONLY PAGE LIST" footer button are suppressed automatically** (`hideChrome()` in `lib.mjs`, used by every script above and by the batch pipeline) - seeds the widget's onboarding `localStorage` flag and hides both via injected CSS, since neither is part of the real page design and both would otherwise show up in every screenshot.

## Pattern nesting audit — `wp patterns nesting`

A second, separate audit in this plugin: which pages, templates and posts pull in which synced patterns, and which patterns pull in other patterns. Database only — no browser, no node, seconds rather than an hour.

```bash
wp patterns nesting                      # -> .audit/patterns/sept5/PATTERN_NESTING.md
wp patterns nesting --post-type=template # just the templates
wp patterns nesting --stdout | less      # read it without writing it
```

| Flag                  | Meaning                                                                 |
| --------------------- | ----------------------------------------------------------------------- |
| `--run=<name>`        | Folder under `.audit/patterns/`. Default: today, e.g. `sept5`           |
| `--out=<path>`        | Write to this exact path instead; relative paths resolve from `wp_root` |
| `--post-type=<types>` | `template`, `page`, `production`, `event`, `post`, comma-separated      |
| `--overwrite`         | Replace a report that already exists                                    |
| `--stdout`            | Print the markdown instead of writing it                                |
| `--dry-run`           | Summary only, write nothing                                             |

The report answers "what breaks if I change this pattern?" — direct references, patterns nested inside those patterns, a used-by count per pattern, and the patterns nothing references at all.

**Sources are resolved the way WordPress resolves them.** A `wp_template` or `wp_template_part` row in the database shadows the theme file of the same name, and the report names which source actually won. Three overrides exist right now, so a report that read the files would be describing markup that never renders.

**References come from `parse_blocks()`, not a regex.** Pattern overrides put nested JSON inside the same block comment — `<!-- wp:block {"ref":107606,"content":{…}} /-->` — which a naive `{[^}]*}` match truncates. WordPress's own parser gets it right, and the same walk handles theme `.html` files.

Pages and templates are listed in full, because the `- [ ]` checkboxes are a review pass over all of them. Other post types list only the entries that actually use a pattern — 1200 blog posts that use none are noise. `nesting.listAll` in `config.json` decides which is which, and the counts always say what was skipped.

If a post type starts using patterns and is not in `nesting.postTypes`, the run says so rather than quietly reporting less than it should.

## Files

This folder, `wp-content/plugins/theatrum-design/audit/`:

| File                                                          | Role                                                                     |
| ------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `bootstrap.php`                                               | bootstrap; defines the output and node_modules paths                     |
| `config.json`                                                 | presets, viewports, capture timings, hosts, month names, nesting sources |
| `inc/cli.php`                                                 | the `wp audit` commands                                                  |
| `inc/manifest.php`                                            | builds manifest entries from database + config                           |
| `inc/preview.php`                                             | the `?ctpattern=<id>` render shim                                        |
| `inc/nesting.php`                                             | builds the pattern reference graph for `wp patterns nesting`             |
| `inc/cli-nesting.php`                                         | the `wp patterns` command and its markdown report                        |
| `tools/lib.mjs`                                               | shared arg/config/manifest plumbing                                      |
| `tools/capture-batch.mjs`                                     | the screenshot run                                                       |
| `tools/scan.mjs`                                              | automated issue detection                                                |
| `tools/build-report.mjs`                                      | assembles the report                                                     |
| `tools/capture.mjs`                                           | one-off single-URL capture                                               |
| `tools/findoverflow.mjs`, `checkbodyoverflow.mjs`, `zoom.mjs` | one-off diagnostics                                                      |
| `package.json`                                                | owns the Playwright install                                              |
| `README.md`                                                   | this document                                                            |

Loaded by `theatrum-design.php` when this folder exists, so the plugin runs normally without it.

Outside the plugin, `.audit/` holds output only, one folder per run day (`sept5/`): `.audit/breakpoints/` for screenshots, `manifest.json`, the scans and the report; `.audit/patterns/` for `PATTERN_NESTING.md`. The older `_round1/` and `_round2/` predate dated runs and are still readable with `--run=_round2`.

## Deployment

Never deployed. `audit` must be listed in `REMOVE_PATTERNS` in `.deploy/sh/prepare_submodule_deploy.sh`, which strips this folder from the plugin's deploy branch. Everything is additionally guarded — both command families only register under WP-CLI, and the preview shim no-ops on any host that is not `*.local` — but the exclusion is the actual guarantee.

## Gotchas

**Node is launched through `passthru()`, not `WP_CLI::launch()`.** Node aborts on an `ncrypto::CSPRNG` assertion when spawned through WP-CLI's `proc_open` on this machine, surfacing only as `capture-batch.mjs exited with code 134`. `passthru` also streams progress live, which long runs need.

**`cli.php` probes for the node binary.** WP-CLI's subshell does not inherit an nvm-managed PATH, so a bare `node` is often not found even though the terminal has it. Set `nodeBin` in `config.json` to pin one. The probe runs a real script, because `node --version` short-circuits before the crypto init that actually fails.

**Playwright is a plugin-local install.** `node_modules` sits inside `audit/`, so the `.mjs` files resolve it by node's normal directory walk and a plain `import` works. Run one standalone and it walks up to `wp-config.php` to find the output dir, so `node tools/capture-batch.mjs --run _round2 --mobile` works without the `wp` wrapper.

**`--only` narrows the capture, not the manifest.** Re-shooting two patterns leaves the manifest complete.

**A partial rebuild is not destructive.** `manifest --post-type=page` replaces only the page rows and keeps everything else in `manifest.json`.

**Stale folders are reported, never deleted.** Cleaning up orphaned PNGs is a manual call.

**`.env` maintenance mode is the classic silent failure.** `CT_MAINTENANCE_MODE=true` leaks into local `.env` from dev pulls; every capture becomes a 503 page that looks plausible at thumbnail size. `doctor` checks for it.
