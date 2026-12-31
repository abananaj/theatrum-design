# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

**[← Back to wp_root](../../../CLAUDE.md)** | [AGENTS.md](AGENTS.md) | [README.md](README.md)

## Markdown Formatting

Write prose as one line per paragraph — never hard-wrap sentences across multiple lines. In tables, pad every cell with spaces so the `|` columns line up visually in the raw text. Code blocks and lists are otherwise unaffected.

## Project Overview

Theatrum Design is a site-specific WordPress plugin (git submodule, loaded as a regular plugin) that reshapes wp-admin for Chance Theater: menu reorganization, pattern/template management screens, a cross-post-type tagged-posts view, a site manual, block editor controls and a few RichText formats. Mostly server-side PHP with a small Vite/TypeScript editor layer. It also holds the local-only `wp audit` and `wp patterns nesting` tooling in `audit/`, merged in from the former `theatrum-audit` plugin.

For the full architecture, feature-by-feature breakdown, and current known issues, see **[README.md](README.md)** — it's kept in much more detail than this file duplicates. **[jul5-code-review.md](jul5-code-review.md)** has line-numbered findings from the last full review; it is a dated snapshot, and several of its findings have since been fixed, so check the code before acting on one.

## Build & Development Commands

```bash
npm install
npm run build        # runs every Vite config (index, sr-only editor, position, overflow, z-index, formats, list-view-css, copy-caption ×2, sr-only-css, rich-excerpt)
npm run build:watch  # watches the DEFAULT config only; run the full build before testing or committing
npm run deploy        # identical to build
```

`dist/` is committed, because deploys have no build step. Run the full build and commit `dist/` with the source change.

The audit tooling has its own dependencies (Playwright): `cd audit && npm install`. See [audit/README.md](audit/README.md).

## Architecture

A thin loader (`theatrum-design.php`) `require_once`s each feature module in `inc/`, loads `audit/bootstrap.php` when that folder exists, then registers every editor script/style enqueue in the same file. The admin and editor side is hook-driven; no classes.

```
theatrum-design/
├── theatrum-design.php                # loader + all editor-script/style enqueues
├── audit/                            # LOCAL ONLY: wp audit + wp patterns nesting, stripped on deploy
├── inc/
│   ├── submenus.php                  # admin menu reorder, Tags view, tagged-posts page
│   ├── media-library-assistant.php   # media library admin customizations
│   ├── patterns-admin.php            # wp_block tag support, usage count, list columns
│   ├── design-system.php             # Templates / Patterns / Parts admin pages
│   ├── sr-only-blocks.php            # srOnly attribute + render_block class injection
│   ├── position-controls.php         # position attrs + render_block style injection
│   ├── overflow-controls.php         # Group/Columns overflowClip/overflowClipMargin attrs + render_block style injection
│   ├── z-index-controls.php          # Group/Columns zIndex attr + render_block style injection
│   └── rich-excerpt.php              # core/post-excerpt render filter keeping manual-excerpt formatting (HTML-aware word trim)
├── src/
│   ├── index.ts                      # bundles SCSS
│   ├── sr-only-blocks.tsx            # editor toggle + outline badge
│   ├── position-controls.tsx         # Position panel (theatrum/cover-card, theatrum/chance-card)
│   ├── custom-formats.tsx            # RichText formats: Inline Quote, Small Text, Span
│   ├── overflow-controls.tsx         # Group/Columns "Clip overflow" toggle + clip-margin field (Advanced panel)
│   ├── z-index-controls.tsx          # Group/Columns "Z-index" field (Advanced panel)
│   ├── list-view-css-indicator.ts    # List View "CSS" badge for blocks with Additional CSS set
│   ├── rich-excerpt.tsx              # TinyMCE Excerpt panel (compact sidebar + full-toolbar pop-up) replacing the core textarea
│   └── scss/                         # sr-only.scss, svg-media-library.scss
├── dist/                             # build output (committed)
└── vite.config*.js                   # one config per feature — see README's directory map
```

## Known Issues Worth Knowing Before You Touch This Plugin

- **`audit/` must never deploy.** The only thing keeping it off the server is an `audit` entry in `REMOVE_PATTERNS` in the site repo's `.deploy/sh/prepare_submodule_deploy.sh`, so confirm it is there before deploying. Nothing in `inc/` may depend on it.
- **`docs/` and `assets/` must deploy.** They are the Site Manual's runtime content, not developer docs.
- **Keep the audit's public names.** `theatrum-notion` uses `THEATRUM_AUDIT_DIR`, `THEATRUM_AUDIT_OUTPUT`, `ct_audit_config()` and `ct_np_build()`.
- **Never activate this alongside the old `theatrum-admin`.** Both define the same functions, which is a fatal error.
- **`dist/index.js` is built but never enqueued**, so the SVG media-library style it carries never loads.

## Related Documentation

- **wp_root docs:** `../../../CLAUDE.md` and `AGENTS.md`
- **Theme (defines the CPTs this plugin reshapes):** `../../themes/chance-ollie/CLAUDE.md`
- **Deployment:** `../../../.deploy/DEV_DEPLOY.md`
- **Audit reference:** [audit/README.md](audit/README.md)
- **SR-Only feature detail:** [SR-ONLY-FEATURE.md](SR-ONLY-FEATURE.md)
