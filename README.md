# 🎭 Theatrum Design

WordPress **admin and editor customization plugin** for Chance Theater. Reshapes the wp-admin sidebar, adds pattern/template management screens, a cross-post-type tag view, a site manual and a set of block editor controls. It also carries the local-only breakpoint and pattern-nesting audits. Mostly server-side PHP, with a small Vite/TypeScript editor layer.

> Formerly two plugins, `theatrum-admin` and `theatrum-audit`, merged in 2.0.0.

**Quick facts**

|             |                                                                                             |
| ----------- | ------------------------------------------------------------------------------------------- |
| Type        | Site-specific plugin (git submodule), loaded as a regular plugin                            |
| Stack       | PHP · Vite 8 · TypeScript · SCSS · `@wordpress/*` editor packages · Playwright (audit only) |
| Loads       | every module in `inc/` listed below, then `audit/bootstrap.php` when that folder exists     |
| Version     | `2.0.0` (plugin header + `package.json`)                                                    |
| Text Domain | `theatrum-design`, loaded from `languages/` (no translations ship yet)                      |
| PHP         | 8.2+ (declared in the plugin header)                                                        |

🔗 [Audit README](audit/README.md) · [Parent project CLAUDE.md](../../../CLAUDE.md) · [Theme README](../../themes/chance-ollie/README.md) · [SR-Only feature doc](SR-ONLY-FEATURE.md)

---

## Architecture

A thin loader (`theatrum-design.php`) defines `THEATRUM_DESIGN_DIR`, `require_once`s each module in `inc/`, loads `audit/bootstrap.php` if it is there, then registers the editor script and style enqueues. The admin and editor side is hook-driven, with no classes.

### Directory map

```
theatrum-design/
├── theatrum-design.php         # loader + all editor-script/style enqueues
├── inc/
│   ├── manual.php                    # Site Manual admin page, renders docs/topics/
│   ├── submenus.php                  # admin menu reorder, Tags view, tagged-posts page, Seasons menu
│   ├── media-library-assistant.php   # media library admin customizations
│   ├── patterns-admin.php            # wp_block tag support, usage count, list columns
│   ├── design-system.php             # Templates / Patterns / Parts admin pages
│   ├── sr-only-blocks.php            # srOnly attribute + render_block class injection
│   ├── position-controls.php         # position attributes + render_block style injection
│   ├── overflow-controls.php         # Group/Columns overflow-clip attributes + render_block style injection
│   ├── z-index-controls.php          # Group/Columns zIndex attribute + render_block style injection
│   ├── copy-caption.php              # caption copy-on-click attribute
│   ├── acf-admin.php                 # ACF admin tweaks
│   └── rich-excerpt.php              # keeps manual-excerpt formatting on the front end
├── src/                        # editor TypeScript + SCSS, one entry per feature
├── dist/                       # build output — committed, because deploys have no build step
├── docs/                       # Site Manual content — runtime PHP, must ship
├── assets/                     # manual.css
├── audit/                      # LOCAL ONLY — `wp audit` and `wp patterns nesting`, stripped on deploy
└── vite.config*.js             # one config per built file
```

`block-custom-css.php`, `block-row-customization.php` and `disable-links-editor.php` are in `inc/` but not loaded.

---

## What it does

### 🗂️ Admin menu reshaping — `submenus.php`
- Renames **Posts → Blog**; reorders top-level menu to **Media · Pages · Blog**.
- Promotes **Comments** and **Tags** to deliberate positions, and moves **Themes** from Appearance into Settings.
- Inserts visual **separators** into Blog and CPT submenus.
- **Productions:** renames "All Productions" → **Chance Productions**, orders Series before Season, adds a **Visiting Companies** submenu, and filters the main list to *exclude* the `visiting-companies` series.
- Hides the **Tags** submenu on CPTs and adds a global **Tagged Posts** screen that lists every public post type sharing a tag (the tag-count column links to it).

### 🧩 Pattern management — `patterns-admin.php` + `design-system.php`
- Registers **`post_tag`** on `wp_block` so synced patterns can be tagged.
- `ct_count_pattern_usage()` — accurate **"Used In"** count via a prepared `LIKE` on the `"ref":ID` block comment, with a hidden detail page listing every location.
- Adds **Category / Tags / Used In** columns to the native `wp_block` list and makes it filterable by `?wp_pattern_category=`.
- Appearance pages for **Templates**, **Parts**, and a read-only **Grouped Pattern Overview** (synced/unsynced → category), each merging theme files with DB records.

### ♿ Screen-Reader-Only blocks — `sr-only-blocks.php` + `sr-only-blocks.tsx`
- Adds a **"Screen Reader Only"** toggle (Accessibility panel) to `core/heading` and `core/paragraph`, plus an **SR-ONLY** badge on the block outline.
- Registers the `srOnly` attribute via `register_block_type_args` and injects the `.sr-only` class at `render_block`. Full notes: [SR-ONLY-FEATURE.md](SR-ONLY-FEATURE.md).

