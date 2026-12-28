import { isVisible } from "@/lib/dependency";

/**
 * Schema helpers for the layout editor.
 *
 * Pure functions over the normalized schema tree, kept out of the component so
 * they can be reasoned about — and tested — without rendering anything.
 */

/**
 * Every field id in a schema tree, including the nested ones.
 *
 * Used to work out which of the two meta blobs an edited field belongs to. The
 * editor presents Layout and View Options as one page, but they are still two
 * separate post meta keys underneath (`eventful_layouts` and
 * `eventful_view_options`) — which is how the front end has always read them —
 * so every change has to be routed back to the blob it came from.
 *
 * @param {Array} sections A normalized section tree.
 * @returns {Set<string>} The ids the tree declares.
 */
export function collectFieldIds(sections) {
  const ids = new Set();

  const walk = (fields) => {
    (fields || []).forEach((field) => {
      if (field.id) ids.add(field.id);
      walk(field.fields);
      walk(field.nested_fields);
      (field.tabs || []).forEach((tab) => walk(tab.fields));
      (field.accordions || []).forEach((panel) => walk(panel.fields));
    });
  };

  (sections || []).forEach((section) => {
    walk(section.fields);
    (section.subs || []).forEach((sub) => walk(sub.fields));
  });

  return ids;
}

/**
 * The layouts that use the Carousel Controls section.
 *
 * The legacy single-value presets are listed alongside the current ones: the
 * server translates those on read, but a layout whose meta has not been touched
 * since can still arrive carrying one, and it is still a carousel.
 */
const CAROUSEL_LAYOUTS = [
  "carousel_layout",
  "slider",
  "center",
  "ticker",
  "multi-rows",
];

/**
 * Which View Options sections a layout uses, for the three that belong to one
 * layout each. Any section not named here applies to every layout.
 *
 * This is the rule the previous admin applied — it toggled these three nav
 * items by layout in the old admin's eventful-pro-admin.js (removed in 2.4.0)
 * — restated declaratively. It cannot
 * be inferred from the field dependencies instead: Carousel Controls holds
 * `eventful_carousel_direction`, a real control with no dependency of its own,
 * so a section that "has a visible field" would keep Carousel Controls on
 * screen for every layout.
 *
 * Keyed by section id, which the field configs now declare explicitly rather
 * than deriving from their translated titles.
 */
const SECTION_LAYOUTS = {
  "accordion-settings": (layout) => layout === "accordion",
  "carousel-controls": (layout) => CAROUSEL_LAYOUTS.includes(layout),
  "timeline-controls": (layout) => layout === "timeline",
};

/**
 * Whether a View Options section applies to the layout currently chosen.
 *
 * A section that belongs to another layout is dropped rather than shown empty:
 * a tab that opens onto nothing is a dead end the reader has to rule out, and
 * the previous admin dropped them too.
 *
 * @param {object} section The normalized section.
 * @param {object} values  The merged value map.
 * @returns {boolean}
 */
export function sectionAppliesToLayout(section, values) {
  const rule = SECTION_LAYOUTS[section.id];
  if (!rule) return true;
  return rule(String(values.eventful_layout_preset ?? ""));
}

/**
 * Whether any field in a list is visible under the current values.
 *
 * Used for the sub-tabs inside a `section_tab` field, where the previous admin
 * hid a tab once everything in it was conditioned away — the Pagination tab
 * under Display Options for a carousel, and Navigation/Pagination/Miscellaneous
 * under Carousel Controls for the Ticker style.
 *
 * @param {Array}  fields The field list.
 * @param {object} values The merged value map.
 * @returns {boolean}
 */
export function anyFieldVisible(fields, values) {
  return (fields || []).some((field) => {
    if (!isVisible(field.dependency, values)) return false;
    // A container is only as visible as what it holds.
    if (field.tabs?.length) {
      return field.tabs.some((tab) => isTabVisible(tab, values));
    }
    return true;
  });
}

/**
 * Whether one sub-tab of a `section_tab` field should be offered.
 *
 * A tab may state a condition of its own, and is otherwise judged by its
 * contents — so a tab is dropped both when the config says it does not apply
 * and when everything inside it has been conditioned away.
 *
 * @param {object} tab    The tab entry.
 * @param {object} values The merged value map.
 * @returns {boolean}
 */
export function isTabVisible(tab, values) {
  if (!isVisible(tab.dependency, values)) return false;
  return anyFieldVisible(tab.fields, values);
}
