/**
 * The calendar screens' routes and nav entries, for the app's route table
 * (routes.js) and header nav (lib/navLinks.js). Each app passes its page slug.
 */
import { __ } from "@/lib/i18n";

import CalendarMode from "./CalendarMode";
import EventForm from "./EventForm";
import EventsList from "./EventsList";
import { LinkedForm, LinkedList } from "./Linked";
import Terms from "./Terms";
import { calendarScreens } from "./extensions";
import { cal } from "./lib";
import { standaloneOnly } from "./parts";

const Venues = standaloneOnly(() => <LinkedList kind="venue" />);
const Venue = standaloneOnly(() => <LinkedForm kind="venue" />);
const Organizers = standaloneOnly(() => <LinkedList kind="organizer" />);
const Organizer = standaloneOnly(() => <LinkedForm kind="organizer" />);
const Categories = standaloneOnly(() => <Terms tax="categories" />);
const TagsScreen = standaloneOnly(() => <Terms tax="tags" />);
const Events = standaloneOnly(EventsList);
const Event = standaloneOnly(EventForm);

/**
 * @param {string} slug The app's WordPress page slug.
 * @returns {Array} Route entries ({ path, slug, Component }).
 */
export function calendarRoutes(slug) {
  return [
    { path: "/events", slug: `${slug}#/events`, Component: Events },
    // A new event highlights Events: it has no menu item of its own.
    { path: "/events/new", slug: `${slug}#/events`, Component: Event },
    { path: "/events/:id", slug: `${slug}#/events`, Component: Event },
    { path: "/venues", slug: `${slug}#/venues`, Component: Venues },
    { path: "/venues/new", slug: `${slug}#/venues`, Component: Venue },
    { path: "/venues/:id", slug: `${slug}#/venues`, Component: Venue },
    { path: "/organizers", slug: `${slug}#/organizers`, Component: Organizers },
    { path: "/organizers/new", slug: `${slug}#/organizers`, Component: Organizer },
    { path: "/organizers/:id", slug: `${slug}#/organizers`, Component: Organizer },
    { path: "/categories", slug: `${slug}#/categories`, Component: Categories },
    { path: "/tags", slug: `${slug}#/tags`, Component: TagsScreen },
    { path: "/calendar-mode", slug: `${slug}#/calendar-mode`, Component: CalendarMode },
    // Screens an app registered (extensions.js), Standalone only.
    ...calendarScreens().flatMap((x) => {
      const Component = standaloneOnly(x.Component);
      return [x.path, ...(x.extraPaths || [])].map((path) => ({ path, slug: `${slug}#${x.path}`, Component }));
    }),
  ];
}

/** The header nav group ("Calendar"), or null when there is nothing to show. */
export function calendarNav() {
  const children = [];
  if (cal.standalone) {
    if (cal.canEvents) {
      // Not `end`: a new or edited event (/events/new, /events/42) is still
      // under Events, which has the Add New button.
      children.push(
        { to: "/events", label: __("Events", "eventful") },
        { to: "/categories", label: __("Event Categories", "eventful") },
        { to: "/tags", label: __("Event Tags", "eventful") },
      );
    }
    if (cal.canVenues) children.push({ to: "/venues", label: __("Venues", "eventful") });
    if (cal.canOrgs) children.push({ to: "/organizers", label: __("Organizers", "eventful") });
  }
  const extra = cal.standalone ? calendarScreens().filter((x) => x.label && (!x.visible || x.visible())) : [];
  extra.forEach((x) => {
    // `after`: right after that entry, or the first of a list that is there
    // (Eventful Pro's Series after Organizer Categories, else Organizers); else at the end.
    const after = [].concat(x.after || []);
    const found = after.find((a) => children.some((c) => c.to === a));
    const at = found ? children.findIndex((c) => c.to === found) : -1;
    children.splice(at < 0 ? children.length : at + 1, 0, { to: x.path, label: x.label });
  });
  if (!children.length) return null;
  return {
    label: __("Calendar", "eventful"),
    match: ["/events", "/venues", "/organizers", "/categories", "/tags", ...extra.map((x) => x.path)],
    children,
  };
}

/**
 * The Migration item (owner, 2026-12-19; D-85): its own entry in the top bar,
 * right before Get Help (each app's navLinks places it), shown only while The
 * Events Calendar is installed (`showMode`). The route keeps its old address,
 * `/calendar-mode`, so existing links still open it.
 */
export function migrationNav() {
  if (!cal.canMode || cal.showMode === false) return null;
  return { to: "/calendar-mode", label: __("Migration", "eventful") };
}
