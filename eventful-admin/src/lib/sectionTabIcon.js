import {
  CalendarDays,
  FileText,
  Images,
  ListFilter,
  Palette,
  Paintbrush,
  Type as TypeIcon,
  SlidersHorizontal,
  Settings as SettingsIcon,
  Accessibility,
  KeyRound,
  Code2,
} from "lucide-react";

/**
 * Pick a lucide icon for a section tab from its title.
 *
 * Shared by FieldRenderer's SectionTabField and the view editor's section rail,
 * so both draw from one vocabulary instead of drifting. Split into its own
 * module rather than living in FieldRenderer.jsx because a file mixing
 * component and non-component exports breaks Fast Refresh for everything that
 * imports it.
 *
 * Matching is on substrings rather than exact titles, because the same idea is
 * worded differently across screens — "Carousel" and "Carousel Settings" are
 * one concept and should carry one glyph. Giving every tab a distinct-enough
 * glyph is the rule, not decoration: a strip of identical gears tells a reader
 * nothing about where they are.
 *
 * Order matters — the first match wins, so narrower rules come first.
 *
 * @param {string} title The section's title.
 * @returns {Function} A lucide icon component.
 */
export function sectionTabIcon(title = "") {
  const t = String(title).toLowerCase();

  if (t.includes("licen")) return KeyRound;
  if (t.includes("access")) return Accessibility;
  if (t.includes("css") || t.includes("javascript") || t.includes("code")) return Code2;
  if (t.includes("color") || t.includes("colour") || t.includes("scheme")) return Palette;
  if (t.includes("typograph") || t.includes("font")) return TypeIcon;
  // Before the layout rule: these are about *which* events are shown.
  if (t.includes("filter") || t.includes("query") || t.includes("post")) return ListFilter;
  if (t.includes("thumb") || t.includes("image") || t.includes("gallery")) return Images;
  if (t.includes("layout") || t.includes("style") || t.includes("carousel"))
    return Paintbrush;
  if (t.includes("event") || t.includes("date") || t.includes("timeline"))
    return CalendarDays;
  if (t.includes("content") || t.includes("detail")) return FileText;
  if (t.includes("display") || t.includes("pagination") || t.includes("advanced"))
    return SlidersHorizontal;

  return SettingsIcon;
}
