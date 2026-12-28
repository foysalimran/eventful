import ViewsList from "./pages/ViewsList";
import ViewEditor from "./pages/ViewEditor";
import { createElement } from "react";
import { Navigate } from "react-router-dom";
import Settings from "./pages/Settings";
import Tools from "./pages/Tools";
import Help from "./pages/Help";
// Eventful Pro's event, venue and organizer form cards, shown locked; before calendarRoutes() runs.
import "./components/ProPanels";
import { calendarRoutes } from "@core/routes";

/** The WordPress top-level page the whole application is mounted on. */
export const PAGE_SLUG = "eventful";

/**
 * Central route table for the admin SPA.
 *
 * Each entry ties together the two identifiers the app needs in order to
 * translate between React Router and WordPress:
 *
 *   - path:      the React Router (hash) path
 *   - slug:      what WordPress puts in the menu item's href, so a menu click
 *                can be matched to a route (and a route back to a menu item)
 *   - Component: what renders
 *
 * Every slug here is one page — `eventful-pro` — differing only in its
 * fragment. That is what makes sidebar navigation an in-place render: the
 * fragment never reaches PHP, so WordPress serves the same screen and the
 * router swaps the view.
 */
export const ROUTES = [
  // The views list is the landing screen, reachable both as "/" (the bare menu
  // item) and as an explicit "/views" — a redirect from `edit.php` lands on the
  // latter, and both must resolve.
  { path: "/", slug: PAGE_SLUG, Component: ViewsList },
  { path: "/views", slug: PAGE_SLUG, Component: ViewsList },
  // The editor has no menu item of its own: it highlights Events Layout.
  { path: "/views/new", slug: PAGE_SLUG, Component: ViewEditor },
  { path: "/views/:id", slug: PAGE_SLUG, Component: ViewEditor },
  // Replace Layout is now a section of Settings; old links land there.
  { path: "/replace-layout", slug: `${PAGE_SLUG}#/settings`, Component: ReplaceLayoutRedirect },
  { path: "/settings", slug: `${PAGE_SLUG}#/settings`, Component: Settings },
  { path: "/tools", slug: `${PAGE_SLUG}#/tools`, Component: Tools },
  { path: "/help", slug: `${PAGE_SLUG}#/help`, Component: Help },
  // Events, venues, organizers, categories, tags and Migration: Eventful
  // Core's screens (core/admin-src), shared by Free and Pro.
  ...calendarRoutes(PAGE_SLUG),
];

function ReplaceLayoutRedirect() {
  return createElement(Navigate, { to: "/settings?section=replace_layout", replace: true });
}

/** Map a WordPress menu slug to its route path (null if not one of ours). */
export function slugToPath(slug) {
  return ROUTES.find((r) => r.slug === slug)?.path ?? null;
}

/** Map a route path to the menu slug that should be highlighted for it. */
export function pathToSlug(path) {
  const exact = ROUTES.find((r) => r.path === path);
  if (exact) return exact.slug;

  // Parameterized routes (/views/:id). Longest base path first, so a more
  // specific route wins over one that merely shares its prefix.
  const sorted = [...ROUTES].sort((a, b) => b.path.length - a.path.length);
  for (const route of sorted) {
    if (route.path === "/" || !route.path.includes(":")) continue;
    const basePath = route.path.split("/:")[0];
    if (path.startsWith(basePath)) return route.slug;
  }

  return PAGE_SLUG;
}

/** Extract the slug/identifier from a WordPress admin href. */
export function pageSlugFromHref(href) {
  try {
    const url = new URL(href, window.location.origin);
    const hash = url.hash;

    const pageParam = url.searchParams.get("page");
    if (pageParam) {
      return hash ? `${pageParam}${hash}` : pageParam;
    }

    // The classic post-type screens. They are redirected server-side, but a
    // menu item still pointing at one should route in place rather than
    // bouncing the browser through a reload to get here.
    const pathname = url.pathname;
    const postType = url.searchParams.get("post_type");
    if (postType === "eventful") {
      if (pathname.includes("edit.php")) return PAGE_SLUG;
      if (pathname.includes("post-new.php")) return `${PAGE_SLUG}#/views/new`;
    }

    return null;
  } catch {
    return null;
  }
}
