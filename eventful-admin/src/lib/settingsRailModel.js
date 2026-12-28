import {
  Accessibility,
  Bot,
  ArrowLeftRight,
  Banknote,
  CalendarDays,
  ChevronsRight,
  Circle,
  Clock,
  Cog,
  ExternalLink,
  Eye,
  FileCode2,
  Filter,
  Key,
  LifeBuoy,
  MapPin,
  List,
  Loader,
  Palette,
  Pencil,
  Settings2,
  Share2,
  SlidersHorizontal,
  Type,
} from "lucide-react";

/**
 * Flatten the settings schema into ordered panels and a rail model.
 *
 * - A tab with subs contributes one panel per sub (and a group header in the rail).
 * - A tab with subs marked `flat` contributes the same panels, but its subs
 *   become plain top-level rail items instead of children of a collapsible
 *   group — for an area whose sections are destinations in their own right and
 *   should not have to be uncovered before they can be reached. The tab itself
 *   becomes a `label` node the rail does not draw: it carries the grouping for
 *   the things that still need it, the panel eyebrow and ?section=<tab> links.
 * - A tab without subs is its own panel/rail item.
 *
 * Lives here rather than in Settings.jsx because the rail is now shared with
 * the Help page — both need the same model, and a second copy would drift the
 * first time a section was added.
 */
export function buildModel(schema) {
  const panels = [];
  const rail = [];
  schema.forEach((tab) => {
    if (tab.subs && tab.subs.length) {
      if (tab.flat) {
        // Keeps the tab's own id, so `?section=<tab>` still has something to
        // resolve against — see resolveSectionId, which sends it on to the
        // first item below.
        rail.push({
          type: "label",
          id: tab.id,
          title: tab.title,
          children: tab.subs.map((sub) => ({ id: sub.id, title: sub.title })),
        });
        tab.subs.forEach((sub) =>
          rail.push({
            type: "item",
            id: sub.id,
            title: sub.title,
            icon: sub.icon,
          }),
        );
      } else {
        rail.push({
          type: "group",
          id: tab.id,
          title: tab.title,
          icon: tab.icon,
          children: tab.subs.map((sub) => ({
            id: sub.id,
            title: sub.title,
            icon: sub.icon,
          })),
        });
      }
      tab.subs.forEach((sub) =>
        panels.push({ id: sub.id, title: sub.title, fields: sub.fields }),
      );
    } else {
      rail.push({ type: "item", id: tab.id, title: tab.title, icon: tab.icon });
      panels.push({ id: tab.id, title: tab.title, fields: tab.fields });
    }
  });
  return { panels, rail };
}

/**
 * The glyph for each IcoFont class the section configs declare, minus the
 * `icofont-` prefix.
 *
 * Keyed on the declared class rather than on section ids, which is what this
 * map used to be — and every id in it belonged to a different plugin. Only
 * `license` and `advanced` happened to collide, so those two got an icon and
 * Color Scheme, Custom CSS & JS and Accessibility all fell through to the
 * `Circle` placeholder.
 *
 * Following the config means a section added later arrives with its icon
 * already chosen, in the same place its title and fields are. The admin does
 * not load the IcoFont webfont — see lib/optionIcons.jsx, which does the same
 * translation for icon-only option labels — so the class is a name for the
 * idea, and this picks the Lucide glyph that carries it.
 */
const ICONS = {
  key: Key,
  "ui-theme": Palette,
  "file-css": FileCode2,
  // IcoFont's own accessibility glyph is `transparent`, which says nothing on
  // its own; Lucide names the idea outright.
  transparent: Accessibility,
  "code-alt": SlidersHorizontal,
  settings: Settings2,
  gear: Cog,
  gears: Cog,
  edit: Pencil,
  "listine-dots": List,
  filter: Filter,
  exchange: ArrowLeftRight,
  "life-buoy": LifeBuoy,
  "spinner-alt-5": Loader,
  "rounded-double-right": ChevronsRight,
  font: Type,
  flikr: Share2,
  "external-link": ExternalLink,
  calendar: CalendarDays,
  // Events sub-tabs (Standalone): Display, Date and Time, Currency, Maps.
  eye: Eye,
  "clock-time": Clock,
  money: Banknote,
  "location-pin": MapPin,
  // AI & MCP (Eventful Core, core/admin-src/McpSettings.jsx).
  robot: Bot,
};

/**
 * The Lucide component for a section's declared icon.
 *
 * Nothing renders iconless: a section whose class this map has never seen
 * still gets a glyph, so the rail's labels stay on one left edge.
 *
 * @param {string} [icon] The section's `icon` value ("icofont-key", …).
 * @returns {Function} A Lucide component.
 */
export function iconFor(icon) {
  const name = String(icon || "").replace(/^icofont-/, "");
  return ICONS[name] || Circle;
}

/**
 * The section a bare "go to settings" click should land on.
 *
 * A caption is not a destination, so the first real entry is what counts —
 * either the first child of a group or, past a label, the item following it.
 */
export function firstSectionId(rail) {
  const first = rail.find((node) => node.type !== "label");
  if (!first) return null;
  return first.type === "group" ? (first.children?.[0]?.id ?? null) : first.id;
}

/**
 * Read the requested `section` from the URL. Prefers the router's parsed query,
 * but falls back to parsing the raw hash (`#/settings?section=…`) directly so the
 * deep link works regardless of how the HashRouter surfaces the query string.
 */
export function readSectionParam(searchParams) {
  const fromRouter = searchParams.get("section");
  if (fromRouter) return fromRouter;
  try {
    const hash = window.location.hash || "";
    const q = hash.indexOf("?");
    if (q !== -1) return new URLSearchParams(hash.slice(q + 1)).get("section");
  } catch {
    /* ignore */
  }
  return null;
}
