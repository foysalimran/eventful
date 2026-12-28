# HTML snapshot harness (regression safety net)

Renders every Eventful layout variant against fixed fixture events and compares the HTML with a stored baseline. Its job in the standalone project (Phase 2.5): **any later refactor must produce byte-identical output in TEC mode** unless a difference is explained and the baseline is re-approved.

```
tools/snapshots/run.sh check all       # render Free + Pro, diff against baselines (exit 1 on any diff)
tools/snapshots/run.sh check free      # one edition
tools/snapshots/run.sh baseline all    # (re)write baselines — only after reviewing a diff
EVF_KEEP=1 tools/snapshots/run.sh …    # keep the throwaway install for debugging
```

Takes about 20 s (Free) and 40 s (Pro). Set `EVF_KEEP=1` to keep the throwaway install and the case files for debugging.

## What it does

1. **Isolation.** `isolate.php` switches WordPress to the table prefix `evfsnap_` (WP-CLI `after_wp_config_load`) and uploads to `wp-content/uploads/evfsnap/`. The harness installs a throwaway WordPress there, activates only The Events Calendar + one Eventful edition, and drops it all afterwards (`teardown.php`, which refuses to drop tables not marked as its own). **The site's real tables are never read or written.**
2. **Pinning.** `bootstrap.php` pins the active plugins, time zone (America/Chicago), date/time formats, permalinks and TEC display options in memory. `render.php` pins `eventful_settings` to the plugin's schema defaults.
3. **Fixtures** (`fixtures.php`): 18 events through TEC's public API, run in a separate process so TEC commits its occurrence rows. They cover:
   - timed, all-day, multi-day and other-time-zone events;
   - free, priced and price-range events;
   - featured, hidden-from-listings, no venue, multiple organizers, with and without an image;
   - 3 past events and 1 draft;
   - 3 venues, 3 organizers, 5 categories (one a child category), 3 tags.

   Dates are fixed: upcoming events are in 2035, past ones in 2020-21. The upcoming/past split stays stable until 2035, and fixture IDs start at 900000.
4. **Variants** (`variants.php`): every preset with its defaults, then one style dimension at a time, timeline orientation × style, the live filter bar (keyword box; category in all 4 styles; tag, venue, organizer, time-based type, timeframe, month, year; combinations; pre-selected terms), fixed filters (category, tag NOT IN, keyword, Pro date/year/period), popup link type, and query paths:
   - featured, specific, hide free, hide no-thumbnail, order, upcoming-by-start, past/all (Pro), limit;
   - 4 pagination types;
   - URL page 2, category, tag and keyword filters.

   Layouts are created through the edition's own REST endpoint, so values pass the real sanitizer. Variants whose fields the edition doesn't have are skipped and listed in `_run.json` (Free skips the Pro-only fields).
5. **Request cases** (`cases.php`, run by `case.php`, one process each because the handlers end in `die()`):
   - **AJAX**, run like `admin-ajax.php` (DOING_AJAX, WP_ADMIN, `admin_init`, logged-out visitor, real nonce): grid page 2, keyword, category term; pagination bar pages 1/2, tag filter, mobile; order by keyword or tag; live-filter reset by keyword or category. Pro adds venue and organizer filters, popup, popup next/prev, and popup for a non-viewable event.
   - **Replace Layout pages (Pro):** a real front-end request (`wp()` + `template_redirect`), then TEC's own `Template_Bootstrap::get_view_html()`, whose pre-filter is the one Replace Layout hooks. Covers `/events/`, `/events/list/`, category (`change_sort`), event tag (`change_full`), search (`tribe-bar-search`), the `/tag/…` → event-tag redirect, and Related Events on a single event.
6. **Compatibility scanner** (`scan.php`): runs Eventful Core's read-only scanner directly and through `/{ns}/tools/compat-scan`. It aborts if any table checksum changes, checks a logged-out request is refused, and writes `scan.json`.
7. **Normalization** (`lib.php`): home URL, fixture/layout IDs → `{{E:jazz}}`-style tokens, nonces, calendar `data-today`, countdown values.

## Baselines

| Edition | Location | Variants |
|---|---|---|
| Free 2.5.0 | `eventful/tools/snapshots/baseline/free/` | 99 shortcode variants + 11 AJAX cases + scan.json |
| Pro 2.5.3 | `eventful-pro/tools/snapshots/baseline/pro/` | 133 shortcode variants + 24 AJAX/page cases + scan.json |

Recorded 2026-11-18 against TEC 6.18.0, WP 7.1.4, PHP 8.2.29. `manifest.json` lists each variant's overrides; `_run.json` holds versions and skips and is not compared.

Both baselines were checked for determinism: an immediate re-render matched byte-for-byte. When the gaps were filled, all 193 earlier variants re-rendered byte-identical to their first baselines.

Free has no Replace Layout engine (BUG-001), so it has no page cases. Free's mobile pagination case is empty by design: mobile "ajax_pagination" is a Pro option in Free.

## Known gaps (not yet covered)

- Gutenberg block and Elementor widget wrappers (they call the same shortcode).
- TEC Pro recurring events and Event Tickets (not installed).
- Admin-only AJAX variants (`admin_event_*`, `eventful_pro_admin_preview`): editor previews, not visitor output.
- Replace Layout `change_full` on archive/search and TEC month view URLs (only the routes listed above).

## Environment

Defaults target the `eventful.local` Local site. Override with `EVF_PHP`, `EVF_DB_SOCKET`, `EVF_WP`, `EVF_WP_PATH`, `EVF_URL`. Baselines depend on the WordPress, TEC and PHP versions in `_run.json`. After upgrading any of them, re-run `check`, review the diff, then re-baseline.

The `tools/` folder is excluded from the release zip (`gulpfile.js`) and the WordPress.org deploy (`.distignore`).

## Unit tests

`php tools/tests/analyzer-test.php` tests the scanner's code analyzer against `tools/tests/fixtures/` (no WordPress needed).

`php tools/tests/ids-lint.php . ../eventful-pro` fails if any plugin code hard-codes an event post type, taxonomy or meta key instead of using `ThemeAtelier\EventfulCore\Ids` (D-15).
