import { __ } from "@/lib/i18n";

/**
 * Human names for the layout presets, keyed by the value stored in
 * `eventful_layouts.eventful_layout_preset`.
 *
 * The legacy single-value carousel presets are listed too. The server
 * translates those on read, but a layout whose meta has not been touched since
 * can still reach the UI carrying one, and a row that says nothing is worse
 * than a row that says "Carousel".
 */
export const PRESET_LABELS = {
  carousel_layout: __("Carousel", "eventful"),
  slider: __("Slider", "eventful"),
  grid_layout: __("Grid", "eventful"),
  minimal_list: __("Minimal List", "eventful"),
  timeline: __("Timeline", "eventful"),
  masonry_layout: __("Masonry", "eventful"),
  list_layout: __("List", "eventful"),
  table_layout: __("Table", "eventful"),
  accordion: __("Accordion", "eventful"),
  calendar: __("Calendar", "eventful"),
  ticker: __("Carousel", "eventful"),
  center: __("Carousel", "eventful"),
  "multi-rows": __("Carousel", "eventful"),
};

/** Human names for the variant a Carousel or Timeline layout can carry. */
export const STYLE_LABELS = {
  standard: __("Standard", "eventful"),
  ticker: __("Ticker", "eventful"),
  center: __("Center", "eventful"),
  multi_row: __("Multi Row", "eventful"),
  vertical: __("Vertical", "eventful"),
  horizontal: __("Horizontal", "eventful"),
};

/**
 * "Carousel — Ticker", or just "Carousel" when the layout has no variant.
 *
 * @param {string} preset The stored preset value.
 * @param {string} style  The stored variant, if any.
 * @returns {string} A display label, or "" when the preset is unknown.
 */
export function layoutLabel(preset, style) {
  const name = PRESET_LABELS[preset];
  if (!name) return "";
  const variant = style ? STYLE_LABELS[style] : "";
  return variant ? `${name} — ${variant}` : name;
}