### 📐 Position controls — `position-controls.php` + `position-controls.tsx`
- Adds a **"Position"** panel to `theatrum/cover-card` and `theatrum/chance-card` with a **Static / Relative / Absolute / Fixed / Sticky** select, plus four `UnitControl` offset inputs (**Top, Right, Bottom, Left**) laid out in a 2×2 grid once a non-static type is chosen.
- Replaces core's native `supports.position` (which only offered Sticky/Fixed and a single Top offset — removed from both blocks' `block.json`). Registers `positionType`/`positionTop`/`positionRight`/`positionBottom`/`positionLeft` attributes via `register_block_type_args`, previews live in the editor canvas via an `editor.BlockListBlock` wrapper-style filter, and injects the computed `position`/offset CSS into the wrapper's `style` attribute at `render_block` (offset values are validated against a CSS-length pattern before being written out).

### 🔍 Audits — `audit/` (local only)
- **`wp audit`** screenshots every pattern, page and template at three viewports and flags visible problems.
- **`wp patterns nesting`** maps which pages, templates and posts use which synced patterns.
- Both need this plugin active. Playwright installs separately: `cd audit && npm install`. Full reference: [audit/README.md](audit/README.md).
- `theatrum-notion` reads `THEATRUM_AUDIT_DIR`, `THEATRUM_AUDIT_OUTPUT`, `ct_audit_config()` and `ct_np_build()`, so keep those names.

CPTs this plugin touches (defined in the [theme](../../themes/chance-ollie/README.md)): 🎬 `production` · 🎟️ `event` · 👤 `artist` · 🎓 `class` · 🏛️ `venue` · 💛 `supporter` · 📄 `page`.

---

## Build & Development

```bash
npm install
npm run build        # runs every Vite config
npm run build:watch  # watches the default config (index.js) only
npm run deploy       # same as build
```

`dist/` is **committed**. Deploys have no build step, so run the full `npm run build` and commit the result with the source change.

---

## Code Review — Current State

Reviewed broadly for correctness, WP standards, security, performance, and architecture. **The PHP layer is in good shape:**

✅ Pattern usage count is `$wpdb->prepare`'d with `esc_like`, and matches `"ref":ID}` / `"ref":ID,` to avoid false positives (5 vs 50) · ✅ consistent output escaping (`esc_url` / `esc_html` / `(int)`) across all admin tables · ✅ `$_GET` inputs sanitized (`sanitize_text_field`, `(int)`) · ✅ `ABSPATH` guards · ✅ admin screens capability-gated via `add_submenu_page` · ✅ native `wp_block` list reused (keeps Quick/Bulk Edit) instead of a custom table.

---

## Next Steps — by severity

### 🟠 Medium
1. **Fragile hardcoded menu positions.** `submenus.php` swaps menu slots by literal index. Another plugin adding menu items can collide. → Look items up by slug instead of assuming positions.
2. **`dist/index.js` is built but never enqueued**, so the SVG media-library icon style it carries never loads. → Enqueue it or drop the config.

### 🟡 Low
3. **Anonymous closures** on `admin_menu` / `pre_get_posts` / `admin_head` can't be unhooked or unit-tested. → Prefer named functions if this grows.
4. **Inline `<style>` echoed in `admin_head`** (submenu separator). → Minor; could move to an enqueued stylesheet.
5. **Two pattern-usage counters.** `patterns-admin.php` searches post text; `audit/inc/nesting.php` walks parsed blocks and covers theme template files. → Sharing one means moving that logic into `inc/`, since `audit/` never ships.

---

## Technical Debt

- 🔌 **Two pattern surfaces coexist by design.** `design-system.php`'s grouped overview is intentionally archived to a hidden page (`admin.php?page=chance-patterns`) in favor of the native list; the file name `design-system.php` actually renders Templates/Patterns/Parts, which is misleading. → Consider renaming to `appearance-pages.php`.
- 🧪 **No tests**, and linting (PHPCS, ESLint, Stylelint) is not part of the build.

---

## Backlog

Per-block custom CSS UX (reset button, list-view indicators, popup editor with syntax highlighting) was previously planned here but depended on the `block-custom-css` feature, which was removed — WordPress 7 now provides this natively.

---

## Dependencies

- **WordPress** 6.x · **PHP 8.2+**
- Editor packages: `@wordpress/block-editor`, `components`, `data`, `element`, `hooks`
- Build: **Vite 8**, **sass**, **TypeScript 5**
- Companion: [`chance-ollie` theme](../../themes/chance-ollie/README.md) (defines the CPTs/taxonomies this plugin reshapes)

## Resources

- [Block Filters (`editor.BlockEdit`, `BlockListBlock`)](https://developer.wordpress.org/block-editor/reference-guides/filters/block-filters/)
- [`register_block_type_args`](https://developer.wordpress.org/reference/hooks/register_block_type_args/)
- [Admin Menu reference](https://developer.wordpress.org/reference/functions/add_submenu_page/)
- [Synced Patterns (`wp_block`)](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-patterns/)
