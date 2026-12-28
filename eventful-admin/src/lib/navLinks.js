import { __ } from "@/lib/i18n";
import { cn } from "@/lib/utils";
import { calendarNav, migrationNav } from "@core/routes";

/**
 * Single source of truth for the top-level nav, shared by AppHeader's desktop
 * bar and its mobile sheet — so the two cannot drift apart. Split into its own
 * module rather than living in AppHeader.jsx because a file that mixes
 * component and non-component exports breaks Fast Refresh for everything
 * importing from it.
 *
 * An entry with `children` is a group: the parent is a menu button, not a
 * destination.
 */
export const NAV_LINKS = [
  // Events, categories, tags, venues, organizers… (Eventful Core), then Events
  // Layout: the same order as the WordPress menu.
  ...[calendarNav()].filter(Boolean),
  {
    // The layouts list. "/" is exact (it is a prefix of every route), so
    // `match` keeps it lit in the editor (/views/new, /views/741), which is
    // reached from the list's Add New button rather than a nav item.
    to: "/",
    end: true,
    match: "/views",
    label: __("Events Layout", "eventful"),
  },
  // Replace Layout is a section of Settings (pages/Settings.jsx).
  { to: "/settings", label: __("Settings", "eventful") },
  { to: "/tools", label: __("Tools", "eventful") },
  // Migration (Eventful Core): only while The Events Calendar is installed.
  ...[migrationNav()].filter(Boolean),
  { to: "/help", label: __("Get Help", "eventful") },
];

/** True when `to` matches the current pathname (exact when `end`, else prefix). */
export function isPathActive(pathname, to, end) {
  if (!to) return false;
  if (end) return pathname === to;
  return pathname === to || pathname.startsWith(`${to}/`);
}

/** True when the item, or any of its children, matches the current route. */
export function isItemActive(pathname, item) {
  if (item.children) {
    const matches = Array.isArray(item.match) ? item.match : item.match ? [item.match] : [];
    if (matches.some((m) => isPathActive(pathname, m))) return true;
    return item.children.some((c) => isPathActive(pathname, c.to, c.end));
  }
  if (item.match && isPathActive(pathname, item.match)) return true;
  return isPathActive(pathname, item.to, item.end);
}

/** Flatten the nav to its real destinations (used by the mobile menu). */
export function flatLinks() {
  return NAV_LINKS.flatMap((item) => (item.children ? item.children : [item]));
}

/**
 * Nav item styling: a pill that fills on hover and on the active route.
 *
 * A pill rather than an underlined tab, because the editor's sub-header uses
 * underlines for the views of a single record — two underline strips stacked on
 * one screen read as one nav that has lost track of where it is.
 */
export const navItemClass = (active) =>
  cn(
    "inline-flex cursor-pointer items-center gap-1 whitespace-nowrap rounded-lg border border-transparent bg-transparent px-3 py-2.5 text-sm font-medium leading-none tracking-wide no-underline transition-colors",
    active
      ? "bg-accent text-accent-foreground"
      : "text-foreground/80 hover:bg-accent hover:text-accent-foreground",
  );

/** Vertical, pill-style item used inside the mobile slide-in menu. */
export const mobileItemClass = (active) =>
  cn(
    "block rounded-md px-3 py-2.5 text-sm font-medium no-underline transition-colors",
    active
      ? "bg-accent text-accent-foreground"
      : "text-muted-foreground hover:bg-accent hover:text-foreground",
  );
